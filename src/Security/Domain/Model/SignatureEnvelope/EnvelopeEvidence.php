<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

class EnvelopeEvidence
{
    public function __construct(
        private SignatureEnvelope $envelope,
        private ?int $signerPosition,
        private EnvelopeEvidenceType $type,
        private \DateTimeImmutable $occurredAt,
        private ?string $ip = null,
        private ?string $userAgent = null,
        private ?string $detail = null,
        private ?int $id = null,
    ) {}

    public function id(): ?int
    {
        return $this->id;
    }

    public function envelope(): SignatureEnvelope
    {
        return $this->envelope;
    }

    public function signerPosition(): ?int
    {
        return $this->signerPosition;
    }

    public function type(): EnvelopeEvidenceType
    {
        return $this->type;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function ip(): ?string
    {
        return $this->ip;
    }

    public function userAgent(): ?string
    {
        return $this->userAgent;
    }

    public function detail(): ?string
    {
        return $this->detail;
    }
}
