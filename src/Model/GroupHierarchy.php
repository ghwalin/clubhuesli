<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * The parent/child relations between groups (n:n, acyclic).
 *
 * The class works on a list of edges and answers the questions of the
 * hierarchy: ancestors, descendants and whether a new link would close a cycle.
 */
final class GroupHierarchy
{
    /** @var array<string, array<int, string>> Child ids, keyed by the parent id. */
    private array $children = [];

    /** @var array<string, array<int, string>> Parent ids, keyed by the child id. */
    private array $parents = [];

    /**
     * @param array<int, array{0: string, 1: string}> $edges Pairs of parent id and child id.
     */
    public function __construct(array $edges = [])
    {
        foreach ($edges as [$parentId, $childId]) {
            $this->children[$parentId][] = $childId;
            $this->parents[$childId][]   = $parentId;
        }
    }

    /**
     * Returns the direct parents of a group.
     *
     * @param string $groupId Id of the group.
     *
     * @return array<int, string> Ids of the parent groups.
     */
    public function parentsOf(string $groupId): array
    {
        return $this->parents[$groupId] ?? [];
    }

    /**
     * Returns the direct children of a group.
     *
     * @param string $groupId Id of the group.
     *
     * @return array<int, string> Ids of the child groups.
     */
    public function childrenOf(string $groupId): array
    {
        return $this->children[$groupId] ?? [];
    }

    /**
     * Returns all direct and indirect parents of a group.
     *
     * @param string $groupId Id of the group.
     *
     * @return array<int, string> Ids of the ancestors, each once.
     */
    public function ancestorsOf(string $groupId): array
    {
        return self::walk($this->parents, $groupId);
    }

    /**
     * Returns all direct and indirect children of a group.
     *
     * @param string $groupId Id of the group.
     *
     * @return array<int, string> Ids of the descendants, each once.
     */
    public function descendantsOf(string $groupId): array
    {
        return self::walk($this->children, $groupId);
    }

    /**
     * Tells whether a link already exists.
     *
     * @param string $parentId Id of the parent group.
     * @param string $childId  Id of the child group.
     *
     * @return bool True when the group is a direct child of the parent.
     */
    public function hasLink(string $parentId, string $childId): bool
    {
        return in_array($childId, $this->childrenOf($parentId), true);
    }

    /**
     * Tells whether linking a parent and a child would create a cycle, i.e.
     * the parent is the child itself or one of its descendants.
     *
     * @param string $parentId Id of the future parent group.
     * @param string $childId  Id of the future child group.
     *
     * @return bool True when the link is not allowed.
     */
    public function wouldCreateCycle(string $parentId, string $childId): bool
    {
        return $parentId === $childId || in_array($parentId, $this->descendantsOf($childId), true);
    }

    /**
     * Collects everything reachable from a start node.
     *
     * @param array<string, array<int, string>> $edges Adjacency list.
     * @param string                            $start Node to start from.
     *
     * @return array<int, string> Reachable nodes without the start node, each once.
     */
    private static function walk(array $edges, string $start): array
    {
        $seen  = [];
        $queue = $edges[$start] ?? [];
        while ($queue !== []) {
            $node = array_shift($queue);
            if ($node === $start || isset($seen[$node])) {
                continue;
            }
            $seen[$node] = $node;
            foreach ($edges[$node] ?? [] as $next) {
                $queue[] = $next;
            }
        }

        return array_values($seen);
    }
}
