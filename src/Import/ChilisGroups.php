<?php

declare(strict_types=1);

namespace Clubhuesli\Import;

/**
 * The groups, teams and hierarchy the Admidio import creates, as described in
 * `specifications/admidio.md`.
 *
 * The headings of that description (Teams, Mitglieder, Partner, Leitung) are
 * groups, too. The unnamed heading of «Spielerin» and «Coach» is called
 * «Teammitglieder» (the term of `specifications/models/people.md`).
 */
final class ChilisGroups
{
    /** Name of the group that takes every assignment that fits no other group. */
    public const OTHER = 'Sonstige';

    /** Names of the teams. */
    public const TEAMS = [
        '1. Liga KF', '2. Liga KF', 'B-Juniorinnen', 'C-Juniorinnen', 'NLB', 'Starters',
        'E-Juniorinnen', 'U17B', 'U21B',
    ];

    /** Groups that exist for the history only: they are created, filled and then set to inactive. */
    public const INACTIVE = ['2. Liga KF', 'E-Juniorinnen'];

    /** Groups of type FUNCTIONARY: «Leitung» and its sub-groups. */
    private const FUNCTIONARY_GROUPS = ['Leitung', 'Vorstand', 'Funktionärin', 'Spielsekretärin'];

    /** Group hierarchy: parent => children. «Freimitglied» belongs to both member groups. */
    public const HIERARCHY = [
        'Teams'          => self::TEAMS,
        'Teammitglieder' => ['Spielerin', 'Coach'],
        'Mitglieder'     => ['Aktivmitglied', 'Passivmitglied'],
        'Aktivmitglied'  => ['Ehrenmitglied', 'Freimitglied'],
        'Passivmitglied' => ['Freimitglied'],
        'Partner'        => ['Sponsor', 'Persönlicher Sponsor', 'Gemeinde', 'Alumni'],
        'Leitung'        => ['Vorstand', 'Funktionärin'],
        'Funktionärin'   => ['Spielsekretärin'],
    ];

    /** Groups that are neither a team nor part of the hierarchy. */
    private const SINGLE_GROUPS = [self::OTHER];

    /**
     * Returns all groups with their group type, teams first.
     *
     * @return array<string, string> Group type (TEAM, FUNCTIONARY, OTHER) by group name.
     */
    public static function groups(): array
    {
        $groups = [];
        foreach (self::TEAMS as $team) {
            $groups[$team] = 'TEAM';
        }
        $names = [];
        foreach (self::HIERARCHY as $parent => $children) {
            $names[] = $parent;
            array_push($names, ...$children);
        }
        array_push($names, ...self::SINGLE_GROUPS);
        foreach (array_unique($names) as $name) {
            if (isset($groups[$name])) {
                continue; // the teams keep their group type
            }
            $groups[$name] = in_array($name, self::FUNCTIONARY_GROUPS, true) ? 'FUNCTIONARY' : 'OTHER';
        }

        return $groups;
    }

    /**
     * Returns the parent/child links of the hierarchy.
     *
     * @return array<int, array{0: string, 1: string}> Pairs of parent name and child name.
     */
    public static function links(): array
    {
        $links = [];
        foreach (self::HIERARCHY as $parent => $children) {
            foreach ($children as $child) {
                $links[] = [$parent, $child];
            }
        }

        return $links;
    }
}
