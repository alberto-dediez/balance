<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Model\AggregateRoot;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

class SystemBackup implements \Stringable
{
    use AggregateRoot;

    public const int MAX_FAILURES = 100;

    private const int MAX_ERROR_LENGTH = 1000;

    private const int MAX_SUBJECT_LENGTH = 1024;

    private const int MAX_STORAGE_DRIVER_LENGTH = 20;

    private const int MAX_STORAGE_LOCATION_LENGTH = 512;

    /**
     * @param Collection<int, SystemBackupFailure> $failures
     * @param DomainEvent[]                        $events
     */
    public function __construct(
        private SystemBackupId $id,
        private SystemBackupStatus $status = SystemBackupStatus::Running,
        private \DateTimeImmutable $startedAt = new \DateTimeImmutable('NOW'),
        private ?\DateTimeImmutable $finishedAt = null,
        private ?string $dumpPath = null,
        private int|string|null $dumpSize = null,
        private ?string $dumpChecksum = null,
        private ?string $secretsPath = null,
        private int $filesCopied = 0,
        private int $filesUnchanged = 0,
        private int $filesRemoved = 0,
        private int $filesFailed = 0,
        private ?string $error = null,
        private ?\DateTimeImmutable $dumpPurgedAt = null,
        private ?string $storageDriver = null,
        private ?string $storageLocation = null,
        private int $dumpsPurged = 0,
        private int $filesPurged = 0,
        private Collection $failures = new ArrayCollection(),
        array $events = [],
    ) {
        $this->events = $events;
    }

    public static function start(SystemBackupId $id, \DateTimeImmutable $startedAt, string $storageDriver, string $storageLocation): self
    {
        $systemBackup = new self($id, startedAt: $startedAt);

        $systemBackup->recordApplyAndPublish(new SystemBackupStarted(
            systemBackupId: $id,
            startedAt: $startedAt,
            storageDriver: mb_substr($storageDriver, 0, self::MAX_STORAGE_DRIVER_LENGTH),
            storageLocation: mb_substr($storageLocation, 0, self::MAX_STORAGE_LOCATION_LENGTH),
        ));

        return $systemBackup;
    }

    public function id(): SystemBackupId
    {
        return $this->id;
    }

    public function status(): SystemBackupStatus
    {
        return $this->status;
    }

    public function startedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function finishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function dumpPath(): ?string
    {
        return $this->dumpPath;
    }

    public function dumpSize(): ?int
    {
        return null === $this->dumpSize ? null : (int) $this->dumpSize;
    }

    public function dumpChecksum(): ?string
    {
        return $this->dumpChecksum;
    }

    public function secretsPath(): ?string
    {
        return $this->secretsPath;
    }

    public function filesCopied(): int
    {
        return $this->filesCopied;
    }

    public function filesUnchanged(): int
    {
        return $this->filesUnchanged;
    }

    public function filesRemoved(): int
    {
        return $this->filesRemoved;
    }

    public function filesFailed(): int
    {
        return $this->filesFailed;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function dumpPurgedAt(): ?\DateTimeImmutable
    {
        return $this->dumpPurgedAt;
    }

    public function storageDriver(): ?string
    {
        return $this->storageDriver;
    }

    public function storageLocation(): ?string
    {
        return $this->storageLocation;
    }

    public function dumpsPurged(): int
    {
        return $this->dumpsPurged;
    }

    public function filesPurged(): int
    {
        return $this->filesPurged;
    }

    /** @return list<SystemBackupFailure> */
    public function failures(): array
    {
        $failures = array_values($this->failures->toArray());

        usort($failures, static fn(SystemBackupFailure $a, SystemBackupFailure $b): int => $a->position() <=> $b->position());

        return $failures;
    }

    public function hasDump(): bool
    {
        return null !== $this->dumpPath && null === $this->dumpPurgedAt;
    }

    public function isSuccessful(): bool
    {
        return in_array($this->status, [SystemBackupStatus::Completed, SystemBackupStatus::CompletedWithErrors], true);
    }

    public function duration(): ?int
    {
        if (null === $this->finishedAt) {
            return null;
        }

        return $this->finishedAt->getTimestamp() - $this->startedAt->getTimestamp();
    }

    /**
     * @param list<BackupFailure> $failures
     */
    public function complete(
        string $dumpPath,
        int $dumpSize,
        string $dumpChecksum,
        ?string $secretsPath,
        int $filesCopied,
        int $filesUnchanged,
        int $filesRemoved,
        int $filesFailed,
        array $failures,
        \DateTimeImmutable $finishedAt,
    ): void {
        $this->assertRunning();

        $error = [] === $failures ? null : self::truncate((string) $failures[0]);

        $this->recordApplyAndPublish(new SystemBackupCompleted(
            systemBackupId: $this->id,
            status: $filesFailed > 0 || [] !== $failures ? SystemBackupStatus::CompletedWithErrors : SystemBackupStatus::Completed,
            dumpPath: $dumpPath,
            dumpSize: $dumpSize,
            dumpChecksum: $dumpChecksum,
            secretsPath: $secretsPath,
            filesCopied: $filesCopied,
            filesUnchanged: $filesUnchanged,
            filesRemoved: $filesRemoved,
            filesFailed: $filesFailed,
            error: $error,
            finishedAt: $finishedAt,
            failures: self::normalizedFailures($failures),
        ));
    }

    /**
     * @param list<BackupFailure> $failures
     */
    public function fail(
        string $error,
        array $failures,
        int $filesCopied,
        int $filesUnchanged,
        int $filesRemoved,
        int $filesFailed,
        \DateTimeImmutable $finishedAt,
    ): void {
        $this->assertRunning();

        $this->recordApplyAndPublish(new SystemBackupFailed(
            systemBackupId: $this->id,
            error: self::truncate($error),
            filesCopied: $filesCopied,
            filesUnchanged: $filesUnchanged,
            filesRemoved: $filesRemoved,
            filesFailed: $filesFailed,
            finishedAt: $finishedAt,
            failures: self::normalizedFailures($failures),
        ));
    }

    public function markDumpPurged(\DateTimeImmutable $at): void
    {
        if (null === $this->dumpPath) {
            throw new \DomainException(sprintf('System backup "%s" has no database dump', $this->id));
        }

        if (null !== $this->dumpPurgedAt) {
            throw new \DomainException(sprintf('The database dump of system backup "%s" is already purged', $this->id));
        }

        $this->recordApplyAndPublish(new SystemBackupDumpPurged(
            systemBackupId: $this->id,
            purgedAt: $at,
        ));
    }

    public function reportPurgeFailure(string $error): void
    {
        if (!$this->isSuccessful()) {
            throw new \DomainException(sprintf('System backup "%s" cannot report a purge failure with status "%s"', $this->id, $this->status->value));
        }

        $this->recordApplyAndPublish(new SystemBackupPurgeFailed(
            systemBackupId: $this->id,
            error: self::truncate($error),
            alreadyReported: SystemBackupStatus::CompletedWithErrors === $this->status,
        ));
    }

    public function recordPurge(int $dumpsPurged, int $filesPurged): void
    {
        if (SystemBackupStatus::Running === $this->status) {
            throw new \DomainException(sprintf('System backup "%s" cannot record a purge while running', $this->id));
        }

        if ($dumpsPurged < 0 || $filesPurged < 0) {
            throw new \DomainException(sprintf('System backup "%s" cannot record negative purge counters', $this->id));
        }

        $this->recordApplyAndPublish(new SystemBackupPurgeFinished(
            systemBackupId: $this->id,
            dumpsPurged: $dumpsPurged,
            filesPurged: $filesPurged,
        ));
    }

    public function applySystemBackupStarted(SystemBackupStarted $event): void
    {
        $this->status = SystemBackupStatus::Running;
        $this->startedAt = $event->startedAt();
        $this->storageDriver = $event->storageDriver();
        $this->storageLocation = $event->storageLocation();
    }

    public function applySystemBackupCompleted(SystemBackupCompleted $event): void
    {
        $this->status = $event->status();
        $this->dumpPath = $event->dumpPath();
        $this->dumpSize = $event->dumpSize();
        $this->dumpChecksum = $event->dumpChecksum();
        $this->secretsPath = $event->secretsPath();
        $this->filesCopied = $event->filesCopied();
        $this->filesUnchanged = $event->filesUnchanged();
        $this->filesRemoved = $event->filesRemoved();
        $this->filesFailed = $event->filesFailed();
        $this->error = $event->error();
        $this->finishedAt = $event->finishedAt();
        $this->addFailures($event->failures());
    }

    public function applySystemBackupFailed(SystemBackupFailed $event): void
    {
        $this->status = SystemBackupStatus::Failed;
        $this->error = $event->error();
        $this->filesCopied = $event->filesCopied();
        $this->filesUnchanged = $event->filesUnchanged();
        $this->filesRemoved = $event->filesRemoved();
        $this->filesFailed = $event->filesFailed();
        $this->finishedAt = $event->finishedAt();
        $this->addFailures($event->failures());
    }

    public function applySystemBackupDumpPurged(SystemBackupDumpPurged $event): void
    {
        $this->dumpPurgedAt = $event->purgedAt();
    }

    public function applySystemBackupPurgeFailed(SystemBackupPurgeFailed $event): void
    {
        $this->status = SystemBackupStatus::CompletedWithErrors;
        $this->error ??= $event->error();
        $this->addFailures([['subject' => 'purge', 'message' => $event->error()]]);
    }

    public function applySystemBackupPurgeFinished(SystemBackupPurgeFinished $event): void
    {
        $this->dumpsPurged = $event->dumpsPurged();
        $this->filesPurged = $event->filesPurged();
    }

    public function __toString(): string
    {
        return (string) $this->id;
    }

    private function assertRunning(): void
    {
        if (SystemBackupStatus::Running !== $this->status) {
            throw new \DomainException(sprintf('System backup "%s" is not running (status "%s")', $this->id, $this->status->value));
        }
    }

    /**
     * @param list<array{subject: string, message: string}> $failures
     */
    private function addFailures(array $failures): void
    {
        foreach ($failures as $failure) {
            if ($this->failures->count() >= self::MAX_FAILURES) {
                return;
            }

            $this->failures->add(new SystemBackupFailure(
                $this,
                $this->failures->count() + 1,
                $failure['subject'],
                $failure['message'],
            ));
        }
    }

    /**
     * @param list<BackupFailure> $failures
     *
     * @return list<array{subject: string, message: string}>
     */
    private static function normalizedFailures(array $failures): array
    {
        return array_map(
            static fn(BackupFailure $failure): array => [
                'subject' => mb_substr($failure->subject, 0, self::MAX_SUBJECT_LENGTH),
                'message' => self::truncate($failure->message),
            ],
            array_slice($failures, 0, self::MAX_FAILURES),
        );
    }

    private static function truncate(string $error): string
    {
        return mb_substr($error, 0, self::MAX_ERROR_LENGTH);
    }
}
