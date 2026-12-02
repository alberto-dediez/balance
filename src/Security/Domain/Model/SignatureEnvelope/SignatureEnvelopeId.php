<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Shared\Domain\Model\AggregateRootId;
use App\Shared\Domain\Model\AggregateRootIdTrait;

class SignatureEnvelopeId implements AggregateRootId
{
    use AggregateRootIdTrait;
}
