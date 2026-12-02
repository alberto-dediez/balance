<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

interface SignatureEnvelopeRepository
{
    public function add(SignatureEnvelope $signatureEnvelope): void;

    public function find(SignatureEnvelopeId $signatureEnvelopeId): ?SignatureEnvelope;

    public function findByToken(string $tokenHash): ?SignatureEnvelope;

    /** @return array<SignatureEnvelope> */
    public function findByFilter(SignatureEnvelopeFilter $filter): array;

    public function totalResultsByFilter(SignatureEnvelopeFilter $filter): int;

    public function findByDownloadToken(string $tokenHash): ?SignatureEnvelope;

    /** @return array<SignatureEnvelope> */
    public function findExpired(\DateTimeImmutable $now): array;
}
