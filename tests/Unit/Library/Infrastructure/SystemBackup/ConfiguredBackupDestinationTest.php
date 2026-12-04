<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\SystemBackup;

use App\Library\Infrastructure\SystemBackup\ConfiguredBackupDestination;
use PHPUnit\Framework\TestCase;

class ConfiguredBackupDestinationTest extends TestCase
{
    public function testLocalReturnsTheDirectory(): void
    {
        $destination = new ConfiguredBackupDestination('local', ['local' => '/backups/system', 'ovh' => 'bucket/prefix']);

        $this->assertSame('local', $destination->driver());
        $this->assertSame('/backups/system', $destination->location());
    }

    public function testOvhWithoutPrefixReturnsTheBucket(): void
    {
        $destination = new ConfiguredBackupDestination('ovh', ['ovh' => 'bucket/']);

        $this->assertSame('bucket', $destination->location());
    }

    public function testOvhWithPrefixIsReturnedAsIs(): void
    {
        $destination = new ConfiguredBackupDestination('ovh', ['ovh' => 'bucket/prefix']);

        $this->assertSame('bucket/prefix', $destination->location());
    }

    public function testDriverWithoutLocationReturnsAnEmptyString(): void
    {
        $destination = new ConfiguredBackupDestination('google_drive', ['local' => '/backups/system']);

        $this->assertSame('google_drive', $destination->driver());
        $this->assertSame('', $destination->location());
    }
}
