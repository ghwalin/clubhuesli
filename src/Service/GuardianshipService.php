<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Model\NaturalPerson;

/**
 * Decides for whom a person may act: a guardian for the linked children, as long as they are minors.
 * From the 18th birthday on the access ends, even when the link stays. A child without a birth date
 * is not known to be a minor, so nobody may act for it.
 */
final class GuardianshipService
{
    /**
     * @param PersonDao $personDao Data access for persons and guardianships.
     */
    public function __construct(private readonly PersonDao $personDao)
    {
    }

    /**
     * Returns the children a guardian may act for.
     *
     * @param string $guardianId Id of the guardian.
     *
     * @return array<int, array{id: string, displayName: string}> The minor children.
     */
    public function childrenOf(string $guardianId): array
    {
        return array_values(array_filter(
            $this->personDao->findChildrenOf($guardianId),
            function (array $child): bool {
                $person = $this->personDao->find($child['id']);

                return $person instanceof NaturalPerson && $person->isMinor();
            }
        ));
    }

    /**
     * Tells whether a guardian may see and change the profile of a child, including the sensitive data: a minor
     * child of the guardian whose link is confirmed. A link entered by a coach waits for the office.
     *
     * @param string $guardianId Id of the guardian.
     * @param string $childId    Id of the child.
     *
     * @return bool True when access is allowed.
     */
    public function mayMaintain(string $guardianId, string $childId): bool
    {
        return $this->mayActFor($guardianId, $childId)
            && !in_array(strtolower($guardianId), array_map('strtolower', $this->personDao->findUnconfirmedGuardianIds(strtolower($childId))), true);
    }

    /**
     * Returns the guardians who are informed together with a person: those of a minor, nobody for an adult.
     *
     * @param string $personId Id of the person.
     *
     * @return array<int, NaturalPerson> The guardians, possibly none.
     */
    public function guardiansOfMinor(string $personId): array
    {
        $person = $this->personDao->find($personId);

        return $person instanceof NaturalPerson && $person->isMinor() ? $this->personDao->findGuardiansOf($personId) : [];
    }

    /**
     * Tells whether a guardian may act for a person.
     *
     * @param string $guardianId Id of the guardian.
     * @param string $childId    Id of the person to act for.
     *
     * @return bool True for a minor child of the guardian.
     */
    public function mayActFor(string $guardianId, string $childId): bool
    {
        $ids = array_map(static fn (array $child): string => strtolower($child['id']), $this->childrenOf($guardianId));

        return in_array(strtolower($childId), $ids, true);
    }
}
