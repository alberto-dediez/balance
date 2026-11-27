<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Download;

class GetSignedDocumentsRequest
{
    public function __construct(
        public string $tokenPlainValue,
    ) {}
}
