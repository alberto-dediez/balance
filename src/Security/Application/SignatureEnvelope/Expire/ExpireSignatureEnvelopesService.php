<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Expire;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;

class ExpireSignatureEnvelopesService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    public function __construct(
        private readonly SignatureEnvelopeRepository $repository,
    ) {}

    public function __invoke(ExpireSignatureEnvelopesRequest $request, User $user): ExpireSignatureEnvelopesResponse
    {
        $expired = 0;

        foreach ($this->repository->findExpired($request->now) as $signatureEnvelope) {
            $signatureEnvelope->expire();
            $this->repository->add($signatureEnvelope);
            ++$expired;
        }

        return new ExpireSignatureEnvelopesResponse(expired: $expired);
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof ExpireSignatureEnvelopesRequest;
    }
}
