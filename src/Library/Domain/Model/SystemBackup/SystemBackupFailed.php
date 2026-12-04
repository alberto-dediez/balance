<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Library\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SystemBackupFailed extends DomainEvent
{
    protected static string $eventName = 'systemBackupFailed';

    /**
     * @param list<array{subject: string, message: string}> $failures
     */
    public function __construct(
        private readonly SystemBackupId $systemBackupId,
        private readonly string $error,
        private readonly int $filesCopied,
        private readonly int $filesUnchanged,
        private readonly int $filesRemoved,
        private readonly int $filesFailed,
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

    public function error(): string
    {
        return $this->error;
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
     * @return array{systemBackupId: string, error: string, filesCopied: int, filesUnchanged: int, filesRemoved: int, filesFailed: int, finishedAt: string, failures: list<array{subject: string, message: string}>}
     */
    public function payload(): array
    {
        return [
            'systemBackupId' => (string) $this->systemBackupId,
            'error' => $this->error,
            'filesCopied' => $this->filesCopied,
            'filesUnchanged' => $this->filesUnchanged,
            'filesRemoved' => $this->filesRemoved,
            'filesFailed' => $this->filesFailed,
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
        return new SystemBackupFailed(
            systemBackupId: new SystemBackupId($payload['systemBackupId'] ?? ''),
            error: $payload['error'] ?? '',
            filesCopied: $payload['filesCopied'] ?? 0,
            filesUnchanged: $payload['filesUnchanged'] ?? 0,
            filesRemoved: $payload['filesRemoved'] ?? 0,
            filesFailed: $payload['filesFailed'] ?? 0,
            finishedAt: new \DateTimeImmutable($payload['finishedAt'] ?? 'NOW'),
            failures: $payload['failures'] ?? [],
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
