<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\GroupMailDao;
use Clubhuesli\Dao\InvalidEmailDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Mail\MailAuthException;
use Clubhuesli\Mail\MailOptions;
use Clubhuesli\Mail\MailTransport;
use RuntimeException;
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
     * @param GroupMailDao|null $groupMails HTML, attachments and sender of the group mails.
     * @param InvalidEmailDao|null $invalid Addresses that get no mails.
     */
    public function __construct(
        private readonly MailQueueDao $queue,
        private readonly MailTransport $transport,
        private readonly ?GroupMailDao $groupMails = null,
        private readonly ?InvalidEmailDao $invalid = null,
    ) {
    }

    /**
     * Sends the next package.
     *
     * @param int $packageSize Maximum number of mails of this run.
     *
     * @return array{sent: int, failed: int} Mails sent and mails that failed (they are tried again until the maximum number of attempts).
     *
     * @throws MailAuthException When the login to the mail server fails; the run stops and no attempt is counted.
     */
    public function run(int $packageSize): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        /** @var array<string, MailOptions> $options The extras per group mail; attachments are loaded once per run. */
        $options = [];
        $marked  = $this->invalid?->all() ?? [];
        foreach ($this->queue->nextPackage($packageSize) as $mail) {
            // Given up at once: the address may have been marked after the mail was queued.
            if (isset($marked[mb_strtolower($mail['to'])])) {
                $this->queue->markFailed($mail['id'], 'Die E-Mail-Adresse ist als ungültig markiert', 1);
                $result['failed']++;
                continue;
            }
            try {
                $id = $mail['groupMailId'] ?? null;
                if ($id !== null) {
                    $options[$id] ??= $this->optionsOf($id);
                }
                $this->transport->send($mail['to'], $mail['subject'], $mail['body'], match (true) {
                    $id !== null                  => $options[$id],
                    ($mail['html'] ?? null) !== null => new MailOptions(html: $mail['html']),
                    default                       => null,
                });
                $this->queue->markSent($mail['id']);
                $result['sent']++;
            } catch (MailAuthException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                $this->queue->markFailed($mail['id'], $exception->getMessage(), self::MAX_ATTEMPTS);
                $result['failed']++;
            }
        }

        return $result;
    }

    /**
     * @param string $groupMailId Id of the group mail.
     *
     * @return MailOptions Sender name, answer address, HTML and attachments.
     *
     * @throws RuntimeException When the group mail cannot be loaded.
     */
    private function optionsOf(string $groupMailId): MailOptions
    {
        $mail = $this->groupMails?->find($groupMailId);
        if ($mail === null) {
            throw new RuntimeException('Die Gruppen-Mail wurde nicht gefunden');
        }

        return new MailOptions(
            $mail['senderName'] . ' (Clubhüsli)',
            $mail['replyTo'],
            $mail['html'],
            $this->groupMails->attachmentsOf($groupMailId)
        );
    }
}
