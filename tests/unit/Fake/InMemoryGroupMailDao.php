<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\GroupMailDao;
use Clubhuesli\Uuid;

/**
 * Group mails kept in memory, used by the tests.
 */
final class InMemoryGroupMailDao extends GroupMailDao
{
    /** @var array<string, array<string, mixed>> Mails by id. */
    private array $mails = [];

    /** @var array<string, array<int, array{name: string, type: string, content: string}>> Attachments by mail id. */
    private array $attachments = [];

    public function __construct()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function save(array $mail, array $attachments): string
    {
        $id                     = Uuid::generate();
        $this->mails[$id]       = ['id' => $id] + $mail;
        $this->attachments[$id] = $attachments;

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $id): ?array
    {
        return $this->mails[$id] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function findAll(?string $senderId = null): array
    {
        return array_values(array_filter(
            array_reverse($this->mails),
            static fn (array $mail): bool => $senderId === null || $mail['senderId'] === $senderId
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function attachmentsOf(string $id): array
    {
        return $this->attachments[$id] ?? [];
    }

    /**
     * {@inheritDoc}
     */
    public function attachmentNamesOf(string $id): array
    {
        return array_map(static fn (array $file): array => ['name' => $file['name'], 'size' => strlen($file['content'])], $this->attachmentsOf($id));
    }
}
