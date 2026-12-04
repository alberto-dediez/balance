<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\View;

use App\Library\Domain\Model\SystemBackup\SystemBackup;

class ViewSystemBackupResponse
{
    public function __construct(public readonly SystemBackup $systemBackup) {}
}
