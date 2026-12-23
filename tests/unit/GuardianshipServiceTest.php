<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Service\GuardianshipService;
use PHPUnit\Framework\TestCase;

/**
 * A guardian may act for a linked child only while the child is a minor.
 */
final class GuardianshipServiceTest extends TestCase
{
    /**
     * The access ends on the 18th birthday; without a birth date there is none.
     */
    public function testAccessEndsWhenTheChildComesOfAge(): void
    {
        $guardian = '01920000-0000-7000-8000-000000000001';
        $children = [
            'minor'   => $this->born('-18 years +1 day'),
            'adult'   => $this->born('-18 years'),
            'unknown' => $this->born(null),
        ];
        $persons = $this->createStub(PersonDao::class);
        $persons->method('findChildrenOf')->willReturn(array_map(
            static fn (string $id): array => ['id' => $id, 'displayName' => $id],
            array_keys($children)
        ));
        $persons->method('find')->willReturnCallback(static fn (string $id): ?NaturalPerson => $children[$id] ?? null);
        $service = new GuardianshipService($persons);

        self::assertSame(['minor'], array_column($service->childrenOf($guardian), 'id'));
        self::assertTrue($service->mayActFor($guardian, 'minor'));
        foreach (['adult', 'unknown', 'stranger', $guardian] as $other) {
            self::assertFalse($service->mayActFor($guardian, $other));
        }
    }

    /**
     * Builds a natural person.
     *
     * @param string|null $born Birth date relative to today, or null.
     *
     * @return NaturalPerson The person.
     */
    private function born(?string $born): NaturalPerson
    {
        return NaturalPerson::fromArray([
            'firstName' => 'Mia',
            'lastName'  => 'Muster',
            'birthDate' => $born === null ? null : (new \DateTimeImmutable('today'))->modify($born)->format('Y-m-d'),
        ]);
    }
}
