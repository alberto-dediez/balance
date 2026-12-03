<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\Account;

use App\CarbonFootprint\Domain\Model\EmissionFactorGroup\EmissionFactorGroupId;
use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class AccountRegistered extends DomainEvent
{
    protected static string $eventName = 'accountRegistered';

    public function __construct(
        private readonly AccountId $accountId,
        private readonly string $name,
        private readonly bool $active,
        private readonly ?EmissionFactorGroupId $emissionFactorGroupId = null,
        private readonly bool $consultant = false,
        private readonly bool $distributor = false,
        private readonly ?AccountType $type = null,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function accountId(): AccountId
    {
        return $this->accountId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function active(): bool
    {
        return $this->active;
    }

    public function emissionFactorGroupId(): ?EmissionFactorGroupId
    {
        return $this->emissionFactorGroupId;
    }

    public function consultant(): bool
    {
        return $this->consultant;
    }

    public function distributor(): bool
    {
        return $this->distributor;
    }

    public function type(): AccountType
    {
        return $this->type ?? AccountType::fromFlags(['consultant' => $this->consultant, 'distributor' => $this->distributor]);
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->accountId;
    }

    public function payload(): array
    {
        return [
            'accountId' => (string) $this->accountId,
            'name' => $this->name,
            'active' => $this->active,
            'emissionFactorGroupId' => $this->emissionFactorGroupId instanceof EmissionFactorGroupId ? (string) $this->emissionFactorGroupId : null,
            'consultant' => $this->consultant,
            'distributor' => $this->distributor,
            'type' => $this->type?->value,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new AccountRegistered(
            accountId: new AccountId($payload['accountId']),
            name: $payload['name'],
            active: $payload['active'],
            emissionFactorGroupId: null !== ($payload['emissionFactorGroupId'] ?? null) ? new EmissionFactorGroupId($payload['emissionFactorGroupId']) : null,
            consultant: (bool) ($payload['consultant'] ?? false),
            distributor: (bool) ($payload['distributor'] ?? false),
            type: isset($payload['type']) ? AccountType::from($payload['type']) : null,
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
