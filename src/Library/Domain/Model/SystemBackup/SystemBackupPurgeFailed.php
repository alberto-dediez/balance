<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Library\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class SystemBackupPurgeFailed extends DomainEvent
{
    protected static string $eventName = 'systemBackupPurgeFailed';

    public function __construct(
        private readonly SystemBackupId $systemBackupId,
        private readonly string $error,
        private readonly bool $alreadyReported,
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

    public function alreadyReported(): bool
    {
        return $this->alreadyReported;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->systemBackupId;
    }

    /**
     * @return array{systemBackupId: string, error: string, alreadyReported: bool}
     */
    public function payload(): array
    {
        return [
            'systemBackupId' => (string) $this->systemBackupId,
            'error' => $this->error,
            'alreadyReported' => $this->alreadyReported,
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
        return new SystemBackupPurgeFailed(
            systemBackupId: new SystemBackupId($payload['systemBackupId'] ?? ''),
            error: $payload['error'] ?? '',
            alreadyReported: (bool) ($payload['alreadyReported'] ?? false),
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
