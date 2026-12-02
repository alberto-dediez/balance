<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

class SignerAlreadySignedException extends \RuntimeException
{
    public function __construct(SignatureEnvelopeId $id, int $position)
    {
        parent::__construct(sprintf('El firmante %d de la solicitud %s ya ha firmado.', $position, (string) $id), 409);
    }
}
