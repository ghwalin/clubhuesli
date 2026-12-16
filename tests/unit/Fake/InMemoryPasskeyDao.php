<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\PasskeyDao;
use Clubhuesli\Uuid;

/**
 * Passkey DAO keeping the passkeys in memory, used by the API tests.
 */
final class InMemoryPasskeyDao extends PasskeyDao
{
    /** @var array<string, array<string, mixed>> Passkeys by id. */
    private array $passkeys = [];

    /**
     * {@inheritDoc}
     */
    public function findByPerson(string $personId): array
    {
        return array_values(array_filter(
            $this->passkeys,
            static fn (array $passkey): bool => $passkey['personId'] === strtolower($personId)
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function findByCredentialId(string $credentialId): ?array
    {
        foreach ($this->passkeys as $passkey) {
            if ($passkey['credentialId'] === $credentialId) {
                return $passkey;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function add(string $personId, string $credentialId, string $publicKey, int $signCount, ?string $label): string
    {
        $id                  = Uuid::generate();
        $this->passkeys[$id] = [
            'id'           => $id,
            'personId'     => strtolower($personId),
            'credentialId' => $credentialId,
            'publicKey'    => $publicKey,
            'signCount'    => $signCount,
            'label'        => $label,
            'createdAt'    => date('Y-m-d H:i:s'),
            'lastUsedAt'   => null,
        ];

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function markUsed(string $id, int $signCount): void
    {
        $this->passkeys[$id]['signCount']  = $signCount;
        $this->passkeys[$id]['lastUsedAt'] = date('Y-m-d H:i:s');
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $id, string $personId): bool
    {
        if (!isset($this->passkeys[$id]) || $this->passkeys[$id]['personId'] !== strtolower($personId)) {
            return false;
        }
        unset($this->passkeys[$id]);

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteAllOf(string $personId): int
    {
        $count = 0;
        foreach ($this->passkeys as $id => $passkey) {
            if ($passkey['personId'] === strtolower($personId)) {
                unset($this->passkeys[$id]);
                $count++;
            }
        }

        return $count;
    }
}
