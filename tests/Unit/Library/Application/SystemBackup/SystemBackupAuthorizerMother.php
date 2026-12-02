<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\SystemBackup;

use App\Library\Application\SystemBackup\SystemBackupAuthorizer;

class SystemBackupAuthorizerMother
{
    public static function create(): SystemBackupAuthorizer
    {
        return new SystemBackupAuthorizer();
    }
}
