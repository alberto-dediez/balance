<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\SignatureEnvelope;

use App\Security\Application\Action as SecurityAction;
use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\SignatureEnvelope\Register\RegisterEnvelopeSignerRequest;
use App\Security\Application\SignatureEnvelope\Register\RegisterSignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Register\RegisterSignatureEnvelopeService;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\SignatureEnvelope\InvalidSignersException;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Infrastructure\Symfony\Form\RegisterSignatureEnvelopeType;
use App\Security\Infrastructure\Symfony\Security\LoggedAccount;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Application\Storage\FileUploader;
use App\Shared\Infrastructure\UI\Web\CRUD\RegisterTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/signatures/register', name: 'admin_signature_envelopes_register')]
#[IsGranted('ROLE_ADMIN')]
class RegisterController extends AbstractController
{
    use RegisterTrait;

    public function __invoke(
        RegisterSignatureEnvelopeService $registerSignatureEnvelope,
        LoggedUser $loggedUser,
        LoggedAccount $loggedAccount,
        TranslatorInterface $translator,
        Request $request,
        FileUploader $fileUploader,
        ImpersonationGuard $impersonationGuard,
    ): Response {
        $account = $loggedAccount();
        $subject = new SignatureEnvelope(id: SignatureEnvelopeId::generate(), accountId: $account?->id());

        $this->denyAccessUnlessGranted(SecurityAction::Register->value, $subject);

        try {
            $impersonationGuard->denyWhileImpersonatingUser($subject, SecurityAction::Register);
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        $form = $this->createForm(
            RegisterSignatureEnvelopeType::class,
            new RegisterSignatureEnvelopeRequest(signers: [new RegisterEnvelopeSignerRequest()]),
        );

        try {
            $needsRedirect = $this->register($request, $form, function (FormInterface $form) use ($registerSignatureEnvelope, $loggedUser, $account, $fileUploader, $translator): bool {
                /** @var UploadedFile $uploadedFile */
                $uploadedFile = $form->get('documentToSignFile')->getData();
                $registerRequest = $form->getData();
                assert($registerRequest instanceof RegisterSignatureEnvelopeRequest);

                $registerRequest->documentToSignPath = $fileUploader($uploadedFile->getPathname(), $uploadedFile->guessExtension() ?? 'bin');
                $registerRequest->accountId = $account?->id();

                try {
                    $registerSignatureEnvelope($registerRequest, $loggedUser());
                } catch (InvalidSignersException $e) {
                    $form->get('signers')->addError(new FormError($translator->trans($e->getMessage(), $e->parameters())));

                    return false;
                }

                $this->addFlash('success', new TranslatableMessage('Solicitud de firma creada correctamente'));

                return true;
            });

            if ($needsRedirect) {
                return $this->redirectToRoute('admin_signature_envelopes');
            }
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        return $this->render('@security/admin/signature-envelopes/register.html.twig', [
            'form' => $form->createView(),
            'maxSigners' => SignatureEnvelope::MAX_SIGNERS,
        ]);
    }
}
