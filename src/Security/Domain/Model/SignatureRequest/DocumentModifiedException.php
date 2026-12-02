<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureRequest;

class DocumentModifiedException extends \RuntimeException
{
    public function __construct(SignatureRequestId $id)
    {
        parent::__construct(sprintf('El documento de la solicitud de firma %s ha sido modificado desde que se registró.', (string) $id), 409);
    }
}
