<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\View;

use App\Library\Domain\Model\SystemBackup\SystemBackupId;

class ViewSystemBackupRequest
{
    public function __construct(public SystemBackupId $systemBackupId) {}
}
