<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\SignatureEnvelope;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;

trait GetSignatureEnvelopeFromIdTrait
{
    private function getSignatureEnvelopeFromId(string $signatureEnvelopeId, SignatureEnvelopeRepository $repository): SignatureEnvelope
    {
        $signatureEnvelope = $repository->find(new SignatureEnvelopeId($signatureEnvelopeId));

        if (null === $signatureEnvelope) {
            throw $this->createNotFoundException('Solicitud de firma no encontrada');
        }

        return $signatureEnvelope;
    }
}
