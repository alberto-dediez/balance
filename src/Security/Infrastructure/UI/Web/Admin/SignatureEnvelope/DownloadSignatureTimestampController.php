<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\SignatureEnvelope;

use App\Security\Application\Action as SecurityAction;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeFileStorage;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/signatures/{signatureEnvelopeId}/signers/{position}/timestamp', name: 'admin_signature_envelopes_signature_timestamp', requirements: ['position' => '[1-9][0-9]*'], methods: ['GET'])]
class DownloadSignatureTimestampController extends AbstractController
{
    use GetSignatureEnvelopeFromIdTrait;

    public function __invoke(
        string $signatureEnvelopeId,
        int $position,
        SignatureEnvelopeRepository $repository,
        EnvelopeFileStorage $fileStorage,
    ): Response {
        $signatureEnvelope = $this->getSignatureEnvelopeFromId($signatureEnvelopeId, $repository);

        $this->denyAccessUnlessGranted(SecurityAction::View->value, $signatureEnvelope);

        if (null === $signatureEnvelope->signerAt($position)?->timestampSha256()) {
            throw $this->createNotFoundException('Sello de tiempo no disponible.');
        }

        $path = $fileStorage->signatureTimestampPath($signatureEnvelope->id(), $position);

        if (!is_readable($path)) {
            throw $this->createNotFoundException('Sello de tiempo no disponible.');
        }

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'signature-' . $position . '.tsr');

        return $response;
    }
}
