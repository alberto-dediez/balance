<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web;

use App\Security\Application\UnauthorizedActionException;
use App\Security\Application\User\ChangePassword\ChangePasswordRequest;
use App\Security\Application\User\ChangePassword\ChangePasswordService;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserRepository;
use App\Security\Infrastructure\Symfony\Form\ChangePasswordType;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Security\Infrastructure\Symfony\Security\TwoFactor\TwoFactorVerifiedBadge;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

#[Route('/profile/change-password', name: 'profile_change_password')]
#[IsGranted('ROLE_USER')]
class ChangePasswordController extends AbstractController
{
    public function __invoke(
        LoggedUser $loggedUser,
        ChangePasswordService $changePassword,
        UserPasswordHasherInterface $passwordHasher,
        Security $security,
        UserRepository $userRepository,
        Request $request,
    ): Response {
        $user = $loggedUser();

        $form = $this->createForm(ChangePasswordType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $oldPasswordIsCorrect = $passwordHasher->isPasswordValid(new SecurityUser($user), $form->get('oldPassword')->getData());

            if (!$oldPasswordIsCorrect) {
                $this->addFlash('danger', new TranslatableMessage('Hay errores en el formulario. No se ha actualizado tu contraseña'));

                $form->get('oldPassword')->addError(new FormError('La contraseña antigua no es correcta.'));

                return $this->render('@security/change_password.html.twig', [
                    'user' => $user,
                    'form' => $form->createView(),
                ]);
            }

            try {
                $changePassword(new ChangePasswordRequest(
                    userId: $user->id(),
                    password: $form->get('password')->getData(),
                ), $user);

                $reloadedUser = $userRepository->find($user->id());

                if ($reloadedUser instanceof User && !$loggedUser->isImpersonated()) {
                    $security->login(new SecurityUser($reloadedUser), 'form_login', 'main', [new TwoFactorVerifiedBadge()]);
                }

                $this->addFlash('success', new TranslatableMessage('La contraseña se ha actualizado correctamente'));
            } catch (UnauthorizedActionException $e) {
                throw $this->createAccessDeniedException($e->getMessage());
            } catch (\Exception) {
                $this->addFlash('danger', new TranslatableMessage('Error inesperado. No se ha actualizado tu contraseña'));
            }
        }

        return $this->render('@security/change_password.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
        ]);
    }
}
