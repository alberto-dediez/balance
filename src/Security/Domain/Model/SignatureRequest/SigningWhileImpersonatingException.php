<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureRequest;

final class SigningWhileImpersonatingException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('No se puede firmar mientras se suplanta a otro usuario o cuenta.');
    }
}
