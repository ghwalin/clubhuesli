<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\AuditLogDao;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\JsAttendanceDao;
use Clubhuesli\Dao\JsOfferDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\JsOffer;
use Clubhuesli\Model\Participation;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Model\User;
use Clubhuesli\Service\JsCourseMembers;
use Clubhuesli\Service\ParticipationService;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The settlement of a J+S offer, for J+S coordination and admin: check the courses, export the attendance and the
 * persons for the NDS, close the offer and open it again.
 */
final class JsSettlementController
{
    /** Header of the attendance import of the NDS; the order is fixed. */
    private const ATTENDANCE_HEADER = ['PERSONENNUMMER', 'FUNKTION', 'DATUM', 'AKTIVITAETSTYP', 'ZEIT', 'DAUER', 'ORT'];

    /** Header of the activity import of the NDS; the order is fixed. */
    private const ACTIVITY_HEADER = ['AKTIVITAETSTYP', 'DATUM', 'ZEIT', 'DAUER', 'ORT', 'FOKUS'];

    /** Header of the person import «Jugendausbildung» of the NDS; the order is fixed. */
    private const PERSON_HEADER = ['PERSONENNUMMER', 'NAME', 'VORNAME', 'GEBURTSDATUM', 'GESCHLECHT', 'AHV_NR', 'PEID',
        'NATIONALITAET', 'MUTTERSPRACHE', 'STRASSE', 'HAUSNUMMER', 'PLZ', 'ORT', 'LAND'];

    /** Most persons the NDS takes in one file. */
    private const MAX_PERSONS = 200;

    /** Names of the activity types in the NDS. */
    private const ACTIVITY_TYPES = ['training' => 'Training', 'match' => 'Wettkampf', 'training_day' => 'Trainingstag'];

    public function __construct(
        private readonly JsOfferDao $offerDao,
        private readonly JsAttendanceDao $attendanceDao,
        private readonly TeamEventDao $eventDao,
        private readonly ParticipationService $participation,
        private readonly GroupDao $groupDao,
        private readonly MembershipDao $membershipDao,
        private readonly PersonDao $personDao,
        private readonly AuditLogDao $auditLog,
        private readonly Session $session,
    ) {
    }

    /**
     * Checks the courses of an offer: `GET /api/js/offers/{id}/check`.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response Per course the missing controls, the persons without person number and the invalid values.
     */
    public function check(array $parameters): Response
    {
        $this->requireCoordinator();
        $offer   = $this->load($parameters['id']);
        $courses = [];
        foreach ($offer->teamIds as $teamId) {
            $course    = $this->collect($offer, $teamId);
            $courses[] = [
                'teamId'        => $teamId,
                'name'          => $this->groupDao->find($teamId)?->getName(),
                'activities'    => $course['activities'],
                'missing'       => $course['missing'],
                'invalid'       => $course['invalid'],
                'withoutNumber' => $course['withoutNumber'],
                'complete'      => $course['missing'] === [] && $course['invalid'] === [] && $course['withoutNumber'] === [],
            ];
        }
        usort($courses, static fn (array $a, array $b): int => strnatcasecmp((string) $a['name'], (string) $b['name']));

        return Response::ok([
            'offer'   => ['id' => $offer->id, 'name' => $offer->name, 'status' => $offer->status,
                'startDate' => $offer->startDate, 'endDate' => $offer->endDate,
                'closedAt' => $offer->closedAt === null ? null : str_replace(' ', 'T', $offer->closedAt) . 'Z',
                'closedBy' => $offer->closedBy === null ? null : $this->personDao->find($offer->closedBy)?->getDisplayName()],
            'courses' => $courses,
        ]);
    }

    /**
     * Exports the attendance of a course: `GET /api/js/offers/{id}/courses/{teamId}/attendance.csv`.
     *
     * @param array<string, string> $parameters Route parameters with the keys `id` and `teamId`.
     *
     * @return Response The CSV file.
     *
     * @throws HttpException When controls are missing or invalid, or a person has no person number.
     */
    public function attendance(array $parameters): Response
    {
        $this->requireCoordinator();
        $offer  = $this->load($parameters['id']);
        $teamId = $this->course($offer, $parameters['teamId']);
        $course = $this->collect($offer, $teamId);
        if ($course['withoutNumber'] !== []) {
            throw new HttpException(409, 'Keine Datei erzeugt. Ohne Personennummer (J+S-Nummer): '
                . implode(', ', array_column($course['withoutNumber'], 'displayName')));
        }
        $this->assertControlled($course);
        if ($course['rows'] === []) {
            throw new HttpException(409, 'Es gibt noch keine Anwesenheiten');
        }

        return $this->csv('AWK', $offer, $teamId, self::ATTENDANCE_HEADER, $course['rows']);
    }

    /**
     * Exports the activities of a course: `GET /api/js/offers/{id}/courses/{teamId}/activities.csv`. The NDS needs
     * them before the attendance. Its import replaces all activities of the course, so the file is only built when
     * every control is complete. A person number is not needed for this file.
     *
     * @param array<string, string> $parameters Route parameters with the keys `id` and `teamId`.
     *
     * @return Response The CSV file.
     *
     * @throws HttpException When controls are missing or invalid or there is no activity.
     */
    public function activities(array $parameters): Response
    {
        $this->requireCoordinator();
        $offer  = $this->load($parameters['id']);
        $teamId = $this->course($offer, $parameters['teamId']);
        $course = $this->collect($offer, $teamId);
        $this->assertControlled($course);
        if ($course['activityRows'] === []) {
            throw new HttpException(409, 'Es gibt noch keine Aktivitäten mit Anwesenheiten');
        }

        return $this->csv('Aktivitaeten', $offer, $teamId, self::ACTIVITY_HEADER, $course['activityRows']);
    }

    /**
     * Exports leaders and participants of a course: `GET /api/js/offers/{id}/courses/{teamId}/persons.csv`.
     *
     * @param array<string, string> $parameters Route parameters with the keys `id` and `teamId`.
     *
     * @return Response The CSV file.
     *
     * @throws HttpException When a mandatory value is missing.
     */
    public function persons(array $parameters): Response
    {
        $this->requireCoordinator();
        $offer      = $this->load($parameters['id']);
        $teamId     = $this->course($offer, $parameters['teamId']);
        $excluded   = array_flip($this->offerDao->findExcluded((string) $offer->id, $teamId));
        $rows       = [];
        $incomplete = [];
        foreach (array_keys(JsCourseMembers::of($this->membershipDao, $offer, $teamId)) as $personId) {
            $person = isset($excluded[$personId]) ? null : $this->personDao->find((string) $personId);
            if (!$person instanceof TeamMember) {
                continue;
            }
            $missing = array_keys(array_filter([
                'Geburtsdatum'  => $person->getBirthDate(),
                'Geschlecht'    => $person->getSex(),
                'AHV-Nummer'    => $person->getAhvNumber(),
                'Nationalität'  => $person->getNationality(),
                'Muttersprache' => $person->getMotherTongue(),
                'PLZ'           => $person->getZip(),
                'Wohnort'       => $person->getCity(),
            ], static fn (mixed $value): bool => $value === null));
            if ($missing !== []) {
                $incomplete[] = $person->getDisplayName() . ' (' . implode(', ', $missing) . ')';
                continue;
            }
            // The house number is the last part of the address when it starts with a digit.
            $address = (string) $person->getAddress();
            $split   = preg_match('/^(.*\S)\s+(\d+[^\s]{0,8})$/u', $address, $parts) === 1;
            $rows[]  = [
                preg_match('/^\d{1,9}$/', (string) $person->getJsNumber()) === 1 ? $person->getJsNumber() : '',
                $this->text((string) $person->getLastName(), 50),
                $this->text((string) $person->getFirstName(), 50),
                $person->getBirthDate()->format('d.m.Y'),
                $person->getSex(),
                $person->getAhvNumber(),
                '',
                $person->getNationality(),
                $person->getMotherTongue(),
                $this->text($split ? $parts[1] : $address, 60),
                $split ? $this->text($parts[2], 10) : '',
                $this->text((string) $person->getZip(), 10),
                $this->text((string) $person->getCity(), 40),
                $person->getCountry(),
            ];
        }
        if ($incomplete !== []) {
            throw new HttpException(409, 'Keine Datei erzeugt. Fehlende Angaben: ' . implode('; ', $incomplete));
        }
        if ($rows === [] || count($rows) > self::MAX_PERSONS) {
            throw new HttpException(409, $rows === [] ? 'Der Kurs hat keine Personen' : 'Die NDS nimmt höchstens ' . self::MAX_PERSONS . ' Personen pro Datei');
        }
        usort($rows, static fn (array $a, array $b): int => strnatcasecmp($a[1] . ' ' . $a[2], $b[1] . ' ' . $b[2]));

        return $this->csv('Personen', $offer, $teamId, self::PERSON_HEADER, $rows);
    }

    /**
     * Marks a registered offer as closed: `POST /api/js/offers/{id}/close`. Its controls become read-only.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The check of the offer.
     *
     * @throws HttpException When the offer is not registered.
     */
    public function close(array $parameters): Response
    {
        $user  = $this->requireCoordinator();
        $offer = $this->load($parameters['id']);
        if ($offer->status !== JsOffer::REGISTERED) {
            throw new HttpException(409, 'Nur ein angemeldetes Angebot kann abgeschlossen werden');
        }
        $offer->status   = JsOffer::CLOSED;
        $offer->closedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $offer->closedBy = $user->getPersonId();
        $this->offerDao->save($offer);

        return $this->check($parameters);
    }

    /**
     * Opens a closed offer again and records it in the audit log: `POST /api/js/offers/{id}/reopen`.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The check of the offer.
     *
     * @throws HttpException When the offer is not closed.
     */
    public function reopen(array $parameters): Response
    {
        $user  = $this->requireCoordinator();
        $offer = $this->load($parameters['id']);
        if ($offer->status !== JsOffer::CLOSED) {
            throw new HttpException(409, 'Das Angebot ist nicht abgeschlossen');
        }
        $offer->status   = JsOffer::REGISTERED;
        $offer->closedAt = null;
        $offer->closedBy = null;
        $this->offerDao->save($offer);
        $this->auditLog->add(['kind' => 'js_reopened', 'actorId' => $user->getPersonId(), 'detail' => mb_substr($offer->name, 0, 100)]);

        return $this->check($parameters);
    }

    /**
     * @param array<string, mixed> $course Result of {@see self::collect()}.
     *
     * @throws HttpException When controls are missing or invalid.
     */
    private function assertControlled(array $course): void
    {
        if ($course['missing'] !== [] || $course['invalid'] !== []) {
            throw new HttpException(409, 'Keine Datei erzeugt: ' . count($course['missing']) . ' fehlende und '
                . count($course['invalid']) . ' ungültige Anwesenheitskontrollen');
        }
    }

    /**
     * Goes through the activities of a course that have taken place.
     *
     * @return array{activities: int, missing: array<int, array<string, mixed>>, invalid: array<int, array<string, mixed>>,
     *     withoutNumber: array<int, array{id: string, displayName: string}>, rows: array<int, array<int, mixed>>, activityRows: array<int, array<int, mixed>>}
     */
    private function collect(JsOffer $offer, string $teamId): array
    {
        $excluded = array_flip($this->offerDao->findExcluded((string) $offer->id, $teamId));
        $now      = $this->participation->now()->format('Y-m-d H:i');
        $result   = ['activities' => 0, 'missing' => [], 'invalid' => [], 'withoutNumber' => [], 'rows' => [], 'activityRows' => []];
        foreach ($this->eventDao->findByTeam($teamId, $offer->startDate, $offer->endDate) as $event) {
            $record = $this->attendanceDao->find((string) $event->getId());
            $type   = match ($event->getKind()) {
                EventKind::TRAINING => 'training',
                EventKind::MATCH => 'match',
                EventKind::EVENT => $record['trainingDay'] ? 'training_day' : null,
            };
            $start = $event->getStart();
            if ($type === null || $event->getStatus() === TeamEvent::STATUS_CANCELLED || $start === null || $start->format('Y-m-d H:i') > $now) {
                continue;
            }
            ++$result['activities'];
            $row = ['eventId' => $event->getId(), 'date' => $event->getDate(), 'activity' => self::ACTIVITY_TYPES[$type]];
            if ($record['confirmedAt'] === null || $record['duration'] === null) {
                $result['missing'][] = $row;
                continue;
            }
            $allowed = JsOffer::durations($offer->userGroup, $type);
            if ($allowed === null) {
                $result['invalid'][] = $row + ['message' => "In der Nutzergruppe {$offer->userGroup} sind keine Wettkämpfe möglich"];
                continue;
            }
            if ($allowed !== [] && !in_array($record['duration'], $allowed, true)) {
                $result['invalid'][] = $row + ['message' => "Unzulässige Dauer {$record['duration']} Minuten (erlaubt: " . implode(', ', $allowed) . ')'];
                continue;
            }
            if ($type === 'training' && ($record['startTime'] === null || $record['location'] === null)) {
                $result['invalid'][] = $row + ['message' => 'Zeit oder Ort fehlt'];
                continue;
            }

            // What the NDS takes per activity type: time and place for a training only, no duration where none is asked.
            $date     = (new DateTimeImmutable((string) $event->getDate()))->format('d.m.Y');
            $time     = $type === 'training' ? $record['startTime'] : '';
            $duration = $allowed === [] ? '' : $record['duration'];
            $location = $type === 'training' ? $this->text((string) $record['location'], 150) : '';
            $attended = false;

            $lineUp = $this->participation->lineUp($event, new DateTimeImmutable((string) $event->getDate()));
            foreach (['Leiter/in' => $lineUp['coaches'], 'Teilnehmer/in' => $lineUp['players']] as $function => $ids) {
                foreach ($this->participation->answersFor($event, $ids) as ['personId' => $personId, 'answer' => $answer]) {
                    if ($answer?->status !== Participation::REGISTERED || isset($excluded[strtolower($personId)])) {
                        continue;
                    }
                    $person = $this->personDao->find($personId);
                    if (!$person instanceof TeamMember) {
                        continue;
                    }
                    $attended = true;
                    $number = (string) $person->getJsNumber();
                    if (preg_match('/^\d{1,9}$/', $number) !== 1) {
                        $result['withoutNumber'][strtolower($personId)] = ['id' => $personId, 'displayName' => $person->getDisplayName()];
                        continue;
                    }
                    $result['rows'][] = [$number, $function, $date, self::ACTIVITY_TYPES[$type], $time, $duration, $location];
                }
            }
            if ($attended) {
                $result['activityRows'][] = [self::ACTIVITY_TYPES[$type], $date, $time, $duration, $location, ''];
            }
        }
        $result['withoutNumber'] = array_values($result['withoutNumber']);

        return $result;
    }

    /**
     * Shortens a free text and removes what a spreadsheet would read as the start of a formula.
     */
    private function text(string $value, int $length): string
    {
        return mb_substr(ltrim($value, "=+-@\t\r\n "), 0, $length);
    }

    /**
     * Builds a file as the NDS asks for («CSV UTF-8»: with byte order mark, separated by semicolons).
     *
     * @param array<int, string>            $header Column names.
     * @param array<int, array<int, mixed>> $rows   Values.
     */
    private function csv(string $kind, JsOffer $offer, string $teamId, array $header, array $rows): Response
    {
        $stream = fopen('php://temp', 'w+');
        foreach ([$header, ...$rows] as $row) {
            fputcsv($stream, $row, ';', '"', '', "\r\n");
        }
        rewind($stream);
        $body = "\xEF\xBB\xBF" . stream_get_contents($stream);
        fclose($stream);
        $name = preg_replace('/[^A-Za-z0-9]+/', '_', "{$kind}_{$offer->name}_" . $this->groupDao->find($teamId)?->getName());

        return Response::text($body, 'text/csv; charset=utf-8', ['Content-Disposition' => "attachment; filename=\"{$name}.csv\""]);
    }

    private function course(JsOffer $offer, string $teamId): string
    {
        $teamId = strtolower($teamId);

        return in_array($teamId, $offer->teamIds, true) ? $teamId : throw HttpException::notFound('Kurs nicht gefunden');
    }

    private function load(string $id): JsOffer
    {
        return $this->offerDao->find(strtolower($id)) ?? throw HttpException::notFound('Angebot nicht gefunden');
    }

    private function requireCoordinator(): User
    {
        return $this->session->requireRole([Role::ADMIN, Role::JS_COORDINATOR]);
    }
}
