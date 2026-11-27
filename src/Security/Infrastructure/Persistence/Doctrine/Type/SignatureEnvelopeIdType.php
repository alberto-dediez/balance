<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Persistence\Doctrine\Type;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Shared\Domain\Model\AggregateRootId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AggregateRootIdTypeTrait;
use Doctrine\DBAL\Types\Type;

class SignatureEnvelopeIdType extends Type
{
    use AggregateRootIdTypeTrait;

    public function getName(): string
    {
        return 'signature_envelope_id';
    }

    /** @return class-string<AggregateRootId> */
    public function getClassName(): string
    {
        return SignatureEnvelopeId::class;
    }
}
