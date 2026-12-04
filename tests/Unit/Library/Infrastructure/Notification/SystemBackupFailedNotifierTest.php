<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Notification;

use App\Library\Domain\Model\Backup\MediaBackupFailed;
use App\Library\Domain\Model\SystemBackup\SystemBackupCompleted;
use App\Library\Domain\Model\SystemBackup\SystemBackupFailed;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupPurgeFailed;
use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;
use App\Library\Infrastructure\Notification\SystemBackupFailedNotifier;
use App\Notifications\Domain\Model\Notification\NotificationChannel;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryUserRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class SystemBackupFailedNotifierTest extends TestCase
{
    private SystemBackupFailedNotifier $sut;

    private InMemoryUserRepository $userRepository;

    private SpySystemNotifier $spyNotifier;

    private User $superAdmin;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->userRepository = new InMemoryUserRepository();
        $this->spyNotifier = new SpySystemNotifier();
        $this->superAdmin = UserMother::fromUsernameAndRole('superadmin@dediez.software', Role::SuperAdmin);

        $this->userRepository->add(UserMother::fromUsernameAndRole('admin@dediez.software', Role::Admin));
        $this->userRepository->add($this->superAdmin);

        $this->sut = new SystemBackupFailedNotifier($this->spyNotifier, $this->userRepository);
    }

    public function testNotifiesTheSuperAdminsWhenTheBackupFails(): void
    {
        DomainEventPublisher::instance()->publish(new SystemBackupFailed(
            SystemBackupId::generate(),
            'mysqldump: command not found',
            1,
            2,
            0,
            3,
            new \DateTimeImmutable('2026-11-30 04:31:00'),
            [],
        ));

        $this->assertCount(1, $this->spyNotifier->notifications);

        $notification = $this->spyNotifier->notifications[0];

        $this->assertSame((string) $this->superAdmin->id(), (string) $notification->recipientId);
        $this->assertSame(NotificationChannel::Internal, $notification->channel);
        $this->assertSame('La copia de seguridad del sistema ha fallado', $notification->subject);
        $this->assertSame('@library/system-backup/failed.notification.html.twig', $notification->template);
        $this->assertSame(['status' => 'Failed', 'error' => 'mysqldump: command not found', 'filesFailed' => 3], $notification->params);
    }

    public function testNotifiesWhenCompletedWithErrors(): void
    {
        $this->sut->handle($this->completed(SystemBackupStatus::CompletedWithErrors));

        $this->assertCount(1, $this->spyNotifier->notifications);
        $this->assertSame(['status' => 'CompletedWithErrors', 'error' => 'var/uploads/a.pdf: unreadable', 'filesFailed' => 1], $this->spyNotifier->notifications[0]->params);
    }

    public function testDoesNotNotifyWhenCompleted(): void
    {
        DomainEventPublisher::instance()->publish($this->completed(SystemBackupStatus::Completed));

        $this->assertFalse($this->sut->isSubscribedTo($this->completed(SystemBackupStatus::Completed)));
        $this->assertCount(0, $this->spyNotifier->notifications);
    }

    public function testNotifiesWhenThePurgeFails(): void
    {
        DomainEventPublisher::instance()->publish(new SystemBackupPurgeFailed(SystemBackupId::generate(), 'Unable to delete', false));

        $this->assertCount(1, $this->spyNotifier->notifications);
        $this->assertSame(['status' => 'CompletedWithErrors', 'error' => 'Unable to delete', 'filesFailed' => 0], $this->spyNotifier->notifications[0]->params);
    }

    public function testDoesNotNotifyTheSamePassTwice(): void
    {
        DomainEventPublisher::instance()->publish(new SystemBackupPurgeFailed(SystemBackupId::generate(), 'Unable to delete', true));

        $this->assertCount(0, $this->spyNotifier->notifications);
    }

    public function testIsNotSubscribedToOtherEvents(): void
    {
        $this->assertFalse($this->sut->isSubscribedTo(new MediaBackupFailed(1, 'error')));
    }

    private function completed(SystemBackupStatus $status): SystemBackupCompleted
    {
        $withErrors = SystemBackupStatus::CompletedWithErrors === $status;

        return new SystemBackupCompleted(
            systemBackupId: SystemBackupId::generate(),
            status: $status,
            dumpPath: 'test/database/2026/11/20261130-043000.sql.gz.enc',
            dumpSize: 10,
            dumpChecksum: 'checksum',
            secretsPath: null,
            filesCopied: 1,
            filesUnchanged: 0,
            filesRemoved: 0,
            filesFailed: $withErrors ? 1 : 0,
            error: $withErrors ? 'var/uploads/a.pdf: unreadable' : null,
            finishedAt: new \DateTimeImmutable('2026-11-30 04:35:00'),
            failures: [],
        );
    }
}
