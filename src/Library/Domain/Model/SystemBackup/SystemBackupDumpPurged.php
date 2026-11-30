<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Library\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SystemBackupDumpPurged extends DomainEvent
{
    protected static string $eventName = 'systemBackupDumpPurged';

    public function __construct(
        private readonly SystemBackupId $systemBackupId,
        private readonly \DateTimeImmutable $purgedAt,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function systemBackupId(): SystemBackupId
    {
        return $this->systemBackupId;
    }

    public function purgedAt(): \DateTimeImmutable
    {
        return $this->purgedAt;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->systemBackupId;
    }

    /**
     * @return array{systemBackupId: string, purgedAt: string}
     */
    public function payload(): array
    {
        return [
            'systemBackupId' => (string) $this->systemBackupId,
            'purgedAt' => $this->purgedAt->format(\DateTimeInterface::ATOM),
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
        return new SystemBackupDumpPurged(
            systemBackupId: new SystemBackupId($payload['systemBackupId'] ?? ''),
            purgedAt: new \DateTimeImmutable($payload['purgedAt'] ?? 'NOW'),
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
