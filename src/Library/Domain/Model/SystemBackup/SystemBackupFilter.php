<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use App\Shared\Domain\Model\Filter;

class SystemBackupFilter
{
    use Filter;

    public function __construct(
        public ?SystemBackupStatus $status = null,
        int $limit = 10,
    ) {
        $this->limit = $limit;
        $this->orderWay = 'DESC';
    }
}
