<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\SignatureEnvelope;

use App\Security\Application\Action as SecurityAction;
use App\Security\Application\SignatureEnvelope\Verify\VerifySignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Verify\VerifySignatureEnvelopeService;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeEvidenceType;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/signatures/{signatureEnvelopeId}', name: 'admin_signature_envelopes_show', methods: ['GET'])]
class ShowController extends AbstractController
{
    use GetSignatureEnvelopeFromIdTrait;

    public function __invoke(
        string $signatureEnvelopeId,
        SignatureEnvelopeRepository $repository,
        VerifySignatureEnvelopeService $verifySignatureEnvelope,
    ): Response {
        $signatureEnvelope = $this->getSignatureEnvelopeFromId($signatureEnvelopeId, $repository);

        $this->denyAccessUnlessGranted(SecurityAction::View->value, $signatureEnvelope);

        $verification = $verifySignatureEnvelope(new VerifySignatureEnvelopeRequest($signatureEnvelope->id()))->verification;

        $timestampFailed = [] !== array_filter(
            $signatureEnvelope->evidences(),
            static fn($evidence): bool => EnvelopeEvidenceType::TimestampFailed === $evidence->type(),
        );

        return $this->render('@security/admin/signature-envelopes/show.html.twig', [
            'signatureEnvelope' => $signatureEnvelope,
            'verification' => $verification,
            'timestampFailed' => $timestampFailed,
        ]);
    }
}
