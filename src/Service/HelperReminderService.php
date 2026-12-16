<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\Role;
use DateTimeImmutable;

/**
 * Reminds the helper coordinators of events that still have open assignments shortly before the date.
 *
 * Each event triggers at most one reminder. Nothing is sent to helpers. The number of days is set system-wide
 * (`helper.reminder_days`, default 7) and can be overridden per event.
 */
final class HelperReminderService
{
    /** Default number of days before the event. */
    public const DEFAULT_DAYS = 7;

    /**
     * @param HelperEventDao $events Helper events.
     * @param UserDao        $users  Accounts (the coordinators).
     * @param MailQueueDao   $queue  Queue of the outgoing mails.
     */
    public function __construct(
        private readonly HelperEventDao $events,
        private readonly UserDao $users,
        private readonly MailQueueDao $queue,
    ) {
    }

    /**
     * Queues the reminders that are due.
     *
     * @param DateTimeImmutable $now The moment (local time).
     *
     * @return int Number of events for which a reminder was queued.
     */
    public function run(DateTimeImmutable $now): int
    {
        $today   = $now->format('Y-m-d');
        $default = max(0, (int) Config::get('helper.reminder_days', self::DEFAULT_DAYS));
        $mails   = [];
        $count   = 0;
        foreach ($this->events->findAll($today, HelperEventStatus::ACTIVE->value) as $event) {
            if ($event->getReminderSentAt() !== null) {
                continue;
            }
            $days = $event->getReminderDays() ?? $default;
            $due  = (new DateTimeImmutable((string) $event->getDate()))->modify("-{$days} days")->format('Y-m-d');
            $open = $this->openCount($event);
            if ($due > $today || $open === 0) {
                continue;
            }
            $addresses = $this->coordinatorAddresses();
            if ($addresses === []) {
                continue;
            }
            $mail = $this->mail($event, $open, (int) $now->setTime(0, 0)->diff(new DateTimeImmutable((string) $event->getDate()))->format('%r%a'));
            foreach ($addresses as $address) {
                $mails[] = ['to' => $address] + $mail;
            }
            $event->setReminderSentAt(gmdate('Y-m-d H:i:s'));
            $this->events->save($event);
            $count++;
        }
        if ($mails !== []) {
            $this->queue->enqueue($mails);
        }

        return $count;
    }

    /**
     * Counts the open assignments of an event.
     *
     * @param HelperEvent $event The event.
     *
     * @return int The number.
     */
    private function openCount(HelperEvent $event): int
    {
        $open = 0;
        foreach ($event->getShifts() as $shift) {
            $open += count(array_filter($shift->getAssignments(), static fn (HelperAssignment $assignment): bool => !$assignment->hasHelper()));
        }

        return $open;
    }

    /**
     * Lists the e-mail addresses of the helper coordinators.
     *
     * @return array<int, string> Distinct addresses.
     */
    private function coordinatorAddresses(): array
    {
        $addresses = [];
        foreach ($this->users->findByRole(Role::HELPER_COORDINATOR) as $user) {
            $email = $user->getEmail();
            if ($email !== null && $email !== '' && $user->isActive()) {
                $addresses[strtolower($email)] = $email;
            }
        }

        return array_values($addresses);
    }

    /**
     * Builds the mail.
     *
     * @param HelperEvent $event    The event.
     * @param int         $open     Number of open assignments.
     * @param int         $daysLeft Days until the event.
     *
     * @return array{subject: string, body: string} The mail.
     */
    private function mail(HelperEvent $event, int $open, int $daysLeft): array
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');
        $link = ($base === '' ? '' : $base . '/') . '#/helper/callout/' . $event->getId();
        $text = $open === 1 ? '1 offenen Einsatz' : "{$open} offene Einsätze";

        return [
            'subject' => "Erinnerung: {$event->getLabel()} am {$event->getDate()} hat noch {$text}",
            'body'    => "Der Anlass {$event->getLabel()} am {$event->getDate()} (in {$daysLeft} Tagen) hat noch {$text}.\n\n"
                . "Es wird nichts automatisch an die Helfer versendet. Zur Ausschreibung:\n{$link}\n",
        ];
    }
}
