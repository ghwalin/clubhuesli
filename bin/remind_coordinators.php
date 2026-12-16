<?php
/**
 * Reminds the helper coordinators of events with open assignments shortly before the date. Run it daily from cron:
 *
 *   0 7 * * * php /var/www/html/clubhuesli/bin/remind_coordinators.php
 *
 * The mails go to the mail queue and are sent by `bin/send_mails.php`. Each event triggers at most one reminder.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Service\HelperReminderService;

$count = (new HelperReminderService(new HelperEventDao(), new UserDao(), new MailQueueDao()))
    ->run(new DateTimeImmutable('now', new DateTimeZone('Europe/Zurich')));
fwrite(STDOUT, sprintf("Erinnerungen vorgemerkt: %d\n", $count));
