<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\RegistrationDao;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Issues and checks the links with which a helper confirms its e-mail address after the self-registration.
 *
 * Same rules as an invitation ({@see InvitationService}): 256 bits of randomness, only the SHA-256 hash is stored,
 * the link can be used once, and it is valid for 48 hours by default. The data of the person is kept until then.
 */
final class RegistrationService
{
    /** Default validity of the link in hours. */
    public const DEFAULT_TTL_HOURS = 48;

    /** Version of the consent text; raise it (config `registration.consent_version`) when the text changes. */
    public const CONSENT_VERSION = '2026-12-17';

    /** Days after which expired registrations are deleted. */
    private const KEEP_DAYS = 30;

    /**
     * @param RegistrationDao $registrations Data access for the registrations.
     * @param int             $ttlHours      Validity of the link in hours.
     */
    public function __construct(
        private readonly RegistrationDao $registrations,
        private readonly int $ttlHours = self::DEFAULT_TTL_HOURS,
    ) {
    }

    /**
     * Stores the data of a person and creates the link; an earlier open registration of the same person ends.
     *
     * @param array{firstName: string, lastName: string, email: string, phone: string} $data The data of the person.
     *
     * @return string The token in clear text (it goes into the mail and is never stored).
     */
    public function issue(array $data): string
    {
        $now   = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $token = InvitationService::newToken();

        $this->registrations->purge($now->sub(new DateInterval('P' . self::KEEP_DAYS . 'D')));
        $this->registrations->discardOpen($data['email'], $data['firstName'], $data['lastName']);
        $this->registrations->add($data, InvitationService::hash($token), $now->add(new DateInterval('PT' . $this->ttlHours() . 'H')));

        return $token;
    }

    /**
     * Checks a token.
     *
     * @param string $token The token from the link.
     *
     * @return array{status: string, registration: array<string, mixed>|null}
     *         The status (`valid`, `expired`, `used` or `invalid`) and, for a known token, the registration.
     */
    public function inspect(string $token): array
    {
        $record = $token === '' ? null : $this->registrations->findByHash(InvitationService::hash($token));
        if ($record === null) {
            return ['status' => InvitationService::INVALID, 'registration' => null];
        }

        $status = match (true) {
            $record['usedAt'] !== null                                                   => InvitationService::USED,
            $record['validUntil'] <= new DateTimeImmutable('now', new DateTimeZone('UTC')) => InvitationService::EXPIRED,
            default                                                                      => InvitationService::VALID,
        };

        return ['status' => $status, 'registration' => $record];
    }

    /**
     * Uses a registration up. Only one of several simultaneous calls succeeds.
     *
     * @param string $id Id of the registration.
     *
     * @return bool True when this call used it.
     */
    public function consume(string $id): bool
    {
        return $this->registrations->markUsed($id);
    }

    /**
     * Makes a registration usable again after creating the person failed.
     *
     * @param string $id Id of the registration.
     */
    public function release(string $id): void
    {
        $this->registrations->release($id);
    }

    /**
     * Remembers the person that was created, which marks it as self-registered.
     *
     * @param string $id       Id of the registration.
     * @param string $personId Id of the person.
     */
    public function linkPerson(string $id, string $personId): void
    {
        $this->registrations->linkPerson($id, $personId);
    }

    /**
     * Gives the validity of the link in hours (for the text of the mail).
     *
     * @return int The hours.
     */
    public function ttlHours(): int
    {
        return max(1, $this->ttlHours);
    }
}
