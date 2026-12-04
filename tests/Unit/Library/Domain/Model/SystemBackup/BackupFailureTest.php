<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Model\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupFailure;
use PHPUnit\Framework\TestCase;

class BackupFailureTest extends TestCase
{
    public function testToStringJoinsSubjectAndMessage(): void
    {
        $this->assertSame('var/uploads/a.pdf: Permission denied', (string) new BackupFailure('var/uploads/a.pdf', 'Permission denied'));
    }
}
