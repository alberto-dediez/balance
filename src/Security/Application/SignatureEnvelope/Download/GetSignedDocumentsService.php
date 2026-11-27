<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Download;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\Token;

class GetSignedDocumentsService
{
    public function __construct(
        private SignatureEnvelopeRepository $repository,
        #[\SensitiveParameter]
        private string $appSecret = '',
    ) {}

    public function __invoke(GetSignedDocumentsRequest $request): GetSignedDocumentsResponse
    {
        $tokenHash = Token::hashFor($request->tokenPlainValue, $this->appSecret);
        $envelope = $this->repository->findByDownloadToken($tokenHash);
        $signer = $envelope?->signerByDownloadTokenHash($tokenHash);

        if (null === $envelope || null === $signer || !$envelope->isSigned()) {
            throw new SignatureTokenInvalidException();
        }

        return new GetSignedDocumentsResponse(envelope: $envelope, signer: $signer);
    }
}
