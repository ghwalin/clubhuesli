<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

/**
 * Sends a plain-text mail. The implementation throws when the mail could not be handed over.
 */
interface MailTransport
{
    /**
     * Sends a mail.
     *
     * @param string $to      Recipient address.
     * @param string $subject Subject.
     * @param string $body    Plain-text body.
     *
     * @throws \RuntimeException When the mail could not be sent.
     */
    public function send(string $to, string $subject, string $body): void;
}
