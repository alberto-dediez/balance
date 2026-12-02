<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Public\SignatureEnvelope;

use App\Security\Application\SignatureEnvelope\Download\GetSignedDocumentsRequest;
use App\Security\Application\SignatureEnvelope\Download\GetSignedDocumentsService;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeFileStorage;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/signing/documents/{token}/{file}', name: 'public_signing_documents_download', requirements: ['file' => 'document|evidence|timestamp|timestamp-[1-9][0-9]*'], methods: ['GET'])]
class DownloadSignedFileController extends AbstractController
{
    public function __construct(
        private RateLimiterFactory $signatureTokenLimiter,
    ) {}

    public function __invoke(
        string $token,
        string $file,
        GetSignedDocumentsService $getSignedDocuments,
        EnvelopeFileStorage $fileStorage,
        Request $request,
    ): Response {
        $limiter = $this->signatureTokenLimiter->create($request->getClientIp() ?? 'unknown');

        if (!$limiter->consume(1)->isAccepted()) {
            return new Response('Demasiados intentos. Por favor espere.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $envelope = $getSignedDocuments(new GetSignedDocumentsRequest($token))->envelope;
        } catch (SignatureTokenInvalidException) {
            throw $this->createNotFoundException();
        }

        [$path, $filename] = match ($file) {
            'document' => [$envelope->documentToSign()->path(), $envelope->documentToSign()->filename() ?? 'document.pdf'],
            'evidence' => [$envelope->auditTrail()?->path(), 'audit-trail.pdf'],
            'timestamp' => [
                null !== $envelope->auditTrailTimestampSha256() ? $fileStorage->auditTrailTimestampPath($envelope->id()) : null,
                'audit-trail.tsr',
            ],
            default => $this->signatureTimestamp($envelope, (int) substr($file, strlen('timestamp-')), $fileStorage),
        };

        if (null === $path || !is_readable($path)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename);
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /** @return array{?string, string} */
    private function signatureTimestamp(SignatureEnvelope $envelope, int $position, EnvelopeFileStorage $fileStorage): array
    {
        $signer = $envelope->signerAt($position);

        return [
            null !== $signer?->timestampSha256() ? $fileStorage->signatureTimestampPath($envelope->id(), $position) : null,
            'signature-' . $position . '.tsr',
        ];
    }
}
