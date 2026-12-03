<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Register;

use App\Security\Application\Action as SecurityAction;
use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\SignatureEnvelope\SignatureEnvelopeAuthorizer;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Security\Domain\Model\SignatureRequest\SmsChannelNotEnabledException;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Security\Domain\Model\SignatureRequest\WhatsAppChannelNotEnabledException;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;

class RegisterSignatureEnvelopeService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    public function __construct(
        private SignatureEnvelopeRepository $repository,
        private SignatureEnvelopeAuthorizer $authorizer,
        private ImpersonationGuard $impersonationGuard,
        #[\SensitiveParameter]
        private string $appSecret = '',
        private bool $smsEnabled = false,
        private bool $whatsappEnabled = false,
    ) {}

    public function __invoke(RegisterSignatureEnvelopeRequest $request, User $user): RegisterSignatureEnvelopeResponse
    {
        $id = SignatureEnvelopeId::generate();

        $subject = new SignatureEnvelope(id: $id);

        $this->authorizer->denyUnlessCanDoThat($subject, SecurityAction::Register, $user);
        $this->impersonationGuard->denyWhileImpersonatingUser($subject, SecurityAction::Register);

        foreach ($request->signers as $signer) {
            if (!$this->smsEnabled && NotificationChannel::Sms === $signer->notificationChannel) {
                throw new SmsChannelNotEnabledException();
            }

            if (!$this->whatsappEnabled && NotificationChannel::Whatsapp === $signer->notificationChannel) {
                throw new WhatsAppChannelNotEnabledException();
            }
        }

        $token = Token::generate($this->appSecret);
        $documentToSign = DocumentReference::fromPath($request->documentToSignPath);
        $signers = array_map(
            static fn(RegisterEnvelopeSignerRequest $signer): Signer => new Signer(
                name: $signer->name,
                locale: $signer->locale,
                email: $signer->email,
                phone: $signer->phone,
                notificationChannel: $signer->notificationChannel,
            ),
            $request->signers,
        );

        $signatureEnvelope = new SignatureEnvelope($id);
        $signatureEnvelope->register(
            token: $token,
            documentToSign: $documentToSign,
            signers: $signers,
            accountId: $request->accountId,
            otpRequired: $request->otpRequired,
            requestedBy: $user->id(),
        );

        $this->repository->add($signatureEnvelope);

        return new RegisterSignatureEnvelopeResponse(
            signatureEnvelopeId: $signatureEnvelope->id(),
            tokenPlainValue: $token->plainValue(),
            status: $signatureEnvelope->status(),
        );
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof RegisterSignatureEnvelopeRequest;
    }
}
