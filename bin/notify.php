<?php
/**
 * Sends the queued mails to the office about newly captured persons (see the story
 * «Geschäftsstelle über neue Person informieren»). Run it from cron, e.g. every 5 minutes:
 *
 *   *\/5 * * * * php /var/www/html/clubhuesli/bin/notify.php
 *
 * A mail that cannot be sent stays queued and is tried again at the next run; a mail that was sent is never sent twice.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\PersonNotificationDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Mail\MailTransportFactory;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Service\OfficeNotifier;

$personDao = new PersonDao();
$notifier  = new OfficeNotifier(
    new PersonNotificationDao(),
    $personDao,
    new UserDao(),
    new MembershipReader(new GroupDao(), new SeasonDao(), new MembershipDao(), $personDao),
    MailTransportFactory::create()
);

$result = $notifier->run();
fwrite(STDOUT, sprintf("Gesendet: %d, wartet auf den nächsten Versuch: %d\n", $result['sent'], $result['failed']));
exit($result['failed'] > 0 ? 1 : 0);
