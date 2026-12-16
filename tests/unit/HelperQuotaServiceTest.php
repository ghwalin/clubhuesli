<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperAssignmentType;
use Clubhuesli\Service\HelperQuotaService;
use Clubhuesli\Tests\Fake\InMemoryHelperEventDao;
use Clubhuesli\Tests\Fake\InMemoryHelperQuotaDao;
use Clubhuesli\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * An assignment counts as done when set so, or when it is registered and over for 7 days.
 */
final class HelperQuotaServiceTest extends TestCase
{
    /**
     * @param string               $end    End of the assignment `YYYY-MM-DD HH:MM`.
     * @param array<string, mixed> $values Stored values to override.
     *
     * @return HelperAssignment The assignment.
     */
    private function assignment(string $end, array $values): HelperAssignment
    {
        $type = HelperAssignmentType::fromArray(['label' => 'Kuchen', 'startOffsetMinutes' => 0, 'durationHours' => 2]);
        $type->setId(Uuid::generate());
        $stored = HelperAssignment::copyOf($type, '2027-03-14 18:00')->toStorage();

        return HelperAssignment::fromStorage(['endAt' => $end] + $values + $stored);
    }

    /**
     * Done, registered after 7 days, registered before, no-show and open.
     */
    public function testWhenAnAssignmentIsDone(): void
    {
        $service = new HelperQuotaService(
            new InMemoryHelperQuotaDao(),
            new InMemoryHelperEventDao(),
            $this->createStub(GroupDao::class),
            $this->createStub(MembershipDao::class),
            $this->createStub(PersonDao::class)
        );
        $now    = new DateTimeImmutable('2027-03-22 12:00', new DateTimeZone('Europe/Zurich'));
        $helper = Uuid::generate();

        self::assertTrue($service->isDone($this->assignment('2027-03-14 20:00', ['helperId' => $helper, 'status' => 'geleistet']), $now));
        self::assertTrue($service->isDone($this->assignment('2027-03-14 20:00', ['helperId' => $helper, 'status' => 'angemeldet']), $now));
        self::assertFalse($service->isDone($this->assignment('2027-03-16 20:00', ['helperId' => $helper, 'status' => 'angemeldet']), $now));
        self::assertFalse($service->isDone($this->assignment('2027-03-01 20:00', ['helperId' => $helper, 'status' => 'nicht_erschienen']), $now));
        self::assertFalse($service->isDone($this->assignment('2027-03-01 20:00', []), $now));
    }
}
