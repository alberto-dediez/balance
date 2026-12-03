<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\SendOtp;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\Signature\OtpChannelResolver;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\Token;

class SendEnvelopeOtpService
{
    public function __construct(
        private SignatureEnvelopeRepository $repository,
        private OtpChannelResolver $channelResolver,
        private ImpersonationGuard $impersonationGuard,
        #[\SensitiveParameter]
        private string $appSecret = '',
    ) {}

    public function __invoke(SendEnvelopeOtpRequest $request): SendEnvelopeOtpResponse
    {
        $this->impersonationGuard->denySigningWhileImpersonating();

        $tokenHash = Token::hashFor($request->tokenPlainValue, $this->appSecret);
        $envelope = $this->repository->findByToken($tokenHash);
        $signer = $envelope?->signerByTokenHash($tokenHash);

        if (null === $envelope || null === $signer) {
            throw new SignatureTokenInvalidException();
        }

        $channel = $this->channelResolver->channel($signer->signer());
        $maskedDestination = $this->channelResolver->maskedDestination($channel, $signer->signer());

        if ($signer->isSigned() || !$envelope->otpRequired()) {
            return new SendEnvelopeOtpResponse(
                notificationChannel: $channel,
                maskedDestination: $maskedDestination,
                alreadyVerified: true,
            );
        }

        if (!$envelope->isActive()
            || $envelope->expiresAt() < new \DateTimeImmutable('NOW')
            || $envelope->currentSigner()?->position() !== $signer->position()) {
            throw new SignatureTokenInvalidException();
        }

        $existingChallenge = $signer->otpChallenge();
        $needsNew = null === $existingChallenge
            || null === $existingChallenge->codeHash()
            || $existingChallenge->isExpired()
            || $existingChallenge->isLocked()
            || $existingChallenge->isVerified();

        if ($needsNew) {
            $envelope->sendOtp($tokenHash, OtpChallenge::generate($this->appSecret), $channel, $request->context);
            $this->repository->add($envelope);
        }

        return new SendEnvelopeOtpResponse(
            notificationChannel: $channel,
            maskedDestination: $maskedDestination,
            alreadyVerified: false,
        );
    }
}
