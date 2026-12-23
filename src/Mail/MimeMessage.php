<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

use RuntimeException;

/**
 * Builds the headers and the body of a mail: plain text, optionally with an HTML version and attachments. Every part is
 * base64 encoded, so the lines are short and no line can start with a dot.
 */
final class MimeMessage
{
    /**
     * Builds a mail without the headers `To` and `Subject` (the transports set them in their own way).
     *
     * @param string           $from    Sender address.
     * @param string           $text    Plain text.
     * @param MailOptions|null $options Name, answer address, HTML and attachments.
     *
     * @return array{headers: array<int, string>, body: string} Header lines and body with CRLF line ends.
     *
     * @throws RuntimeException When an address holds characters that would add header lines.
     */
    public static function build(string $from, string $text, ?MailOptions $options = null): array
    {
        $replyTo = $options?->replyTo;
        if (preg_match('/[\r\n<>]/', $from . ($replyTo ?? '')) === 1) {
            throw new RuntimeException('Ungültige Zeichen in Adresse oder Betreff');
        }
        $headers = [];
        if ($from !== '') {
            $name      = self::clean($options?->fromName ?? '');
            $headers[] = $name === '' ? "From: {$from}" : 'From: ' . self::word($name) . " <{$from}>";
        }
        if ($replyTo !== null && $replyTo !== '') {
            $headers[] = "Reply-To: {$replyTo}";
        }
        $headers[] = 'MIME-Version: 1.0';

        [$type, $body] = self::textPart('plain', $text);
        if ($options?->html !== null) {
            [$type, $body] = self::multipart('alternative', [
                [$type, $body],
                self::textPart('html', '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $options->html . '</body></html>'),
            ]);
        }
        if ($options !== null && $options->attachments !== []) {
            $parts = [[$type, $body]];
            foreach ($options->attachments as $attachment) {
                $parts[] = self::attachmentPart($attachment);
            }
            [$type, $body] = self::multipart('mixed', $parts);
        }
        foreach ($type as $line) {
            $headers[] = $line;
        }

        return ['headers' => $headers, 'body' => $body];
    }

    /**
     * Encodes a header value with non-ASCII characters (RFC 2047), folded into several words when it is long.
     *
     * @param string $value The value.
     *
     * @return string The encoded value.
     */
    public static function word(string $value): string
    {
        $words = [];
        for ($offset = 0, $length = strlen($value); $offset < $length; $offset += strlen($chunk)) {
            $chunk   = mb_strcut($value, $offset, 45, 'UTF-8');
            $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
        }

        return implode("\r\n ", $words);
    }

    /**
     * @param string $value A name.
     *
     * @return string The name without control characters.
     */
    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
    }

    /**
     * @param string $subtype `plain` or `html`.
     * @param string $text    The text.
     *
     * @return array{array<int, string>, string} Header lines and encoded content.
     */
    private static function textPart(string $subtype, string $text): array
    {
        return [["Content-Type: text/{$subtype}; charset=UTF-8", 'Content-Transfer-Encoding: base64'], chunk_split(base64_encode($text), 76, "\r\n")];
    }

    /**
     * @param array{name: string, type: string, content: string} $attachment The file.
     *
     * @return array{array<int, string>, string} Header lines and encoded content.
     */
    private static function attachmentPart(array $attachment): array
    {
        $type  = preg_match('#^[\w.+-]+/[\w.+-]+$#', $attachment['type']) === 1 ? $attachment['type'] : 'application/octet-stream';
        $name  = self::clean($attachment['name']);
        // Only one of the two forms: with both, some programs show the replacement name instead of the real one.
        $file  = preg_match('/^[A-Za-z0-9 ._()-]+$/', $name) === 1 ? "filename=\"{$name}\"" : "filename*=UTF-8''" . rawurlencode($name);

        return [[
            "Content-Type: {$type}",
            'Content-Transfer-Encoding: base64',
            "Content-Disposition: attachment; {$file}",
        ], chunk_split(base64_encode($attachment['content']), 76, "\r\n")];
    }

    /**
     * @param string                                          $subtype `alternative` or `mixed`.
     * @param array<int, array{array<int, string>, string}>   $parts   The parts.
     *
     * @return array{array<int, string>, string} Header lines and content.
     */
    private static function multipart(string $subtype, array $parts): array
    {
        $boundary = 'clubhuesli-' . bin2hex(random_bytes(12));
        $body     = '';
        foreach ($parts as [$headers, $content]) {
            $body .= "--{$boundary}\r\n" . implode("\r\n", $headers) . "\r\n\r\n" . $content . "\r\n";
        }

        return [["Content-Type: multipart/{$subtype}; boundary=\"{$boundary}\""], $body . "--{$boundary}--\r\n"];
    }
}
