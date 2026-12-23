<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

/**
 * Sends a mail: plain text, optionally with the extras of {@see MailOptions}. The implementation throws when the mail could not be handed over.
 */
interface MailTransport
{
    /**
     * Sends a mail.
     *
     * @param string $to      Recipient address.
     * @param string $subject Subject.
     * @param string           $body    Plain-text body.
     * @param MailOptions|null $options Sender name, answer address, HTML version and attachments.
     *
     * @throws \RuntimeException When the mail could not be sent.
     */
    public function send(string $to, string $subject, string $body, ?MailOptions $options = null): void;
}
