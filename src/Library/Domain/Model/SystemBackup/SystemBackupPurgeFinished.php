<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Library\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SystemBackupPurgeFinished extends DomainEvent
{
    protected static string $eventName = 'systemBackupPurgeFinished';

    public function __construct(
        private readonly SystemBackupId $systemBackupId,
        private readonly int $dumpsPurged,
        private readonly int $filesPurged,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function systemBackupId(): SystemBackupId
    {
        return $this->systemBackupId;
    }

    public function dumpsPurged(): int
    {
        return $this->dumpsPurged;
    }

    public function filesPurged(): int
    {
        return $this->filesPurged;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->systemBackupId;
    }

    /**
     * @return array{systemBackupId: string, dumpsPurged: int, filesPurged: int}
     */
    public function payload(): array
    {
        return [
            'systemBackupId' => (string) $this->systemBackupId,
            'dumpsPurged' => $this->dumpsPurged,
            'filesPurged' => $this->filesPurged,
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
        return new SystemBackupPurgeFinished(
            systemBackupId: new SystemBackupId($payload['systemBackupId'] ?? ''),
            dumpsPurged: $payload['dumpsPurged'] ?? 0,
            filesPurged: $payload['filesPurged'] ?? 0,
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
