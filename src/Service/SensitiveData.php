<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\AuditLogDao;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Model\User;

/**
 * The sensitive data of a team member (AHV number, sex, nationality, mother tongue): masking for the profile and
 * the record of every change in the audit log with a mail to the person.
 */
final class SensitiveData
{
    /** Fields with their German names. */
    public const FIELDS = [
        'ahvNumber'    => 'AHV-Nummer',
        'sex'          => 'Geschlecht',
        'nationality'  => 'Nationalität',
        'motherTongue' => 'Muttersprache',
    ];

    public function __construct(
        private readonly AuditLogDao $auditLog,
        private readonly CredentialNotifier $notifier,
    ) {
    }

    /**
     * @param TeamMember $person The person.
     *
     * @return array<string, string|null> The values.
     */
    public static function values(TeamMember $person): array
    {
        return [
            'ahvNumber'    => $person->getAhvNumber(),
            'sex'          => $person->getSex(),
            'nationality'  => $person->getNationality(),
            'motherTongue' => $person->getMotherTongue(),
        ];
    }

    /**
     * @param TeamMember $person The person.
     *
     * @return array<string, string|bool|null> The AHV number with all but its ends hidden; for the other fields
     *         only whether a value is stored.
     */
    public static function masked(TeamMember $person): array
    {
        $ahv = $person->getAhvNumber();

        return [
            'ahvNumber'    => $ahv === null ? null : substr($ahv, 0, 3) . '.••••.••••.' . substr($ahv, -2),
            'sex'          => $person->getSex() !== null,
            'nationality'  => $person->getNationality() !== null,
            'motherTongue' => $person->getMotherTongue() !== null,
        ];
    }

    /**
     * Records what changed; does nothing when nothing did.
     *
     * @param array<string, string|null> $before Values before the change, see {@see self::values()}.
     * @param NaturalPerson              $person The person after the change.
     * @param User                       $actor  Who made the change.
     */
    public function record(array $before, NaturalPerson $person, User $actor): void
    {
        $after   = $person instanceof TeamMember ? self::values($person) : [];
        $changed = [];
        foreach (self::FIELDS as $field => $label) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changed[] = $label;
            }
        }
        if ($changed === []) {
            return;
        }
        $fields = implode(', ', $changed);
        $own    = strtolower((string) $actor->getPersonId()) === strtolower((string) $person->getId());
        $this->auditLog->logSensitiveChange((string) $person->getId(), $actor->getPersonId(), $fields);
        $this->notifier->sensitiveDataChanged($person, $fields, $own ? null : $actor->getDisplayName());
    }
}
