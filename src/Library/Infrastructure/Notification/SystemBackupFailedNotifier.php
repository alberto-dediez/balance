<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Notification;

use App\Library\Domain\Model\SystemBackup\SystemBackupCompleted;
use App\Library\Domain\Model\SystemBackup\SystemBackupFailed;
use App\Library\Domain\Model\SystemBackup\SystemBackupPurgeFailed;
use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;
use App\Notifications\Application\Notification\Notify\SystemNotification;
use App\Notifications\Application\Notification\Notify\SystemNotifier;
use App\Notifications\Domain\Model\Notification\NotificationChannel;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\UserFilter;
use App\Security\Domain\Model\User\UserRepository;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Event\DomainEventSubscriber;
use App\Shared\Domain\Event\RegisterTrait;

class SystemBackupFailedNotifier implements DomainEventSubscriber
{
    use RegisterTrait;

    public function __construct(
        private readonly SystemNotifier $notifier,
        private readonly UserRepository $userRepository,
    ) {
        $this->register();
    }

    public function handle(DomainEvent $event): void
    {
        if (!$this->isSubscribedTo($event)) {
            throw new \RuntimeException('Incorrect event!');
        }

        match (true) {
            $event instanceof SystemBackupFailed => $this->notify(SystemBackupStatus::Failed, $event->error(), $event->filesFailed()),
            $event instanceof SystemBackupCompleted => $this->notify($event->status(), $event->error() ?? '', $event->filesFailed()),
            $event instanceof SystemBackupPurgeFailed => $this->notify(SystemBackupStatus::CompletedWithErrors, $event->error(), 0),
            default => null,
        };
    }

    public function isSubscribedTo(DomainEvent $event): bool
    {
        return $event instanceof SystemBackupFailed
            || ($event instanceof SystemBackupCompleted && SystemBackupStatus::CompletedWithErrors === $event->status())
            || ($event instanceof SystemBackupPurgeFailed && !$event->alreadyReported());
    }

    private function notify(SystemBackupStatus $status, string $error, int $filesFailed): void
    {
        foreach ($this->userRepository->findByFilter(new UserFilter(role: Role::SuperAdmin, limit: 0)) as $recipient) {
            $this->notifier->notify(new SystemNotification(
                recipientId: $recipient->id(),
                channel: NotificationChannel::Internal,
                subject: 'La copia de seguridad del sistema ha fallado',
                template: '@library/system-backup/failed.notification.html.twig',
                params: [
                    'status' => $status->value,
                    'error' => $error,
                    'filesFailed' => $filesFailed,
                ],
                accountId: $recipient->accountId(),
            ));
        }
    }
}
