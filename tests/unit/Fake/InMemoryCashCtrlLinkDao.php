<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\CashCtrlLinkDao;

/**
 * Links to CashCtrl contacts in memory.
 */
final class InMemoryCashCtrlLinkDao extends CashCtrlLinkDao
{
    /** @var array<string, int> */
    private array $links = [];

    public function __construct()
    {
        parent::__construct();
    }

    public function findAll(): array
    {
        return $this->links;
    }

    public function save(string $personId, int $cashCtrlId): void
    {
        $this->links[$personId] = $cashCtrlId;
    }

    public function delete(string $personId): void
    {
        unset($this->links[$personId]);
    }
}
