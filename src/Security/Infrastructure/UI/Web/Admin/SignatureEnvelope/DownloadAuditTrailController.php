<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\SignatureEnvelope;

use App\Security\Application\Action as SecurityAction;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeFileStorage;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/signatures/{signatureEnvelopeId}/audit-trail', name: 'admin_signature_envelopes_audit_trail', methods: ['GET'])]
class DownloadAuditTrailController extends AbstractController
{
    use GetSignatureEnvelopeFromIdTrait;

    public function __invoke(
        string $signatureEnvelopeId,
        SignatureEnvelopeRepository $repository,
        EnvelopeFileStorage $fileStorage,
        Request $request,
    ): Response {
        $signatureEnvelope = $this->getSignatureEnvelopeFromId($signatureEnvelopeId, $repository);

        $this->denyAccessUnlessGranted(SecurityAction::View->value, $signatureEnvelope);

        if (!$signatureEnvelope->isSigned()) {
            throw $this->createNotFoundException('Documento de evidencias no disponible.');
        }

        if ($request->query->getBoolean('timestamp')) {
            $path = $fileStorage->auditTrailTimestampPath($signatureEnvelope->id());
            $filename = 'audit-trail.tsr';

            if (null === $signatureEnvelope->auditTrailTimestampSha256()) {
                throw $this->createNotFoundException('Sello de tiempo no disponible.');
            }
        } else {
            $path = $signatureEnvelope->auditTrail()?->path();
            $filename = 'audit-trail.pdf';
        }

        if (null === $path || !is_readable($path)) {
            throw $this->createNotFoundException('Documento de evidencias no disponible.');
        }

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename);

        return $response;
    }
}
