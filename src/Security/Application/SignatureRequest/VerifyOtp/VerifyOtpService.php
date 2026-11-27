<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureRequest\VerifyOtp;

use App\Security\Application\Signature\OtpChannelResolver;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestRepository;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestStatus;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\Token;

class VerifyOtpService
{
    public function __construct(
        private SignatureRequestRepository $repository,
        private OtpChannelResolver $channelResolver,
        #[\SensitiveParameter]
        private string $appSecret = '',
    ) {}

    public function __invoke(VerifyOtpRequest $request): VerifyOtpResponse
    {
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
        $verified = $signatureRequest->verifyOtp($request->otpCode, $this->appSecret, $request->signerIp);
        $challenge = $signatureRequest->otpChallenge();

        $this->repository->add($signatureRequest);

        $channel = $this->channelResolver->channel($signer);
        $masked = $this->channelResolver->maskedDestination($channel, $signer);

        return new VerifyOtpResponse(
            verified: $verified,
            locked: $challenge?->isLocked() ?? false,
            attemptsLeft: $challenge?->attemptsLeft() ?? 0,
            notificationChannel: $channel,
            maskedDestination: $masked,
        );
    }
}
