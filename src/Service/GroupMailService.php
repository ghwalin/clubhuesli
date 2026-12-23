<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\PersonDao;

/**
 * Decides who receives a mail to a group: the members of the current season who have not left (including the sub-groups),
 * and for every minor also the guardians. The contact address counts, otherwise the normal one; every address gets the
 * mail once.
 */
final class GroupMailService
{
    /**
     * @param MembershipReader    $reader       Members of the groups.
     * @param PersonDao           $personDao    Persons and their addresses.
     * @param GuardianshipService $guardianship Guardians of minors.
     */
    public function __construct(
        private readonly MembershipReader $reader,
        private readonly PersonDao $personDao,
        private readonly GuardianshipService $guardianship,
    ) {
    }

    /**
     * @param string $groupId Id of the group.
     *
     * @return array{recipients: array<int, array{address: string, names: array<int, string>}>, unreachable: array<int, string>}
     *         The addresses with the persons behind them, and the members without an address of their own.
     */
    public function recipientsOf(string $groupId): array
    {
        $recipients  = [];
        $unreachable = [];
        $add         = static function (?string $address, string $name) use (&$recipients): bool {
            if ($address === null || $address === '') {
                return false;
            }
            $key = mb_strtolower($address);
            $recipients[$key] ??= ['address' => $address, 'names' => []];
            if (!in_array($name, $recipients[$key]['names'], true)) {
                $recipients[$key]['names'][] = $name;
            }

            return true;
        };
        foreach ($this->reader->currentMemberIds($groupId) as $personId) {
            $person = $this->personDao->find($personId);
            if ($person === null) {
                continue;
            }
            if (!$add($person->getMailAddress(), $person->getDisplayName())) {
                $unreachable[] = $person->getDisplayName();
            }
            foreach ($this->guardianship->guardiansOfMinor($personId) as $guardian) {
                $add($guardian->getMailAddress(), $guardian->getDisplayName());
            }
        }
        sort($unreachable);
        $recipients = array_values($recipients);
        usort($recipients, static fn (array $a, array $b): int => $a['names'][0] <=> $b['names'][0]);

        return ['recipients' => $recipients, 'unreachable' => $unreachable];
    }
}
