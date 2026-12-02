<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Persistence\InMemory\Repository;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeFilter;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'test')]
class InMemorySignatureEnvelopeRepository implements SignatureEnvelopeRepository
{
    /** @param array<string, SignatureEnvelope> $signatureEnvelopes */
    public function __construct(
        private array $signatureEnvelopes = [],
    ) {}

    public function add(SignatureEnvelope $signatureEnvelope): void
    {
        $this->signatureEnvelopes[(string) $signatureEnvelope->id()] = $signatureEnvelope;
    }

    public function find(SignatureEnvelopeId $signatureEnvelopeId): ?SignatureEnvelope
    {
        return $this->signatureEnvelopes[(string) $signatureEnvelopeId] ?? null;
    }

    public function findByToken(string $tokenHash): ?SignatureEnvelope
    {
        foreach ($this->signatureEnvelopes as $signatureEnvelope) {
            if (null !== $signatureEnvelope->signerByTokenHash($tokenHash)) {
                return $signatureEnvelope;
            }
        }

        return null;
    }

    public function findByDownloadToken(string $tokenHash): ?SignatureEnvelope
    {
        foreach ($this->signatureEnvelopes as $signatureEnvelope) {
            if (null !== $signatureEnvelope->signerByDownloadTokenHash($tokenHash)) {
                return $signatureEnvelope;
            }
        }

        return null;
    }

    /** @return array<int, SignatureEnvelope> */
    public function findByFilter(SignatureEnvelopeFilter $filter): array
    {
        $results = [];
        $offset = $filter->page * $filter->limit;

        foreach ($this->signatureEnvelopes as $signatureEnvelope) {
            if (null !== $filter->accountId && (null === $signatureEnvelope->accountId() || !$filter->accountId->equals($signatureEnvelope->accountId()))) {
                continue;
            }

            if (null !== $filter->status && $filter->status !== $signatureEnvelope->status()) {
                continue;
            }

            if ($offset > 0) {
                --$offset;

                continue;
            }

            if ($filter->limit > 0 && count($results) >= $filter->limit) {
                continue;
            }

            $results[] = $signatureEnvelope;
        }

        return $results;
    }

    public function totalResultsByFilter(SignatureEnvelopeFilter $filter): int
    {
        $clonedFilter = clone $filter;
        $clonedFilter->limit = 0;
        $clonedFilter->page = 0;

        return count($this->findByFilter($clonedFilter));
    }

    /** @return array<SignatureEnvelope> */
    public function findExpired(\DateTimeImmutable $now): array
    {
        return array_values(array_filter(
            $this->signatureEnvelopes,
            static fn(SignatureEnvelope $signatureEnvelope): bool => $signatureEnvelope->isActive() && $signatureEnvelope->expiresAt() < $now,
        ));
    }
}
