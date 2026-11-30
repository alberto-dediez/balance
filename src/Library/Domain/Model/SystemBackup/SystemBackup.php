<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Model\AggregateRoot;

class SystemBackup implements \Stringable
{
    use AggregateRoot;

    private const int MAX_ERROR_LENGTH = 1000;

    /** @param DomainEvent[] $events */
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
        array $events = [],
    ) {
        $this->events = $events;
    }

    public static function start(SystemBackupId $id, \DateTimeImmutable $startedAt): self
    {
        $systemBackup = new self($id, startedAt: $startedAt);

        $systemBackup->recordApplyAndPublish(new SystemBackupStarted(
            systemBackupId: $id,
            startedAt: $startedAt,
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

    public function complete(
        string $dumpPath,
        int $dumpSize,
        string $dumpChecksum,
        ?string $secretsPath,
        int $filesCopied,
        int $filesUnchanged,
        int $filesRemoved,
        int $filesFailed,
        ?string $error,
        \DateTimeImmutable $finishedAt,
    ): void {
        $this->assertRunning();

        $error = null === $error ? null : self::truncate($error);

        $this->recordApplyAndPublish(new SystemBackupCompleted(
            systemBackupId: $this->id,
            status: $filesFailed > 0 || null !== $error ? SystemBackupStatus::CompletedWithErrors : SystemBackupStatus::Completed,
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
        ));
    }

    public function fail(
        string $error,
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

    public function applySystemBackupStarted(SystemBackupStarted $event): void
    {
        $this->status = SystemBackupStatus::Running;
        $this->startedAt = $event->startedAt();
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
    }

    public function applySystemBackupDumpPurged(SystemBackupDumpPurged $event): void
    {
        $this->dumpPurgedAt = $event->purgedAt();
    }

    public function applySystemBackupPurgeFailed(SystemBackupPurgeFailed $event): void
    {
        $this->status = SystemBackupStatus::CompletedWithErrors;
        $this->error ??= $event->error();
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

    private static function truncate(string $error): string
    {
        return mb_substr($error, 0, self::MAX_ERROR_LENGTH);
    }
}
