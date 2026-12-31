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
    MailTransportFactory::create(),
    new \Clubhuesli\Dao\InvalidEmailDao()
);

$result = $notifier->run();
fwrite(STDOUT, sprintf("Gesendet: %d, wartet auf den nächsten Versuch: %d\n", $result['sent'], $result['failed']));

// Self-registered helpers: warning 30 days before the end of the retention time, then anonymization.
$retention = (new \Clubhuesli\Service\HelperRetentionService(
    new \Clubhuesli\Dao\RegistrationDao(),
    $personDao,
    new UserDao(),
    new \Clubhuesli\Dao\PasskeyDao(),
    new MembershipDao(),
    new \Clubhuesli\Dao\HelperEventDao(),
    new \Clubhuesli\Dao\MailQueueDao(),
    (int) \Clubhuesli\Config::get('registration.retention_months', \Clubhuesli\Service\HelperRetentionService::DEFAULT_MONTHS)
))->run();
fwrite(STDOUT, sprintf("Helfer gewarnt: %d, anonymisiert: %d\n", $retention['warned'], $retention['anonymized']));

// Yearly data check: reminders and notices; nothing is anonymized here.
$seasonDao  = new SeasonDao();
$userDao    = new UserDao();
$dataCheck  = (new \Clubhuesli\Service\DataCheckService(
    new \Clubhuesli\Dao\DataCheckDao(),
    $personDao,
    new MembershipReader(new GroupDao(), $seasonDao, new MembershipDao(), $personDao),
    new MembershipDao(),
    new \Clubhuesli\Service\GuardianshipService($personDao),
    $userDao,
    new \Clubhuesli\Dao\HelperEventDao(),
    new \Clubhuesli\Dao\CashDao(),
    new \Clubhuesli\Dao\RegistrationDao(),
    new \Clubhuesli\Dao\AuditLogDao(),
    new \Clubhuesli\Dao\InvalidEmailDao(),
    new \Clubhuesli\Dao\MailQueueDao(),
    new \Clubhuesli\Service\PersonAnonymizer($personDao, $userDao, new \Clubhuesli\Dao\PasskeyDao())
))->run();
fwrite(STDOUT, sprintf("Datencheck: %d erinnert, %d ohne Antwort, %d angekündigt\n", $dataCheck['reminded'], $dataCheck['closed'], $dataCheck['announced']));

// Expired refresh tokens and passkey challenges.
(new \Clubhuesli\Dao\RefreshTokenDao())->deleteExpired(time());
(new \Clubhuesli\Dao\AuthChallengeDao())->deleteExpired();

// Sent mails hold addresses and texts: they are deleted after a while (config `mail_retention_days`, default 30).
$mails = (new \Clubhuesli\Dao\MailQueueDao())->purgeSent((int) \Clubhuesli\Config::get('mail_retention_days', 30));
fwrite(STDOUT, sprintf("Versendete Mails gelöscht: %d\n", $mails));
// Failed mails stay longer, so that somebody can look at them (config `mail_failed_retention_days`, default 90). This
// stands after the data check above, which first notes what could not be delivered.
$mails = (new \Clubhuesli\Dao\MailQueueDao())->purgeFailed((int) \Clubhuesli\Config::get('mail_failed_retention_days', 90));
fwrite(STDOUT, sprintf("Fehlgeschlagene Mails gelöscht: %d\n", $mails));

// The audit log keeps its entries for 90 days.
$deleted = (new \Clubhuesli\Dao\AuditLogDao())->deleteOlderThan();
fwrite(STDOUT, sprintf("Protokolleinträge gelöscht: %d\n", $deleted));
exit($result['failed'] > 0 ? 1 : 0);
