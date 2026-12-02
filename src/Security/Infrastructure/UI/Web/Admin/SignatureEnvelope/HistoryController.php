<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\SignatureEnvelope;

use App\Security\Application\Action;
use App\Security\Application\RecordedEvent\List\ListRecordedEventsService;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeCancelled;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeCompleted;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeExpired;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpFailed;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpRequested;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpVerified;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRegistered;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerNotified;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerSigned;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeTimestamped;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeTimestampFailed;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeViewed;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Infrastructure\UI\Web\CRUD\AggregateHistoryTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/signatures/{signatureEnvelopeId}/history', name: 'admin_signature_envelopes_history')]
class HistoryController extends AbstractController
{
    use AggregateHistoryTrait;
    use GetSignatureEnvelopeFromIdTrait;

    protected function allowedEventNames(): array
    {
        return [
            SignatureEnvelopeRegistered::eventName(),
            SignatureEnvelopeSignerNotified::eventName(),
            SignatureEnvelopeViewed::eventName(),
            SignatureEnvelopeOtpRequested::eventName(),
            SignatureEnvelopeOtpFailed::eventName(),
            SignatureEnvelopeOtpVerified::eventName(),
            SignatureEnvelopeSignerSigned::eventName(),
            SignatureEnvelopeTimestamped::eventName(),
            SignatureEnvelopeTimestampFailed::eventName(),
            SignatureEnvelopeCompleted::eventName(),
            SignatureEnvelopeCancelled::eventName(),
            SignatureEnvelopeExpired::eventName(),
        ];
    }

    protected function allowedContext(): string
    {
        return 'security';
    }

    public function __invoke(
        string $signatureEnvelopeId,
        ListRecordedEventsService $listEvents,
        SignatureEnvelopeRepository $repository,
        LoggedUser $loggedUser,
        TranslatorInterface $translator,
        Request $request,
    ): Response {
        $signatureEnvelope = $this->getSignatureEnvelopeFromId($signatureEnvelopeId, $repository);

        $this->denyAccessUnlessGranted(Action::History->value, $signatureEnvelope);

        $pageTitle = $translator->trans('Solicitudes de firma')
            . ' > '
            . ($signatureEnvelope->documentToSign()->filename() ?? (string) $signatureEnvelope)
            . ' > '
            . $translator->trans('Histórico')
        ;

        return $this->renderAggregateHistory(
            aggregateRootId: $signatureEnvelopeId,
            pageTitle: $pageTitle,
            backToList: $this->generateUrl('admin_signature_envelopes'),
            listEvents: $listEvents,
            performBy: $loggedUser(),
            request: $request,
        );
    }
}
