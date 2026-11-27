<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Public\SignatureEnvelope;

use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureRequest\Token;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/signing/{token}/document', name: 'public_signing_document', methods: ['GET'])]
class StreamDocumentController extends AbstractController
{
    public function __construct(
        private RateLimiterFactory $signatureTokenLimiter,
        #[\SensitiveParameter]
        private string $appSecret = '',
    ) {}

    public function __invoke(
        string $token,
        SignatureEnvelopeRepository $repository,
        Request $request,
    ): Response {
        $limiter = $this->signatureTokenLimiter->create($request->getClientIp() ?? 'unknown');

        if (!$limiter->consume(1)->isAccepted()) {
            return new Response('Demasiados intentos. Por favor espere.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        if (!$request->getSession()->get('signing_otp_verified_' . hash('sha256', $token))) {
            throw $this->createNotFoundException();
        }

        $tokenHash = Token::hashFor($token, $this->appSecret);
        $envelope = $repository->findByToken($tokenHash);
        $signer = $envelope?->signerByTokenHash($tokenHash);

        if (null === $envelope
            || null === $signer
            || $signer->isSigned()
            || !$envelope->isActive()
            || $envelope->expiresAt() < new \DateTimeImmutable('NOW')
            || $envelope->currentSigner()?->position() !== $signer->position()) {
            throw $this->createNotFoundException();
        }

        $path = $envelope->documentToSign()->path();

        if (null === $path || !is_readable($path)) {
            throw $this->createNotFoundException('Documento no disponible.');
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
