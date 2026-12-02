<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\List;

use App\Library\Application\SystemBackup\SystemBackupAuthorizer;
use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupRepository;
use App\Security\Application\Action;
use App\Security\Domain\Model\User\User;

class ListSystemBackupsService
{
    public function __construct(
        private readonly SystemBackupRepository $repository,
        private readonly SystemBackupAuthorizer $authorizer,
        private readonly bool $enabled,
    ) {}

    public function __invoke(ListSystemBackupsRequest $request, User $user): ListSystemBackupsResponse
    {
        $this->authorizer->denyUnlessCanDoThat(new SystemBackup(SystemBackupId::generate()), Action::List, $user);

        return new ListSystemBackupsResponse(
            systemBackups: $this->repository->findByFilter($request),
            totalResults: $this->repository->totalResultsByFilter($request),
            enabled: $this->enabled,
        );
    }
}
