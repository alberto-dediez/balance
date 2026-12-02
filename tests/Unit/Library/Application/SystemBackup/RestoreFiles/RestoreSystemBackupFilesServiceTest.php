<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\SystemBackup\RestoreFiles;

use App\Library\Application\SystemBackup\RestoreFiles\RestoreSystemBackupFilesRequest;
use App\Library\Application\SystemBackup\RestoreFiles\RestoreSystemBackupFilesService;
use App\Library\Application\SystemBackup\SystemBackupPaths;
use App\Library\Infrastructure\Persistence\InMemory\Repository\InMemorySystemBackupFileRepository;
use App\Library\Infrastructure\Storage\InMemoryMediaStorage;
use App\Library\Infrastructure\SystemBackup\FilesystemBackupSourceFiles;
use App\Library\Infrastructure\SystemBackup\SodiumBackupCipher;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupFileMother;
use App\Tests\Unit\Library\Infrastructure\SystemBackup\SodiumBackupCipherTest;
use App\Tests\Unit\Library\Infrastructure\SystemBackup\SystemBackupTemporaryDirectory;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class RestoreSystemBackupFilesServiceTest extends TestCase
{
    private string $projectDir;

    private InMemorySystemBackupFileRepository $files;

    private InMemoryMediaStorage $backup;

    private SodiumBackupCipher $cipher;

    protected function setUp(): void
    {
        $this->projectDir = SystemBackupTemporaryDirectory::create();
        $this->files = new InMemorySystemBackupFileRepository();
        $this->backup = new InMemoryMediaStorage();
        $this->cipher = new SodiumBackupCipher(SodiumBackupCipherTest::key());
    }

    protected function tearDown(): void
    {
        SystemBackupTemporaryDirectory::remove($this->projectDir);
    }

    public function testRestoresTheMissingFiles(): void
    {
        $binary = random_bytes(70000);
        $this->backedUp('var/uploads/signatures/1/signed.pdf', $binary);
        $this->backedUp('var/uploads/signatures/1/Signed.pdf', 'other case');

        $response = $this->createSUT()(new RestoreSystemBackupFilesRequest(), UserMother::systemUser());

        $this->assertSame(2, $response->restored);
        $this->assertSame([], $response->failures);
        $this->assertSame($binary, file_get_contents($this->projectDir . '/var/uploads/signatures/1/signed.pdf'));
        $this->assertSame('other case', file_get_contents($this->projectDir . '/var/uploads/signatures/1/Signed.pdf'));
    }

    public function testDoesNotTouchThePresentFiles(): void
    {
        $this->backedUp('var/uploads/a.pdf', 'from backup');
        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/var/uploads/a.pdf', 'on disk');

        $response = $this->createSUT()(new RestoreSystemBackupFilesRequest(), UserMother::systemUser());

        $this->assertSame(0, $response->restored);
        $this->assertSame(1, $response->alreadyPresent);
        $this->assertSame('on disk', file_get_contents($this->projectDir . '/var/uploads/a.pdf'));
    }

    public function testOverwrite(): void
    {
        $this->backedUp('var/uploads/a.pdf', 'from backup');
        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/var/uploads/a.pdf', 'on disk');

        $response = $this->createSUT()(new RestoreSystemBackupFilesRequest(overwrite: true), UserMother::systemUser());

        $this->assertSame(1, $response->restored);
        $this->assertSame('from backup', file_get_contents($this->projectDir . '/var/uploads/a.pdf'));
    }

    public function testDryRun(): void
    {
        $this->backedUp('var/uploads/a.pdf', 'from backup');

        $response = $this->createSUT()(new RestoreSystemBackupFilesRequest(dryRun: true), UserMother::systemUser());

        $this->assertSame(1, $response->restored);
        $this->assertSame(['var/uploads/a.pdf'], $response->paths);
        $this->assertFileDoesNotExist($this->projectDir . '/var/uploads/a.pdf');
    }

    public function testPathPrefix(): void
    {
        $this->backedUp('var/uploads/signatures/1/a.pdf', 'a');
        $this->backedUp('var/uploads/assistant/b.txt', 'b');

        $response = $this->createSUT()(new RestoreSystemBackupFilesRequest(pathPrefix: 'var/uploads/signatures/', batchSize: 1), UserMother::systemUser());

        $this->assertSame(['var/uploads/signatures/1/a.pdf'], $response->paths);
        $this->assertFileDoesNotExist($this->projectDir . '/var/uploads/assistant/b.txt');
    }

    public function testFileMissingInTheBackup(): void
    {
        $this->files->save(SystemBackupFileMother::forPath('var/uploads/a.pdf'));

        $response = $this->createSUT()(new RestoreSystemBackupFilesRequest(), UserMother::systemUser());

        $this->assertSame(0, $response->restored);
        $this->assertSame(1, $response->missingInBackup);
    }

    public function testIgnoresTheFilesMarkedAsRemoved(): void
    {
        $this->backedUp('var/uploads/a.pdf', 'a');
        $this->files->save(SystemBackupFileMother::removedAt('var/uploads/a.pdf', new \DateTimeImmutable('2026-11-01')));

        $response = $this->createSUT()(new RestoreSystemBackupFilesRequest(), UserMother::systemUser());

        $this->assertSame(0, $response->restored);
        $this->assertFileDoesNotExist($this->projectDir . '/var/uploads/a.pdf');
    }

    public function testSkipsTheExcludedFiles(): void
    {
        $this->backedUp('var/uploads/tmp/a.log', 'a');

        foreach ([false, true] as $overwrite) {
            $response = $this->createSUT(['var/uploads/tmp'])(new RestoreSystemBackupFilesRequest(overwrite: $overwrite), UserMother::systemUser());

            $this->assertSame(0, $response->restored);
            $this->assertSame(1, $response->excluded);
            $this->assertSame([], $response->failures);
            $this->assertFileDoesNotExist($this->projectDir . '/var/uploads/tmp/a.log');
        }
    }

    /**
     * @param list<string> $excludedDirectories
     */
    private function createSUT(array $excludedDirectories = []): RestoreSystemBackupFilesService
    {
        return new RestoreSystemBackupFilesService(
            $this->files,
            new FilesystemBackupSourceFiles($this->projectDir, ['var/uploads'], $this->projectDir . '/var/uploads/library', true, $excludedDirectories),
            $this->backup,
            $this->cipher,
            new SystemBackupPaths('test'),
            new NullLogger(),
        );
    }

    private function backedUp(string $path, string $contents): void
    {
        $plain = $this->projectDir . '/plain-' . bin2hex(random_bytes(4));
        $encrypted = $plain . '.enc';
        file_put_contents($plain, $contents);
        $this->cipher->encrypt($plain, $encrypted);
        $this->backup->write((new SystemBackupPaths('test'))->file($path), $encrypted);
        $this->files->save(SystemBackupFileMother::forPath($path, strlen($contents)));
    }
}
