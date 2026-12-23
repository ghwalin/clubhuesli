<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

/**
 * What a mail needs beyond recipient, subject and plain text (group mails).
 */
final class MailOptions
{
    /**
     * @param string|null                                                    $fromName    Name shown with the sender `mail_from`.
     * @param string|null                                                    $replyTo     Address that receives the answers.
     * @param string|null                                                    $html        Formatted text; the plain text is its alternative.
     * @param array<int, array{name: string, type: string, content: string}>  $attachments Files with their raw content.
     */
    public function __construct(
        public readonly ?string $fromName = null,
        public readonly ?string $replyTo = null,
        public readonly ?string $html = null,
        public readonly array $attachments = [],
    ) {
    }
}
