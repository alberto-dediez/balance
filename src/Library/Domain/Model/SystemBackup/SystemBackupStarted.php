<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Library\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SystemBackupStarted extends DomainEvent
{
    protected static string $eventName = 'systemBackupStarted';

    public function __construct(
        private readonly SystemBackupId $systemBackupId,
        private readonly \DateTimeImmutable $startedAt,
        private readonly ?string $storageDriver,
        private readonly ?string $storageLocation,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function systemBackupId(): SystemBackupId
    {
        return $this->systemBackupId;
    }

    public function startedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function storageDriver(): ?string
    {
        return $this->storageDriver;
    }

    public function storageLocation(): ?string
    {
        return $this->storageLocation;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->systemBackupId;
    }

    /**
     * @return array{systemBackupId: string, startedAt: string, storageDriver: ?string, storageLocation: ?string}
     */
    public function payload(): array
    {
        return [
            'systemBackupId' => (string) $this->systemBackupId,
            'startedAt' => $this->startedAt->format(\DateTimeInterface::ATOM),
            'storageDriver' => $this->storageDriver,
            'storageLocation' => $this->storageLocation,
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
        return new SystemBackupStarted(
            systemBackupId: new SystemBackupId($payload['systemBackupId'] ?? ''),
            startedAt: new \DateTimeImmutable($payload['startedAt'] ?? 'NOW'),
            storageDriver: $payload['storageDriver'] ?? null,
            storageLocation: $payload['storageLocation'] ?? null,
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
