<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\JsOfferDao;
use Clubhuesli\Model\JsOffer;
use Clubhuesli\Uuid;

/**
 * Keeps the «Jugend+Sport» offers in memory.
 */
final class InMemoryJsOfferDao extends JsOfferDao
{
    /** @var array<string, JsOffer> */
    private array $offers = [];

    /** @var array<string, array<string, true>> Excluded persons, keyed by offer and team. */
    private array $excluded = [];

    public function findAll(): array
    {
        $offers = array_map(static fn (JsOffer $offer): JsOffer => clone $offer, array_values($this->offers));
        usort($offers, static fn (JsOffer $a, JsOffer $b): int => [$b->startDate, $a->name] <=> [$a->startDate, $b->name]);

        return $offers;
    }

    public function find(string $id): ?JsOffer
    {
        return isset($this->offers[$id]) ? clone $this->offers[$id] : null;
    }

    public function existsForSeason(int $seasonId): bool
    {
        return array_filter($this->offers, static fn (JsOffer $offer): bool => $offer->seasonId === $seasonId) !== [];
    }

    public function save(JsOffer $offer): void
    {
        $offer->id ??= Uuid::generate();
        foreach (array_diff($this->offers[$offer->id]->teamIds ?? [], $offer->teamIds) as $teamId) {
            unset($this->excluded[$offer->id . $teamId]);
        }
        $this->offers[$offer->id] = clone $offer;
    }

    public function delete(string $id): void
    {
        unset($this->offers[$id]);
    }

    public function findExcluded(string $offerId, string $teamId): array
    {
        return array_keys($this->excluded[$offerId . $teamId] ?? []);
    }

    public function setIncluded(string $offerId, string $teamId, string $personId, bool $included): void
    {
        if ($included) {
            unset($this->excluded[$offerId . $teamId][$personId]);
        } else {
            $this->excluded[$offerId . $teamId][$personId] = true;
        }
    }
}
