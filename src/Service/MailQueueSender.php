<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Mail\MailTransport;
use Throwable;

/**
 * Sends one package of the queued mails. Called by `bin/send_mails.php` (cron); the package size limits how many mails
 * leave the server per run.
 */
final class MailQueueSender
{
    /** Number of attempts after which a mail is given up. */
    public const MAX_ATTEMPTS = 5;

    /**
     * @param MailQueueDao  $queue     The queue.
     * @param MailTransport $transport Sends the mails.
     */
    public function __construct(private readonly MailQueueDao $queue, private readonly MailTransport $transport)
    {
    }

    /**
     * Sends the next package.
     *
     * @param int $packageSize Maximum number of mails of this run.
     *
     * @return array{sent: int, failed: int} Mails sent and mails that failed (they are tried again until the maximum number of attempts).
     */
    public function run(int $packageSize): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        foreach ($this->queue->nextPackage($packageSize) as $mail) {
            try {
                $this->transport->send($mail['to'], $mail['subject'], $mail['body']);
                $this->queue->markSent($mail['id']);
                $result['sent']++;
            } catch (Throwable $exception) {
                $this->queue->markFailed($mail['id'], $exception->getMessage(), self::MAX_ATTEMPTS);
                $result['failed']++;
            }
        }

        return $result;
    }
}
