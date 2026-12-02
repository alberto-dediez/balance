<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

class EnvelopeVerification
{
    /**
     * @param array<int, bool>  $signatureResults
     * @param array<int, ?bool> $signatureTimestamps
     */
    public function __construct(
        private readonly bool $documentValid,
        private readonly array $signatureResults = [],
        private readonly ?bool $auditTrailValid = null,
        private readonly array $signatureTimestamps = [],
        private readonly ?bool $auditTrailTimestamp = null,
    ) {}

    public function documentValid(): bool
    {
        return $this->documentValid;
    }

    /** @return array<int, bool> */
    public function signatureResults(): array
    {
        return $this->signatureResults;
    }

    public function auditTrailValid(): ?bool
    {
        return $this->auditTrailValid;
    }

    /** @return array<int, ?bool> */
    public function signatureTimestamps(): array
    {
        return $this->signatureTimestamps;
    }

    public function auditTrailTimestamp(): ?bool
    {
        return $this->auditTrailTimestamp;
    }

    public function isValid(): bool
    {
        if (!$this->documentValid || false === $this->auditTrailValid || false === $this->auditTrailTimestamp) {
            return false;
        }

        if (in_array(false, $this->signatureResults, true)) {
            return false;
        }

        return !in_array(false, $this->signatureTimestamps, true);
    }

    public function hasAllTimestamps(): bool
    {
        if (in_array(null, $this->signatureTimestamps, true)) {
            return false;
        }

        if (in_array(false, $this->signatureTimestamps, true)) {
            return false;
        }

        return null === $this->auditTrailValid || true === $this->auditTrailTimestamp;
    }
}
