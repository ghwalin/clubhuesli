<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Model\JsOffer;
use Clubhuesli\Model\MembershipRole;
use DateTimeImmutable;

/**
 * Who belongs to a course of a J+S offer.
 */
final class JsCourseMembers
{
    /**
     * Returns the members of a team that belong to a course: everybody of the season of the offer who
     * had not left when the offer started.
     *
     * @param MembershipDao $membershipDao Data access for memberships.
     * @param JsOffer       $offer         The offer.
     * @param string        $teamId        Id of the team.
     *
     * @return array<string, bool> True for a coach (leader), false for a player, keyed by the person id.
     */
    public static function of(MembershipDao $membershipDao, JsOffer $offer, string $teamId): array
    {
        $members = [];
        $start   = new DateTimeImmutable($offer->startDate);
        foreach ($membershipDao->findByGroups([$teamId], $offer->seasonId) as $membership) {
            if (!$membership->hasNotLeftOn($start)) {
                continue;
            }
            $id           = strtolower((string) $membership->getPersonId());
            $members[$id] = ($members[$id] ?? false) || $membership->getRole() === MembershipRole::COACH;
        }

        return $members;
    }
}
