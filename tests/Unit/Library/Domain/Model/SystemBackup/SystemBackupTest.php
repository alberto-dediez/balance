<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Model\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupFailure;
use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Library\Domain\Model\SystemBackup\SystemBackupCompleted;
use App\Library\Domain\Model\SystemBackup\SystemBackupDumpPurged;
use App\Library\Domain\Model\SystemBackup\SystemBackupFailed;
use App\Library\Domain\Model\SystemBackup\SystemBackupFailure;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupPurgeFailed;
use App\Library\Domain\Model\SystemBackup\SystemBackupPurgeFinished;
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

        $systemBackup = SystemBackup::start($id, $this->now, 'local', '/backups/system');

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
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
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
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');

        $this->complete($systemBackup, filesFailed: 2);

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $systemBackup->status());
    }

    public function testCompleteWithAnError(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');

        $this->complete($systemBackup, failures: [new BackupFailure('x', str_repeat('x', 1200))]);

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $systemBackup->status());
        $this->assertSame(1000, mb_strlen((string) $systemBackup->error()));
    }

    public function testCannotCompleteTwice(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $this->complete($systemBackup);

        $this->expectException(\DomainException::class);

        $this->complete($systemBackup);
    }

    public function testFail(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $spySubscriber = new SpyDomainEventSubscriber();

        $systemBackup->fail('mysqldump failed', [], 1, 2, 0, 3, $this->now->modify('+1 minute'));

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
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $this->complete($systemBackup);

        $this->expectException(\DomainException::class);

        $systemBackup->fail('error', [], 0, 0, 0, 0, $this->now);
    }

    public function testMarkDumpPurged(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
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
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');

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
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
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
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $this->complete($systemBackup, filesFailed: 1, failures: [new BackupFailure('var/uploads/a.pdf', 'unreadable')]);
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
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');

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
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $this->complete($systemBackup, filesFailed: 1, failures: [new BackupFailure('var/uploads/a.pdf', 'unreadable')]);
        $systemBackup->recordPurge(1, 2);

        foreach ($systemBackup->recordedEvents() as $event) {
            $rebuilt = $event::rebuildFromPayload($event->id(), $event->occurredOn(), $event->payload());

            $this->assertEquals($event->payload(), $rebuilt->payload());
        }
    }

    public function testStartRecordsTheDestination(): void
    {
        $spySubscriber = new SpyDomainEventSubscriber();

        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'ovh', 'bucket/system-backup');

        $this->assertSame('ovh', $systemBackup->storageDriver());
        $this->assertSame('bucket/system-backup', $systemBackup->storageLocation());

        $event = $spySubscriber->lastEvent();

        $this->assertInstanceOf(SystemBackupStarted::class, $event);
        $this->assertSame('ovh', $event->payload()['storageDriver']);
        $this->assertSame('bucket/system-backup', $event->payload()['storageLocation']);
    }

    public function testLongDestinationIsTruncated(): void
    {
        $spySubscriber = new SpyDomainEventSubscriber();

        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, str_repeat('d', 30), str_repeat('ñ', 600));

        $this->assertSame(str_repeat('d', 20), $systemBackup->storageDriver());
        $this->assertSame(str_repeat('ñ', 512), $systemBackup->storageLocation());

        $event = $spySubscriber->lastEvent();

        $this->assertInstanceOf(SystemBackupStarted::class, $event);
        $this->assertSame(str_repeat('d', 20), $event->payload()['storageDriver']);
        $this->assertSame(str_repeat('ñ', 512), $event->payload()['storageLocation']);
    }

    public function testCompleteWithFailuresStoresThemInOrder(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');

        $this->complete($systemBackup, failures: [
            new BackupFailure('a', 'm1'),
            new BackupFailure('b', 'm2'),
            new BackupFailure('c', 'm3'),
        ]);

        $failures = $systemBackup->failures();

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $systemBackup->status());
        $this->assertSame('a: m1', $systemBackup->error());
        $this->assertSame([1, 2, 3], array_map(static fn(SystemBackupFailure $failure): int => $failure->position(), $failures));
        $this->assertSame(['a', 'b', 'c'], array_map(static fn(SystemBackupFailure $failure): string => $failure->subject(), $failures));
        $this->assertSame(['m1', 'm2', 'm3'], array_map(static fn(SystemBackupFailure $failure): string => $failure->message(), $failures));
        $this->assertSame($systemBackup, $failures[0]->systemBackup());
    }

    public function testCompleteWithoutFailuresIsCompleted(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');

        $this->complete($systemBackup);

        $this->assertSame(SystemBackupStatus::Completed, $systemBackup->status());
        $this->assertSame([], $systemBackup->failures());
        $this->assertNull($systemBackup->error());
    }

    public function testFailuresAreCappedAtTheMaximum(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $spySubscriber = new SpyDomainEventSubscriber();

        $this->complete($systemBackup, failures: array_map(
            static fn(int $index): BackupFailure => new BackupFailure(sprintf('file-%d', $index), 'error'),
            range(1, 150),
        ));

        $event = $spySubscriber->lastEvent();

        $this->assertCount(SystemBackup::MAX_FAILURES, $systemBackup->failures());
        $this->assertInstanceOf(SystemBackupCompleted::class, $event);
        $this->assertCount(SystemBackup::MAX_FAILURES, $event->payload()['failures']);
    }

    public function testLongSubjectAndMessageAreTruncated(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');

        $this->complete($systemBackup, failures: [new BackupFailure(str_repeat('s', 2000), str_repeat('m', 1200))]);

        $failure = $systemBackup->failures()[0];

        $this->assertSame(1024, mb_strlen($failure->subject()));
        $this->assertSame(1000, mb_strlen($failure->message()));
    }

    public function testFailStoresAllTheFailures(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');

        $systemBackup->fail('boom', [new BackupFailure('secrets', 'missing'), new BackupFailure('database', 'boom')], 0, 0, 0, 0, $this->now);

        $this->assertSame(SystemBackupStatus::Failed, $systemBackup->status());
        $this->assertSame('boom', $systemBackup->error());
        $this->assertCount(2, $systemBackup->failures());
        $this->assertSame('database', $systemBackup->failures()[1]->subject());
    }

    public function testPurgeFailureAddsAPurgeFailure(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $this->complete($systemBackup, filesFailed: 1, failures: [new BackupFailure('var/uploads/a.pdf', 'unreadable')]);

        $systemBackup->reportPurgeFailure('timeout');

        $failures = $systemBackup->failures();

        $this->assertCount(2, $failures);
        $this->assertSame(2, $failures[1]->position());
        $this->assertSame('purge', $failures[1]->subject());
        $this->assertSame('timeout', $failures[1]->message());
        $this->assertSame('var/uploads/a.pdf: unreadable', $systemBackup->error());
    }

    public function testPurgeFailureIsNotAddedBeyondTheMaximum(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $this->complete($systemBackup, failures: array_map(
            static fn(int $index): BackupFailure => new BackupFailure(sprintf('file-%d', $index), 'error'),
            range(1, SystemBackup::MAX_FAILURES),
        ));

        $systemBackup->reportPurgeFailure('timeout');

        $this->assertCount(SystemBackup::MAX_FAILURES, $systemBackup->failures());
        $this->assertNotContains('purge', array_map(static fn(SystemBackupFailure $failure): string => $failure->subject(), $systemBackup->failures()));
    }

    public function testRecordPurgeStoresTheCounters(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $this->complete($systemBackup);
        $spySubscriber = new SpyDomainEventSubscriber();

        $systemBackup->recordPurge(1, 2);

        $this->assertSame(1, $systemBackup->dumpsPurged());
        $this->assertSame(2, $systemBackup->filesPurged());

        $event = $spySubscriber->lastEvent();

        $this->assertInstanceOf(SystemBackupPurgeFinished::class, $event);
        $this->assertSame(1, $event->dumpsPurged());
        $this->assertSame(2, $event->filesPurged());
    }

    public function testRecordPurgeWhileRunningFails(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');

        $this->expectException(\DomainException::class);

        $systemBackup->recordPurge(1, 0);
    }

    public function testRecordPurgeWithNegativeCountersFails(): void
    {
        $systemBackup = SystemBackup::start(SystemBackupId::generate(), $this->now, 'local', '/backups/system');
        $this->complete($systemBackup);

        $this->expectException(\DomainException::class);

        $systemBackup->recordPurge(-1, 0);
    }

    /**
     * @param list<BackupFailure> $failures
     */
    private function complete(SystemBackup $systemBackup, int $filesFailed = 0, array $failures = []): void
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
            failures: $failures,
            finishedAt: $this->now->modify('+5 minutes'),
        );
    }
}
