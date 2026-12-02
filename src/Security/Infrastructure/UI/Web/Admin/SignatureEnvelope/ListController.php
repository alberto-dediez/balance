<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\SignatureEnvelope;

use App\Security\Application\SignatureEnvelope\List\ListSignatureEnvelopesRequest;
use App\Security\Application\SignatureEnvelope\List\ListSignatureEnvelopesService;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Infrastructure\Symfony\Form\ListSignatureEnvelopesType;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Infrastructure\UI\Web\CRUD\FilterTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/signatures', name: 'admin_signature_envelopes')]
class ListController extends AbstractController
{
    use FilterTrait;

    public function __invoke(ListSignatureEnvelopesService $listSignatureEnvelopes, LoggedUser $loggedUser, Request $request): Response
    {
        try {
            [$filter, $form] = $this->filter($request, fn(): ListSignatureEnvelopesRequest => new ListSignatureEnvelopesRequest(), ListSignatureEnvelopesType::class);

            $response = $listSignatureEnvelopes($filter, $loggedUser());
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        return $this->render('@security/admin/signature-envelopes/list.html.twig', [
            'signatureEnvelopes' => $response->signatureEnvelopes,
            'totalResults' => $response->totalResults,
            'form' => $form->createView(),
        ]);
    }
}
