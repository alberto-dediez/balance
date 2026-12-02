<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Persistence\Doctrine\Type;

use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Shared\Domain\Model\AggregateRootId;
use App\Shared\Infrastructure\Persistence\Doctrine\Type\AggregateRootIdTypeTrait;
use Doctrine\DBAL\Types\Type;

class SystemBackupIdType extends Type
{
    use AggregateRootIdTypeTrait;

    public function getName(): string
    {
        return 'system_backup_id';
    }

    /** @return class-string<AggregateRootId> */
    public function getClassName(): string
    {
        return SystemBackupId::class;
    }
}
