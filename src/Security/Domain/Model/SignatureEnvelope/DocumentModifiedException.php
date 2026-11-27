<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

class DocumentModifiedException extends \RuntimeException
{
    public function __construct(SignatureEnvelopeId $id)
    {
        parent::__construct(sprintf('El documento de la solicitud de firma %s ha sido modificado desde que se registró.', (string) $id), 409);
    }
}
