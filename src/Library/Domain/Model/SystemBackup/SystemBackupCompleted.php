<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Library\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SystemBackupCompleted extends DomainEvent
{
    protected static string $eventName = 'systemBackupCompleted';

    /**
     * @param list<array{subject: string, message: string}> $failures
     */
    public function __construct(
        private readonly SystemBackupId $systemBackupId,
        private readonly SystemBackupStatus $status,
        private readonly string $dumpPath,
        private readonly int $dumpSize,
        private readonly string $dumpChecksum,
        private readonly ?string $secretsPath,
        private readonly int $filesCopied,
        private readonly int $filesUnchanged,
        private readonly int $filesRemoved,
        private readonly int $filesFailed,
        private readonly ?string $error,
        private readonly \DateTimeImmutable $finishedAt,
        private readonly array $failures,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function systemBackupId(): SystemBackupId
    {
        return $this->systemBackupId;
    }

    public function status(): SystemBackupStatus
    {
        return $this->status;
    }

    public function dumpPath(): string
    {
        return $this->dumpPath;
    }

    public function dumpSize(): int
    {
        return $this->dumpSize;
    }

    public function dumpChecksum(): string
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

    /**
     * @return list<array{subject: string, message: string}>
     */
    public function failures(): array
    {
        return $this->failures;
    }

    public function finishedAt(): \DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->systemBackupId;
    }

    /**
     * @return array{systemBackupId: string, status: string, dumpPath: string, dumpSize: int, dumpChecksum: string, secretsPath: ?string, filesCopied: int, filesUnchanged: int, filesRemoved: int, filesFailed: int, error: ?string, finishedAt: string, failures: list<array{subject: string, message: string}>}
     */
    public function payload(): array
    {
        return [
            'systemBackupId' => (string) $this->systemBackupId,
            'status' => $this->status->value,
            'dumpPath' => $this->dumpPath,
            'dumpSize' => $this->dumpSize,
            'dumpChecksum' => $this->dumpChecksum,
            'secretsPath' => $this->secretsPath,
            'filesCopied' => $this->filesCopied,
            'filesUnchanged' => $this->filesUnchanged,
            'filesRemoved' => $this->filesRemoved,
            'filesFailed' => $this->filesFailed,
            'error' => $this->error,
            'finishedAt' => $this->finishedAt->format(\DateTimeInterface::ATOM),
            'failures' => $this->failures,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SystemBackupCompleted(
            systemBackupId: new SystemBackupId($payload['systemBackupId'] ?? ''),
            status: SystemBackupStatus::tryFrom($payload['status'] ?? '') ?? SystemBackupStatus::Completed,
            dumpPath: $payload['dumpPath'] ?? '',
            dumpSize: $payload['dumpSize'] ?? 0,
            dumpChecksum: $payload['dumpChecksum'] ?? '',
            secretsPath: $payload['secretsPath'] ?? null,
            filesCopied: $payload['filesCopied'] ?? 0,
            filesUnchanged: $payload['filesUnchanged'] ?? 0,
            filesRemoved: $payload['filesRemoved'] ?? 0,
            filesFailed: $payload['filesFailed'] ?? 0,
            error: $payload['error'] ?? null,
            finishedAt: new \DateTimeImmutable($payload['finishedAt'] ?? 'NOW'),
            failures: $payload['failures'] ?? [],
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
