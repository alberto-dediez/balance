<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Cancel;

use App\Security\Application\Action as SecurityAction;
use App\Security\Application\SignatureEnvelope\SignatureEnvelopeAuthorizer;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;

class CancelSignatureEnvelopeService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    public function __construct(
        private SignatureEnvelopeRepository $repository,
        private SignatureEnvelopeAuthorizer $authorizer,
    ) {}

    public function __invoke(CancelSignatureEnvelopeRequest $request, User $user): CancelSignatureEnvelopeResponse
    {
        $signatureEnvelope = $this->repository->find($request->signatureEnvelopeId);

        if (null === $signatureEnvelope) {
            throw new \InvalidArgumentException('SignatureEnvelope not found');
        }

        $this->authorizer->denyUnlessCanDoThat($signatureEnvelope, SecurityAction::Remove, $user);

        $signatureEnvelope->cancel($user->id());

        $this->repository->add($signatureEnvelope);

        return new CancelSignatureEnvelopeResponse($signatureEnvelope->id());
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof CancelSignatureEnvelopeRequest;
    }
}
