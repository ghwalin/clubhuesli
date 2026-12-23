<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Mail\HtmlSanitizer;
use Clubhuesli\Mail\MailOptions;
use Clubhuesli\Mail\MimeMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests the parts of a group mail: headers, HTML and attachments, and the cleaning of the HTML.
 */
final class MimeMessageTest extends TestCase
{
    public function testPlainTextStaysASinglePart(): void
    {
        $message = MimeMessage::build('club@example.org', 'Hallo');

        self::assertContains('From: club@example.org', $message['headers']);
        self::assertContains('Content-Type: text/plain; charset=UTF-8', $message['headers']);
        self::assertSame('Hallo', base64_decode($message['body']));
    }

    public function testHtmlAndAttachmentGiveNestedParts(): void
    {
        $message = MimeMessage::build('club@example.org', 'Text', new MailOptions(
            "Anna Müller (Clubhüsli)\r\nBcc: x@example.org",
            'anna@example.org',
            '<p>Text</p>',
            [['name' => 'Plan "März".pdf', 'type' => 'application/pdf', 'content' => 'PDF']]
        ));
        $headers = implode("\n", $message['headers']);

        self::assertStringContainsString('Reply-To: anna@example.org', $headers);
        self::assertStringContainsString('<club@example.org>', $headers);
        self::assertStringNotContainsString("\nBcc:", $headers);
        self::assertStringContainsString('multipart/mixed', $headers);
        self::assertStringContainsString('multipart/alternative', $message['body']);
        self::assertStringContainsString("filename*=UTF-8''Plan%20%22M%C3%A4rz%22.pdf", $message['body']);
        self::assertStringContainsString(base64_encode('PDF'), $message['body']);
    }

    public function testRefusesAnAnswerAddressWithALineBreak(): void
    {
        $this->expectException(RuntimeException::class);
        MimeMessage::build('club@example.org', 'x', new MailOptions(replyTo: "a@example.org\r\nBcc: b@example.org"));
    }

    /**
     * @return array<string, array{string, string}> Input and cleaned HTML.
     */
    public static function inputs(): array
    {
        return [
            'script link'      => ['<a href="javascript:alert(1)">x</a>', 'x'],
            'encoded script'   => ['<a href="&#106;avascript:alert(1)">x</a>', 'x'],
            'data link'        => ['<a href="data:text/html,x">x</a>', 'x'],
            'event handlers'   => ['<p onclick="x()" style="a">x</p>', '<p>x</p>'],
            'quote in address' => ['<a href=\'https://example.org/"onmouseover="x\'>y</a>', 'y'],
            'escaped markup'   => ['&lt;script&gt;', '&lt;script&gt;'],
            'dropped content'  => ['a<style>b{}</style><iframe>c</iframe>', 'a'],
            'umlauts'          => ['<p>Grüsse</p>', '<p>Grüsse</p>'],
        ];
    }

    #[DataProvider('inputs')]
    public function testSanitiserKeepsOnlyTheAllowedMarkup(string $input, string $expected): void
    {
        self::assertSame($expected, (new HtmlSanitizer())->clean($input)['html']);
    }

    public function testOrderedListInThePlainText(): void
    {
        self::assertSame("Los:\n1. a\n2. b", (new HtmlSanitizer())->clean('<p>Los:</p><ol><li>a</li><li>b</li></ol>')['text']);
    }
}
