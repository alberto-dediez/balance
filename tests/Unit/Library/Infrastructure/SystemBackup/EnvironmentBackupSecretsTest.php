<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use App\Library\Infrastructure\SystemBackup\EnvironmentBackupSecrets;
use PHPUnit\Framework\TestCase;

class EnvironmentBackupSecretsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = SystemBackupTemporaryDirectory::create();
        $_SERVER['SYSTEM_BACKUP_TEST_FIRST'] = 'first-value';
        $_ENV['SYSTEM_BACKUP_TEST_SECOND'] = 'second=value';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['SYSTEM_BACKUP_TEST_FIRST'], $_ENV['SYSTEM_BACKUP_TEST_SECOND']);
        SystemBackupTemporaryDirectory::remove($this->directory);
    }

    public function testWritesTheListedVariables(): void
    {
        $target = $this->directory . '/secrets';

        (new EnvironmentBackupSecrets(['SYSTEM_BACKUP_TEST_FIRST', ' ', 'SYSTEM_BACKUP_TEST_SECOND']))->writeTo($target);

        $this->assertSame("SYSTEM_BACKUP_TEST_FIRST=first-value\nSYSTEM_BACKUP_TEST_SECOND=second=value\n", file_get_contents($target));
        $this->assertSame(0o600, fileperms($target) & 0o777);
    }

    public function testMissingVariable(): void
    {
        $target = $this->directory . '/secrets';

        try {
            (new EnvironmentBackupSecrets(['SYSTEM_BACKUP_TEST_FIRST', 'SYSTEM_BACKUP_TEST_MISSING']))->writeTo($target);
            $this->fail('A missing variable must fail');
        } catch (SystemBackupException $exception) {
            $this->assertStringContainsString('SYSTEM_BACKUP_TEST_MISSING', $exception->getMessage());
            $this->assertStringNotContainsString('first-value', $exception->getMessage());
            $this->assertFileDoesNotExist($target);
        }
    }
}
