<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PasskeyDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\RegistrationDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\HelperAssignmentStatus;
use Clubhuesli\Model\NaturalPerson;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Retention of the data of self-registered helpers (story «Helfer_selbst_registrieren», scenario 14).
 *
 * A helper who registered by himself, belongs to no group and has neither signed in nor done an assignment for 24 months
 * (`registration.retention_months`) is warned by mail 30 days before the end. After this time the personal data is
 * anonymized: name, contact data and access are deleted, the done assignments stay without a name for the statistics.
 */
final class HelperRetentionService
{
    /** Default retention time in months. */
    public const DEFAULT_MONTHS = 24;

    /** Days between the warning and the anonymization. */
    public const WARNING_DAYS = 30;

    /**
     * @param RegistrationDao $registrations Self-registered persons and their dates.
     * @param PersonDao       $personDao     Data access for persons.
     * @param UserDao         $userDao       Data access for accounts.
     * @param PasskeyDao      $passkeyDao    Data access for passkeys.
     * @param MembershipDao   $membershipDao Data access for group memberships.
     * @param HelperEventDao  $helperEventDao Data access for the helper assignments.
     * @param MailQueueDao    $mailQueue     Queue of the mails.
     * @param int             $months        Retention time in months.
     */
    public function __construct(
        private readonly RegistrationDao $registrations,
        private readonly PersonDao $personDao,
        private readonly UserDao $userDao,
        private readonly PasskeyDao $passkeyDao,
        private readonly MembershipDao $membershipDao,
        private readonly HelperEventDao $helperEventDao,
        private readonly MailQueueDao $mailQueue,
        private readonly int $months = self::DEFAULT_MONTHS,
    ) {
    }

    /**
     * Warns the helpers whose time is nearly over and anonymizes the ones whose warning is old enough.
     *
     * @param DateTimeImmutable|null $now The moment; defaults to now (UTC).
     *
     * @return array{warned: int, anonymized: int, cleared: int} Number of warnings sent, persons anonymized and warnings withdrawn.
     */
    public function run(?DateTimeImmutable $now = null): array
    {
        $now    = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'));
        $result = ['warned' => 0, 'anonymized' => 0, 'cleared' => 0];

        foreach ($this->registrations->findSelfRegistered() as $registration) {
            $personId = (string) $registration['personId'];
            $last     = $this->lastActivity($registration, $personId, $now);
            $expiry   = $last === null ? null : $last->add(new DateInterval('P' . max(1, $this->months) . 'M'));
            $warnFrom = $expiry?->sub(new DateInterval('P' . self::WARNING_DAYS . 'D'));

            if ($last === null || $warnFrom === null || $now < $warnFrom) {
                // Active again (a sign-in, a new assignment or a membership): a warning no longer applies.
                if ($registration['warnedAt'] !== null) {
                    $this->registrations->markWarned((string) $registration['id'], false);
                    ++$result['cleared'];
                }
                continue;
            }
            if ($registration['warnedAt'] === null) {
                $this->warn($registration);
                $this->registrations->markWarned((string) $registration['id'], true);
                ++$result['warned'];
                continue;
            }
            $warnedLongEnough = $registration['warnedAt']->add(new DateInterval('P' . self::WARNING_DAYS . 'D')) <= $now;
            if ($now >= $expiry && $warnedLongEnough) {
                $this->anonymize($registration);
                ++$result['anonymized'];
            }
        }

        return $result;
    }

    /**
     * Returns the last activity of a helper, or null when the helper is not subject to the retention.
     *
     * @param array<string, mixed> $registration The registration.
     * @param string               $personId     Id of the person.
     * @param DateTimeImmutable    $now          The moment.
     *
     * @return DateTimeImmutable|null The last sign-in, confirmation or assignment; null for members of a group and for
     *                                helpers with an assignment that has not happened yet.
     */
    private function lastActivity(array $registration, string $personId, DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($this->membershipDao->findByPerson($personId) !== []) {
            return null;
        }
        $utc  = new DateTimeZone('UTC');
        $last = $registration['lastActivityAt'] ?? $registration['usedAt'] ?? $registration['createdAt'];
        foreach ($this->helperEventDao->findAssignmentsOfHelper($personId) as ['assignment' => $assignment]) {
            $start = new DateTimeImmutable($assignment->getStartAt(), new DateTimeZone('Europe/Zurich'));
            if ($assignment->getStatus() === HelperAssignmentStatus::REGISTERED && $start->setTimezone($utc) >= $now) {
                return null;
            }
            if ($start->setTimezone($utc) > $last) {
                $last = $start->setTimezone($utc);
            }
        }

        return $last;
    }

    /**
     * Queues the warning mail.
     *
     * @param array<string, mixed> $registration The registration.
     */
    private function warn(array $registration): void
    {
        $person = $this->personDao->find((string) $registration['personId']);
        $to     = $person?->getEmail();
        if ($to === null || $to === '') {
            return;
        }
        $base = rtrim((string) Config::get('app.url', ''), '/');
        $this->mailQueue->enqueue([[
            'to'      => $to,
            'subject' => 'Clubhüsli: Dein Konto läuft ab',
            'body'    => sprintf(
                "Hallo %s\n\nDu hast dich seit langem nicht mehr im Clubhüsli angemeldet. Dein Konto und deine Angaben werden in %d Tagen gelöscht.\n\n"
                . "Möchtest du als Helfer dabei bleiben, melde dich einfach an: %s\n\nClubhüsli",
                $registration['firstName'],
                self::WARNING_DAYS,
                $base === '' ? 'im Clubhüsli' : $base . '/'
            ),
        ]]);
    }

    /**
     * Deletes the personal data and the access of a helper; done assignments stay without a name.
     *
     * @param array<string, mixed> $registration The registration.
     */
    private function anonymize(array $registration): void
    {
        $personId = (string) $registration['personId'];
        $person   = $this->personDao->find($personId);
        if ($person instanceof NaturalPerson) {
            $person->setFirstName('Gelöscht');
            $person->setLastName('Helfer');
            $person->setBirthDate(null);
            foreach (['setEmail', 'setContactEmail', 'setPhone', 'setAddress', 'setZip', 'setCity', 'setNote'] as $setter) {
                $person->$setter(null);
            }
            $this->personDao->save($person);
        }
        $user = $this->userDao->findPerson($personId);
        if ($user !== null) {
            $user->setPasswordHash(null);
            $user->setExternalId(null);
            $user->setActive(false);
            $this->userDao->save($user);
        }
        $this->passkeyDao->deleteAllOf($personId);
        $this->registrations->anonymize((string) $registration['id']);
    }
}
