<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Model\SystemBackup;

use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Library\Domain\Model\SystemBackup\SystemBackupCompleted;
use App\Library\Domain\Model\SystemBackup\SystemBackupDumpPurged;
use App\Library\Domain\Model\SystemBackup\SystemBackupFailed;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupPurgeFailed;
use App\Library\Domain\Model\SystemBackup\SystemBackupStarted;
use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class SystemBackupTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->now = new \DateTimeImmutable('2026-11-30 04:30:00');
    }

    public function testConstructorDoesNotPublishEvents(): void
    {
        $spySubscriber = new SpyDomainEventSubscriber();

        $systemBackup = new SystemBackup(SystemBackupId::generate());

        $this->assertSame(SystemBackupStatus::Running, $systemBackup->status());
        $this->assertSame([], $systemBackup->recordedEvents());
        $this->assertSame([], $spySubscriber->events());
    }

    public function testStart(): void
    {
        $spySubscriber = new SpyDomainEventSubscriber();
        $id = SystemBackupId::generate();

        $systemBackup = SystemBackup::start($id, $this->now);

        $this->assertSame($id, $systemBackup->id());
        $this->assertSame(SystemBackupStatus::Running, $systemBackup->status());
        $this->assertSame($this->now, $systemBackup->startedAt());
        $this->assertNull($systemBackup->finishedAt());
        $this->assertNull($systemBackup->duration());
        $this->assertFalse($systemBackup->hasDump());
        $this->assertFalse($systemBackup->isSuccessful());

        $event = $spySubscriber->lastEvent();

        $this->assertInstanceOf(SystemBackupStarted::class, $event);
        $this->assertSame($id, $event->aggregateRootId());
    }

    public function testCompleteWithoutErrors(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);
        $spySubscriber = new SpyDomainEventSubscriber();

        $this->complete($systemBackup);

        $this->assertSame(SystemBackupStatus::Completed, $systemBackup->status());
        $this->assertSame('test/database/2026/11/20261130-043000.sql.gz.enc', $systemBackup->dumpPath());
        $this->assertSame(2048, $systemBackup->dumpSize());
        $this->assertSame('checksum', $systemBackup->dumpChecksum());
        $this->assertSame('test/database/2026/11/20261130-043000.secrets.enc', $systemBackup->secretsPath());
        $this->assertSame(3, $systemBackup->filesCopied());
        $this->assertSame(4, $systemBackup->filesUnchanged());
        $this->assertSame(1, $systemBackup->filesRemoved());
        $this->assertSame(0, $systemBackup->filesFailed());
        $this->assertNull($systemBackup->error());
        $this->assertSame(300, $systemBackup->duration());
        $this->assertTrue($systemBackup->hasDump());
        $this->assertTrue($systemBackup->isSuccessful());

        $event = $spySubscriber->lastEvent();

        $this->assertInstanceOf(SystemBackupCompleted::class, $event);
        $this->assertSame(SystemBackupStatus::Completed, $event->status());
        $this->assertSame($systemBackup->id(), $event->aggregateRootId());
    }

    public function testCompleteWithFailedFiles(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);

        $this->complete($systemBackup, filesFailed: 2);

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $systemBackup->status());
    }

    public function testCompleteWithAnError(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);

        $this->complete($systemBackup, error: str_repeat('x', 1200));

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $systemBackup->status());
        $this->assertSame(1000, mb_strlen((string) $systemBackup->error()));
    }

    public function testCannotCompleteTwice(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);
        $this->complete($systemBackup);

        $this->expectException(\DomainException::class);

        $this->complete($systemBackup);
    }

    public function testFail(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);
        $spySubscriber = new SpyDomainEventSubscriber();

        $systemBackup->fail('mysqldump failed', 1, 2, 0, 3, $this->now->modify('+1 minute'));

        $this->assertSame(SystemBackupStatus::Failed, $systemBackup->status());
        $this->assertSame('mysqldump failed', $systemBackup->error());
        $this->assertSame(1, $systemBackup->filesCopied());
        $this->assertSame(3, $systemBackup->filesFailed());
        $this->assertFalse($systemBackup->hasDump());
        $this->assertFalse($systemBackup->isSuccessful());
        $this->assertInstanceOf(SystemBackupFailed::class, $spySubscriber->lastEvent());
    }

    public function testCannotFailACompletedBackup(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);
        $this->complete($systemBackup);

        $this->expectException(\DomainException::class);

        $systemBackup->fail('error', 0, 0, 0, 0, $this->now);
    }

    public function testMarkDumpPurged(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);
        $this->complete($systemBackup);
        $spySubscriber = new SpyDomainEventSubscriber();
        $at = $this->now->modify('+15 days');

        $systemBackup->markDumpPurged($at);

        $this->assertSame($at, $systemBackup->dumpPurgedAt());
        $this->assertFalse($systemBackup->hasDump());
        $this->assertSame(SystemBackupStatus::Completed, $systemBackup->status());
        $this->assertInstanceOf(SystemBackupDumpPurged::class, $spySubscriber->lastEvent());
    }

    public function testCannotPurgeWithoutDump(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);

        $this->expectException(\DomainException::class);

        $systemBackup->markDumpPurged($this->now);
    }

    public function testCannotPurgeTwice(): void
    {
        $systemBackup = SystemBackupMother::purged($this->now);

        $this->expectException(\DomainException::class);

        $systemBackup->markDumpPurged($this->now);
    }

    public function testReportPurgeFailureFromCompleted(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);
        $this->complete($systemBackup);
        $spySubscriber = new SpyDomainEventSubscriber();

        $systemBackup->reportPurgeFailure('unable to delete');

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $systemBackup->status());
        $this->assertSame('unable to delete', $systemBackup->error());
        $this->assertTrue($systemBackup->hasDump());

        $event = $spySubscriber->lastEvent();

        $this->assertInstanceOf(SystemBackupPurgeFailed::class, $event);
        $this->assertFalse($event->alreadyReported());
        $this->assertSame('unable to delete', $event->error());
    }

    public function testReportPurgeFailureFromCompletedWithErrorsKeepsTheFirstError(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);
        $this->complete($systemBackup, filesFailed: 1, error: 'var/uploads/a.pdf: unreadable');
        $spySubscriber = new SpyDomainEventSubscriber();

        $systemBackup->reportPurgeFailure('unable to delete');

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $systemBackup->status());
        $this->assertSame('var/uploads/a.pdf: unreadable', $systemBackup->error());

        $event = $spySubscriber->lastEvent();

        $this->assertInstanceOf(SystemBackupPurgeFailed::class, $event);
        $this->assertTrue($event->alreadyReported());
    }

    public function testCannotReportPurgeFailureWhileRunning(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);

        $this->expectException(\DomainException::class);

        $systemBackup->reportPurgeFailure('error');
    }

    public function testCannotReportPurgeFailureWhenFailed(): void
    {
        $systemBackup = SystemBackupMother::failed($this->now);

        $this->expectException(\DomainException::class);

        $systemBackup->reportPurgeFailure('error');
    }

    public function testEventsRebuildFromTheirPayload(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now);
        $this->complete($systemBackup, filesFailed: 1);

        foreach ($systemBackup->recordedEvents() as $event) {
            $rebuilt = $event::rebuildFromPayload($event->id(), $event->occurredOn(), $event->payload());

            $this->assertEquals($event->payload(), $rebuilt->payload());
        }
    }

    private function complete(SystemBackup $systemBackup, int $filesFailed = 0, ?string $error = null): void
    {
        $systemBackup->complete(
            dumpPath: 'test/database/2026/11/20261130-043000.sql.gz.enc',
            dumpSize: 2048,
            dumpChecksum: 'checksum',
            secretsPath: 'test/database/2026/11/20261130-043000.secrets.enc',
            filesCopied: 3,
            filesUnchanged: 4,
            filesRemoved: 1,
            filesFailed: $filesFailed,
            error: $error,
            finishedAt: $this->now->modify('+5 minutes'),
        );
    }
}
