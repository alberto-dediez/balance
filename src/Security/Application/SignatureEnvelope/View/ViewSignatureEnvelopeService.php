<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\View;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\Token;

class ViewSignatureEnvelopeService
{
    public function __construct(
        private SignatureEnvelopeRepository $repository,
        private ImpersonationGuard $impersonationGuard,
        #[\SensitiveParameter]
        private string $appSecret = '',
    ) {}

    public function __invoke(ViewSignatureEnvelopeRequest $request): ViewSignatureEnvelopeResponse
    {
        $this->impersonationGuard->denySigningWhileImpersonating();

        $tokenHash = Token::hashFor($request->tokenPlainValue, $this->appSecret);
        $envelope = $this->repository->findByToken($tokenHash);
        $signer = $envelope?->signerByTokenHash($tokenHash);

        if (null === $envelope || null === $signer) {
            throw new SignatureTokenInvalidException();
        }

        if ($signer->isSigned()) {
            return new ViewSignatureEnvelopeResponse(envelope: $envelope, signer: $signer, alreadySigned: true);
        }

        if (!$envelope->isActive()
            || $envelope->expiresAt() < new \DateTimeImmutable('NOW')
            || $envelope->currentSigner()?->position() !== $signer->position()) {
            throw new SignatureTokenInvalidException();
        }

        $envelope->recordView($tokenHash, $request->context);

        $this->repository->add($envelope);

        return new ViewSignatureEnvelopeResponse(envelope: $envelope, signer: $signer);
    }
}
