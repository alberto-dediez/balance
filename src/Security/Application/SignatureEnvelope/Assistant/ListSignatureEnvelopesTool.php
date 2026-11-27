<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Assistant;

use App\Security\Application\Action;
use App\Security\Application\SignatureEnvelope\List\ListSignatureEnvelopesRequest;
use App\Security\Application\SignatureEnvelope\List\ListSignatureEnvelopesService;
use App\Security\Application\SignatureEnvelope\SignatureEnvelopeAuthorizer;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeSigner;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\Assistant\AssistantTool;
use App\Shared\Application\Assistant\ToolArguments;
use App\Shared\Application\Assistant\ToolContext;
use App\Shared\Application\Assistant\ToolLink;
use App\Shared\Application\Assistant\ToolMode;
use App\Shared\Application\Assistant\ToolParameter;
use App\Shared\Application\Assistant\ToolResult;

class ListSignatureEnvelopesTool implements AssistantTool
{
    public function __construct(
        private readonly ListSignatureEnvelopesService $listSignatureEnvelopes,
        private readonly SignatureEnvelopeAuthorizer $authorizer,
    ) {}

    public function name(): string
    {
        return 'list_signature_envelopes';
    }

    public function label(): string
    {
        return 'Listar solicitudes de firma con varios firmantes';
    }

    public function description(): string
    {
        return 'Lista las solicitudes de firma electrónica (con uno o varios firmantes en orden) por cuenta y estado.';
    }

    public function mode(): ToolMode
    {
        return ToolMode::Read;
    }

    public function parameters(): array
    {
        return [
            ToolParameter::id('accountId', 'Cuenta', 'Id de la cuenta de las solicitudes.'),
            ToolParameter::enum('status', 'Estado', 'Estado de la solicitud.', array_column(SignatureEnvelopeStatus::cases(), 'value')),
            ToolParameter::limit(),
        ];
    }

    public function isAvailableTo(User $user): bool
    {
        return $this->authorizer->canDoThat(new SignatureEnvelope(id: SignatureEnvelopeId::generate()), Action::List, $user);
    }

    public function execute(ToolArguments $arguments, User $user, ToolContext $context): ToolResult
    {
        $accountId = $arguments->string('accountId');
        $status = $arguments->string('status');

        $response = ($this->listSignatureEnvelopes)(
            new ListSignatureEnvelopesRequest(
                accountId: null === $accountId ? null : new AccountId($accountId),
                status: null === $status ? null : SignatureEnvelopeStatus::from($status),
                limit: min($arguments->limit(), ToolResult::ITEMS_MAX_COUNT),
            ),
            $user,
        );

        return new ToolResult(
            summary: sprintf('%d solicitudes de firma encontradas', $response->totalResults),
            data: [
                'signatureEnvelopes' => array_map(
                    static fn(SignatureEnvelope $envelope): array => [
                        'id' => (string) $envelope->id(),
                        'href' => ToolLink::href('admin_signature_envelopes_show', ['signatureEnvelopeId' => (string) $envelope->id()]),
                        'accountId' => null === $envelope->accountId() ? null : (string) $envelope->accountId(),
                        'status' => $envelope->status()->value,
                        'document' => $envelope->documentToSign()->filename(),
                        'signers' => array_map(static fn(EnvelopeSigner $signer): string => $signer->signer()->name(), $envelope->signers()),
                        'signed' => $envelope->signedCount(),
                        'registeredAt' => $context->dateTime($envelope->registeredAt()),
                        'expiresAt' => $context->dateTime($envelope->expiresAt()),
                    ],
                    array_values($response->signatureEnvelopes),
                ),
                'total' => $response->totalResults,
            ],
            link: new ToolLink('Ver solicitudes de firma', 'admin_signature_envelopes'),
        );
    }
}
