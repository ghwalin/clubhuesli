<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\PersonNotificationDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Mail\MailTransport;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamMember;
use Throwable;

/**
 * Tells the office (everybody with the role Geschäftsstelle) by mail that somebody else captured a person.
 *
 * The mail carries name, team, the person who captured it, the time, the licence of a player and a link to the
 * person; never the birth date, the AHV number, the note or the invitation link. Queued notifications are sent
 * by `bin/notify.php`; a failed one stays queued and is tried again, so nothing is lost and nothing is sent twice.
 */
final class OfficeNotifier
{
    /**
     * @param PersonNotificationDao $queue     The queue of notifications.
     * @param PersonDao             $personDao Data access for persons.
     * @param UserDao               $userDao   Data access for accounts (the recipients).
     * @param MembershipReader      $reader    Read service for memberships (the team).
     * @param MailTransport         $transport Sends the mails.
     */
    public function __construct(
        private readonly PersonNotificationDao $queue,
        private readonly PersonDao $personDao,
        private readonly UserDao $userDao,
        private readonly MembershipReader $reader,
        private readonly MailTransport $transport,
        private readonly ?\Clubhuesli\Dao\InvalidEmailDao $invalid = null,
    ) {
    }

    /**
     * Sends every queued notification.
     *
     * @return array{sent: int, failed: int} How many mails were sent and how many stay queued.
     */
    public function run(): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        foreach ($this->queue->findPending(PersonNotificationDao::KIND_PERSON_CREATED) as $notification) {
            try {
                $this->deliver($notification['personId'], $notification['createdBy'], $notification['createdAt']);
                $this->queue->markSent($notification['id']);
                $result['sent']++;
            } catch (Throwable $exception) {
                $this->queue->markFailed($notification['id'], $exception->getMessage());
                $result['failed']++;
            }
        }

        return $result;
    }

    /**
     * Sends the mail about one person to all recipients.
     *
     * @param string $personId  Id of the captured person.
     * @param string $createdBy Id of the person who captured it.
     * @param string $createdAt Moment of the capture.
     *
     * @throws \RuntimeException When there is no recipient or a mail cannot be sent.
     */
    private function deliver(string $personId, string $createdBy, string $createdAt): void
    {
        $recipients = [];
        $marked     = $this->invalid?->all() ?? [];
        foreach ($this->userDao->findByRole(Role::OFFICE) as $account) {
            $address = $this->personDao->find((string) $account->getId())?->getMailAddress() ?? $account->getEmail();
            if ($address !== null && $address !== '' && !isset($marked[mb_strtolower($address)])) {
                $recipients[] = $address;
            }
        }
        if ($recipients === []) {
            throw new \RuntimeException('Keine Empfängerin mit E-Mail-Adresse in der Rolle Geschäftsstelle');
        }
        $person = $this->personDao->find($personId);
        if (!$person instanceof NaturalPerson) {
            return; // deleted in the meantime: nothing to tell
        }

        $subject = 'Neue Person erfasst: ' . $person->getDisplayName();
        $body    = $this->body($person, $createdBy, $createdAt);
        $errors  = [];
        foreach (array_unique($recipients) as $address) {
            try {
                $this->transport->send($address, $subject, $body);
            } catch (Throwable $exception) {
                $errors[] = $address . ': ' . $exception->getMessage();
            }
        }
        if ($errors !== []) {
            throw new \RuntimeException(implode('; ', $errors));
        }
    }

    /**
     * Builds the text of the mail.
     *
     * @param NaturalPerson $person    The captured person.
     * @param string        $createdBy Id of the person who captured it.
     * @param string        $createdAt Moment of the capture.
     *
     * @return string The text.
     */
    public function body(NaturalPerson $person, string $createdBy, string $createdAt): string
    {
        $teams = [];
        foreach ($this->reader->currentGroupsOf((string) $person->getId())['memberships'] as $membership) {
            $teams[] = (string) $membership['groupName'];
        }
        $creator = $this->personDao->find($createdBy)?->getDisplayName() ?? 'unbekannt';
        $base    = rtrim((string) Config::get('app.url', ''), '/');

        $lines = [
            $createdBy === (string) $person->getId() ? 'Eine neue Person hat sich selbst als Helfer registriert.' : 'Es wurde eine neue Person erfasst.',
            '',
            'Name: ' . $person->getDisplayName(),
            'Team: ' . ($teams === [] ? '–' : implode(', ', $teams)),
            $createdBy === (string) $person->getId() ? 'Registrierung: selbst (E-Mail-Adresse bestätigt)' : 'Erfasst von: ' . $creator,
            'Zeitpunkt: ' . $createdAt,
        ];
        if ($person instanceof TeamMember && $person->getLicense() !== null) {
            $lines[] = 'Lizenz: ' . $person->getLicense()->label();
        }
        $lines[] = '';
        $lines[] = 'Details in der Anwendung: ' . $base . '/#/persons/' . $person->getId();

        return implode("\n", $lines) . "\n";
    }
}
