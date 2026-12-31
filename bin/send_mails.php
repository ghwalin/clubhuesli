<?php
/**
 * Sends the queued mails (callouts, group mails and notifications) in packages. Run it from cron, e.g. every 5 minutes:
 *
 *   *\/5 * * * * php /var/www/html/clubhuesli/bin/send_mails.php
 *
 * Each run sends at most `mail_batch_size` mails (default 30, see config). A mail that cannot be sent stays queued
 * and is tried again at the next run, up to 5 attempts; a mail that was sent is never sent twice.
 *
 * When the login to the mail server fails, the run stops without counting an attempt, writes the reason to STDERR and
 * ends with code 2. With `> /dev/null` in the crontab, cron mails exactly these errors to `MAILTO`.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Clubhuesli\Config;
use Clubhuesli\Dao\GroupMailDao;
use Clubhuesli\Dao\InvalidEmailDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Mail\MailAuthException;
use Clubhuesli\Mail\MailTransportFactory;
use Clubhuesli\Service\MailQueueSender;

$size   = max(1, (int) Config::get('mail_batch_size', 30));
try {
    $result = (new MailQueueSender(new MailQueueDao(), MailTransportFactory::create(), new GroupMailDao(), new InvalidEmailDao()))->run($size);
} catch (MailAuthException $exception) {
    error_log('Clubhüsli Mailversand: ' . $exception->getMessage());
    fwrite(STDERR, "Keine Mails versendet, sie bleiben in der Warteschlange. {$exception->getMessage()}\n");
    exit(2);
}
fwrite(STDOUT, sprintf("Gesendet: %d, fehlgeschlagen (nächster Versuch beim nächsten Lauf): %d\n", $result['sent'], $result['failed']));
exit($result['failed'] > 0 ? 1 : 0);
