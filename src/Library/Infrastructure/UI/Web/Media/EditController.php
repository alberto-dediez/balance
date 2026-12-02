<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\UI\Web\Media;

use App\Library\Application\Media\MediaAuthorizer;
use App\Library\Application\Media\Update\UpdateMediaRequest;
use App\Library\Application\Media\Update\UpdateMediaService;
use App\Library\Domain\Model\Folder\FolderNotFoundException;
use App\Library\Domain\Model\Media\MediaRepository;
use App\Library\Infrastructure\Symfony\Form\UpdateMediaType;
use App\Security\Application\Action;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Infrastructure\UI\Web\CRUD\EditTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

#[Route('/library/media/edit/{mediaId}', name: 'library_media_edit')]
#[IsGranted('ROLE_USER')]
class EditController extends AbstractController
{
    use EditTrait;
    use GetMediaFromIdTrait;

    public function __invoke(
        string $mediaId,
        MediaRepository $mediaRepository,
        LoggedUser $loggedUser,
        MediaAuthorizer $authorizer,
        UpdateMediaService $updateMedia,
        Request $request,
    ): Response {
        $user = $loggedUser();

        $media = $this->getMediaFromId($mediaId, $mediaRepository);

        $updateRequest = new UpdateMediaRequest(
            mediaId: $media->id(),
            name: $media->name(),
            description: $media->description(),
            alternativeText: $media->alternativeText(),
            visibility: $media->visibility(),
            shared: $media->isShared(),
            folderId: $media->folderId(),
        );

        $form = $this->createForm(UpdateMediaType::class, $updateRequest, [
            'shareable' => $authorizer->canDoThat($media, Action::Admin, $user),
        ]);

        $failed = false;

        try {
            $authorizer->denyUnlessCanDoThat($media, Action::Edit, $user);

            $needsRedirect = $this->edit($request, $form, function ($form) use ($updateMedia, $user, &$failed): void {
                $mediaRequest = $form->getData();

                try {
                    $updateMedia($mediaRequest, $user);
                } catch (FolderNotFoundException) {
                    $this->addFlash('danger', new TranslatableMessage('La carpeta elegida ya no existe'));

                    $failed = true;

                    return;
                }

                $this->addFlash('success', new TranslatableMessage('Archivo actualizado con éxito'));
            });

            if ($needsRedirect && !$failed) {
                return $this->redirectToRoute('library_media');
            }
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        return $this->render('@library/media/edit.html.twig', [
            'media' => $media,
            'form' => $form->createView(),
        ]);
    }
}
