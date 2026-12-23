<?php
/**
 * Reminds players and coaches who did not answer for an event yet. Run it from cron every hour during the day:
 *
 *   0 7-20 * * * php /var/www/html/clubhuesli/bin/remind_events.php
 *
 * The mails go to the mail queue and are sent by `bin/send_mails.php`. Each reminder is sent once; reminders missed
 * while the job did not run are caught up. The links in the mails need `app.url` in `config/config.php`.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Clubhuesli\Dao\EventNotificationDao;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\ParticipationDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Service\EventReminderService;
use Clubhuesli\Service\GuardianshipService;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Service\ParticipationService;

$groups  = new GroupDao();
$persons = new PersonDao();
$events  = new TeamEventDao();
$reader  = new MembershipReader($groups, new SeasonDao(), new MembershipDao(), $persons);
$count   = (new EventReminderService(
    $events,
    $groups,
    $persons,
    new ParticipationService(new ParticipationDao(), $events, $reader),
    new EventNotificationDao(),
    new MailQueueDao(),
    new GuardianshipService($persons)
))->run(new DateTimeImmutable('now', new DateTimeZone('Europe/Zurich')));
fwrite(STDOUT, sprintf("Erinnerungsmails vorgemerkt: %d\n", $count));
