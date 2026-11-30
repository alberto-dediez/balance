<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Shared\Domain\Model\AggregateRootId;
use App\Shared\Domain\Model\AggregateRootIdTrait;

class SystemBackupId implements AggregateRootId
{
    use AggregateRootIdTrait;
}
