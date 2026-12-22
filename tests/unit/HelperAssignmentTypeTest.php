<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Model\ActivationStatus;
use Clubhuesli\Model\HelperAssignmentType;
use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The assignment type (Einsatzart) validates its values in the setters.
 */
final class HelperAssignmentTypeTest extends TestCase
{
    /**
     * A complete payload becomes a type with the values of the story.
     */
    public function testAValidPayloadBecomesAType(): void
    {
        $group = Uuid::generate();
        $type  = HelperAssignmentType::fromArray([
            'label'              => ' Kuchenbuffet ',
            'startOffsetMinutes' => '-60',
            'durationHours'      => '3,5',
            'description'        => "Verkauf\r\nvon Kuchen",
            'infoUrl'            => 'https://intranet.example.org/kuchen',
            'minimumAge'         => '16',
            'groupIds'           => [$group, strtoupper($group)],
        ]);

        self::assertSame('Kuchenbuffet', $type->getLabel());
        self::assertSame(-60, $type->getStartOffsetMinutes());
        self::assertSame(3.5, $type->getDurationHours());
        self::assertSame("Verkauf\nvon Kuchen", $type->getDescription());
        self::assertSame(16, $type->getMinimumAge());
        self::assertSame([$group], $type->getGroupIds());
        self::assertTrue($type->isActive());
    }

    /**
     * Every missing mandatory field is reported at once.
     */
    public function testMissingMandatoryFieldsAreCollected(): void
    {
        try {
            HelperAssignmentType::fromArray([]);
            self::fail('A ValidationException was expected');
        } catch (ValidationException $exception) {
            $fields = array_column($exception->getErrors(), 'field');
            sort($fields);
            self::assertSame(['durationHours', 'label', 'startOffsetMinutes'], $fields);
        }
    }

    /**
     * The duration is greater than 0 and has one decimal at most.
     */
    #[DataProvider('invalidDurations')]
    public function testInvalidDurationsAreRejected(int|float|string $hours, string $message): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage($message);

        (new HelperAssignmentType())->setDurationHours($hours);
    }

    /**
     * @return array<string, array{0: int|float|string, 1: string}> Invalid durations with their message.
     */
    public static function invalidDurations(): array
    {
        return [
            'zero'      => [0, 'Die Dauer muss grösser als 0 sein'],
            'negative'  => ['-1', 'Die Dauer muss grösser als 0 sein'],
            'text'      => ['viel', 'Bitte die Dauer in Stunden erfassen'],
            'two digits' => [3.25, 'Die Dauer darf höchstens 24 Stunden haben und nur eine Dezimalstelle'],
            'too long'  => [25, 'Die Dauer darf höchstens 24 Stunden haben und nur eine Dezimalstelle'],
        ];
    }

    /**
     * The start offset is a whole number of minutes; zero and negative values are allowed.
     */
    public function testStartOffsetAcceptsZeroAndNegativeValues(): void
    {
        $type = new HelperAssignmentType();
        $type->setStartOffsetMinutes(0);
        self::assertSame(0, $type->getStartOffsetMinutes());
        $type->setStartOffsetMinutes('-90');
        self::assertSame(-90, $type->getStartOffsetMinutes());

        $this->expectException(ValidationException::class);
        $type->setStartOffsetMinutes('1.5');
    }

    /**
     * The minimum age is optional and between 6 and 99 years.
     */
    public function testMinimumAgeRange(): void
    {
        $type = new HelperAssignmentType();
        $type->setMinimumAge('');
        self::assertNull($type->getMinimumAge());
        $type->setMinimumAge(6);
        self::assertSame(6, $type->getMinimumAge());
        $type->setMinimumAge(99);
        self::assertSame(99, $type->getMinimumAge());

        foreach ([5, 100, 'alt'] as $invalid) {
            try {
                $type->setMinimumAge($invalid);
                self::fail('A ValidationException was expected for ' . $invalid);
            } catch (ValidationException $exception) {
                self::assertSame('Das Mindestalter muss zwischen 6 und 99 Jahren liegen', $exception->getMessage());
            }
        }
    }

    /**
     * The description is plain text of up to 500 characters; the URL must be a valid http(s) address.
     */
    public function testDescriptionAndUrl(): void
    {
        $type = new HelperAssignmentType();
        $type->setDescription(str_repeat('ä', 500));
        self::assertSame(500, mb_strlen((string) $type->getDescription()));
        $type->setDescription('   ');
        self::assertNull($type->getDescription());
        $type->setInfoUrl('');
        self::assertNull($type->getInfoUrl());

        foreach (['kein-link', 'ftp://example.org/datei', 'javascript:alert(1)'] as $invalid) {
            try {
                $type->setInfoUrl($invalid);
                self::fail('A ValidationException was expected for ' . $invalid);
            } catch (ValidationException $exception) {
                self::assertSame('Bitte eine gültige URL angeben', $exception->getMessage());
            }
        }
        $this->expectExceptionMessage('Die Beschreibung darf höchstens 500 Zeichen lang sein');
        $type->setDescription(str_repeat('x', 501));
    }

    /**
     * The status is active by default and accepts its two values.
     */
    public function testStatus(): void
    {
        $type = new HelperAssignmentType();
        self::assertSame(ActivationStatus::ACTIVE, $type->getStatus());
        $type->setStatus('INACTIVE');
        self::assertFalse($type->isActive());

        $this->expectException(ValidationException::class);
        $type->setStatus('gesperrt');
    }

    /**
     * A group id that is no UUID is rejected.
     */
    public function testGroupIdsMustBeUuids(): void
    {
        $this->expectException(ValidationException::class);

        (new HelperAssignmentType())->setGroupIds(['abc']);
    }
}
