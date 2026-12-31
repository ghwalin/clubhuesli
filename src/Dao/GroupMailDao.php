<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Sent group mails with their attachments: the content the queue needs, and the log.
 */
class GroupMailDao
{
    private const SELECT = 'SELECT id, group_id, group_name, sent_by, sender_name, reply_to, subject, body_html, sent_at FROM group_mail';

    /** @var PDO|null The connection used by this DAO; resolved on first use. */
    private ?PDO $connection;

    /**
     * @param PDO|null $connection Connection to use; defaults to the shared one.
     */
    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Returns the connection.
     *
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }

    /**
     * Stores a group mail.
     *
     * @param array{groupId: string|null, groupName: string, senderId: string, senderName: string, replyTo: string|null,
     *              subject: string, html: string, sentAt: string} $mail        The mail.
     * @param array<int, array{name: string, type: string, content: string}> $attachments Files with their raw content.
     *
     * @return string Id of the mail.
     */
    public function save(array $mail, array $attachments): string
    {
        $id = Uuid::generate();
        $this->connection()->prepare(
            'INSERT INTO group_mail (id, group_id, group_name, sent_by, sender_name, reply_to, subject, body_html, sent_at)'
            . ' VALUES (UNHEX(:id), UNHEX(:groupId), :groupName, UNHEX(:senderId), :senderName, :replyTo, :subject, :html, :sentAt)'
        )->execute(['id' => Uuid::toHex($id), 'groupId' => $mail['groupId'] === null ? null : Uuid::toHex($mail['groupId']), 'senderId' => Uuid::toHex($mail['senderId'])] + $mail);

        $insert = $this->connection()->prepare(
            'INSERT INTO group_mail_attachment (group_mail_id, name, mime, size, content) VALUES (UNHEX(:id), :name, :mime, :size, :content)'
        );
        foreach ($attachments as $attachment) {
            $insert->bindValue('id', Uuid::toHex($id));
            $insert->bindValue('name', $attachment['name']);
            $insert->bindValue('mime', $attachment['type']);
            $insert->bindValue('size', strlen($attachment['content']), PDO::PARAM_INT);
            $insert->bindValue('content', $attachment['content'], PDO::PARAM_LOB);
            $insert->execute();
        }

        return $id;
    }

    /**
     * @param string $id Id of the mail.
     *
     * @return array{id: string, groupId: string|null, groupName: string, senderId: string|null, senderName: string,
     *               replyTo: string|null, subject: string, html: string, sentAt: string}|null The mail, or null.
     */
    public function find(string $id): ?array
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();

        return $row === false ? null : self::hydrate($row);
    }

    /**
     * @param string|null $senderId Only the mails of this person; null for all.
     *
     * @return array<int, array<string, mixed>> The mails as {@see find()} returns them, the newest first.
     */
    public function findAll(?string $senderId = null): array
    {
        $statement = $this->connection()->prepare(
            self::SELECT . ($senderId === null ? '' : ' WHERE sent_by = UNHEX(:sender)') . ' ORDER BY sent_at DESC, id DESC'
        );
        $statement->execute($senderId === null ? [] : ['sender' => Uuid::toHex($senderId)]);

        return array_map(self::hydrate(...), $statement->fetchAll());
    }

    /**
     * @param string $id Id of the mail.
     *
     * @return array<int, array{name: string, type: string, content: string}> The attachments.
     */
    public function attachmentsOf(string $id): array
    {
        $statement = $this->connection()->prepare('SELECT name, mime, content FROM group_mail_attachment WHERE group_mail_id = UNHEX(:id) ORDER BY id');
        $statement->execute(['id' => Uuid::toHex($id)]);

        return array_map(
            static fn (array $row): array => ['name' => $row['name'], 'type' => $row['mime'], 'content' => (string) $row['content']],
            $statement->fetchAll()
        );
    }

    /**
     * @param string $id Id of the mail.
     *
     * @return array<int, array{name: string, size: int}> Names and sizes of the attachments, without their content.
     */
    public function attachmentNamesOf(string $id): array
    {
        $statement = $this->connection()->prepare('SELECT name, size FROM group_mail_attachment WHERE group_mail_id = UNHEX(:id) ORDER BY id');
        $statement->execute(['id' => Uuid::toHex($id)]);

        return array_map(static fn (array $row): array => ['name' => $row['name'], 'size' => (int) $row['size']], $statement->fetchAll());
    }

    /**
     * @param array<string, mixed> $row A row of the table.
     *
     * @return array<string, mixed> The mail.
     */
    private static function hydrate(array $row): array
    {
        return [
            'id'         => Uuid::fromBinary($row['id']),
            'groupId'    => $row['group_id'] === null ? null : Uuid::fromBinary($row['group_id']),
            'groupName'  => $row['group_name'],
            'senderId'   => $row['sent_by'] === null ? null : Uuid::fromBinary($row['sent_by']),
            'senderName' => $row['sender_name'],
            'replyTo'    => $row['reply_to'],
            'subject'    => $row['subject'],
            'html'       => $row['body_html'],
            'sentAt'     => $row['sent_at'],
        ];
    }
}
