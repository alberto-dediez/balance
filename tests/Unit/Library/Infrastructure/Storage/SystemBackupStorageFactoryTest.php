<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Storage;

use App\Library\Infrastructure\Storage\InMemoryMediaStorage;
use App\Library\Infrastructure\Storage\MediaStorageRegistry;
use App\Library\Infrastructure\Storage\SystemBackupStorageFactory;
use App\Tests\Unit\Library\Domain\Model\Media\MediaStorageMother;
use PHPUnit\Framework\TestCase;

class SystemBackupStorageFactoryTest extends TestCase
{
    private InMemoryMediaStorage $local;

    private InMemoryMediaStorage $ovh;

    private InMemoryMediaStorage $googleDrive;

    protected function setUp(): void
    {
        $this->local = MediaStorageMother::inMemory();
        $this->ovh = MediaStorageMother::inMemory();
        $this->googleDrive = MediaStorageMother::inMemory();
    }

    public function testReturnsTheConfiguredDriver(): void
    {
        $this->assertSame($this->local, $this->createSUT('local', 'local', 'local')->create());
        $this->assertSame($this->ovh, $this->createSUT('local', 'local', 'ovh')->create());
        $this->assertSame($this->googleDrive, $this->createSUT('local', 'local', 'google_drive')->create());
    }

    public function testSameLocationAsTheLibraryStorage(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createSUT('ovh', 'local', 'ovh', systemBackupLocations: ['ovh' => 'bucket/library/'])->create();
    }

    public function testSameGoogleDriveFolderAsTheLibraryStorage(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createSUT('google_drive', 'local', 'google_drive', systemBackupLocations: ['google_drive' => 'library-folder'])->create();
    }

    public function testSameLocationAsTheLibraryBackup(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createSUT('local', 'ovh', 'ovh', systemBackupLocations: ['ovh' => 'bucket/library-backup'])->create();
    }

    public function testLocalDirectoryOfTheLibraryBackup(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createSUT('ovh', 'local', 'local', systemBackupLocations: ['local' => '/app/var/backups/library'])->create();
    }

    public function testLocalDirectoryInsideTheFallbackDir(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createSUT('ovh', 'ovh', 'local', systemBackupLocations: ['local' => '/app/var/uploads/library/system'])->create();
    }

    public function testLocalDirectoryInsideABackedUpDirectory(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createSUT('ovh', 'ovh', 'local', systemBackupLocations: ['local' => '/app/var/storage/backups'])->create();
    }

    public function testLocalDirectoryEqualToAnAbsoluteBackedUpDirectory(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createSUT('ovh', 'ovh', 'local', systemBackupLocations: ['local' => '/app/var/reports'], sourceDirectories: ['/app/var/reports'])->create();
    }

    public function testRemoteDestinationIgnoresTheLocalDirectories(): void
    {
        $sut = $this->createSUT('local', 'local', 'ovh', systemBackupLocations: ['local' => '/app/var/uploads/backup', 'ovh' => 'bucket/system-backup']);

        $this->assertSame($this->ovh, $sut->create());
    }

    /**
     * @param array<string, string> $systemBackupLocations
     * @param list<string>          $sourceDirectories
     */
    private function createSUT(
        string $primaryDriver,
        string $mediaBackupDriver,
        string $systemBackupDriver,
        array $systemBackupLocations = [],
        array $sourceDirectories = ['var/uploads', 'var/assessment-reports', 'var/storage'],
    ): SystemBackupStorageFactory {
        return new SystemBackupStorageFactory(
            registry: new MediaStorageRegistry(['local' => $this->local, 'ovh' => $this->ovh, 'google_drive' => $this->googleDrive], 'local'),
            primaryDriver: $primaryDriver,
            mediaBackupDriver: $mediaBackupDriver,
            systemBackupDriver: $systemBackupDriver,
            primaryLocations: ['local' => '/app/var/uploads/library', 'ovh' => 'bucket/library', 'google_drive' => 'library-folder'],
            mediaBackupLocations: ['local' => '/app/var/backups/library', 'ovh' => 'bucket/library-backup', 'google_drive' => 'library-backup-folder'],
            systemBackupLocations: $systemBackupLocations + ['local' => '/app/var/backups/system', 'ovh' => 'bucket/system-backup', 'google_drive' => 'system-backup-folder'],
            fallbackDir: '/app/var/uploads/library',
            projectDir: '/app',
            sourceDirectories: $sourceDirectories,
        );
    }
}
