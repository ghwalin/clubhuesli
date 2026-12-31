<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\InvalidEmailDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Model\AbstractPerson;

/**
 * Decides who receives a mail to groups: the members of the current season who have not left (including the sub-groups),
 * and for every minor also the guardians. The contact address counts, otherwise the normal one; an address marked as invalid is never used. Every address gets the
 * mail once, also when a person belongs to several of the groups.
 */
final class GroupMailService
{
    /**
     * @param MembershipReader    $reader       Members of the groups.
     * @param PersonDao           $personDao    Persons and their addresses.
     * @param GuardianshipService $guardianship Guardians of minors.
     * @param InvalidEmailDao     $invalid      Addresses that get no mails.
     */
    public function __construct(
        private readonly MembershipReader $reader,
        private readonly PersonDao $personDao,
        private readonly GuardianshipService $guardianship,
        private readonly InvalidEmailDao $invalid,
    ) {
    }

    /**
     * @param AbstractPerson           $person The person.
     * @param array<string, true>|null $marked The invalid addresses, when already loaded.
     *
     * @return string|null The contact address, else the normal one, skipping invalid ones; null without any.
     */
    public function usableAddress(AbstractPerson $person, ?array $marked = null): ?string
    {
        $marked ??= $this->invalid->all();
        foreach ([$person->getContactEmail(), $person->getEmail()] as $address) {
            if ($address !== null && $address !== '' && !isset($marked[mb_strtolower($address)])) {
                return $address;
            }
        }

        return null;
    }

    /**
     * @param array<int, string> $groupIds Ids of the groups.
     *
     * @return array{recipients: array<int, array{address: string, names: array<int, string>}>, unreachable: array<int, string>}
     *         The addresses with the persons behind them, and the members without an address of their own.
     */
    public function recipientsOf(array $groupIds): array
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
        $marked    = $this->invalid->all();
        $personIds = [];
        foreach ($groupIds as $groupId) {
            array_push($personIds, ...$this->reader->currentMemberIds($groupId));
        }
        foreach (array_unique($personIds) as $personId) {
            $person = $this->personDao->find($personId);
            if ($person === null) {
                continue;
            }
            if (!$add($this->usableAddress($person, $marked), $person->getDisplayName())) {
                $unreachable[] = $person->getDisplayName();
            }
            foreach ($this->guardianship->guardiansOfMinor($personId) as $guardian) {
                $add($this->usableAddress($guardian, $marked), $guardian->getDisplayName());
            }
        }
        sort($unreachable);
        $recipients = array_values($recipients);
        usort($recipients, static fn (array $a, array $b): int => $a['names'][0] <=> $b['names'][0]);

        return ['recipients' => $recipients, 'unreachable' => $unreachable];
    }
}
