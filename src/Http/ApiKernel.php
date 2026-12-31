<?php

declare(strict_types=1);

namespace Clubhuesli\Http;

use Clubhuesli\Config;
use Clubhuesli\Controller\AccountController;
use Clubhuesli\Controller\AuditLogController;
use Clubhuesli\Controller\AuthController;
use Clubhuesli\Controller\CalendarFeedController;
use Clubhuesli\Controller\CashController;
use Clubhuesli\Dao\CashDao;
use Clubhuesli\Service\CashService;
use Clubhuesli\Controller\EventController;
use Clubhuesli\Controller\GroupController;
use Clubhuesli\Controller\GroupExportController;
use Clubhuesli\Controller\HelperAssignmentTypeController;
use Clubhuesli\Controller\HelperEventController;
use Clubhuesli\Controller\HelperEventTypeController;
use Clubhuesli\Controller\HelperCalloutController;
use Clubhuesli\Controller\HelperOverviewController;
use Clubhuesli\Controller\HelperQuotaController;
use Clubhuesli\Controller\HelperSignupController;
use Clubhuesli\Controller\InvitationController;
use Clubhuesli\Controller\MembershipController;
use Clubhuesli\Controller\ParticipationController;
use Clubhuesli\Controller\PersonController;
use Clubhuesli\Controller\ProfileController;
use Clubhuesli\Controller\RecoveryController;
use Clubhuesli\Controller\RegistrationController;
use Clubhuesli\Controller\RsvpController;
use Clubhuesli\Dao\EventNotificationDao;
use Clubhuesli\Controller\SeasonController;
use Clubhuesli\Controller\SeasonChangeController;
use Clubhuesli\Dao\AccountTokenDao;
use Clubhuesli\Dao\AuditLogDao;
use Clubhuesli\Dao\CalendarFeedDao;
use Clubhuesli\Service\CalendarFeedService;
use Clubhuesli\Service\IcsBuilder;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\HelperAssignmentTypeDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\HelperCalloutDao;
use Clubhuesli\Dao\HelperEventTypeDao;
use Clubhuesli\Dao\HelperQuotaDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Service\GuardianshipService;
use Clubhuesli\Service\HelperCalloutService;
use Clubhuesli\Service\HelperQuotaService;
use Clubhuesli\Service\HelperSignupService;
use Clubhuesli\Service\HelperStatistics;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PasskeyDao;
use Clubhuesli\Dao\PersonNotificationDao;
use Clubhuesli\Dao\RecoveryRequestDao;
use Clubhuesli\Dao\RegistrationDao;
use Clubhuesli\Controller\LicenseController;
use Clubhuesli\Dao\ParticipationDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Auth\WebAuthn;
use Clubhuesli\Service\CredentialNotifier;
use Clubhuesli\Service\InvitationService;
use Clubhuesli\Service\RecoveryService;
use Clubhuesli\Service\RegistrationService;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Controller\GroupMailController;
use Clubhuesli\Dao\GroupMailDao;
use Clubhuesli\Service\GroupMailService;
use Clubhuesli\Service\ParticipationService;
use Clubhuesli\Validation\ValidationException;
use PDOException;
use Throwable;

/**
 * Wires the JSON API together: it builds the controllers, declares the routes
 * and turns exceptions into responses.
 */
final class ApiKernel
{
    /** @var Router The router with every route of the API. */
    private Router $router;

    /** @var Session Identity of the current request. */
    private Session $session;

    /** @var \Clubhuesli\Service\RefreshTokenService Refresh tokens of the stateless authentication. */
    private \Clubhuesli\Service\RefreshTokenService $refreshTokens;

    /**
     * Builds the kernel and its routes.
     *
     * The dependencies are optional so that tests can inject their own data
     * access objects and session.
     *
     * @param PersonDao|null $personDao Data access for persons.
     * @param UserDao|null   $userDao   Data access for accounts.
     * @param Session|null   $session   Session of the current request.
     * @param SeasonDao|null $seasonDao Data access for seasons.
     * @param GroupDao|null  $groupDao  Data access for groups.
     * @param MembershipDao|null $membershipDao Data access for group memberships.
     * @param PasskeyDao|null $passkeyDao Data access for passkeys.
     * @param \Clubhuesli\Dao\AuthChallengeDao|null $authChallengeDao Challenges of the passkeys.
     * @param \Clubhuesli\Dao\RefreshTokenDao|null $refreshTokenDao Refresh tokens.
     * @param WebAuthn|null $webAuthn WebAuthn relying party (derived from the request when null).
     * @param AccountTokenDao|null $accountTokenDao Data access for invitation tokens.
     * @param TeamEventDao|null $eventDao Data access for trainings and matches.
     * @param ParticipationDao|null $participationDao Data access for registrations and absences.
     * @param PersonNotificationDao|null $personNotificationDao Data access for the mails to the office.
     * @param HelperAssignmentTypeDao|null $helperAssignmentTypeDao Data access for the assignment types of the helper assignments.
     * @param HelperEventTypeDao|null $helperEventTypeDao Data access for the event types of the helper assignments.
     * @param HelperEventDao|null $helperEventDao Data access for the helper events with shifts and assignments.
     * @param CalendarFeedDao|null $calendarFeedDao Data access for the links of the calendar subscriptions.
     * @param AuditLogDao|null $auditLogDao Data access for the audit log (sign-ins and role changes).
     * @param GroupMailDao|null $groupMailDao Data access for the group mails.
     * @param EventNotificationDao|null $eventNotificationDao Log of the reminders about events.
     * @param \Clubhuesli\CashCtrl\Transport|null $cashCtrlTransport Access to the CashCtrl API (from the configuration when null).
     * @param \Clubhuesli\Dao\CashCtrlLinkDao|null $cashCtrlLinkDao Links between persons and CashCtrl contacts.
     * @param \Clubhuesli\Dao\SettingDao|null $settingDao Settings maintained by the admin.
     * @param \Clubhuesli\Mail\MailTransport|null $testMailTransport Transport of the test mail (from the settings when null).
     * @param \Clubhuesli\Dao\JsOfferDao|null $jsOfferDao Data access for the «Jugend+Sport» offers.
     * @param \Clubhuesli\Dao\JsAttendanceDao|null $jsAttendanceDao Data access for the J+S details of events.
     */
    public function __construct(
        ?PersonDao $personDao = null,
        ?UserDao $userDao = null,
        ?Session $session = null,
        ?SeasonDao $seasonDao = null,
        ?GroupDao $groupDao = null,
        ?MembershipDao $membershipDao = null,
        ?PasskeyDao $passkeyDao = null,
        ?WebAuthn $webAuthn = null,
        ?AccountTokenDao $accountTokenDao = null,
        ?TeamEventDao $eventDao = null,
        ?ParticipationDao $participationDao = null,
        ?PersonNotificationDao $personNotificationDao = null,
        ?HelperAssignmentTypeDao $helperAssignmentTypeDao = null,
        ?HelperEventTypeDao $helperEventTypeDao = null,
        ?HelperEventDao $helperEventDao = null,
        ?HelperQuotaDao $helperQuotaDao = null,
        ?HelperCalloutDao $helperCalloutDao = null,
        ?MailQueueDao $mailQueueDao = null,
        ?RecoveryRequestDao $recoveryRequestDao = null,
        ?RegistrationDao $registrationDao = null,
        ?CalendarFeedDao $calendarFeedDao = null,
        ?AuditLogDao $auditLogDao = null,
        ?\Clubhuesli\Dao\AuthChallengeDao $authChallengeDao = null,
        ?\Clubhuesli\Dao\RefreshTokenDao $refreshTokenDao = null,
        ?GroupMailDao $groupMailDao = null,
        ?EventNotificationDao $eventNotificationDao = null,
        ?CashDao $cashDao = null,
        ?\Clubhuesli\CashCtrl\Transport $cashCtrlTransport = null,
        ?\Clubhuesli\Dao\CashCtrlLinkDao $cashCtrlLinkDao = null,
        ?\Clubhuesli\Dao\SettingDao $settingDao = null,
        ?\Clubhuesli\Mail\MailTransport $testMailTransport = null,
        ?\Clubhuesli\Dao\JsOfferDao $jsOfferDao = null,
        ?\Clubhuesli\Dao\JsAttendanceDao $jsAttendanceDao = null,
        ?\Clubhuesli\Dao\InvalidEmailDao $invalidEmailDao = null,
        ?\Clubhuesli\Dao\DataCheckDao $dataCheckDao = null,
    ) {
        $jsOfferDao = $jsOfferDao ?? new \Clubhuesli\Dao\JsOfferDao();
        $cashDao = $cashDao ?? new CashDao();
        $auditLogDao = $auditLogDao ?? new AuditLogDao();
        $personDao     = $personDao ?? new PersonDao();
        $userDao       = $userDao ?? new UserDao();
        $session       = $session ?? new Session($userDao);
        $this->session = $session;
        $this->refreshTokens = new \Clubhuesli\Service\RefreshTokenService($refreshTokenDao ?? new \Clubhuesli\Dao\RefreshTokenDao());
        $seasonDao     = $seasonDao ?? new SeasonDao();
        $groupDao      = $groupDao ?? new GroupDao();
        $membershipDao = $membershipDao ?? new MembershipDao();
        $reader        = new MembershipReader($groupDao, $seasonDao, $membershipDao, $personDao);

        $passkeyDao  = $passkeyDao ?? new PasskeyDao();
        $webAuthn    = $webAuthn ?? WebAuthn::fromEnvironment($_SERVER, (array) Config::get('webauthn', []));

        $registrationDao = $registrationDao ?? new RegistrationDao();
        $auth        = new AuthController($userDao, $session, null, $passkeyDao, $webAuthn, $auditLogDao, $registrationDao, $authChallengeDao, null, $this->refreshTokens);
        $mailQueueDao = $mailQueueDao ?? new MailQueueDao();
        $notifier    = new CredentialNotifier($mailQueueDao, $personDao);
        $sensitiveData = new \Clubhuesli\Service\SensitiveData($auditLogDao, $notifier);
        $profile     = new ProfileController($userDao, $passkeyDao, $session, $webAuthn, $personDao, $reader, $notifier, $authChallengeDao, new GuardianshipService($personDao), $sensitiveData);
        $recoveryRequestDao = $recoveryRequestDao ?? new RecoveryRequestDao();
        $personNotificationDao = $personNotificationDao ?? new PersonNotificationDao();
        $registration = new RegistrationController(
            $userDao,
            $personDao,
            new RegistrationService($registrationDao, (int) Config::get('registration.ttl_hours', RegistrationService::DEFAULT_TTL_HOURS)),
            $mailQueueDao,
            $recoveryRequestDao,
            $personNotificationDao,
            $session,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '')
        );
        $recovery    = new RecoveryController(
            $userDao,
            new RecoveryService($accountTokenDao ?? new AccountTokenDao(), (int) Config::get('recovery.ttl_minutes', RecoveryService::DEFAULT_TTL_MINUTES)),
            $mailQueueDao,
            $recoveryRequestDao,
            $notifier,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '')
        );
        $ttlHours    = (int) Config::get('invitation.ttl_hours', InvitationService::DEFAULT_TTL_HOURS);
        $invitations = new InvitationController(
            $personDao,
            $userDao,
            new InvitationService($accountTokenDao ?? new AccountTokenDao(), $ttlHours),
            $session,
            $mailQueueDao,
            $passkeyDao,
            $notifier
        );
        $persons     = new PersonController($personDao, $session, $invitations, $reader, $membershipDao, $groupDao, $personNotificationDao, $registrationDao, $userDao, $cashDao, $sensitiveData, new \Clubhuesli\Service\GuardianLinks($personDao, $userDao, $auditLogDao, $mailQueueDao));
        $accounts    = new AccountController($personDao, $userDao, $session, $reader, $auditLogDao);
        $seasons     = new SeasonController($seasonDao, $membershipDao, $session, $jsOfferDao);
        $groupExport = new GroupExportController($groupDao, $seasonDao, $personDao, $reader, $session);
        $eventDao      = $eventDao ?? new TeamEventDao();
        $participationDao = $participationDao ?? new ParticipationDao();
        $participation = new ParticipationService($participationDao, $eventDao, $reader);
        $events        = new EventController($eventDao, $groupDao, $reader, $session, $participation, $jsOfferDao, $jsAttendanceDao ??= new \Clubhuesli\Dao\JsAttendanceDao());
        $memberships = new MembershipController($groupDao, $seasonDao, $membershipDao, $personDao, $reader, $session, $eventDao, $participationDao);

        $helperAssignmentTypeDao = $helperAssignmentTypeDao ?? new HelperAssignmentTypeDao();
        $assignmentTypes = new HelperAssignmentTypeController($helperAssignmentTypeDao, $groupDao, $session);
        $helperEventTypeDao = $helperEventTypeDao ?? new HelperEventTypeDao();
        $eventTypes      = new HelperEventTypeController($helperEventTypeDao, $helperAssignmentTypeDao, $session);
        $helperEventDao  = $helperEventDao ?? new HelperEventDao();
        $attendance    = new ParticipationController($participation, $eventDao, $groupDao, $personDao, $reader, $session, new GuardianshipService($personDao), $helperEventDao);
        $jsOfferDao    = $jsOfferDao ?? new \Clubhuesli\Dao\JsOfferDao();
        $presence      = new \Clubhuesli\Controller\AttendanceController($participation, $eventDao, $groupDao, $personDao, $reader, $session, new GuardianshipService($personDao), $jsOfferDao, $jsAttendanceDao = $jsAttendanceDao ?? new \Clubhuesli\Dao\JsAttendanceDao());
        $settlement    = new \Clubhuesli\Controller\JsSettlementController($jsOfferDao, $jsAttendanceDao, $eventDao, $participation, $groupDao, $membershipDao, $personDao, $auditLogDao, $session);
        $groups          = new GroupController(
            $groupDao,
            $seasonDao,
            $membershipDao,
            $reader,
            $session,
            $eventDao,
            $helperAssignmentTypeDao,
            $helperEventDao,
            $cashDao
        );
        $helperSignup    = new HelperSignupController(
            $helperEventDao,
            $personDao,
            $seasonDao,
            new HelperSignupService($reader, $membershipDao, $groupDao, $personDao),
            $session
        );
        $helperQuotaDao  = $helperQuotaDao ?? new HelperQuotaDao();
        $helperQuota     = new HelperQuotaController(
            $helperQuotaDao,
            new HelperQuotaService($helperQuotaDao, $helperEventDao, $groupDao, $membershipDao, $personDao),
            new HelperSignupService($reader, $membershipDao, $groupDao, $personDao),
            $helperEventDao,
            $seasonDao,
            $membershipDao,
            $personDao,
            $reader,
            $session
        );
        $helperCalloutDao = $helperCalloutDao ?? new HelperCalloutDao();
        $helperCallout   = new HelperCalloutController(
            new HelperCalloutService(
                new HelperQuotaService($helperQuotaDao, $helperEventDao, $groupDao, $membershipDao, $personDao),
                $helperCalloutDao,
                $helperEventDao,
                $groupDao,
                $membershipDao,
                $personDao,
                $eventDao,
                $participationDao
            ),
            $helperCalloutDao,
            $helperEventDao,
            new HelperSignupService($reader, $membershipDao, $groupDao, $personDao),
            $session,
            $mailQueueDao ?? new MailQueueDao()
        );
        $helperOverview  = new HelperOverviewController(
            $helperEventDao,
            $personDao,
            new HelperSignupService($reader, $membershipDao, $groupDao, $personDao),
            $participation,
            new HelperStatistics(),
            $session,
            new HelperQuotaService($helperQuotaDao, $helperEventDao, $groupDao, $membershipDao, $personDao),
            $reader,
            $groupDao
        );
        $helperEvents    = new HelperEventController(
            $helperEventDao,
            $helperEventTypeDao,
            $helperAssignmentTypeDao,
            $seasonDao,
            $session,
            $personDao,
            $mailQueueDao,
            $eventDao,
            $groupDao
        );

        $invalidEmailDao = $invalidEmailDao ?? new \Clubhuesli\Dao\InvalidEmailDao();
        $emailAddresses  = new \Clubhuesli\Controller\EmailAddressController($personDao, $invalidEmailDao, $session);
        $groupMails = new GroupMailController(
            $groupDao,
            $personDao,
            $reader,
            new GroupMailService($reader, $personDao, new GuardianshipService($personDao), $invalidEmailDao),
            $groupMailDao ?? new GroupMailDao(),
            $mailQueueDao,
            $session
        );

        $calendarFeedDao = $calendarFeedDao ?? new CalendarFeedDao();
        $dataCheckService = new \Clubhuesli\Service\DataCheckService(
            $dataCheckDao ?? new \Clubhuesli\Dao\DataCheckDao(),
            $personDao,
            $reader,
            $membershipDao,
            new GuardianshipService($personDao),
            $userDao,
            $helperEventDao,
            $cashDao,
            $registrationDao,
            $auditLogDao,
            $invalidEmailDao,
            $mailQueueDao,
            new \Clubhuesli\Service\PersonAnonymizer($personDao, $userDao, $passkeyDao, $calendarFeedDao, $tokenDao ?? new \Clubhuesli\Dao\AccountTokenDao(), $refreshTokenDao ?? new \Clubhuesli\Dao\RefreshTokenDao())
        );
        $dataChecks = new \Clubhuesli\Controller\DataCheckController($dataCheckService, $session);

        $calendarFeed = new CalendarFeedController(
            $calendarFeedDao,
            new CalendarFeedService($participation, $groupDao, $helperEventDao, new IcsBuilder(), new GuardianshipService($personDao)),
            $session
        );

        $rsvp = new RsvpController($eventNotificationDao ?? new EventNotificationDao(), $eventDao, $groupDao, $personDao, $participation);

        $cash = new CashController(
            new CashService($cashDao, $reader, $personDao, new GuardianshipService($personDao), $eventDao, $mailQueueDao),
            $groupDao,
            $session,
            $reader
        );

        $seasonChange = new SeasonChangeController($groupDao, $seasonDao, $membershipDao, $personDao, $reader, $session);

        $this->router = new Router();

        $this->router->add('GET', '/season-change', static fn (Request $r): Response => $seasonChange->index($r));
        $this->router->add('POST', '/season-change/{id}/take-over', static fn (Request $r, array $p): Response => $seasonChange->takeOver($r, $p));
        $this->router->add('POST', '/season-change/{id}/exit', static fn (Request $r, array $p): Response => $seasonChange->leave($r, $p));
        $this->router->add('POST', '/season-change/{id}/switch', static fn (Request $r, array $p): Response => $seasonChange->move($r, $p));

        foreach (['fines', 'payments', 'expenses'] as $kind) {
            $this->router->add('POST', "/teams/{id}/cash/{$kind}/{entryId}/cancel", static fn (Request $r, array $p): Response => $cash->cancel($r, $p, $kind));
        }
        $this->router->add('POST', '/teams/{id}/cash/reminders', static fn (Request $r, array $p): Response => $cash->remind($r, $p));
        $this->router->add('POST', '/teams/{id}/cash/takeover', static fn (Request $r, array $p): Response => $cash->takeOver($r, $p));
        $this->router->add('GET', '/me/cash', static fn (): Response => $cash->teams());
        $this->router->add('GET', '/teams/{id}/cash', static fn (Request $r, array $p): Response => $cash->show($p));
        $this->router->add('PUT', '/teams/{id}/cash/treasurers/{personId}', static fn (Request $r, array $p): Response => $cash->treasurer($p, true));
        $this->router->add('DELETE', '/teams/{id}/cash/treasurers/{personId}', static fn (Request $r, array $p): Response => $cash->treasurer($p, false));
        $this->router->add('PUT', '/teams/{id}/cash/settings', static fn (Request $r, array $p): Response => $cash->settings($r, $p));
        $this->router->add('POST', '/teams/{id}/cash/fine-types', static fn (Request $r, array $p): Response => $cash->fineType($r, $p));
        $this->router->add('PUT', '/teams/{id}/cash/fine-types/{typeId}', static fn (Request $r, array $p): Response => $cash->fineType($r, $p));
        $this->router->add('POST', '/teams/{id}/cash/fines', static fn (Request $r, array $p): Response => $cash->fine($r, $p));
        $this->router->add('POST', '/teams/{id}/cash/payments', static fn (Request $r, array $p): Response => $cash->payment($r, $p));
        $this->router->add('POST', '/teams/{id}/cash/expenses', static fn (Request $r, array $p): Response => $cash->expense($r, $p));

        $this->router->add('POST', '/rsvp/check', static fn (Request $r): Response => $rsvp->check($r));
        $this->router->add('POST', '/rsvp', static fn (Request $r): Response => $rsvp->respond($r));
        $this->router->add('GET', '/teams/{id}/reminders', static fn (Request $r, array $p): Response => $events->reminders($p));
        $this->router->add('PUT', '/teams/{id}/reminders', static fn (Request $r, array $p): Response => $events->updateReminders($r, $p));

        $this->router->add('GET', '/data-checks', static fn (): Response => $dataChecks->index());
        $this->router->add('POST', '/data-checks/start', static fn (): Response => $dataChecks->start());
        $this->router->add('POST', '/data-checks/{personId}/{action}', static fn (Request $r, array $p): Response => $dataChecks->act($p));
        $this->router->add('POST', '/data-check/view', static fn (Request $r): Response => $dataChecks->view($r));
        $this->router->add('POST', '/data-check/answer', static fn (Request $r): Response => $dataChecks->answer($r));
        $this->router->add('GET', '/email-addresses', static fn (): Response => $emailAddresses->index());
        $this->router->add('PUT', '/email-addresses', static fn (Request $r): Response => $emailAddresses->update($r));
        $this->router->add('GET', '/group-mails/groups', static fn (): Response => $groupMails->groups());
        $this->router->add('GET', '/group-mails', static fn (): Response => $groupMails->index());
        $this->router->add('GET', '/group-mails/{id}', static fn (Request $r, array $p): Response => $groupMails->show($p));
        $this->router->add('POST', '/group-mails/recipients', static fn (Request $r): Response => $groupMails->preview($r));
        $this->router->add('POST', '/group-mails', static fn (Request $r): Response => $groupMails->send($r));

        $this->router->add('GET', '/calendar/{file}', static fn (Request $r, array $p): Response => $calendarFeed->feed($r, $p));
        $this->router->add('GET', '/me/calendar', static fn (): Response => $calendarFeed->show());
        $this->router->add('POST', '/me/calendar', static fn (): Response => $calendarFeed->create());
        $this->router->add('DELETE', '/me/calendar', static fn (): Response => $calendarFeed->destroy());

        $this->router->add('POST', '/auth/login', static fn (Request $r): Response => $auth->login($r));
        $this->router->add('POST', '/auth/passkey/options', static fn (): Response => $auth->passkeyOptions());
        $this->router->add('POST', '/auth/passkey/verify', static fn (Request $r): Response => $auth->passkeyLogin($r));
        $this->router->add('POST', '/auth/registration', static fn (Request $r): Response => $registration->register($r));
        $this->router->add('POST', '/auth/registration/check', static fn (Request $r): Response => $registration->check($r));
        $this->router->add('POST', '/auth/registration/complete', static fn (Request $r): Response => $registration->complete($r));
        $this->router->add('POST', '/auth/recovery', static fn (Request $r): Response => $recovery->request($r));
        $this->router->add('POST', '/auth/recovery/check', static fn (Request $r): Response => $recovery->check($r));
        $this->router->add('POST', '/auth/recovery/complete', static fn (Request $r): Response => $recovery->complete($r));
        $this->router->add('POST', '/auth/invitation/check', static fn (Request $r): Response => $invitations->check($r));
        $this->router->add('POST', '/auth/invitation/complete', static fn (Request $r): Response => $invitations->complete($r));
        $this->router->add('GET', '/me/profile', static fn (): Response => $profile->show());
        $this->router->add('PUT', '/me/profile', static fn (Request $r): Response => $profile->updatePersonalData($r));
        $this->router->add('POST', '/me/confirm/options', static fn (): Response => $profile->confirmOptions());
        $this->router->add('POST', '/me/sensitive', static fn (Request $r): Response => $profile->revealSensitive($r));
        $this->router->add('PUT', '/me/sensitive', static fn (Request $r): Response => $profile->updateSensitive($r));
        $this->router->add('GET', '/me/children/{id}/profile', static fn (Request $r, array $p): Response => $profile->childProfile($p));
        $this->router->add('PUT', '/me/children/{id}/profile', static fn (Request $r, array $p): Response => $profile->updateChildProfile($r, $p));
        $this->router->add('GET', '/me/memberships', static fn (): Response => $profile->memberships());
        $this->router->add('PUT', '/me/email', static fn (Request $r): Response => $profile->changeEmail($r));
        $this->router->add('PUT', '/me/password', static fn (Request $r): Response => $profile->changePassword($r));
        $this->router->add('POST', '/me/passkeys/options', static fn (Request $r): Response => $profile->passkeyOptions($r));
        $this->router->add('POST', '/me/passkeys', static fn (Request $r): Response => $profile->addPasskey($r));
        $this->router->add('DELETE', '/me/passkeys/{id}', static fn (Request $r, array $p): Response => $profile->removePasskey($r, $p));
        $this->router->add('POST', '/auth/identify', static fn (Request $r): Response => $auth->identify($r));
        $this->router->add('POST', '/auth/logout', static fn (Request $r): Response => $auth->logout($r));
        $this->router->add('POST', '/auth/logout/all', static fn (Request $r): Response => $auth->logoutAll($r));
        $this->router->add('POST', '/auth/refresh', static fn (Request $r): Response => $auth->refresh($r));
        $this->router->add('GET', '/auth/log', static fn (Request $r): Response => (new AuditLogController($auditLogDao, $personDao, $session))->index($r));
        $this->router->add('GET', '/auth/me', static fn (): Response => $auth->me());
        $this->router->add('GET', '/auth/microsoft/login', static fn (): Response => $auth->microsoftLogin());
        $this->router->add('GET', '/auth/microsoft/callback', static fn (Request $r): Response => $auth->microsoftCallback($r));

        $this->router->add('GET', '/meta', static fn (): Response => $persons->meta());

        $settings       = new \Clubhuesli\Service\SettingsService($settingDao ?? new \Clubhuesli\Dao\SettingDao());
        $settingsPages  = new \Clubhuesli\Controller\SettingsController($settings, $session, $testMailTransport);
        $this->router->add('POST', '/settings/mail/test', static fn (Request $r): Response => $settingsPages->testMail($r));
        $this->router->add('GET', '/settings', static fn (): Response => $settingsPages->show());
        $this->router->add('PUT', '/settings/{section}', static fn (Request $r, array $p): Response => $settingsPages->update($r, $p));

        // Read only when CashCtrl is used, not on every request.
        $cashCtrlClient = new \Clubhuesli\CashCtrl\Client(
            $cashCtrlTransport ?? static fn (): ?\Clubhuesli\CashCtrl\Transport => self::cashCtrlTransport($settings)
        );
        $cashCtrl       = new \Clubhuesli\Controller\CashCtrlController(
            new \Clubhuesli\Service\CashCtrlSyncService(
                $cashCtrlClient,
                $cashCtrlLinkDao ?? new \Clubhuesli\Dao\CashCtrlLinkDao(),
                $personDao,
                $reader,
                static fn (): ?int => $settings->cashCtrl()['sequence_number_id']
            ),
            $cashCtrlClient,
            $session
        );
        $this->router->add('GET', '/cashctrl', static fn (): Response => $cashCtrl->index());
        $this->router->add('POST', '/cashctrl/persons/{id}', static fn (Request $r, array $p): Response => $cashCtrl->confirm($r, $p));

        $js = new \Clubhuesli\Controller\JsController($jsOfferDao, $seasonDao, $groupDao, $membershipDao, $personDao, $session, $sensitiveData);
        $this->router->add('GET', '/js/options', static fn (): Response => $js->options());
        $this->router->add('GET', '/js/offers', static fn (): Response => $js->index());
        $this->router->add('POST', '/js/offers', static fn (Request $r): Response => $js->store($r));
        $this->router->add('GET', '/js/offers/{id}', static fn (Request $r, array $p): Response => $js->show($p));
        $this->router->add('PUT', '/js/offers/{id}', static fn (Request $r, array $p): Response => $js->update($r, $p));
        $this->router->add('DELETE', '/js/offers/{id}', static fn (Request $r, array $p): Response => $js->destroy($p));
        $this->router->add('POST', '/js/offers/{id}/register', static fn (Request $r, array $p): Response => $js->register($r, $p));
        $this->router->add('PUT', '/js/offers/{id}/courses/{teamId}/persons/{personId}', static fn (Request $r, array $p): Response => $js->include($r, $p));
        $this->router->add('GET', '/js/persons/{id}', static fn (Request $r, array $p): Response => $js->person($p));
        $this->router->add('PUT', '/js/persons/{id}', static fn (Request $r, array $p): Response => $js->updatePerson($r, $p));
        $this->router->add('GET', '/js/offers/{id}/check', static fn (Request $r, array $p): Response => $settlement->check($p));
        $this->router->add('GET', '/js/offers/{id}/courses/{teamId}/attendance.csv', static fn (Request $r, array $p): Response => $settlement->attendance($p));
        $this->router->add('GET', '/js/offers/{id}/courses/{teamId}/activities.csv', static fn (Request $r, array $p): Response => $settlement->activities($p));
        $this->router->add('GET', '/js/offers/{id}/courses/{teamId}/persons.csv', static fn (Request $r, array $p): Response => $settlement->persons($p));
        $this->router->add('POST', '/js/offers/{id}/close', static fn (Request $r, array $p): Response => $settlement->close($p));
        $this->router->add('POST', '/js/offers/{id}/reopen', static fn (Request $r, array $p): Response => $settlement->reopen($p));

        $licenses = new LicenseController($personDao, $reader, $session);
        $this->router->add('GET', '/licenses', static fn (Request $r): Response => $licenses->index($r));
        $this->router->add(
            'POST',
            '/persons/{id}/license/applied',
            static fn (Request $r, array $p): Response => $licenses->markApplied($r, $p)
        );
        $this->router->add(
            'POST',
            '/persons/{id}/license/granted',
            static fn (Request $r, array $p): Response => $licenses->markGranted($r, $p)
        );
        $this->router->add('GET', '/persons', static fn (Request $r): Response => $persons->index($r));
        $this->router->add('POST', '/persons', static fn (Request $r): Response => $persons->store($r));
        $this->router->add('GET', '/persons/{id}', static fn (Request $r, array $p): Response => $persons->show($r, $p));
        $this->router->add('POST', '/persons/{id}/guardians/{guardianId}/confirm', static fn (Request $r, array $p): Response => $persons->confirmGuardian($p));
        $this->router->add('PUT', '/persons/{id}', static fn (Request $r, array $p): Response => $persons->update($r, $p));
        $this->router->add(
            'DELETE',
            '/persons/{id}',
            static fn (Request $r, array $p): Response => $persons->destroy($r, $p)
        );
        $this->router->add(
            'GET',
            '/persons/{id}/invitation',
            static fn (Request $r, array $p): Response => $invitations->show($r, $p)
        );
        $this->router->add(
            'POST',
            '/persons/{id}/invitation',
            static fn (Request $r, array $p): Response => $invitations->create($r, $p)
        );
        $this->router->add(
            'POST',
            '/persons/{id}/invitation/send',
            static fn (Request $r, array $p): Response => $invitations->send($r, $p)
        );
        $this->router->add(
            'POST',
            '/persons/{id}/access/reset',
            static fn (Request $r, array $p): Response => $invitations->resetAccess($r, $p)
        );
        $this->router->add(
            'PUT',
            '/persons/{id}/guardians',
            static fn (Request $r, array $p): Response => $persons->updateGuardians($r, $p)
        );
        $this->router->add(
            'GET',
            '/persons/{id}/account',
            static fn (Request $r, array $p): Response => $accounts->show($r, $p)
        );
        $this->router->add(
            'PUT',
            '/persons/{id}/account',
            static fn (Request $r, array $p): Response => $accounts->update($r, $p)
        );
        $this->router->add(
            'GET',
            '/persons/{id}/memberships',
            static fn (Request $r, array $p): Response => $memberships->ofPerson($r, $p)
        );
        $this->router->add(
            'POST',
            '/persons/{id}/leave-club',
            static fn (Request $r, array $p): Response => $memberships->leaveClub($r, $p)
        );

        $this->router->add('GET', '/helper/assignment-types', static fn (Request $r): Response => $assignmentTypes->index($r));
        $this->router->add('POST', '/helper/assignment-types', static fn (Request $r): Response => $assignmentTypes->store($r));
        $this->router->add(
            'PUT',
            '/helper/assignment-types/{id}',
            static fn (Request $r, array $p): Response => $assignmentTypes->update($r, $p)
        );
        $this->router->add(
            'DELETE',
            '/helper/assignment-types/{id}',
            static fn (Request $r, array $p): Response => $assignmentTypes->destroy($r, $p)
        );

        $this->router->add('GET', '/helper/event-types', static fn (Request $r): Response => $eventTypes->index($r));
        $this->router->add('POST', '/helper/event-types', static fn (Request $r): Response => $eventTypes->store($r));
        $this->router->add(
            'PUT',
            '/helper/event-types/{id}',
            static fn (Request $r, array $p): Response => $eventTypes->update($r, $p)
        );
        $this->router->add(
            'POST',
            '/helper/event-types/{id}/duplicate',
            static fn (Request $r, array $p): Response => $eventTypes->duplicate($r, $p)
        );
        $this->router->add(
            'DELETE',
            '/helper/event-types/{id}',
            static fn (Request $r, array $p): Response => $eventTypes->destroy($r, $p)
        );

        $this->router->add('GET', '/helper/games', static fn (Request $r): Response => $helperEvents->games($r));
        $this->router->add('GET', '/helper/events', static fn (Request $r): Response => $helperEvents->index($r));
        $this->router->add('POST', '/helper/events', static fn (Request $r): Response => $helperEvents->store($r));
        $this->router->add('GET', '/helper/events/{id}', static fn (Request $r, array $p): Response => $helperEvents->show($r, $p));
        $this->router->add('PUT', '/helper/events/{id}', static fn (Request $r, array $p): Response => $helperEvents->update($r, $p));
        $this->router->add('DELETE', '/helper/events/{id}', static fn (Request $r, array $p): Response => $helperEvents->destroy($r, $p));
        $this->router->add('POST', '/helper/events/{id}/games/acknowledge', static fn (Request $r, array $p): Response => $helperEvents->acknowledgeGames($r, $p));
        $this->router->add('POST', '/helper/events/{id}/cancel', static fn (Request $r, array $p): Response => $helperEvents->cancel($r, $p));
        $this->router->add('POST', '/helper/events/{id}/reactivate', static fn (Request $r, array $p): Response => $helperEvents->reactivate($r, $p));
        $this->router->add('POST', '/helper/events/{id}/assignments', static fn (Request $r, array $p): Response => $helperEvents->addAssignment($r, $p));
        $this->router->add('PUT', '/helper/assignments/{id}', static fn (Request $r, array $p): Response => $helperEvents->updateAssignment($r, $p));
        $this->router->add('DELETE', '/helper/assignments/{id}', static fn (Request $r, array $p): Response => $helperEvents->removeAssignment($r, $p));

        $this->router->add('GET', '/helper/available', static fn (Request $r): Response => $helperOverview->events($r));
        $this->router->add('GET', '/helper/quotas', static fn (Request $r): Response => $helperQuota->index($r));
        $this->router->add('PUT', '/helper/quotas/{seasonId}/players/{personId}', static fn (Request $r, array $p): Response => $helperQuota->setOverride($r, $p));
        $this->router->add('DELETE', '/helper/quotas/{seasonId}/players/{personId}', static fn (Request $r, array $p): Response => $helperQuota->removeOverride($r, $p));
        $this->router->add('GET', '/helper/quotas/{seasonId}/status', static fn (Request $r, array $p): Response => $helperQuota->status($r, $p));
        $this->router->add('PUT', '/helper/quotas/{seasonId}/{groupId}', static fn (Request $r, array $p): Response => $helperQuota->setTeam($r, $p));
        $this->router->add('GET', '/helper/my-status', static fn (Request $r): Response => $helperQuota->mine($r));
        $this->router->add('PUT', '/helper/assignments/{id}/status', static fn (Request $r, array $p): Response => $helperQuota->setStatus($r, $p));
        $this->router->add('GET', '/helper/events/{id}/callouts/preview', static fn (Request $r, array $p): Response => $helperCallout->preview($r, $p));
        $this->router->add('GET', '/helper/events/{id}/callouts', static fn (Request $r, array $p): Response => $helperCallout->index($r, $p));
        $this->router->add('POST', '/helper/events/{id}/callouts', static fn (Request $r, array $p): Response => $helperCallout->store($r, $p));
        $this->router->add('GET', '/helper/members', static fn (Request $r): Response => $helperOverview->members($r));
        $this->router->add('GET', '/helper/statistics', static fn (Request $r): Response => $helperOverview->overview($r));
        $this->router->add('GET', '/helper/events/{id}/statistics', static fn (Request $r, array $p): Response => $helperOverview->statistics($r, $p));
        $this->router->add('GET', '/helper/events/{id}/print', static fn (Request $r, array $p): Response => $helperOverview->print($r, $p));
        $this->router->add('GET', '/helper/my-assignments', static fn (Request $r): Response => $helperSignup->mine($r));
        $this->router->add('GET', '/helper/assignments/{id}/signup-check', static fn (Request $r, array $p): Response => $helperSignup->check($r, $p));
        $this->router->add('POST', '/helper/assignments/{id}/signup', static fn (Request $r, array $p): Response => $helperSignup->signup($r, $p));
        $this->router->add('PUT', '/helper/assignments/{id}/signup', static fn (Request $r, array $p): Response => $helperSignup->update($r, $p));
        $this->router->add('DELETE', '/helper/assignments/{id}/signup', static fn (Request $r, array $p): Response => $helperSignup->withdraw($r, $p));

        $this->router->add('GET', '/seasons', static fn (): Response => $seasons->index());
        $this->router->add('POST', '/seasons', static fn (Request $r): Response => $seasons->store($r));
        $this->router->add('PUT', '/seasons/{id}', static fn (Request $r, array $p): Response => $seasons->update($r, $p));
        $this->router->add('DELETE', '/seasons/{id}', static fn (Request $r, array $p): Response => $seasons->destroy($r, $p));

        $this->router->add('GET', '/groups/meta', static fn (): Response => $groups->meta());
        $this->router->add('GET', '/groups', static fn (Request $r): Response => $groups->index($r));
        $this->router->add('POST', '/groups', static fn (Request $r): Response => $groups->store($r));
        $this->router->add('GET', '/groups/{id}', static fn (Request $r, array $p): Response => $groups->show($r, $p));
        $this->router->add('PUT', '/groups/{id}', static fn (Request $r, array $p): Response => $groups->update($r, $p));
        $this->router->add('DELETE', '/groups/{id}', static fn (Request $r, array $p): Response => $groups->destroy($r, $p));
        $this->router->add('GET', '/groups/{id}/members', static fn (Request $r, array $p): Response => $groups->members($r, $p));
        $this->router->add('GET', '/groups/{id}/members.pdf', static fn (Request $r, array $p): Response => $groupExport->memberList($r, $p));
        $this->router->add('GET', '/groups/{id}/datasheets.pdf', static fn (Request $r, array $p): Response => $groupExport->dataSheets($r, $p));
        $this->router->add('POST', '/groups/{id}/children', static fn (Request $r, array $p): Response => $groups->addChild($r, $p));
        $this->router->add('POST', '/groups/{id}/parents', static fn (Request $r, array $p): Response => $groups->addParent($r, $p));
        $this->router->add(
            'DELETE',
            '/groups/{id}/children/{childId}',
            static fn (Request $r, array $p): Response => $groups->removeChild($r, $p)
        );

        $this->router->add('GET', '/me/children', static fn (): Response => $attendance->children());
        $this->router->add('GET', '/me/helper-assignments', static fn (Request $r): Response => $attendance->helperAssignments($r));
        $this->router->add('GET', '/me/events', static fn (Request $r): Response => $attendance->calendar($r));
        $this->router->add('GET', '/me/events/{id}', static fn (Request $r, array $p): Response => $attendance->event($r, $p));
        $this->router->add('GET', '/me/absences', static fn (Request $r): Response => $attendance->absences($r));
        $this->router->add('DELETE', '/me/absences/{id}', static fn (Request $r, array $p): Response => $attendance->deleteAbsence($r, $p));
        $this->router->add('POST', '/me/absences', static fn (Request $r): Response => $attendance->absence($r));
        $this->router->add('GET', '/groups/{id}/absences', static fn (Request $r, array $p): Response => $attendance->teamAbsences($r, $p));
        $this->router->add('POST', '/groups/{id}/absences', static fn (Request $r, array $p): Response => $attendance->teamAbsence($r, $p));
        $this->router->add('DELETE', '/groups/{id}/absences/{absenceId}', static fn (Request $r, array $p): Response => $attendance->deleteTeamAbsence($r, $p));
        $this->router->add('PUT', '/events/{id}/participation', static fn (Request $r, array $p): Response => $attendance->respond($r, $p));
        $this->router->add('GET', '/events/{id}/participations', static fn (Request $r, array $p): Response => $presence->show($r, $p));
        $this->router->add('PUT', '/events/{id}/participations/{personId}', static fn (Request $r, array $p): Response => $presence->update($r, $p));
        $this->router->add('POST', '/events/{id}/awk', static fn (Request $r, array $p): Response => $presence->confirm($r, $p));
        $this->router->add('PUT', '/events/{id}/training-day', static fn (Request $r, array $p): Response => $presence->trainingDay($r, $p));
        $this->router->add('GET', '/awk', static fn (Request $r): Response => $presence->index($r));
        $this->router->add('GET', '/teams/{id}/events', static fn (Request $r, array $p): Response => $events->index($r, $p));
        $this->router->add('POST', '/teams/{id}/events', static fn (Request $r, array $p): Response => $events->store($r, $p));
        $this->router->add('GET', '/groups/{id}/events', static fn (Request $r, array $p): Response => $events->indexForGroup($r, $p));
        $this->router->add('POST', '/groups/{id}/events', static fn (Request $r, array $p): Response => $events->storeForGroup($r, $p));
        $this->router->add('PATCH', '/events/{id}', static fn (Request $r, array $p): Response => $events->update($r, $p));
        $this->router->add('POST', '/events/{id}/cancel', static fn (Request $r, array $p): Response => $events->cancel($r, $p));
        $this->router->add('DELETE', '/events/{id}', static fn (Request $r, array $p): Response => $events->destroy($r, $p));

        $this->router->add('POST', '/memberships', static fn (Request $r): Response => $memberships->store($r));
        $this->router->add('PUT', '/memberships/{id}', static fn (Request $r, array $p): Response => $memberships->update($r, $p));
        $this->router->add('DELETE', '/memberships/{id}', static fn (Request $r, array $p): Response => $memberships->destroy($r, $p));
    }

    /**
     * Handles a request and never throws.
     *
     * @param Request $request The request to handle.
     *
     * @return Response The response, including error responses.
     */
    public function handle(Request $request): Response
    {
        try {
            $this->session->authenticateBearer($request->getBearerToken());

            return $this->withTokens($this->router->dispatch($request));
        } catch (HttpException $exception) {
            return Response::error($exception->getStatus(), $exception->getMessage());
        } catch (ValidationException $exception) {
            return Response::error(422, $exception->getMessage(), $exception->getErrors());
        } catch (PDOException $exception) {
            $isDuplicate = ($exception->errorInfo[1] ?? 0) === 1062;
            if ($isDuplicate) {
                return Response::error(409, 'Eintrag existiert bereits');
            }

            return Response::error(500, self::serverMessage($exception, 'Datenbankfehler'));
        } catch (Throwable $exception) {
            return Response::error(500, self::serverMessage($exception, 'Serverfehler'));
        }
    }

    /**
     * Adds the tokens to the answer of a sign-in: the refresh token as cookie and, when the answer is an object, the
     * access token (`accessToken`, `expiresIn`). A renewal after a change of the credentials first signs out the other devices.
     *
     * @param Response $response The answer of the route.
     *
     * @return Response The answer, with the tokens when somebody signed in.
     */
    private function withTokens(Response $response): Response
    {
        $login = $this->session->takeLogin();
        if ($login === null || $response->getStatus() >= 400) {
            return $response;
        }
        $personId = (string) $login['user']->getId();
        $access   = $this->session->accessTokenFor($login['user'], $login['method'], $login['loginAt'], $login['authMs']);
        if ($access === null) {
            // Without sessions a sign-in without a token would be worth nothing: fail loudly instead.
            throw new \RuntimeException('Das JWT-Secret fehlt oder ist zu kurz (jwt.secret, mindestens 32 Zeichen)');
        }
        if ($login['renewed']) {
            $this->refreshTokens->revokeAllOf($personId);
        }
        $refresh  = $this->refreshTokens->issue($personId, $login['method'], $login['loginAt'], $login['authMs']);
        $response = $response->withAdded(['accessToken' => $access, 'expiresIn' => Session::ACCESS_TOKEN_SECONDS]);

        return RefreshCookie::set($response, $refresh);
    }

    /**
     * Reads the request from the superglobals, handles it and sends the
     * response.
     */
    public function run(): void
    {
        try {
            $request = Request::fromGlobals();
        } catch (HttpException $exception) {
            Response::error($exception->getStatus(), $exception->getMessage())->send();

            return;
        }

        $this->handle($request)->send();
    }

    /**
     * Returns the message of an unexpected error: details only in debug mode.
     *
     * @param Throwable $exception The error.
     * @param string    $fallback  Message shown when debugging is off.
     *
     * @return string The message.
     */
    private static function serverMessage(Throwable $exception, string $fallback): string
    {
        return Config::get('debug') === true ? $exception->getMessage() : $fallback;
    }

    /**
     * @return \Clubhuesli\CashCtrl\Transport|null Access to CashCtrl, or null when it is not set up.
     */
    private static function cashCtrlTransport(\Clubhuesli\Service\SettingsService $settings): ?\Clubhuesli\CashCtrl\Transport
    {
        ['api_key' => $key, 'organisation' => $organisation] = $settings->cashCtrl();
        // `cashctrl.base_url` of the configuration file is for tests with a stand-in server only.
        $baseUrl = (string) Config::get('cashctrl.base_url', '');
        if ($baseUrl === '' && preg_match('/^[a-z0-9-]+$/i', $organisation) === 1) {
            $baseUrl = "https://{$organisation}.cashctrl.com/api/v1";
        }

        return $key === '' || $baseUrl === '' ? null : new \Clubhuesli\CashCtrl\CurlTransport($baseUrl, $key);
    }
}
