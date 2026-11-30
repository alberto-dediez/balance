<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\SystemBackup;

use App\Library\Application\SystemBackup\SystemBackupPaths;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use PHPUnit\Framework\TestCase;

class SystemBackupPathsTest extends TestCase
{
    public function testDumpAndSecretsPathsUseThePlatformAndAnUtcStamp(): void
    {
        $paths = new SystemBackupPaths('hydra');
        $now = new \DateTimeImmutable('2026-12-01 00:30:15', new \DateTimeZone('Europe/Madrid'));

        $this->assertSame('hydra/database/2026/11/20261130-233015.sql.gz.enc', $paths->dump($now));
        $this->assertSame('hydra/database/2026/11/20261130-233015.secrets.enc', $paths->secrets($now));
    }

    public function testFilePath(): void
    {
        $paths = new SystemBackupPaths('balance');

        $this->assertSame('balance/files/var/uploads/signatures/1/signed.pdf.enc', $paths->file('var/uploads/signatures/1/signed.pdf'));
    }

    public function testAcceptsAValidPlatform(): void
    {
        (new SystemBackupPaths('food-loss-2'))->assertConfigured();

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPlatforms(): array
    {
        return [
            'empty' => [''],
            'uppercase' => ['Hydra'],
            'slash' => ['hydra/prod'],
            'space' => ['hydra prod'],
            'dots' => ['..'],
        ];
    }

    /**
     * @dataProvider invalidPlatforms
     */
    public function testRejectsAnInvalidPlatform(string $platform): void
    {
        $this->expectException(SystemBackupException::class);

        (new SystemBackupPaths($platform))->assertConfigured();
    }
}
