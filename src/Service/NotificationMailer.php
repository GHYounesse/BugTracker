<?php

namespace App\Service;

use App\Entity\Notification;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Emails the person a notification is for.
 * 
 */
class NotificationMailer
{
    /** Every notification type also goes out by email, unless the person turned that off. */

    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function send(Notification $notification): void
    {
        $recipient = $notification->getRecipient();
        $issue = $notification->getIssue();
        if (!$recipient || !$issue || !in_array($notification->getType(), Notification::TYPES, true)) {
            return;
        }
        if (!$recipient->isActive() || !$recipient->isNotifyByEmail() || !$recipient->getEmail()) {
            return;
        }

        $actor = $notification->getActor();
        $who = $actor?->getDisplayName() ?: ($notification->getActorUsername() ?: 'Someone');
        $title = sprintf('#%d: %s', $issue->getId(), $issue->getSummary());
        [$subject, $heading, $reason] = match ($notification->getType()) {
            Notification::TYPE_ASSIGNED => [
                sprintf('%s assigned you to %s', $who, $title),
                $who.' assigned you an issue',
                'you were assigned to this issue',
            ],
            Notification::TYPE_MENTIONED => [
                sprintf('%s mentioned you on %s', $who, $title),
                $who.' mentioned you on an issue',
                'you were mentioned on this issue',
            ],
            Notification::TYPE_COMMENTED => [
                sprintf('%s commented on %s', $who, $title),
                $who.' commented on an issue',
                'you are involved in this issue',
            ],
            default => [
                sprintf('Due soon: %s', $title),
                'An issue is due soon',
                'you own this issue and its due date is coming up',
            ],
        };

        $email = (new TemplatedEmail())
            ->to(new Address($recipient->getEmail(), $recipient->getDisplayName() ?: $recipient->getUsername()))
            ->subject($subject)
            ->htmlTemplate('emails/notification.html.twig')
            ->context([
                'type' => $notification->getType(),
                'heading' => $heading,
                'reason' => $reason,
                'issueId' => $issue->getId(),
                'issueSummary' => $issue->getSummary(),
                'projectName' => $issue->getProject()?->getName(),
                'dueDate' => $issue->getDueDate()?->format('D, M j, Y'),
                'excerpt' => $notification->getExcerpt(),
                'issueUrl' => $this->urls->generate('issue_show', ['id' => $issue->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            ]);

        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->warning('Could not email notification: {message}', ['message' => $e->getMessage()]);
        }
    }
}
