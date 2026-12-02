<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Public\SignatureEnvelope;

use App\Security\Application\SignatureEnvelope\Verify\VerifySignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Verify\VerifySignatureEnvelopeService;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/signing/verify/{signatureEnvelopeId}', name: 'public_signing_verify', methods: ['GET'])]
class VerifyController extends AbstractController
{
    public function __invoke(
        string $signatureEnvelopeId,
        VerifySignatureEnvelopeService $verifySignatureEnvelope,
    ): Response {
        try {
            $response = $verifySignatureEnvelope(new VerifySignatureEnvelopeRequest(new SignatureEnvelopeId($signatureEnvelopeId)));
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException('Solicitud de firma no encontrada.');
        }

        return $this->render('@security/public/signing/verify.html.twig', [
            'envelope' => $response->envelope,
            'verification' => $response->verification,
        ]);
    }
}
