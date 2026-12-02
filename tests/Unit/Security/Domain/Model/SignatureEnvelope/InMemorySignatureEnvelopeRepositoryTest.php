<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;

class InMemorySignatureEnvelopeRepositoryTest extends SignatureEnvelopeRepositoryTest
{
    protected function createSUT(): SignatureEnvelopeRepository
    {
        return SignatureEnvelopeRepositoryMother::inMemory();
    }
}
