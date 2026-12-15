<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use DateTimeImmutable;

/**
 * The answer of a player to an event: registered or cancelled. No stored answer
 * means «offen».
 */
final class Participation
{
    /** Status of a player that takes part. */
    public const REGISTERED = 'angemeldet';

    /** Status of a player that does not take part. */
    public const CANCELLED = 'abgemeldet';

    /** Status of a player that did not answer yet (no stored row). */
    public const OPEN = 'offen';

    /**
     * @param string             $eventId     Id of the event (UUID).
     * @param string             $personId    Id of the player (UUID).
     * @param string             $status      {@see self::REGISTERED} or {@see self::CANCELLED}.
     * @param AbsenceReason|null $reason      Reason; set when cancelled.
     * @param string|null        $comment     Comment for the coach, at most 250 characters.
     * @param bool               $shortNotice True when cancelled after the registration deadline.
     * @param DateTimeImmutable  $answeredAt  Moment of the last answer (UTC).
     * @param string|null        $changedBy   Id of the person that answered (UUID).
     */
    public function __construct(
        public readonly string $eventId,
        public readonly string $personId,
        public readonly string $status,
        public readonly ?AbsenceReason $reason,
        public readonly ?string $comment,
        public readonly bool $shortNotice,
        public readonly DateTimeImmutable $answeredAt,
        public readonly ?string $changedBy,
    ) {
    }

    /**
     * Returns the attributes for the JSON API.
     *
     * @param bool $withReason Whether reason and comment are included (only for the player itself and the coaches).
     *
     * @return array<string, mixed> The attributes.
     */
    public function toArray(bool $withReason = true): array
    {
        $data = [
            'status'      => $this->status,
            'shortNotice' => $this->shortNotice,
            'answeredAt'  => $this->answeredAt->format('Y-m-d\TH:i:s\Z'),
        ];
        if ($withReason) {
            $data['reason']      = $this->reason?->value;
            $data['reasonLabel'] = $this->reason?->label();
            $data['comment']     = $this->comment;
        }

        return $data;
    }
}
