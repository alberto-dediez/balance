<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\View;

use App\Library\Application\SystemBackup\SystemBackupAuthorizer;
use App\Library\Domain\Model\SystemBackup\SystemBackupNotFoundException;
use App\Library\Domain\Model\SystemBackup\SystemBackupRepository;
use App\Security\Application\Action;
use App\Security\Domain\Model\User\User;

class ViewSystemBackupService
{
    public function __construct(private readonly SystemBackupRepository $repository, private readonly SystemBackupAuthorizer $authorizer) {}

    public function __invoke(ViewSystemBackupRequest $request, User $user): ViewSystemBackupResponse
    {
        $systemBackup = $this->repository->find($request->systemBackupId);

        if (null === $systemBackup) {
            throw new SystemBackupNotFoundException($request->systemBackupId);
        }

        $this->authorizer->denyUnlessCanDoThat($systemBackup, Action::View, $user);

        return new ViewSystemBackupResponse($systemBackup);
    }
}
