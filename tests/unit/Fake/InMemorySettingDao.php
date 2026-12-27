<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\SettingDao;

/**
 * Settings in memory.
 */
final class InMemorySettingDao extends SettingDao
{
    /** @var array<string, array<string, mixed>> */
    public array $sections = [];

    public function __construct()
    {
        parent::__construct();
    }

    public function find(string $section): ?array
    {
        return $this->sections[$section] ?? null;
    }

    public function save(string $section, array $value, ?string $personId): void
    {
        $this->sections[$section] = $value;
    }
}
