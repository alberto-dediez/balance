<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

class SignatureEnvelopeNotActiveException extends \RuntimeException
{
    public function __construct(SignatureEnvelopeId $id)
    {
        parent::__construct(sprintf('La solicitud de firma %s no está en curso.', (string) $id), 409);
    }
}
