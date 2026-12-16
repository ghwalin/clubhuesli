<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Service\MailQueueSender;
use Clubhuesli\Tests\Fake\InMemoryMailQueueDao;
use Clubhuesli\Tests\Fake\RecordingMailTransport;
use PHPUnit\Framework\TestCase;

/**
 * Tests the sending of the mail queue in packages.
 */
final class MailQueueSenderTest extends TestCase
{
    private InMemoryMailQueueDao $queue;

    private RecordingMailTransport $transport;

    protected function setUp(): void
    {
        $this->queue     = new InMemoryMailQueueDao();
        $this->transport = new RecordingMailTransport();
        $mails           = [];
        for ($i = 1; $i <= 70; $i++) {
            $mails[] = ['to' => "p{$i}@example.org", 'subject' => 'S', 'body' => 'B'];
        }
        $this->queue->enqueue($mails, 'c1');
    }

    public function testSendsPackagesOfTheGivenSizeInTheOrderOfTheQueue(): void
    {
        $sender = new MailQueueSender($this->queue, $this->transport);

        $this->assertSame(['sent' => 30, 'failed' => 0], $sender->run(30));
        $this->assertSame('p1@example.org', $this->transport->sent[0]['to']);
        $this->assertSame(['sent' => 30, 'failed' => 0], $sender->run(30));
        $this->assertSame(['sent' => 10, 'failed' => 0], $sender->run(30));
        $this->assertSame(['sent' => 0, 'failed' => 0], $sender->run(30));
        $this->assertCount(70, $this->transport->sent);
        $this->assertSame(['pending' => 0, 'sent' => 70, 'failed' => 0], $this->queue->statusByCallout(['c1'])['c1']);
    }

    public function testAMailIsNeverSentTwice(): void
    {
        $sender = new MailQueueSender($this->queue, $this->transport);
        $sender->run(100);
        $sender->run(100);

        $this->assertCount(70, $this->transport->sent);
    }

    public function testFailedMailsStayQueuedUntilTheMaximumNumberOfAttempts(): void
    {
        $this->transport->failing = true;
        $sender                   = new MailQueueSender($this->queue, $this->transport);

        for ($attempt = 1; $attempt < MailQueueSender::MAX_ATTEMPTS; $attempt++) {
            $this->assertSame(['sent' => 0, 'failed' => 30], $sender->run(30));
        }
        $this->assertSame(['pending' => 70, 'sent' => 0, 'failed' => 0], $this->queue->statusByCallout(['c1'])['c1']);
        $sender->run(30);
        $this->assertSame(['pending' => 40, 'sent' => 0, 'failed' => 30], $this->queue->statusByCallout(['c1'])['c1']);

        $this->transport->failing = false;
        $this->assertSame(['sent' => 30, 'failed' => 0], $sender->run(30));
        $this->assertSame('p31@example.org', $this->transport->sent[0]['to']);
    }
}
