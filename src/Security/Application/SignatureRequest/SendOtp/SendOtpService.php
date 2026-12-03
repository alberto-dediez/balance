<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureRequest\SendOtp;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\Signature\OtpChannelResolver;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestRepository;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestStatus;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\Token;

class SendOtpService
{
    public function __construct(
        private SignatureRequestRepository $repository,
        private OtpChannelResolver $channelResolver,
        private ImpersonationGuard $impersonationGuard,
        #[\SensitiveParameter]
        private string $appSecret = '',
    ) {}

    public function __invoke(SendOtpRequest $request): SendOtpResponse
    {
        $this->impersonationGuard->denySigningWhileImpersonating();

        $tokenHash = Token::hashFor($request->tokenPlainValue, $this->appSecret);
        $signatureRequest = $this->repository->findByToken($tokenHash);

        if (null === $signatureRequest || $signatureRequest->isRemoved()) {
            throw new SignatureTokenInvalidException();
        }

        if ($signatureRequest->expiresAt() < new \DateTimeImmutable('NOW')
            || SignatureRequestStatus::Expired === $signatureRequest->status()) {
            throw new SignatureTokenInvalidException();
        }

        $signer = $signatureRequest->signer();
        $otpChannel = $this->channelResolver->channel($signer);

        if (!$signatureRequest->otpRequired()) {
            return new SendOtpResponse(
                signatureRequestId: $signatureRequest->id(),
                notificationChannel: $signer->notificationChannel(),
                maskedDestination: '',
                alreadyVerified: true,
                otpRequired: false,
            );
        }

        if (SignatureRequestStatus::Signed === $signatureRequest->status()) {
            return new SendOtpResponse(
                signatureRequestId: $signatureRequest->id(),
                notificationChannel: $otpChannel,
                maskedDestination: $this->channelResolver->maskedDestination($otpChannel, $signer),
                alreadyVerified: true,
            );
        }

        $existingChallenge = $signatureRequest->otpChallenge();
        $needsNew = null === $existingChallenge
            || $existingChallenge->isExpired()
            || $existingChallenge->isLocked()
            || $existingChallenge->isVerified();

        if ($needsNew) {
            $challenge = OtpChallenge::generate($this->appSecret);
            $signatureRequest->sendOtp($challenge, $otpChannel);
            $this->repository->add($signatureRequest);
        }

        return new SendOtpResponse(
            signatureRequestId: $signatureRequest->id(),
            notificationChannel: $otpChannel,
            maskedDestination: $this->channelResolver->maskedDestination($otpChannel, $signer),
            alreadyVerified: false,
        );
    }
}
