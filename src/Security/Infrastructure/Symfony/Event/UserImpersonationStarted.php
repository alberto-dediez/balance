<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Event;

use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class UserImpersonationStarted extends InfrastructureEvent
{
    protected static string $eventName = 'userImpersonationStarted';

    public function __construct(
        private readonly UserId $impersonatedUserId,
        private readonly UserId $impersonatorId,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function impersonatedUserId(): UserId
    {
        return $this->impersonatedUserId;
    }

    public function impersonatorId(): UserId
    {
        return $this->impersonatorId;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->impersonatedUserId;
    }

    /** @return array{impersonatedUserId: string, impersonatorId: string} */
    public function payload(): array
    {
        return [
            'impersonatedUserId' => (string) $this->impersonatedUserId,
            'impersonatorId' => (string) $this->impersonatorId,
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
        return new UserImpersonationStarted(
            impersonatedUserId: new UserId($payload['impersonatedUserId'] ?? ''),
            impersonatorId: new UserId($payload['impersonatorId'] ?? ''),
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
