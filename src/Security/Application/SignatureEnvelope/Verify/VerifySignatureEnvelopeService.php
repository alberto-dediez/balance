<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Verify;

use App\Security\Domain\Model\SignatureEnvelope\EnvelopeFileStorage;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeVerification;
use App\Security\Domain\Model\SignatureEnvelope\Seal;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;

class VerifySignatureEnvelopeService
{
    public function __construct(
        private SignatureEnvelopeRepository $repository,
        private EnvelopeFileStorage $fileStorage,
        #[\SensitiveParameter]
        private string $appSecret = '',
    ) {}

    public function __invoke(VerifySignatureEnvelopeRequest $request): VerifySignatureEnvelopeResponse
    {
        $envelope = $this->repository->find($request->signatureEnvelopeId);

        if (null === $envelope) {
            throw new \InvalidArgumentException('Solicitud de firma no encontrada.');
        }

        $signatureTimestamps = [];

        foreach ($envelope->signers() as $signer) {
            if (!$signer->isSigned()) {
                continue;
            }

            $signatureTimestamps[$signer->position()] = $this->timestampResult(
                $signer->timestampSha256(),
                $this->fileStorage->signatureTimestampPath($envelope->id(), $signer->position()),
                $envelope->timestampImprintFor($signer),
            );
        }

        $auditTrailSha256 = $envelope->auditTrail()?->sha256();

        return new VerifySignatureEnvelopeResponse(
            envelope: $envelope,
            verification: new EnvelopeVerification(
                documentValid: $this->fileMatches($envelope->documentToSign()->path(), $envelope->documentToSign()->sha256()),
                signatureResults: $envelope->verifySeals($this->appSecret),
                auditTrailValid: $this->auditTrailValid($envelope),
                signatureTimestamps: $signatureTimestamps,
                auditTrailTimestamp: $envelope->isSigned() && null !== $auditTrailSha256
                    ? $this->timestampResult(
                        $envelope->auditTrailTimestampSha256(),
                        $this->fileStorage->auditTrailTimestampPath($envelope->id()),
                        $auditTrailSha256,
                    )
                    : null,
            ),
        );
    }

    private function auditTrailValid(SignatureEnvelope $envelope): ?bool
    {
        if (!$envelope->isSigned()) {
            return null;
        }

        $auditTrail = $envelope->auditTrail();
        $seal = $envelope->auditTrailSeal();

        if (null === $auditTrail || null === $seal || !$this->fileMatches($auditTrail->path(), $auditTrail->sha256())) {
            return false;
        }

        return (new Seal($seal))->matches($envelope->auditTrailSealPayload($auditTrail->sha256() ?? ''), $this->appSecret);
    }

    private function timestampResult(?string $storedSha256, string $path, string $expectedImprint): ?bool
    {
        if (null === $storedSha256) {
            return null;
        }

        if (!$this->fileMatches($path, $storedSha256)) {
            return false;
        }

        $imprint = hex2bin($expectedImprint);
        $contents = file_get_contents($path);

        return false !== $imprint && '' !== $imprint && false !== $contents && str_contains($contents, $imprint);
    }

    private function fileMatches(?string $path, ?string $sha256): bool
    {
        if (null === $path || null === $sha256 || !is_readable($path)) {
            return false;
        }

        $current = hash_file('sha256', $path);

        return false !== $current && hash_equals($sha256, $current);
    }
}
