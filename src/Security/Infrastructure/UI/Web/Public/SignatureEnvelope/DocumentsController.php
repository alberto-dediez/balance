<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Public\SignatureEnvelope;

use App\Security\Application\SignatureEnvelope\Download\GetSignedDocumentsRequest;
use App\Security\Application\SignatureEnvelope\Download\GetSignedDocumentsService;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/signing/documents/{token}', name: 'public_signing_documents', methods: ['GET'])]
class DocumentsController extends AbstractController
{
    public function __construct(
        private RateLimiterFactory $signatureTokenLimiter,
    ) {}

    public function __invoke(
        string $token,
        GetSignedDocumentsService $getSignedDocuments,
        Request $request,
    ): Response {
        $limiter = $this->signatureTokenLimiter->create($request->getClientIp() ?? 'unknown');

        if (!$limiter->consume(1)->isAccepted()) {
            return new Response('Demasiados intentos. Por favor espere.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $response = $getSignedDocuments(new GetSignedDocumentsRequest($token));
        } catch (SignatureTokenInvalidException) {
            return $this->render('@security/public/signing/invalid.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        }

        $httpResponse = new Response();
        $httpResponse->headers->set('Referrer-Policy', 'no-referrer');

        return $this->render('@security/public/signing/documents.html.twig', [
            'envelope' => $response->envelope,
            'signer' => $response->signer,
            'token' => $token,
        ], $httpResponse);
    }
}
