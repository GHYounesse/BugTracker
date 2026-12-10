<?php

namespace App\Service;

use App\Entity\Notification;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Emails the person a notification is for.
 * 
 */
class NotificationMailer
{
    /** Notification types that also go out by email. */
    private const EMAILED_TYPES = [Notification::TYPE_ASSIGNED, Notification::TYPE_MENTIONED];

    public function __construct(private MailerInterface $mailer, private LoggerInterface $logger)
    {
    }

    public function send(Notification $notification): void
    {
        $recipient = $notification->getRecipient();
        $issue = $notification->getIssue();
        if (!in_array($notification->getType(), self::EMAILED_TYPES, true) || !$recipient || !$issue) {
            return;
        }
        if (!$recipient->isActive() || !$recipient->isNotifyByEmail() || !$recipient->getEmail()) {
            return;
        }

        $actor = $notification->getActor();
        $who = $actor?->getDisplayName() ?: ($notification->getActorUsername() ?: 'Someone');
        $what = $notification->getType() === Notification::TYPE_ASSIGNED
            ? 'assigned you to'
            : 'mentioned you on';

        $email = (new TemplatedEmail())
            ->to(new Address($recipient->getEmail(), $recipient->getDisplayName() ?: $recipient->getUsername()))
            ->subject(sprintf('%s %s #%d: %s', $who, $what, $issue->getId(), $issue->getSummary()))
            ->htmlTemplate('emails/notification.html.twig')
            ->context([
                'notification' => $notification,
                'who' => $who,
                'what' => $what,
            ]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $this->logger->warning('Could not email notification: {message}', ['message' => $e->getMessage()]);
        }
    }
}
