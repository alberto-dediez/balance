<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\SignatureEnvelope;

use App\Security\Application\SignatureEnvelope\Cancel\CancelSignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Cancel\CancelSignatureEnvelopeService;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Infrastructure\UI\Web\CsrfProtected;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;

#[Route('/admin/signatures/{signatureEnvelopeId}/cancel', name: 'admin_signature_envelopes_cancel', methods: ['GET'])]
#[CsrfProtected('cancel')]
class CancelController extends AbstractController
{
    use GetSignatureEnvelopeFromIdTrait;

    public function __invoke(
        string $signatureEnvelopeId,
        SignatureEnvelopeRepository $repository,
        CancelSignatureEnvelopeService $cancelSignatureEnvelope,
        LoggedUser $loggedUser,
    ): Response {
        $signatureEnvelope = $this->getSignatureEnvelopeFromId($signatureEnvelopeId, $repository);

        try {
            $cancelSignatureEnvelope(new CancelSignatureEnvelopeRequest($signatureEnvelope->id()), $loggedUser());

            $this->addFlash('success', new TranslatableMessage('Se ha cancelado la solicitud de firma {id}', ['{id}' => (string) $signatureEnvelope->id()]));
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        return $this->redirectToRoute('admin_signature_envelopes');
    }
}
