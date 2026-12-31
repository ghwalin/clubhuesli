<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;
use Clubhuesli\Dao\AuditLogDao;
use Clubhuesli\Dao\CashDao;
use Clubhuesli\Dao\DataCheckDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\InvalidEmailDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\RegistrationDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\HelperAssignmentStatus;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\PersonType;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\Season;
use Clubhuesli\Uuid;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The yearly data check (story «Jaehrlicher_Datencheck»): persons without an active group membership confirm their
 * contact data, send changes by e-mail, or ask for its deletion. Nobody is ever anonymized without the office confirming it.
 */
final class DataCheckService
{
    public const SUBJECT          = 'Clubhüsli: Stimmen deine Kontaktdaten noch?';
    public const REMINDER_SUBJECT = 'Clubhüsli: Erinnerung – stimmen deine Kontaktdaten noch?';
    public const NOTICE_SUBJECT   = 'Clubhüsli: Deine Daten sollen gelöscht werden';

    /** Days until the reminder, again until the check counts as unanswered, and notice before an anonymization. */
    public const WAIT_DAYS = 30;

    /** Days a link stays valid. */
    private const LINK_DAYS = 60;

    /**
     * @param DataCheckDao        $checks        The data checks.
     * @param PersonDao           $personDao     Persons.
     * @param MembershipReader    $reader        Current season.
     * @param MembershipDao       $membershipDao Group memberships.
     * @param GuardianshipService $guardianship  Guardians and children.
     * @param UserDao             $userDao       Accounts and roles.
     * @param HelperEventDao      $helperEvents  Helper assignments.
     * @param CashDao             $cash          Fines and payments.
     * @param RegistrationDao     $registrations Self-registered helpers.
     * @param AuditLogDao         $auditLog      Sign-ins.
     * @param InvalidEmailDao     $invalid       Addresses that get no mails.
     * @param MailQueueDao        $queue         Queue of the mails.
     * @param PersonAnonymizer    $anonymizer    Deletes the data.
     */
    public function __construct(
        private readonly DataCheckDao $checks,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly MembershipDao $membershipDao,
        private readonly GuardianshipService $guardianship,
        private readonly UserDao $userDao,
        private readonly HelperEventDao $helperEvents,
        private readonly CashDao $cash,
        private readonly RegistrationDao $registrations,
        private readonly AuditLogDao $auditLog,
        private readonly InvalidEmailDao $invalid,
        private readonly MailQueueDao $queue,
        private readonly PersonAnonymizer $anonymizer,
    ) {
    }

    /**
     * @return string Where persons send changes of their data (config `data_check.contact`).
     */
    public static function contactAddress(): string
    {
        return (string) Config::get('data_check.contact', 'geschaeftsstelle@chilis.ch');
    }

    /**
     * The persons concerned with their state, for the office.
     *
     * @return array<int, array<string, mixed>> One entry per person, ordered by name: `personId`, `name`, `state`,
     *                                          `reason`, `address`, `emails`, `phone`, `guardians`, `sentAt`.
     */
    public function overview(?DateTimeImmutable $now = null): array
    {
        $now = self::utc($now);
        $this->applyInterruptions($now);
        $rows   = $this->rowsByPerson();
        $marked = $this->invalid->all();
        $result = [];
        foreach ($this->concerned($now) as $personId => $person) {
            $own   = $rows[$personId] ?? [];
            $state = $this->stateOf($person, $own, $marked, $now);
            $last  = $own === [] ? null : $own[array_key_last($own)];
            $result[] = [
                'personId'  => $personId,
                'name'      => $person->getDisplayName(),
                'state'     => $state['state'],
                'reason'    => $state['reason'],
                'sentAt'    => $last['sentAt'] ?? null,
                'maySend'   => $state['state'] === 'open' || ($state['state'] === 'unreachable' && $this->recipients($person, $marked) !== []),
            ] + self::contact($person) + [
                'guardians' => array_map(
                    static fn (NaturalPerson $guardian): array => ['name' => $guardian->getDisplayName()] + self::contact($guardian),
                    $this->guardianship->guardiansOfMinor($personId)
                ),
            ];
        }
        usort($result, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $result;
    }

    /**
     * @return array<int, array<string, mixed>> What happened, the newest first (proof of the data checks).
     */
    public function log(): array
    {
        $name = fn (?string $id): ?string => $id === null ? null : $this->personDao->find($id)?->getDisplayName();

        return array_map(static fn (array $row): array => [
            'name'         => $name($row['personId']),
            'year'         => $row['year'],
            'sentAt'       => $row['sentAt'],
            'remindedAt'   => $row['remindedAt'],
            'answer'       => $row['answer'],
            'answeredAt'   => $row['answeredAt'],
            'announcedAt'  => $row['announcedAt'],
            'rejectedAt'   => $row['rejectedAt'],
            'anonymizedAt' => $row['anonymizedAt'],
            'anonymizedBy' => $name($row['anonymizedBy']),
        ], array_reverse($this->checks->all()));
    }

    /**
     * Writes to everybody who was not written to this year.
     *
     * @return int Number of persons written to.
     */
    public function start(?DateTimeImmutable $now = null): int
    {
        $now = self::utc($now);
        $this->applyInterruptions($now);
        $rows   = $this->rowsByPerson();
        $marked = $this->invalid->all();
        $sent   = 0;
        foreach ($this->concerned($now) as $personId => $person) {
            if ($this->stateOf($person, $rows[$personId] ?? [], $marked, $now)['state'] !== 'open') {
                continue;
            }
            $this->send($person, null, $now, $marked);
            $sent++;
        }

        return $sent;
    }

    /**
     * Writes to one person, e.g. after its address was corrected.
     *
     * @param string $personId Id of the person.
     *
     * @return bool False when the person is not waiting for a mail or cannot be reached.
     */
    public function sendTo(string $personId, ?DateTimeImmutable $now = null): bool
    {
        $now    = self::utc($now);
        $person = $this->concerned($now)[$personId] ?? null;
        if ($person === null) {
            return false;
        }
        $own    = $this->rowsByPerson()[$personId] ?? [];
        $marked = $this->invalid->all();
        $state  = $this->stateOf($person, $own, $marked, $now)['state'];
        if (!in_array($state, ['open', 'unreachable'], true) || $this->recipients($person, $marked) === []) {
            return false;
        }
        $current = null;
        foreach ($own as $row) {
            if ($row['year'] === self::year($now)) {
                $current = $row;
            }
        }
        $this->send($person, $current, $now, $marked);

        return true;
    }

    /**
     * The daily job: reminders, end of unanswered checks, notices after two unanswered years.
     *
     * @return array{reminded: int, closed: int, announced: int} What was done.
     */
    public function run(?DateTimeImmutable $now = null): array
    {
        $now    = self::utc($now);
        $result = ['reminded' => 0, 'closed' => 0, 'announced' => 0];
        // Kept with the check, because failed mails are deleted after a while. Also needed between seasons.
        foreach ($this->checks->all() as $row) {
            if ($row['undeliverableAt'] === null && $row['anonymizedAt'] === null && $this->failed($row)) {
                $row['undeliverableAt'] = self::format($now);
                $this->checks->save($row);
            }
        }
        if ($this->reader->currentSeason() === null) {
            return $result; // between seasons nobody can be told apart
        }
        $this->applyInterruptions($now);
        $concerned = $this->concerned($now);
        $marked    = $this->invalid->all();
        $before    = self::format($now->modify('-' . self::WAIT_DAYS . ' days'));
        foreach ($this->checks->all() as $row) {
            $person = $concerned[$row['personId']] ?? null;
            if ($person === null || $row['answeredAt'] !== null || $row['anonymizedAt'] !== null || $row['closedAt'] !== null || $this->failed($row)) {
                continue;
            }
            if ($row['remindedAt'] === null && $row['sentAt'] <= $before) {
                $addresses = $this->recipients($person, $marked);
                if ($addresses === []) {
                    continue;
                }
                $row['remindedAt'] = self::format($now);
                $row['recipients'] = implode("\n", $addresses);
                $this->mail($row, $addresses, $person, self::REMINDER_SUBJECT, 'Wir haben noch keine Antwort von dir.');
                $this->checks->save($row);
                $result['reminded']++;
            } elseif ($row['remindedAt'] !== null && $row['remindedAt'] <= $before) {
                $row['closedAt'] = self::format($now);
                $this->checks->save($row);
                $result['closed']++;
            }
        }
        foreach ($this->rowsByPerson() as $personId => $rows) {
            $person = $concerned[$personId] ?? null;
            if ($person === null || !self::twoUnanswered($rows) || $this->pending($rows) !== null) {
                continue;
            }
            $addresses = $this->recipients($person, $marked);
            if ($addresses === []) {
                continue;
            }
            $row                = $rows[array_key_last($rows)];
            $row['announcedAt'] = self::format($now);
            $row['recipients']  = implode("\n", $addresses);
            $this->mail($row, $addresses, $person, self::NOTICE_SUBJECT, 'Du hast zwei Jahre nicht auf unseren Datencheck geantwortet.'
                . ' Darum sollen deine Daten frühestens in ' . self::WAIT_DAYS . ' Tagen gelöscht werden. Möchtest du das nicht, antworte über den Link.');
            $this->checks->save($row);
            $result['announced']++;
        }

        return $result;
    }

    /**
     * Anonymizes a person that asked for it or did not answer for two years; only the office calls this.
     *
     * @param string $personId Id of the person.
     * @param string $actorId  Who confirms it.
     *
     * @return bool False when the person is not waiting for this decision.
     */
    public function anonymize(string $personId, string $actorId, ?DateTimeImmutable $now = null): bool
    {
        $now = self::utc($now);
        [$person, $row] = $this->awaitingDecision($personId, $now);
        if ($row === null) {
            return false;
        }
        $addresses = $this->recipients($person, $this->invalid->all());
        $this->anonymizer->anonymize($personId);
        $row['anonymizedAt'] = self::format($now);
        $row['anonymizedBy'] = $actorId;
        $row['tokenHash']    = null;
        $row['recipients']   = null;
        $this->checks->save($row);
        $this->queue->enqueue(array_map(static fn (string $address): array => [
            'to'      => $address,
            'subject' => 'Clubhüsli: Deine Daten sind gelöscht',
            'body'    => "Guten Tag\n\nWir haben deine persönlichen Daten im Clubhüsli gelöscht. Angaben, die wir aufbewahren müssen"
                . " (z. B. Buchhaltungsbelege), bleiben für die gesetzliche Dauer erhalten.\n\nClubhüsli",
        ], $addresses));

        return true;
    }

    /**
     * Keeps the data although deletion was asked for or two years passed without answer.
     *
     * @param string $personId Id of the person.
     *
     * @return bool False when the person is not waiting for this decision.
     */
    public function reject(string $personId, ?DateTimeImmutable $now = null): bool
    {
        $now = self::utc($now);
        [, $row] = $this->awaitingDecision($personId, $now);
        if ($row === null) {
            return false;
        }
        $row['rejectedAt'] = self::format($now);
        $this->checks->save($row);
        // The count of unanswered years starts again.
        foreach ($this->rowsByPerson()[$personId] as $other) {
            $other['interruptedAt'] ??= self::format($now);
            $this->checks->save($other);
        }

        return true;
    }

    /**
     * What a link shows.
     *
     * @param string $token Token of the link.
     *
     * @return array{row: array<string, mixed>, person: NaturalPerson}|null Null when the link is invalid, used or expired.
     */
    public function open(string $token, ?DateTimeImmutable $now = null): ?array
    {
        $now = self::utc($now);
        $row = $token === '' ? null : $this->checks->findByTokenHash(hash('sha256', $token));
        if ($row === null || $row['answeredAt'] !== null || $row['anonymizedAt'] !== null || $row['expiresAt'] < self::format($now)) {
            return null;
        }
        $person = $this->personDao->find($row['personId']);
        if (!$person instanceof NaturalPerson) {
            return null;
        }

        return ['row' => $row, 'person' => $person];
    }

    /**
     * Stores the answer given through a link; the link is used up.
     *
     * @param array<string, mixed> $row    The row of {@see open()}.
     * @param string               $answer `confirmed`, `corrected` or `delete`.
     */
    public function answer(array $row, string $answer, ?DateTimeImmutable $now = null): void
    {
        $now = self::utc($now);
        // An answer ends the count of the years before it.
        foreach ($this->rowsByPerson()[$row['personId']] ?? [] as $other) {
            if ($other['id'] !== $row['id'] && $other['answeredAt'] === null) {
                $other['interruptedAt'] ??= self::format($now);
                $this->checks->save($other);
            }
        }
        $row['answer']     = $answer;
        $row['answeredAt'] = self::format($now);
        $this->checks->save($row);
        if ($answer === 'delete') {
            $this->informOffice($row['personId']);
        }
    }

    /**
     * Voids the unanswered checks of persons who signed in since or are no longer concerned.
     */
    private function applyInterruptions(DateTimeImmutable $now): void
    {
        if ($this->reader->currentSeason() === null) {
            return;
        }
        $concerned = $this->concerned($now);
        foreach ($this->checks->all() as $row) {
            if ($row['answeredAt'] !== null || $row['interruptedAt'] !== null || $row['anonymizedAt'] !== null) {
                continue;
            }
            $login = $this->auditLog->find($row['personId'], 'ok', 'login', 1)[0]['loggedAt'] ?? null;
            if (!isset($concerned[$row['personId']]) || ($login !== null && $login > $row['sentAt'])) {
                $row['interruptedAt'] = self::format($now);
                $this->checks->save($row);
            }
        }
    }

    /**
     * @return array<string, NaturalPerson> The persons the data check is about, by id.
     */
    private function concerned(DateTimeImmutable $now): array
    {
        $season = $this->reader->currentSeason();
        if ($season === null) {
            return [];
        }
        $selfRegistered = array_map(static fn (array $r): string => (string) $r['personId'], $this->registrations->findSelfRegistered());
        $anonymized     = array_column(array_filter($this->checks->all(), static fn (array $r): bool => $r['anonymizedAt'] !== null), 'personId');
        $skip           = array_flip(array_merge($selfRegistered, $anonymized));
        $result         = [];
        foreach ($this->personDao->findAll(null, PersonType::NATURAL) as $listed) {
            $id = (string) $listed->getId();
            if (isset($skip[$id]) || $this->isMember($id, $season)) {
                continue;
            }
            $person = $this->personDao->find($id);
            if (!$person instanceof NaturalPerson
                || ($this->userDao->findPerson($id)?->getRoles() ?? []) !== []
                || array_filter($this->guardianship->childrenOf($id), fn (array $child): bool => $this->isMember($child['id'], $season)) !== []
                || $this->hasFutureAssignment($id, $now)
                || $this->owesMoney($id)) {
                continue;
            }
            $result[$id] = $person;
        }

        return $result;
    }

    private function isMember(string $personId, Season $season): bool
    {
        foreach ($this->membershipDao->findByPerson($personId) as $membership) {
            if ($membership->getSeasonId() === $season->getId() && $membership->hasNotLeftOn()) {
                return true;
            }
        }

        return false;
    }

    private function hasFutureAssignment(string $personId, DateTimeImmutable $now): bool
    {
        foreach ($this->helperEvents->findAssignmentsOfHelper($personId) as ['assignment' => $assignment]) {
            if ($assignment->getStatus() === HelperAssignmentStatus::REGISTERED
                && new DateTimeImmutable($assignment->getStartAt(), new DateTimeZone('Europe/Zurich')) >= $now) {
                return true;
            }
        }

        return false;
    }

    private function owesMoney(string $personId): bool
    {
        $open = 0;
        foreach ($this->cash->teamIdsOfPerson($personId) as $teamId) {
            foreach (['fines' => 1, 'payments' => -1] as $kind => $sign) {
                foreach ($this->cash->$kind($teamId) as $entry) {
                    if (!$entry['cancelled'] && $entry['personId'] !== null && strcasecmp($entry['personId'], $personId) === 0) {
                        $open += $sign * $entry['amount'];
                    }
                }
            }
        }

        return $open > 0;
    }

    /**
     * @param array<string, true> $marked Invalid addresses.
     *
     * @return array<int, string> Where a mail about the person goes: for a minor the guardians, else the person.
     */
    private function recipients(NaturalPerson $person, array $marked): array
    {
        $readers = $person->isMinor() ? $this->personDao->findGuardiansOf((string) $person->getId()) : [$person];
        $result  = [];
        foreach ($readers as $reader) {
            foreach ([$reader->getContactEmail(), $reader->getEmail()] as $address) {
                if ($address !== null && $address !== '' && !isset($marked[mb_strtolower($address)])) {
                    $result[mb_strtolower($address)] = $address;
                    break;
                }
            }
        }

        return array_values($result);
    }

    /**
     * Tells whether none of the mails of a check could be delivered.
     *
     * @param array<string, mixed> $row The check.
     */
    private function failed(array $row): bool
    {
        if (($row['undeliverableAt'] ?? null) !== null) {
            return true;
        }
        if (($row['recipients'] ?? null) === null) {
            return false;
        }
        $failed = array_map(mb_strtolower(...), $this->queue->failedRecipients(
            [self::SUBJECT, self::REMINDER_SUBJECT, self::NOTICE_SUBJECT],
            new DateTimeImmutable($row['sentAt'], new DateTimeZone('UTC'))
        ));

        return array_diff(array_map(mb_strtolower(...), explode("\n", $row['recipients'])), $failed) === [];
    }

    /**
     * @param array<int, array<string, mixed>> $rows Checks of a person, oldest first.
     *
     * @return array<string, mixed>|null The check the office has to decide about (deletion asked for or announced).
     */
    private function pending(array $rows): ?array
    {
        foreach (array_reverse($rows) as $row) {
            if ($row['rejectedAt'] !== null || $row['anonymizedAt'] !== null) {
                continue;
            }
            if ($row['answer'] === 'delete' || ($row['announcedAt'] !== null && $row['answeredAt'] === null && $row['interruptedAt'] === null)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $rows Checks of a person, oldest first.
     */
    private static function twoUnanswered(array $rows): bool
    {
        $unanswered = [];
        foreach ($rows as $row) {
            if ($row['closedAt'] !== null && $row['answeredAt'] === null && $row['interruptedAt'] === null) {
                $unanswered[$row['year']] = true;
            }
        }
        $latest = $rows === [] ? 0 : $rows[array_key_last($rows)]['year'];

        return isset($unanswered[$latest], $unanswered[$latest - 1]);
    }

    /**
     * @param array<int, array<string, mixed>> $rows   Checks of the person, oldest first.
     * @param array<string, true>              $marked Invalid addresses.
     *
     * @return array{state: string, reason: string|null} `delete`, `toAnonymize`, `announced`, `unreachable`, `open`,
     *                                                   `confirmed`, `corrected`, `rejected`, `noAnswer`, `reminded` or `sent`.
     */
    private function stateOf(NaturalPerson $person, array $rows, array $marked, DateTimeImmutable $now): array
    {
        $pending = $this->pending($rows);
        if ($pending !== null) {
            if ($pending['answer'] === 'delete') {
                return ['state' => 'delete', 'reason' => null];
            }
            $due = $pending['announcedAt'] <= self::format($now->modify('-' . self::WAIT_DAYS . ' days'));

            return ['state' => $due && !$this->failed($pending) ? 'toAnonymize' : ($this->failed($pending) ? 'unreachable' : 'announced'), 'reason' => null];
        }
        $current = null;
        foreach ($rows as $row) {
            if ($row['year'] === self::year($now)) {
                $current = $row;
            }
        }
        if ($current !== null && $current['answeredAt'] !== null) {
            return ['state' => $current['rejectedAt'] !== null ? 'rejected' : $current['answer'], 'reason' => null];
        }
        if ($this->recipients($person, $marked) === []) {
            return ['state' => 'unreachable', 'reason' => $this->whyUnreachable($person)];
        }
        if ($current === null) {
            return ['state' => 'open', 'reason' => null];
        }
        if ($current['rejectedAt'] !== null) {
            return ['state' => 'rejected', 'reason' => null];
        }
        if ($this->failed($current)) {
            return ['state' => 'unreachable', 'reason' => 'Mail konnte nicht zugestellt werden'];
        }

        return ['state' => $current['closedAt'] !== null ? 'noAnswer' : ($current['remindedAt'] !== null ? 'reminded' : 'sent'), 'reason' => null];
    }

    private function whyUnreachable(NaturalPerson $person): string
    {
        $readers = $person->isMinor() ? $this->personDao->findGuardiansOf((string) $person->getId()) : [$person];
        if ($readers === []) {
            return 'Minderjährig ohne Erziehungsberechtigte';
        }
        foreach ($readers as $reader) {
            if ($reader->getEmail() !== null || $reader->getContactEmail() !== null) {
                return 'E-Mail-Adresse als ungültig markiert';
            }
        }

        return 'Keine E-Mail-Adresse';
    }

    /**
     * Writes the first mail of a year, or writes again.
     *
     * @param array<string, mixed>|null $row    The check of this year, if there is one.
     * @param array<string, true>       $marked Invalid addresses.
     */
    private function send(NaturalPerson $person, ?array $row, DateTimeImmutable $now, array $marked): void
    {
        $addresses = $this->recipients($person, $marked);
        $row       = [
            'id'         => $row['id'] ?? Uuid::generate(),
            'personId'   => (string) $person->getId(),
            'year'       => self::year($now),
            'recipients' => implode("\n", $addresses),
            'sentAt'     => self::format($now),
            'tokenHash'  => null, 'expiresAt' => null, 'remindedAt' => null, 'closedAt' => null, 'answeredAt' => null,
            'answer'     => null, 'interruptedAt' => null, 'announcedAt' => null, 'rejectedAt' => null,
            'anonymizedAt' => null, 'anonymizedBy' => null, 'undeliverableAt' => null,
        ];
        $this->mail($row, $addresses, $person, self::SUBJECT, 'Wir prüfen einmal im Jahr, ob unsere Angaben noch stimmen.');
        $this->checks->save($row);
    }

    /**
     * Queues a mail with the link of a check and renews its validity.
     *
     * @param array<string, mixed> $row       The check; `tokenHash` and `expiresAt` are set.
     * @param array<int, string>   $addresses Recipients.
     */
    private function mail(array &$row, array $addresses, NaturalPerson $person, string $subject, string $intro): void
    {
        $token            = self::token($row['id']);
        $row['tokenHash'] = hash('sha256', $token);
        $row['expiresAt'] = self::format((new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+' . self::LINK_DAYS . ' days'));
        $base             = rtrim((string) Config::get('app.url', ''), '/');
        $body             = "Guten Tag\n\n{$intro}\n\nEs geht um die Daten von {$person->getDisplayName()}. Über diesen Link siehst du sie und kannst"
            . " sie bestätigen oder ihre Löschung verlangen:\n\n{$base}/?datacheck={$token}\n\n"
            . 'Der Link ist ' . self::LINK_DAYS . " Tage gültig. Bitte leite ihn nicht weiter.\n\n"
            . 'Stimmt etwas nicht, sende die neuen Angaben bitte per E-Mail an ' . self::contactAddress() . ".\n\nClubhüsli";
        $this->queue->enqueue(array_map(
            static fn (string $address): array => ['to' => $address, 'subject' => $subject, 'body' => $body],
            $addresses
        ));
    }

    private function informOffice(string $personId): void
    {
        $name  = $this->personDao->find($personId)?->getDisplayName() ?? '';
        $mails = [];
        foreach ($this->userDao->findByRole(Role::OFFICE) as $account) {
            $address = $this->personDao->find((string) $account->getId())?->getEmail() ?? $account->getEmail();
            if ($address !== null) {
                $mails[mb_strtolower($address)] = [
                    'to'      => $address,
                    'subject' => 'Clubhüsli: Löschung gewünscht',
                    'body'    => "{$name} wünscht die Löschung der Daten. Bitte prüfe das unter «Datencheck».\n\nClubhüsli",
                ];
            }
        }
        $this->queue->enqueue(array_values($mails));
    }

    /**
     * @return array{0: NaturalPerson|null, 1: array<string, mixed>|null} Person and check, when a decision is due.
     */
    private function awaitingDecision(string $personId, DateTimeImmutable $now): array
    {
        $this->applyInterruptions($now);
        $person = $this->concerned($now)[$personId] ?? null;
        $rows   = $this->rowsByPerson()[$personId] ?? [];
        if ($person === null || !in_array($this->stateOf($person, $rows, $this->invalid->all(), $now)['state'], ['delete', 'toAnonymize'], true)) {
            return [null, null];
        }

        return [$person, $this->pending($rows)];
    }

    /**
     * @return array<string, array<int, array<string, mixed>>> Checks by person, oldest first.
     */
    private function rowsByPerson(): array
    {
        $result = [];
        foreach ($this->checks->all() as $row) {
            $result[$row['personId']][] = $row;
        }

        return $result;
    }

    /**
     * @return array{address: string, emails: array<int, string>, phone: string|null} Contact data for the office.
     */
    private static function contact(AbstractPerson $person): array
    {
        return [
            'address' => trim($person->getAddress() . ', ' . $person->getZip() . ' ' . $person->getCity(), ', '),
            'emails'  => array_values(array_unique(array_filter([$person->getEmail(), $person->getContactEmail()]))),
            'phone'   => $person->getPhone(),
        ];
    }

    /** The token of a check is derived from its id, so that a reminder carries the same link. */
    private static function token(string $rowId): string
    {
        $key = hash_hmac('sha256', 'clubhuesli-datacheck', (string) Config::get('jwt.secret', ''), true);

        return hash_hmac('sha256', strtolower($rowId), $key);
    }

    private static function utc(?DateTimeImmutable $now): DateTimeImmutable
    {
        return ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('UTC'));
    }

    private static function format(DateTimeImmutable $moment): string
    {
        return $moment->format('Y-m-d H:i:s');
    }

    private static function year(DateTimeImmutable $now): int
    {
        return (int) $now->setTimezone(new DateTimeZone('Europe/Zurich'))->format('Y');
    }
}
