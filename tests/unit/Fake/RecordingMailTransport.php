<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Mail\MailOptions;
use Clubhuesli\Mail\MailTransport;
use RuntimeException;

/**
 * Mail transport that only records the mails, used by the tests. It can be told to fail.
 */
final class RecordingMailTransport implements MailTransport
{
    /** @var array<int, array{to: string, subject: string, body: string}> The mails sent so far. */
    public array $sent = [];

    /** @var bool Whether sending fails. */
    public bool $failing = false;

    /**
     * {@inheritDoc}
     */
    public function send(string $to, string $subject, string $body, ?MailOptions $options = null): void
    {
        if ($this->failing) {
            throw new RuntimeException('Mailserver nicht erreichbar');
        }
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'body' => $body] + ($options === null ? [] : ['options' => $options]);
    }
}
