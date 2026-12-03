<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\VerifyOtp;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\Signature\OtpChannelResolver;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\Token;

class VerifyEnvelopeOtpService
{
    public function __construct(
        private SignatureEnvelopeRepository $repository,
        private OtpChannelResolver $channelResolver,
        private ImpersonationGuard $impersonationGuard,
        #[\SensitiveParameter]
        private string $appSecret = '',
    ) {}

    public function __invoke(VerifyEnvelopeOtpRequest $request): VerifyEnvelopeOtpResponse
    {
        $this->impersonationGuard->denySigningWhileImpersonating();

        $tokenHash = Token::hashFor($request->tokenPlainValue, $this->appSecret);
        $envelope = $this->repository->findByToken($tokenHash);
        $signer = $envelope?->signerByTokenHash($tokenHash);

        if (null === $envelope || null === $signer) {
            throw new SignatureTokenInvalidException();
        }

        if ($signer->isSigned()
            || !$envelope->isActive()
            || $envelope->expiresAt() < new \DateTimeImmutable('NOW')
            || $envelope->currentSigner()?->position() !== $signer->position()) {
            throw new SignatureTokenInvalidException();
        }

        $verified = $envelope->verifyOtp($tokenHash, $request->otpCode, $this->appSecret, $request->context);
        $challenge = $signer->otpChallenge();

        $this->repository->add($envelope);

        $channel = $this->channelResolver->channel($signer->signer());

        return new VerifyEnvelopeOtpResponse(
            verified: $verified,
            locked: $challenge?->isLocked() ?? false,
            attemptsLeft: $challenge?->attemptsLeft() ?? 0,
            notificationChannel: $channel,
            maskedDestination: $this->channelResolver->maskedDestination($channel, $signer->signer()),
        );
    }
}
