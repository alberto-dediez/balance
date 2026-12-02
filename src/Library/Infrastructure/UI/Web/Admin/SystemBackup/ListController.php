<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\UI\Web\Admin\SystemBackup;

use App\Library\Application\SystemBackup\List\ListSystemBackupsRequest;
use App\Library\Application\SystemBackup\List\ListSystemBackupsService;
use App\Library\Infrastructure\Symfony\Form\ListSystemBackupsType;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Infrastructure\UI\Web\CRUD\FilterTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/system-backups', name: 'admin_system_backups')]
#[IsGranted('ROLE_SUPER_ADMIN')]
class ListController extends AbstractController
{
    use FilterTrait;

    public function __invoke(ListSystemBackupsService $listSystemBackups, LoggedUser $loggedUser, Request $request): Response
    {
        [$filter, $form] = $this->filter($request, fn(): ListSystemBackupsRequest => new ListSystemBackupsRequest(), ListSystemBackupsType::class);

        try {
            $response = $listSystemBackups($filter, $loggedUser());
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        return $this->render('@library/admin/system-backups/list.html.twig', [
            'systemBackups' => $response->systemBackups,
            'totalResults' => $response->totalResults,
            'enabled' => $response->enabled,
            'form' => $form->createView(),
        ]);
    }
}
