<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

enum SystemBackupStatus: string
{
    case Running = 'Running';
    case Completed = 'Completed';
    case CompletedWithErrors = 'CompletedWithErrors';
    case Failed = 'Failed';

    public function badgeColor(): string
    {
        return match ($this) {
            self::Running => 'info',
            self::Completed => 'success',
            self::CompletedWithErrors => 'warning',
            self::Failed => 'danger',
        };
    }
}
