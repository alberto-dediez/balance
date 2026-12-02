<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\List;

use App\Security\Application\Action as SecurityAction;
use App\Security\Application\SignatureEnvelope\SignatureEnvelopeAuthorizer;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\User\User;

class ListSignatureEnvelopesService
{
    public function __construct(
        private SignatureEnvelopeRepository $repository,
        private SignatureEnvelopeAuthorizer $authorizer,
    ) {}

    public function __invoke(ListSignatureEnvelopesRequest $request, User $user): ListSignatureEnvelopesResponse
    {
        $this->authorizer->denyUnlessCanDoThat(new SignatureEnvelope(id: SignatureEnvelopeId::generate()), SecurityAction::List, $user);

        return new ListSignatureEnvelopesResponse(
            $this->repository->findByFilter($request),
            $this->repository->totalResultsByFilter($request),
        );
    }
}
