<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupSourceFile;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use App\Library\Infrastructure\SystemBackup\FilesystemBackupSourceFiles;
use PHPUnit\Framework\TestCase;

class FilesystemBackupSourceFilesTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = SystemBackupTemporaryDirectory::create();

        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/var/uploads/signatures/1/signed.pdf', 'signed');
        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/var/uploads/library/account/logo.png', 'logo');
        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/var/storage/evidences/a.jpg', 'evidence');
        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/var/sqlite/import.db', 'sqlite');
    }

    protected function tearDown(): void
    {
        SystemBackupTemporaryDirectory::remove($this->projectDir);
    }

    public function testListsTheFilesOfTheConfiguredDirectoriesWithRelativePaths(): void
    {
        $files = $this->files($this->createSUT(['var/uploads', 'var/storage'], mediaBackupEnabled: false));

        $this->assertSame([
            'var/storage/evidences/a.jpg',
            'var/uploads/library/account/logo.png',
            'var/uploads/signatures/1/signed.pdf',
        ], array_keys($files));

        $file = $files['var/uploads/signatures/1/signed.pdf'];

        $this->assertSame($this->projectDir . '/var/uploads/signatures/1/signed.pdf', $file->absolutePath);
        $this->assertSame(6, $file->size);
        $this->assertSame(filemtime($this->projectDir . '/var/uploads/signatures/1/signed.pdf'), $file->modifiedAt->getTimestamp());
    }

    public function testIgnoresMissingDirectoriesAndEmptyEntries(): void
    {
        $files = $this->files($this->createSUT(['', ' var/assessment-reports ', 'var/storage', ' ']));

        $this->assertSame(['var/storage/evidences/a.jpg'], array_keys($files));
    }

    public function testExcludesTheLibraryWhenItsBackupIsEnabled(): void
    {
        $sut = $this->createSUT(['var/uploads'], mediaBackupEnabled: true);

        $this->assertSame(['var/uploads/signatures/1/signed.pdf'], array_keys($this->files($sut)));
        $this->assertFalse($sut->exists('var/uploads/library/account/logo.png'));
        $this->assertTrue($sut->exists('var/uploads/signatures/1/signed.pdf'));
    }

    public function testIncludesTheLibraryWhenItsBackupIsDisabled(): void
    {
        $sut = $this->createSUT(['var/uploads'], mediaBackupEnabled: false);

        $this->assertContains('var/uploads/library/account/logo.png', array_keys($this->files($sut)));
        $this->assertTrue($sut->exists('var/uploads/library/account/logo.png'));
    }

    public function testExistsIsFalseOutsideTheConfiguredDirectories(): void
    {
        $sut = $this->createSUT(['var/uploads']);

        $this->assertFalse($sut->exists('var/sqlite/import.db'));
        $this->assertFalse($sut->exists('var/uploads/../sqlite/import.db'));
        $this->assertFalse($sut->exists('var/uploads/signatures/1/missing.pdf'));
    }

    public function testAcceptsAbsoluteDirectoriesInsideTheProject(): void
    {
        $files = $this->files($this->createSUT([$this->projectDir . '/var/storage']));

        $this->assertSame(['var/storage/evidences/a.jpg'], array_keys($files));
    }

    public function testRejectsDirectoriesOutsideTheProject(): void
    {
        $this->expectException(SystemBackupException::class);

        $this->files($this->createSUT(['../outside']));
    }

    public function testRejectsAbsoluteDirectoriesOutsideTheProject(): void
    {
        $this->expectException(SystemBackupException::class);

        $this->files($this->createSUT(['/etc']));
    }

    public function testIgnoresSymbolicLinks(): void
    {
        $outside = SystemBackupTemporaryDirectory::create();
        SystemBackupTemporaryDirectory::putFile($outside . '/secret.txt', 'secret');

        try {
            symlink($outside . '/secret.txt', $this->projectDir . '/var/storage/link.txt');
            symlink($outside, $this->projectDir . '/var/storage/linked-dir');

            $sut = $this->createSUT(['var/storage']);

            $this->assertSame(['var/storage/evidences/a.jpg'], array_keys($this->files($sut)));
            $this->assertFalse($sut->exists('var/storage/link.txt'));
        } finally {
            SystemBackupTemporaryDirectory::remove($outside);
        }
    }

    public function testSkipsUnreadableDirectoriesAndReportsThem(): void
    {
        if (0 === posix_geteuid()) {
            $this->markTestSkipped('Permissions are not enforced for root');
        }

        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/var/uploads/locked/hidden.pdf', 'hidden');
        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/var/uploads/zz/after.pdf', 'after');
        chmod($this->projectDir . '/var/uploads/locked', 0o000);

        try {
            $sut = $this->createSUT(['var/uploads'], mediaBackupEnabled: false);

            $this->assertSame([
                'var/uploads/library/account/logo.png',
                'var/uploads/signatures/1/signed.pdf',
                'var/uploads/zz/after.pdf',
            ], array_keys($this->files($sut)));
            $this->assertSame(['var/uploads/locked'], $sut->unreadable());
        } finally {
            chmod($this->projectDir . '/var/uploads/locked', 0o775);
        }
    }

    public function testReportsAnUnreadableConfiguredDirectory(): void
    {
        if (0 === posix_geteuid()) {
            $this->markTestSkipped('Permissions are not enforced for root');
        }

        chmod($this->projectDir . '/var/storage', 0o000);

        try {
            $sut = $this->createSUT(['var/uploads', 'var/storage']);

            $this->assertSame(['var/uploads/signatures/1/signed.pdf'], array_keys($this->files($sut)));
            $this->assertSame(['var/storage'], $sut->unreadable());
        } finally {
            chmod($this->projectDir . '/var/storage', 0o775);
        }
    }

    public function testSkipsDirectoriesWithoutAccessPermissionAndReportsThem(): void
    {
        if (0 === posix_geteuid()) {
            $this->markTestSkipped('Permissions are not enforced for root');
        }

        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/var/uploads/locked/hidden.pdf', 'hidden');
        chmod($this->projectDir . '/var/uploads/locked', 0o444);

        try {
            $sut = $this->createSUT(['var/uploads'], mediaBackupEnabled: false);

            $this->assertSame([
                'var/uploads/library/account/logo.png',
                'var/uploads/signatures/1/signed.pdf',
            ], array_keys($this->files($sut)));
            $this->assertSame(['var/uploads/locked'], $sut->unreadable());
        } finally {
            chmod($this->projectDir . '/var/uploads/locked', 0o775);
        }
    }

    public function testReportsAConfiguredDirectoryWithoutAccessPermission(): void
    {
        if (0 === posix_geteuid()) {
            $this->markTestSkipped('Permissions are not enforced for root');
        }

        chmod($this->projectDir . '/var/storage', 0o444);

        try {
            $sut = $this->createSUT(['var/uploads', 'var/storage']);

            $this->assertSame(['var/uploads/signatures/1/signed.pdf'], array_keys($this->files($sut)));
            $this->assertSame(['var/storage'], $sut->unreadable());
        } finally {
            chmod($this->projectDir . '/var/storage', 0o775);
        }
    }

    public function testNoUnreadableDirectoriesByDefault(): void
    {
        $sut = $this->createSUT(['var/uploads', 'var/storage']);

        $this->files($sut);

        $this->assertSame([], $sut->unreadable());
    }

    public function testWriteCreatesTheDirectories(): void
    {
        $local = $this->projectDir . '/local';
        file_put_contents($local, 'restored');

        $sut = $this->createSUT(['var/uploads']);
        $sut->write('var/uploads/signatures/2/new.pdf', $local);

        $this->assertSame('restored', file_get_contents($this->projectDir . '/var/uploads/signatures/2/new.pdf'));
    }

    public function testWriteOutsideTheConfiguredDirectoriesIsRejected(): void
    {
        $local = $this->projectDir . '/local';
        file_put_contents($local, 'restored');

        $sut = $this->createSUT(['var/uploads']);

        try {
            $sut->write('var/uploads/../../evil.php', $local);
            $this->fail('Writing outside the configured directories must fail');
        } catch (SystemBackupException) {
            $this->assertFileDoesNotExist($this->projectDir . '/evil.php');
        }

        $this->expectException(SystemBackupException::class);

        $sut->write('var/sqlite/import.db', $local);
    }

    /**
     * @param list<string> $directories
     */
    private function createSUT(array $directories, bool $mediaBackupEnabled = true): FilesystemBackupSourceFiles
    {
        return new FilesystemBackupSourceFiles(
            $this->projectDir,
            $directories,
            $this->projectDir . '/var/uploads/library',
            $mediaBackupEnabled,
        );
    }

    /**
     * @return array<string, BackupSourceFile>
     */
    private function files(FilesystemBackupSourceFiles $sut): array
    {
        $files = [];

        foreach ($sut->files() as $file) {
            $files[$file->path] = $file;
        }

        ksort($files);

        return $files;
    }
}
