<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

class SystemBackupNotFoundException extends \DomainException
{
    public function __construct(SystemBackupId $id)
    {
        parent::__construct(sprintf('System backup "%s" not found', (string) $id));
    }
}
