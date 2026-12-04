<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\Model\SystemBackup;

use App\Library\Domain\Model\SystemBackup\SystemBackupFailure;
use PHPUnit\Framework\TestCase;

class SystemBackupFailureTest extends TestCase
{
    public function testPhasesAreRecognised(): void
    {
        $systemBackup = SystemBackupMother::running();

        foreach (SystemBackupFailure::PHASES as $phase) {
            $this->assertTrue((new SystemBackupFailure($systemBackup, 1, $phase, 'error'))->isPhase());
        }
    }

    public function testAPathIsNotAPhase(): void
    {
        $failure = new SystemBackupFailure(SystemBackupMother::running(), 1, 'var/uploads/a.pdf', 'error');

        $this->assertFalse($failure->isPhase());
    }
}
