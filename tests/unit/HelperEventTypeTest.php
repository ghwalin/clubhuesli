<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Model\HelperEventType;
use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

/**
 * The event type (Anlassart) validates its label and positions.
 */
final class HelperEventTypeTest extends TestCase
{
    /**
     * A complete payload becomes a type; the total counts all assignments.
     */
    public function testAValidPayloadBecomesAType(): void
    {
        $a    = Uuid::generate();
        $b    = Uuid::generate();
        $type = HelperEventType::fromArray([
            'label'     => ' Heimspiel NLB ',
            'positions' => [['assignmentTypeId' => $a, 'quantity' => 1], ['assignmentTypeId' => strtoupper($b), 'quantity' => '2']],
        ]);

        self::assertSame('Heimspiel NLB', $type->getLabel());
        self::assertTrue($type->isActive());
        self::assertSame(3, $type->getTotalQuantity());
        self::assertSame($b, $type->getPositions()[1]['assignmentTypeId']);
        self::assertSame(3, $type->toArray()['totalQuantity']);
    }

    /**
     * The label and the positions are mandatory and reported together.
     */
    public function testMissingValuesAreCollected(): void
    {
        try {
            HelperEventType::fromArray([]);
            self::fail('A ValidationException was expected');
        } catch (ValidationException $exception) {
            $fields = array_column($exception->getErrors(), 'field');
            sort($fields);
            self::assertSame(['label', 'positions'], $fields);
        }
    }

    /**
     * A quantity below 1 or not a whole number is refused.
     */
    public function testInvalidQuantitiesAreRejected(): void
    {
        foreach ([0, -1, 'viele', 1.5, null, 100] as $quantity) {
            try {
                (new HelperEventType())->setPositions([['assignmentTypeId' => Uuid::generate(), 'quantity' => $quantity]]);
                self::fail('A ValidationException was expected for ' . var_export($quantity, true));
            } catch (ValidationException $exception) {
                self::assertSame('Die Anzahl muss mindestens 1 sein', $exception->getMessage());
            }
        }
    }

    /**
     * An assignment type occurs only once; the message points to the quantity.
     */
    public function testAnAssignmentTypeOccursOnce(): void
    {
        $id = Uuid::generate();

        $this->expectExceptionMessage('bitte die Anzahl ändern');
        (new HelperEventType())->setPositions([
            ['assignmentTypeId' => $id, 'quantity' => 1],
            ['assignmentTypeId' => $id, 'quantity' => 2],
        ]);
    }

    /**
     * Positions need a valid id of an assignment type.
     */
    public function testPositionsNeedAnId(): void
    {
        $this->expectException(ValidationException::class);

        (new HelperEventType())->setPositions([['assignmentTypeId' => 'abc', 'quantity' => 1]]);
    }

    /**
     * The status is active by default and accepts its two values.
     */
    public function testStatus(): void
    {
        $type = new HelperEventType();
        self::assertTrue($type->isActive());
        $type->setStatus('inactive');
        self::assertFalse($type->isActive());

        $this->expectException(ValidationException::class);
        $type->setStatus('gesperrt');
    }
}
