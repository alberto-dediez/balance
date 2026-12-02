<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\SignatureEnvelope;

use App\Security\Application\Action as SecurityAction;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/signatures/{signatureEnvelopeId}/document', name: 'admin_signature_envelopes_document', methods: ['GET'])]
class DownloadDocumentController extends AbstractController
{
    use GetSignatureEnvelopeFromIdTrait;

    public function __invoke(
        string $signatureEnvelopeId,
        SignatureEnvelopeRepository $repository,
    ): Response {
        $signatureEnvelope = $this->getSignatureEnvelopeFromId($signatureEnvelopeId, $repository);

        $this->denyAccessUnlessGranted(SecurityAction::View->value, $signatureEnvelope);

        $path = $signatureEnvelope->documentToSign()->path();

        if (null === $path || !is_readable($path)) {
            throw $this->createNotFoundException('Documento no disponible.');
        }

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $signatureEnvelope->documentToSign()->filename() ?? 'document.pdf');

        return $response;
    }
}
