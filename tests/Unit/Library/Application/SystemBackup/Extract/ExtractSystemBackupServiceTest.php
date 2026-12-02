<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\SystemBackup\Extract;

use App\Library\Application\SystemBackup\Extract\ExtractSystemBackupRequest;
use App\Library\Application\SystemBackup\Extract\ExtractSystemBackupService;
use App\Library\Domain\Model\Media\NotStoredMediaException;
use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use App\Library\Domain\Model\SystemBackup\SystemBackupFilter;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupRepository;
use App\Library\Infrastructure\Persistence\InMemory\Repository\InMemorySystemBackupRepository;
use App\Library\Infrastructure\Storage\InMemoryMediaStorage;
use App\Library\Infrastructure\SystemBackup\SodiumBackupCipher;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupMother;
use App\Tests\Unit\Library\Infrastructure\SystemBackup\SodiumBackupCipherTest;
use App\Tests\Unit\Library\Infrastructure\SystemBackup\SystemBackupTemporaryDirectory;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class ExtractSystemBackupServiceTest extends TestCase
{
    private string $directory;

    private InMemorySystemBackupRepository $systemBackups;

    private InMemoryMediaStorage $backup;

    private SodiumBackupCipher $cipher;

    protected function setUp(): void
    {
        $this->directory = SystemBackupTemporaryDirectory::create();
        $this->systemBackups = new InMemorySystemBackupRepository();
        $this->backup = new InMemoryMediaStorage();
        $this->cipher = new SodiumBackupCipher(SodiumBackupCipherTest::key());
    }

    protected function tearDown(): void
    {
        SystemBackupTemporaryDirectory::remove($this->directory);
    }

    public function testExtractsAPath(): void
    {
        $this->storeEncrypted('test/database/2026/11/20261130-043000.secrets.enc', "APP_SECRET=abc\n");

        $response = $this->createSUT()(
            new ExtractSystemBackupRequest(outputPath: $this->directory . '/secrets.env', path: 'test/database/2026/11/20261130-043000.secrets.enc'),
            UserMother::systemUser(),
        );

        $this->assertSame('test/database/2026/11/20261130-043000.secrets.enc', $response->source);
        $this->assertSame(15, $response->size);
        $this->assertSame("APP_SECRET=abc\n", file_get_contents($this->directory . '/secrets.env'));
        $this->assertSame(0o600, fileperms($this->directory . '/secrets.env') & 0o777);
    }

    public function testExtractsTheLatestSuccessfulDump(): void
    {
        $older = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-29 04:30:00'));
        $latest = SystemBackupMother::completed(new \DateTimeImmutable('2026-11-30 04:30:00'));
        $this->systemBackups->add($older);
        $this->systemBackups->add($latest);
        $this->systemBackups->add(SystemBackupMother::failed(new \DateTimeImmutable('2026-12-01 04:30:00')));
        $this->storeEncrypted((string) $older->dumpPath(), 'older dump');
        $this->storeEncrypted((string) $latest->dumpPath(), 'latest dump');

        $response = $this->createSUT()(new ExtractSystemBackupRequest(outputPath: $this->directory . '/dump.sql.gz'), UserMother::systemUser());

        $this->assertSame($latest->dumpPath(), $response->source);
        $this->assertSame('latest dump', file_get_contents($this->directory . '/dump.sql.gz'));
    }

    public function testWithoutAnySuccessfulBackup(): void
    {
        $this->expectException(SystemBackupException::class);

        $this->createSUT()(new ExtractSystemBackupRequest(outputPath: $this->directory . '/dump.sql.gz'), UserMother::systemUser());
    }

    public function testUnknownPath(): void
    {
        $this->expectException(NotStoredMediaException::class);

        $this->createSUT()(
            new ExtractSystemBackupRequest(outputPath: $this->directory . '/dump.sql.gz', path: 'test/database/2026/11/unknown.sql.gz.enc'),
            UserMother::systemUser(),
        );
    }

    public function testDoesNotOverwriteTheOutput(): void
    {
        $this->storeEncrypted('test/files/var/uploads/a.pdf.enc', 'new');
        file_put_contents($this->directory . '/a.pdf', 'existing');

        try {
            $this->createSUT()(
                new ExtractSystemBackupRequest(outputPath: $this->directory . '/a.pdf', path: 'test/files/var/uploads/a.pdf.enc'),
                UserMother::systemUser(),
            );
            $this->fail('An existing output must not be overwritten');
        } catch (\InvalidArgumentException) {
            $this->assertSame('existing', file_get_contents($this->directory . '/a.pdf'));
        }
    }

    public function testTamperedContent(): void
    {
        $this->storeEncrypted('test/files/var/uploads/a.pdf.enc', 'contents');
        $stream = $this->backup->read('test/files/var/uploads/a.pdf.enc');
        $encrypted = (string) stream_get_contents($stream);
        fclose($stream);
        $encrypted[30] = chr(ord($encrypted[30]) ^ 1);
        file_put_contents($this->directory . '/tampered', $encrypted);
        $this->backup->write('test/files/var/uploads/a.pdf.enc', $this->directory . '/tampered');

        try {
            $this->createSUT()(
                new ExtractSystemBackupRequest(outputPath: $this->directory . '/a.pdf', path: 'test/files/var/uploads/a.pdf.enc'),
                UserMother::systemUser(),
            );
            $this->fail('Tampered content must not be decrypted');
        } catch (SystemBackupException) {
            $this->assertFileDoesNotExist($this->directory . '/a.pdf');
        }
    }

    public function testDecryptsALocalFileWithoutTheStorageOrTheRepositories(): void
    {
        $this->cipher->encrypt($this->plainFile('downloaded dump'), $this->directory . '/downloaded.enc');
        $this->backup->markUnavailable();

        $repository = new class implements SystemBackupRepository {
            public function add(SystemBackup $systemBackup): void
            {
                throw new \LogicException('The repository must not be used');
            }

            public function find(SystemBackupId $systemBackupId): ?SystemBackup
            {
                throw new \LogicException('The repository must not be used');
            }

            public function findByFilter(SystemBackupFilter $filter): array
            {
                throw new \LogicException('The repository must not be used');
            }

            public function totalResultsByFilter(SystemBackupFilter $filter): int
            {
                throw new \LogicException('The repository must not be used');
            }

            public function findWithDump(): array
            {
                throw new \LogicException('The repository must not be used');
            }

            public function findSuccessfulStartedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array
            {
                throw new \LogicException('The repository must not be used');
            }

            public function findLatestSuccessful(): ?SystemBackup
            {
                throw new \LogicException('The repository must not be used');
            }
        };

        $response = (new ExtractSystemBackupService($repository, $this->backup, $this->cipher))(
            new ExtractSystemBackupRequest(outputPath: $this->directory . '/dump.sql.gz', inputPath: $this->directory . '/downloaded.enc'),
            UserMother::systemUser(),
        );

        $this->assertSame($this->directory . '/downloaded.enc', $response->source);
        $this->assertSame('downloaded dump', file_get_contents($this->directory . '/dump.sql.gz'));
        $this->assertSame(0o600, fileperms($this->directory . '/dump.sql.gz') & 0o777);
    }

    public function testMissingLocalFile(): void
    {
        $this->expectException(SystemBackupException::class);

        $this->createSUT()(
            new ExtractSystemBackupRequest(outputPath: $this->directory . '/dump.sql.gz', inputPath: $this->directory . '/missing.enc'),
            UserMother::systemUser(),
        );
    }

    public function testPathAndInputPathAtTheSameTime(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createSUT()(
            new ExtractSystemBackupRequest(outputPath: $this->directory . '/dump.sql.gz', path: 'test/a.enc', inputPath: $this->directory . '/a.enc'),
            UserMother::systemUser(),
        );
    }

    private function createSUT(): ExtractSystemBackupService
    {
        return new ExtractSystemBackupService($this->systemBackups, $this->backup, $this->cipher);
    }

    private function storeEncrypted(string $path, string $contents): void
    {
        $encrypted = $this->directory . '/encrypted-' . bin2hex(random_bytes(4));
        $this->cipher->encrypt($this->plainFile($contents), $encrypted);
        $this->backup->write($path, $encrypted);
    }

    private function plainFile(string $contents): string
    {
        $path = $this->directory . '/plain-' . bin2hex(random_bytes(4));
        file_put_contents($path, $contents);

        return $path;
    }
}
