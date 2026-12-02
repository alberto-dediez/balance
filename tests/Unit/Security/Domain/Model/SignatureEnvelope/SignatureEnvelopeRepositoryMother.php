<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemorySignatureEnvelopeRepository;

class SignatureEnvelopeRepositoryMother
{
    public static function inMemory(): InMemorySignatureEnvelopeRepository
    {
        return new InMemorySignatureEnvelopeRepository();
    }
}
