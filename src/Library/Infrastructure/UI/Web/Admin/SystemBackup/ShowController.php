<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\UI\Web\Admin\SystemBackup;

use App\Library\Application\SystemBackup\View\ViewSystemBackupRequest;
use App\Library\Application\SystemBackup\View\ViewSystemBackupService;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupNotFoundException;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/system-backups/{systemBackupId}', name: 'admin_system_backups_show', methods: ['GET'])]
#[IsGranted('ROLE_SUPER_ADMIN')]
class ShowController extends AbstractController
{
    public function __invoke(string $systemBackupId, ViewSystemBackupService $viewSystemBackup, LoggedUser $loggedUser): Response
    {
        try {
            $response = $viewSystemBackup(new ViewSystemBackupRequest(new SystemBackupId($systemBackupId)), $loggedUser());
        } catch (SystemBackupNotFoundException $e) {
            throw $this->createNotFoundException($e->getMessage());
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        return $this->render('@library/admin/system-backups/show.html.twig', [
            'systemBackup' => $response->systemBackup,
        ]);
    }
}
