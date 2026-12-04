<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\SystemBackup\Run;

use App\Library\Application\SystemBackup\Run\RunSystemBackupRequest;
use App\Library\Application\SystemBackup\Run\RunSystemBackupService;
use App\Library\Application\SystemBackup\SystemBackupPaths;
use App\Library\Application\SystemBackup\SystemBackupRetentionPolicy;
use App\Library\Domain\Model\Media\MediaStorage;
use App\Library\Domain\Model\Media\NotStoredMediaException;
use App\Library\Domain\Model\SystemBackup\BackupSourceFile;
use App\Library\Domain\Model\SystemBackup\BackupSourceFiles;
use App\Library\Domain\Model\SystemBackup\DatabaseDumper;
use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use App\Library\Domain\Model\SystemBackup\SystemBackupFailure;
use App\Library\Domain\Model\SystemBackup\SystemBackupFile;
use App\Library\Domain\Model\SystemBackup\SystemBackupFilter;
use App\Library\Domain\Model\SystemBackup\SystemBackupPurgeFinished;
use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;
use App\Library\Infrastructure\Persistence\InMemory\Repository\InMemorySystemBackupFileRepository;
use App\Library\Infrastructure\Persistence\InMemory\Repository\InMemorySystemBackupRepository;
use App\Library\Infrastructure\SystemBackup\ConfiguredBackupDestination;
use App\Library\Infrastructure\SystemBackup\FilesystemBackupSourceFiles;
use App\Library\Infrastructure\SystemBackup\InMemoryBackupSecrets;
use App\Library\Infrastructure\SystemBackup\InMemoryDatabaseDumper;
use App\Library\Infrastructure\SystemBackup\SodiumBackupCipher;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupFileMother;
use App\Tests\Unit\Library\Domain\Model\SystemBackup\SystemBackupMother;
use App\Tests\Unit\Library\Infrastructure\SystemBackup\RecordingMediaStorage;
use App\Tests\Unit\Library\Infrastructure\SystemBackup\SodiumBackupCipherTest;
use App\Tests\Unit\Library\Infrastructure\SystemBackup\SystemBackupTemporaryDirectory;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\Persistence\SpyUnitOfWorkReleaser;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class RunSystemBackupServiceTest extends TestCase
{
    private string $projectDir;

    private InMemorySystemBackupRepository $systemBackups;

    private InMemorySystemBackupFileRepository $files;

    private RecordingMediaStorage $backup;

    private InMemoryDatabaseDumper $dumper;

    private InMemoryBackupSecrets $secrets;

    private \DateTimeImmutable $now;

    /** @var list<string> */
    private array $temporaryFilesBefore;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->temporaryFilesBefore = $this->temporaryFiles();
        $this->projectDir = SystemBackupTemporaryDirectory::create();
        $this->systemBackups = new InMemorySystemBackupRepository();
        $this->files = new InMemorySystemBackupFileRepository();
        $this->backup = new RecordingMediaStorage();
        $this->dumper = new InMemoryDatabaseDumper();
        $this->secrets = new InMemoryBackupSecrets();
        $this->now = new \DateTimeImmutable('2026-11-30 04:30:00', new \DateTimeZone('UTC'));

        $this->putFile('var/uploads/signatures/1/signed.pdf', 'signed document');
        $this->putFile('var/uploads/assistant/conversations/a.txt', 'attachment');
    }

    protected function tearDown(): void
    {
        SystemBackupTemporaryDirectory::remove($this->projectDir);

        $this->assertSame($this->temporaryFilesBefore, $this->temporaryFiles());
    }

    public function testDisabledDoesNothing(): void
    {
        $response = $this->createSUT(enabled: false)($this->request(), UserMother::systemUser());

        $this->assertFalse($response->enabled);
        $this->assertNull($response->status);
        $this->assertSame(0, $this->systemBackups->totalResultsByFilter(new SystemBackupFilter()));
        $this->assertSame([], $this->writtenPaths());
    }

    public function testUseCase(): void
    {
        $response = $this->createSUT()($this->request(), UserMother::systemUser());

        $this->assertTrue($response->enabled);
        $this->assertSame(SystemBackupStatus::Completed, $response->status);
        $this->assertSame(2, $response->filesCopied);
        $this->assertSame(0, $response->filesUnchanged);
        $this->assertSame(0, $response->filesFailed);
        $this->assertSame([], $response->failures);
        $this->assertSame('test/database/2026/11/20261130-043000.sql.gz.enc', $response->dumpPath);

        $this->assertSame('signed document', $this->decrypt('test/files/var/uploads/signatures/1/signed.pdf.enc'));
        $this->assertSame('attachment', $this->decrypt('test/files/var/uploads/assistant/conversations/a.txt.enc'));
        $this->assertSame("APP_SECRET=test-app-secret\nSIGNATURE_HMAC_SECRET=test-hmac-secret\n", $this->decrypt('test/database/2026/11/20261130-043000.secrets.enc'));
        $this->assertSame(InMemoryDatabaseDumper::CONTENTS, gzdecode($this->decrypt('test/database/2026/11/20261130-043000.sql.gz.enc')));
        $this->assertStringNotContainsString('signed document', $this->stored('test/files/var/uploads/signatures/1/signed.pdf.enc'));
        $this->assertStringNotContainsString('test-app-secret', $this->stored('test/database/2026/11/20261130-043000.secrets.enc'));

        $systemBackup = $this->onlyBackup();

        $this->assertSame(SystemBackupStatus::Completed, $systemBackup->status());
        $this->assertSame('test/database/2026/11/20261130-043000.secrets.enc', $systemBackup->secretsPath());
        $this->assertSame(strlen($this->stored('test/database/2026/11/20261130-043000.sql.gz.enc')), $systemBackup->dumpSize());
        $this->assertSame(hash('sha256', $this->stored('test/database/2026/11/20261130-043000.sql.gz.enc')), $systemBackup->dumpChecksum());
        $this->assertSame(2, $systemBackup->filesCopied());
        $this->assertNotNull($systemBackup->finishedAt());

        $row = $this->files->findByPaths(['var/uploads/signatures/1/signed.pdf'])['var/uploads/signatures/1/signed.pdf'] ?? null;

        $this->assertNotNull($row);
        $this->assertSame(15, $row->size());
        $this->assertSame($this->now, $row->backedUpAt());
    }

    public function testEveryUploadedPathStartsWithThePlatform(): void
    {
        $this->createSUT(platform: 'balance')($this->request(), UserMother::systemUser());

        $this->assertNotEmpty($this->writtenPaths());

        foreach ($this->writtenPaths() as $path) {
            $this->assertStringStartsWith('balance/', $path);
        }
    }

    public function testSecondRunDoesNotUploadTheFilesAgain(): void
    {
        $this->createSUT()($this->request(), UserMother::systemUser());
        $this->backup->written = [];

        $response = $this->createSUT()($this->request($this->now->modify('+1 day')), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Completed, $response->status);
        $this->assertSame(0, $response->filesCopied);
        $this->assertSame(2, $response->filesUnchanged);
        $this->assertSame([
            'test/database/2026/12/20261201-043000.secrets.enc',
            'test/database/2026/12/20261201-043000.sql.gz.enc',
        ], $this->writtenPaths());
    }

    public function testModifiedFileIsUploadedAgain(): void
    {
        $this->createSUT()($this->request(), UserMother::systemUser());

        $this->putFile('var/uploads/signatures/1/signed.pdf', 'signed document v2');

        $response = $this->createSUT()($this->request($this->now->modify('+1 day')), UserMother::systemUser());

        $this->assertSame(1, $response->filesCopied);
        $this->assertSame(1, $response->filesUnchanged);
        $this->assertSame('signed document v2', $this->decrypt('test/files/var/uploads/signatures/1/signed.pdf.enc'));
    }

    public function testLibraryFilesThatLeaveTheScopeArePurgedAtOnce(): void
    {
        $this->putFile('var/uploads/library/account/logo.png', 'logo');

        $first = $this->createSUT(mediaBackupEnabled: false)($this->request(), UserMother::systemUser());

        $this->assertSame(3, $first->filesCopied);

        $second = $this->createSUT(mediaBackupEnabled: true)($this->request($this->now->modify('+1 day')), UserMother::systemUser());

        $this->assertSame(1, $second->filesPurged);
        $this->assertSame(0, $second->filesRemoved);
        $this->assertSame([], $this->files->findByPaths(['var/uploads/library/account/logo.png']));
        $this->assertFalse($this->backup->exists('test/files/var/uploads/library/account/logo.png.enc'));
    }

    public function testExcludedFileIsPurgedAtOnce(): void
    {
        $this->putFile('var/uploads/tmp/a.log', 'temporary');

        $first = $this->createSUT()($this->request(), UserMother::systemUser());

        $this->assertSame(3, $first->filesCopied);

        $second = $this->createSUT(excludedDirectories: ['var/uploads/tmp'])($this->request($this->now->modify('+1 day')), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Completed, $second->status);
        $this->assertSame(1, $second->filesPurged);
        $this->assertSame(0, $second->filesRemoved);
        $this->assertSame(2, $second->filesUnchanged);
        $this->assertSame([], $this->files->findByPaths(['var/uploads/tmp/a.log']));
        $this->assertFalse($this->backup->exists('test/files/var/uploads/tmp/a.log.enc'));
        $this->assertFalse($this->row('var/uploads/signatures/1/signed.pdf')->isRemoved());
        $this->assertTrue($this->backup->exists('test/files/var/uploads/signatures/1/signed.pdf.enc'));
    }

    public function testExcludedFileIsOnlyMarkedAsRemovedWithoutRetention(): void
    {
        $this->putFile('var/uploads/tmp/a.log', 'temporary');

        $this->createSUT(retentionDays: 0)($this->request(), UserMother::systemUser());

        $second = $this->createSUT(retentionDays: 0, excludedDirectories: ['var/uploads/tmp'])($this->request($this->now->modify('+1 day')), UserMother::systemUser());

        $this->assertSame(0, $second->filesPurged);
        $this->assertSame(1, $second->filesRemoved);
        $this->assertTrue($this->row('var/uploads/tmp/a.log')->isRemoved());
        $this->assertTrue($this->backup->exists('test/files/var/uploads/tmp/a.log.enc'));
    }

    public function testExcludedFileDeletionFailureKeepsTheRow(): void
    {
        $this->putFile('var/uploads/tmp/a.log', 'temporary');
        $this->putFile('var/uploads/tmp/b.log', 'temporary');

        $this->createSUT()($this->request(), UserMother::systemUser());

        $this->backup->failDeletes();

        $second = $this->createSUT(excludedDirectories: ['var/uploads/tmp'])($this->request($this->now->modify('+1 day')), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $second->status);
        $this->assertSame(0, $second->filesPurged);
        $this->assertSame(0, $second->filesRemoved);
        $this->assertSame(0, $second->filesFailed);
        $this->assertCount(1, $second->failures);
        $this->assertFalse($this->row('var/uploads/tmp/a.log')->isRemoved());
        $this->assertFalse($this->row('var/uploads/tmp/b.log')->isRemoved());
        $this->assertTrue($this->backup->exists('test/files/var/uploads/tmp/a.log.enc'));
        $this->assertTrue($this->backup->exists('test/files/var/uploads/tmp/b.log.enc'));
        $this->assertStringStartsWith('var/uploads/tmp/a.log: ', (string) $this->currentBackup()->error());

        $this->backup->allowDeletes();

        $third = $this->createSUT(excludedDirectories: ['var/uploads/tmp'])($this->request($this->now->modify('+2 days')), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Completed, $third->status);
        $this->assertSame(2, $third->filesPurged);
        $this->assertSame(0, $third->filesRemoved);
        $this->assertSame([], $this->files->findByPaths(['var/uploads/tmp/a.log', 'var/uploads/tmp/b.log']));
        $this->assertFalse($this->backup->exists('test/files/var/uploads/tmp/a.log.enc'));
        $this->assertFalse($this->backup->exists('test/files/var/uploads/tmp/b.log.enc'));
    }

    public function testInvalidExclusionCompletesWithErrorsWithoutTouchingFiles(): void
    {
        $this->createSUT()($this->request(), UserMother::systemUser());

        $second = $this->createSUT(excludedDirectories: ['var/uploads'])($this->request($this->now->modify('+1 day')), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $second->status);
        $this->assertSame(0, $second->filesRemoved);
        $this->assertSame(0, $second->filesPurged);
        $this->assertStringContainsString('covers the whole source directory', $second->failures[0]);
        $this->assertFalse($this->row('var/uploads/signatures/1/signed.pdf')->isRemoved());
        $this->assertTrue($this->backup->exists('test/files/var/uploads/signatures/1/signed.pdf.enc'));
        $this->assertTrue($this->currentBackup()->hasDump());
    }

    public function testDisappearedFileIsMarkedAndCopiedAgainWhenItReappears(): void
    {
        $this->createSUT()($this->request(), UserMother::systemUser());

        unlink($this->projectDir . '/var/uploads/signatures/1/signed.pdf');

        $second = $this->createSUT()($this->request($this->now->modify('+1 day')), UserMother::systemUser());

        $this->assertSame(1, $second->filesRemoved);
        $this->assertTrue($this->row('var/uploads/signatures/1/signed.pdf')->isRemoved());

        $this->putFile('var/uploads/signatures/1/signed.pdf', 'signed document');

        $third = $this->createSUT()($this->request($this->now->modify('+2 days')), UserMother::systemUser());

        $this->assertSame(1, $third->filesCopied);
        $this->assertSame(0, $third->filesRemoved);
        $this->assertFalse($this->row('var/uploads/signatures/1/signed.pdf')->isRemoved());
    }

    public function testAFileFailureDoesNotPreventTheDump(): void
    {
        $sourceFiles = $this->sourceFilesWith([
            SystemBackupFileMother::sourceFile('var/uploads/broken.pdf', absolutePath: $this->projectDir . '/missing.pdf'),
        ]);

        $response = $this->createSUT(sourceFiles: $sourceFiles)($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $response->status);
        $this->assertSame(1, $response->filesFailed);
        $this->assertSame(2, $response->filesCopied);
        $this->assertNotNull($response->dumpPath);
        $this->assertTrue($this->backup->exists('test/database/2026/11/20261130-043000.sql.gz.enc'));
        $this->assertStringStartsWith('var/uploads/broken.pdf: ', (string) $this->onlyBackup()->error());
    }

    public function testMaxFailuresStopsTheFilesPhaseWithoutMarkingRemovedFiles(): void
    {
        $this->files->save(SystemBackupFileMother::forPath('var/uploads/gone.pdf'));

        $sourceFiles = $this->sourceFilesWith([
            SystemBackupFileMother::sourceFile('var/uploads/broken-1.pdf', absolutePath: $this->projectDir . '/missing-1.pdf'),
            SystemBackupFileMother::sourceFile('var/uploads/broken-2.pdf', absolutePath: $this->projectDir . '/missing-2.pdf'),
        ], prepend: true);

        $response = $this->createSUT(sourceFiles: $sourceFiles)(
            new RunSystemBackupRequest($this->now, maxFailures: 2),
            UserMother::systemUser(),
        );

        $this->assertSame(2, $response->filesFailed);
        $this->assertSame(0, $response->filesCopied);
        $this->assertSame(0, $response->filesRemoved);
        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $response->status);
        $this->assertFalse($this->row('var/uploads/gone.pdf')->isRemoved());
    }

    public function testUnreadableDirectoryCountsAsFailureWithoutMarkingRemovedFiles(): void
    {
        $this->files->save(SystemBackupFileMother::forPath('var/uploads/gone.pdf'));

        $sourceFiles = $this->sourceFilesWith([], unreadable: ['var/uploads/locked']);

        $response = $this->createSUT(sourceFiles: $sourceFiles)($this->request(), UserMother::systemUser());

        $this->assertSame(2, $response->filesCopied);
        $this->assertSame(1, $response->filesFailed);
        $this->assertSame(0, $response->filesRemoved);
        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $response->status);
        $this->assertFalse($this->row('var/uploads/gone.pdf')->isRemoved());
        $this->assertStringStartsWith('var/uploads/locked: ', (string) $this->onlyBackup()->error());
    }

    public function testPathLongerThanTheLimitFailsWithoutUploading(): void
    {
        $longPath = 'var/uploads/' . str_repeat('a', 1020) . '.pdf';
        $sourceFiles = $this->sourceFilesWith([
            SystemBackupFileMother::sourceFile($longPath, absolutePath: $this->projectDir . '/var/uploads/signatures/1/signed.pdf'),
        ]);

        $response = $this->createSUT(sourceFiles: $sourceFiles)($this->request(), UserMother::systemUser());

        $this->assertSame(1, $response->filesFailed);
        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $response->status);
        $this->assertNotContains('test/files/' . $longPath . '.enc', $this->writtenPaths());
        $this->assertSame([], $this->files->findByPaths([$longPath]));
    }

    public function testDumperFailure(): void
    {
        $this->dumper->failWith('mysqldump: command not found');

        $response = $this->createSUT()($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Failed, $response->status);
        $this->assertNull($response->dumpPath);
        $this->assertSame(0, $response->dumpsPurged);
        $this->assertContains('database: mysqldump: command not found', $response->failures);
        $this->assertFalse($this->backup->exists('test/database/2026/11/20261130-043000.sql.gz.enc'));

        $systemBackup = $this->onlyBackup();

        $this->assertSame(SystemBackupStatus::Failed, $systemBackup->status());
        $this->assertSame('mysqldump: command not found', $systemBackup->error());
        $this->assertSame(2, $systemBackup->filesCopied());
    }

    public function testStorageFailureFailsTheBackup(): void
    {
        $this->backup->markUnavailable();

        $response = $this->createSUT()($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Failed, $response->status);
        $this->assertSame(2, $response->filesFailed);
    }

    public function testInvalidKeyUploadsNothing(): void
    {
        $response = $this->createSUT(key: 'not-a-key')($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Failed, $response->status);
        $this->assertSame([], $this->writtenPaths());
        $this->assertSame([], $this->files->findNotRemoved(10));
    }

    public function testEmptyKeyUploadsNothing(): void
    {
        $response = $this->createSUT(key: '')($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Failed, $response->status);
        $this->assertSame([], $this->writtenPaths());
    }

    public function testEmptyPlatformUploadsNothing(): void
    {
        $response = $this->createSUT(platform: '')($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Failed, $response->status);
        $this->assertSame([], $this->writtenPaths());
    }

    public function testInvalidPlatformUploadsNothing(): void
    {
        $response = $this->createSUT(platform: 'Hydra/Prod')($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Failed, $response->status);
        $this->assertSame([], $this->writtenPaths());
    }

    public function testMissingSecretCompletesWithErrors(): void
    {
        $this->secrets->failWith('Missing environment variables for the system backup secrets: SIGNATURE_HMAC_SECRET');

        $response = $this->createSUT()($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $response->status);
        $this->assertNotNull($response->dumpPath);

        $systemBackup = $this->onlyBackup();

        $this->assertNull($systemBackup->secretsPath());
        $this->assertStringStartsWith('secrets: ', (string) $systemBackup->error());
        $this->assertFalse($this->backup->exists('test/database/2026/11/20261130-043000.secrets.enc'));
    }

    public function testPurgesDumpsAndSecretsAccordingToThePolicy(): void
    {
        $expired = $this->existingBackup(new \DateTimeImmutable('2026-11-10 04:30:00', new \DateTimeZone('UTC')));
        $firstOfMonth = $this->existingBackup(new \DateTimeImmutable('2026-11-01 04:30:00', new \DateTimeZone('UTC')));
        $recent = $this->existingBackup(new \DateTimeImmutable('2026-11-20 04:30:00', new \DateTimeZone('UTC')));

        $response = $this->createSUT()($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::Completed, $response->status);
        $this->assertSame(1, $response->dumpsPurged);
        $this->assertNotNull($expired->dumpPurgedAt());
        $this->assertFalse($this->backup->exists((string) $expired->dumpPath()));
        $this->assertFalse($this->backup->exists((string) $expired->secretsPath()));
        $this->assertNull($firstOfMonth->dumpPurgedAt());
        $this->assertTrue($this->backup->exists((string) $firstOfMonth->dumpPath()));
        $this->assertNull($recent->dumpPurgedAt());
    }

    public function testPurgesFilesRemovedMoreThanThreeMonthsAgo(): void
    {
        $this->files->save(SystemBackupFileMother::removedAt('var/uploads/old.pdf', new \DateTimeImmutable('2026-08-01')));
        $this->files->save(SystemBackupFileMother::removedAt('var/uploads/recent.pdf', new \DateTimeImmutable('2026-10-01')));
        $this->backup->write('test/files/var/uploads/old.pdf.enc', $this->localFile('old'));
        $this->backup->write('test/files/var/uploads/recent.pdf.enc', $this->localFile('recent'));

        $response = $this->createSUT()($this->request(), UserMother::systemUser());

        $this->assertSame(1, $response->filesPurged);
        $this->assertSame([], $this->files->findByPaths(['var/uploads/old.pdf']));
        $this->assertFalse($this->backup->exists('test/files/var/uploads/old.pdf.enc'));
        $this->assertTrue($this->row('var/uploads/recent.pdf')->isRemoved());
        $this->assertTrue($this->backup->exists('test/files/var/uploads/recent.pdf.enc'));
    }

    public function testPurgeFailure(): void
    {
        $this->existingBackup(new \DateTimeImmutable('2026-11-01 04:30:00', new \DateTimeZone('UTC')));
        $expired = $this->existingBackup(new \DateTimeImmutable('2026-11-10 04:30:00', new \DateTimeZone('UTC')));
        $this->backup->failDeletes();

        $response = $this->createSUT()($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $response->status);
        $this->assertSame(0, $response->dumpsPurged);
        $this->assertStringStartsWith('purge: ', $response->failures[0]);
        $this->assertNull($expired->dumpPurgedAt());

        $current = $this->currentBackup();

        $this->assertStringContainsString('Unable to delete', (string) $current->error());
        $this->assertTrue($current->hasDump());
        $this->assertTrue($this->backup->exists((string) $current->dumpPath()));
    }

    public function testPurgeFailureKeepsTheFirstError(): void
    {
        $this->existingBackup(new \DateTimeImmutable('2026-11-01 04:30:00', new \DateTimeZone('UTC')));
        $this->existingBackup(new \DateTimeImmutable('2026-11-10 04:30:00', new \DateTimeZone('UTC')));
        $this->backup->failDeletes();

        $sourceFiles = $this->sourceFilesWith([
            SystemBackupFileMother::sourceFile('var/uploads/broken.pdf', absolutePath: $this->projectDir . '/missing.pdf'),
        ]);

        $response = $this->createSUT(sourceFiles: $sourceFiles)($this->request(), UserMother::systemUser());

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $response->status);
        $this->assertStringStartsWith('purge: ', $response->failures[1]);
        $this->assertStringStartsWith('var/uploads/broken.pdf: ', (string) $this->currentBackup()->error());
    }

    public function testRetentionZeroDoesNotPurge(): void
    {
        $expired = $this->existingBackup(new \DateTimeImmutable('2026-01-10 04:30:00', new \DateTimeZone('UTC')));
        $this->files->save(SystemBackupFileMother::removedAt('var/uploads/old.pdf', new \DateTimeImmutable('2026-01-01')));

        $response = $this->createSUT(retentionDays: 0)($this->request(), UserMother::systemUser());

        $this->assertSame(0, $response->dumpsPurged);
        $this->assertSame(0, $response->filesPurged);
        $this->assertNull($expired->dumpPurgedAt());
    }

    public function testStoresTheDestination(): void
    {
        $this->createSUT()($this->request(), UserMother::systemUser());

        $systemBackup = $this->onlyBackup();

        $this->assertSame('local', $systemBackup->storageDriver());
        $this->assertSame('/backups/system', $systemBackup->storageLocation());
    }

    public function testStoresEveryFailure(): void
    {
        $this->secrets->failWith('Missing APP_SECRET');
        $sourceFiles = $this->sourceFilesWith([
            SystemBackupFileMother::sourceFile('var/uploads/broken-1.pdf', absolutePath: $this->projectDir . '/missing-1.pdf'),
            SystemBackupFileMother::sourceFile('var/uploads/broken-2.pdf', absolutePath: $this->projectDir . '/missing-2.pdf'),
        ]);

        $this->createSUT(sourceFiles: $sourceFiles)($this->request(), UserMother::systemUser());

        $systemBackup = $this->onlyBackup();

        $this->assertSame(SystemBackupStatus::CompletedWithErrors, $systemBackup->status());
        $this->assertSame(['var/uploads/broken-1.pdf', 'var/uploads/broken-2.pdf', 'secrets'], $this->failureSubjects($systemBackup));
        $this->assertSame([1, 2, 3], array_map(static fn(SystemBackupFailure $failure): int => $failure->position(), $systemBackup->failures()));
    }

    public function testDumperFailureStoresTheFailures(): void
    {
        $this->dumper->failWith('mysqldump: command not found');

        $this->createSUT()($this->request(), UserMother::systemUser());

        $systemBackup = $this->onlyBackup();

        $this->assertSame(SystemBackupStatus::Failed, $systemBackup->status());
        $this->assertSame(['database'], $this->failureSubjects($systemBackup));
        $this->assertSame('mysqldump: command not found', $systemBackup->failures()[0]->message());
    }

    public function testPurgeFailureStoresThePurgeFailure(): void
    {
        $this->existingBackup(new \DateTimeImmutable('2026-11-01 04:30:00', new \DateTimeZone('UTC')));
        $this->existingBackup(new \DateTimeImmutable('2026-11-10 04:30:00', new \DateTimeZone('UTC')));
        $this->backup->failDeletes();

        $this->createSUT()($this->request(), UserMother::systemUser());

        $current = $this->currentBackup();

        $this->assertSame(['purge'], $this->failureSubjects($current));
        $this->assertStringContainsString('Unable to delete', $current->failures()[0]->message());
    }

    public function testRecordsThePurgeCounters(): void
    {
        $this->existingBackup(new \DateTimeImmutable('2026-11-01 04:30:00', new \DateTimeZone('UTC')));
        $this->existingBackup(new \DateTimeImmutable('2026-11-10 04:30:00', new \DateTimeZone('UTC')));
        $this->files->save(SystemBackupFileMother::removedAt('var/uploads/old-1.pdf', new \DateTimeImmutable('2026-08-01')));
        $this->files->save(SystemBackupFileMother::removedAt('var/uploads/old-2.pdf', new \DateTimeImmutable('2026-08-02')));
        $this->backup->write('test/files/var/uploads/old-1.pdf.enc', $this->localFile('old 1'));
        $this->backup->write('test/files/var/uploads/old-2.pdf.enc', $this->localFile('old 2'));
        $spySubscriber = new SpyDomainEventSubscriber();

        $this->createSUT()($this->request(), UserMother::systemUser());

        $current = $this->currentBackup();

        $this->assertSame(1, $current->dumpsPurged());
        $this->assertSame(2, $current->filesPurged());

        $events = $this->purgeFinishedEvents($spySubscriber);

        $this->assertCount(1, $events);
        $this->assertSame(1, $events[0]->dumpsPurged());
        $this->assertSame(2, $events[0]->filesPurged());
    }

    public function testNothingPurgedPublishesNoPurgeEvent(): void
    {
        $spySubscriber = new SpyDomainEventSubscriber();

        $this->createSUT()($this->request(), UserMother::systemUser());

        $systemBackup = $this->onlyBackup();

        $this->assertSame(0, $systemBackup->dumpsPurged());
        $this->assertSame(0, $systemBackup->filesPurged());
        $this->assertSame([], $this->purgeFinishedEvents($spySubscriber));
    }

    public function testExcludedPurgeIsRecordedWhenTheDatabaseFails(): void
    {
        $this->putFile('var/uploads/tmp/a.log', 'temporary');
        $this->createSUT()($this->request(), UserMother::systemUser());
        $this->dumper->failWith('mysqldump: command not found');

        $response = $this->createSUT(excludedDirectories: ['var/uploads/tmp'])($this->request($this->now->modify('+1 day')), UserMother::systemUser());

        $current = $this->currentBackup();

        $this->assertSame(SystemBackupStatus::Failed, $response->status);
        $this->assertSame(SystemBackupStatus::Failed, $current->status());
        $this->assertSame(1, $current->filesPurged());
        $this->assertSame(0, $current->dumpsPurged());
    }

    public function testConsoleFailuresKeepTheirFormat(): void
    {
        $this->secrets->failWith('Missing APP_SECRET');

        $response = $this->createSUT()($this->request(), UserMother::systemUser());

        $this->assertSame(['secrets: Missing APP_SECRET'], $response->failures);
    }

    public function testFailureMessageIncludesThePreviousExceptions(): void
    {
        $exception = new NotStoredMediaException('Unable to store media file at "x"', 0, new \RuntimeException('HTTP 503 returned'));

        $this->assertSame('Unable to store media file at "x" ← HTTP 503 returned', $this->signedFileFailureMessage($exception));
        $this->assertStringStartsWith('var/uploads/signatures/1/signed.pdf: Unable to store media file at "x" ← HTTP 503 returned', (string) $this->onlyBackup()->error());
    }

    public function testFailureMessageCollapsesWhitespace(): void
    {
        $exception = new NotStoredMediaException('Unable to store media file at "x"', 0, new \RuntimeException("HTTP 400 returned for \"u\".\n\nCode:    RequestTimeout\nMessage: slow"));

        $this->assertSame('Unable to store media file at "x" ← HTTP 400 returned for "u". Code: RequestTimeout Message: slow', $this->signedFileFailureMessage($exception));
    }

    public function testFailureMessageSkipsRepeatedAndEmptyCauses(): void
    {
        $exception = new \RuntimeException('A', 0, new \RuntimeException('A', 0, new \RuntimeException('', 0, new \RuntimeException('B'))));

        $this->assertSame('A ← B', $this->signedFileFailureMessage($exception));
    }

    public function testFailureMessageStopsAtFiveCauses(): void
    {
        $exception = new \RuntimeException('L7');

        foreach (range(6, 1) as $level) {
            $exception = new \RuntimeException(sprintf('L%d', $level), 0, $exception);
        }

        $this->assertSame('L1 ← L2 ← L3 ← L4 ← L5', $this->signedFileFailureMessage($exception));
    }

    public function testFailureWithoutMessageUsesTheExceptionClass(): void
    {
        $this->assertSame('RuntimeException', $this->signedFileFailureMessage(new \RuntimeException('')));
    }

    public function testDumperFailureErrorIncludesTheCause(): void
    {
        $dumper = new class implements DatabaseDumper {
            public function dump(string $targetPath): void
            {
                throw new SystemBackupException('Unable to dump the database', 0, new \RuntimeException('Access denied for user'));
            }
        };

        $this->createSUT(dumper: $dumper)($this->request(), UserMother::systemUser());

        $systemBackup = $this->onlyBackup();

        $this->assertSame(SystemBackupStatus::Failed, $systemBackup->status());
        $this->assertSame('Unable to dump the database ← Access denied for user', $systemBackup->error());
        $this->assertSame('Unable to dump the database ← Access denied for user', $systemBackup->failures()[0]->message());
    }

    private function signedFileFailureMessage(\Throwable $exception): string
    {
        $backup = new class ($exception) extends RecordingMediaStorage {
            public function __construct(private readonly \Throwable $exception) {}

            public function write(string $path, string $localPath): void
            {
                if (str_contains($path, 'signed.pdf')) {
                    throw $this->exception;
                }

                parent::write($path, $localPath);
            }
        };

        $this->createSUT(backup: $backup)($this->request(), UserMother::systemUser());

        foreach ($this->onlyBackup()->failures() as $failure) {
            if ('var/uploads/signatures/1/signed.pdf' === $failure->subject()) {
                return $failure->message();
            }
        }

        $this->fail('The signed file must have failed');
    }

    /**
     * @return list<string>
     */
    private function failureSubjects(SystemBackup $systemBackup): array
    {
        return array_map(static fn(SystemBackupFailure $failure): string => $failure->subject(), $systemBackup->failures());
    }

    /**
     * @return list<SystemBackupPurgeFinished>
     */
    private function purgeFinishedEvents(SpyDomainEventSubscriber $spySubscriber): array
    {
        return array_values(array_filter(
            $spySubscriber->events(),
            static fn(DomainEvent $event): bool => $event instanceof SystemBackupPurgeFinished,
        ));
    }

    /**
     * @param list<string> $excludedDirectories
     */
    private function createSUT(
        bool $enabled = true,
        ?string $key = null,
        string $platform = 'test',
        bool $mediaBackupEnabled = true,
        ?BackupSourceFiles $sourceFiles = null,
        int $retentionDays = 14,
        array $excludedDirectories = [],
        ?MediaStorage $backup = null,
        ?DatabaseDumper $dumper = null,
    ): RunSystemBackupService {
        return new RunSystemBackupService(
            systemBackups: $this->systemBackups,
            files: $this->files,
            sourceFiles: $sourceFiles ?? $this->sourceFiles($mediaBackupEnabled, $excludedDirectories),
            dumper: $dumper ?? $this->dumper,
            cipher: new SodiumBackupCipher($key ?? SodiumBackupCipherTest::key()),
            secrets: $this->secrets,
            backup: $backup ?? $this->backup,
            destination: new ConfiguredBackupDestination('local', ['local' => '/backups/system']),
            paths: new SystemBackupPaths($platform),
            retentionPolicy: new SystemBackupRetentionPolicy($retentionDays, 3),
            unitOfWorkReleaser: new SpyUnitOfWorkReleaser(),
            logger: new NullLogger(),
            enabled: $enabled,
            retentionDays: $retentionDays,
            monthlyRetentionMonths: 3,
        );
    }

    /**
     * @param list<string> $excludedDirectories
     */
    private function sourceFiles(bool $mediaBackupEnabled = true, array $excludedDirectories = []): FilesystemBackupSourceFiles
    {
        return new FilesystemBackupSourceFiles(
            $this->projectDir,
            ['var/uploads', 'var/assessment-reports', 'var/storage'],
            $this->projectDir . '/var/uploads/library',
            $mediaBackupEnabled,
            $excludedDirectories,
        );
    }

    /**
     * @param list<BackupSourceFile> $extra
     * @param list<string>           $unreadable
     */
    private function sourceFilesWith(array $extra, bool $prepend = false, array $unreadable = []): BackupSourceFiles
    {
        return new class ($this->sourceFiles(), $extra, $prepend, $unreadable) implements BackupSourceFiles {
            /**
             * @param list<BackupSourceFile> $extra
             * @param list<string>           $unreadable
             */
            public function __construct(
                private readonly BackupSourceFiles $inner,
                private readonly array $extra,
                private readonly bool $prepend,
                private readonly array $unreadable,
            ) {}

            /**
             * @return list<string>
             */
            public function unreadable(): array
            {
                return [...$this->inner->unreadable(), ...$this->unreadable];
            }

            public function files(): iterable
            {
                if ($this->prepend) {
                    yield from $this->extra;
                }

                yield from $this->inner->files();

                if (!$this->prepend) {
                    yield from $this->extra;
                }
            }

            public function exists(string $path): bool
            {
                return $this->inner->exists($path);
            }

            public function isExcluded(string $path): bool
            {
                return $this->inner->isExcluded($path);
            }

            public function write(string $path, string $localPath): void
            {
                $this->inner->write($path, $localPath);
            }
        };
    }

    private function request(?\DateTimeImmutable $now = null): RunSystemBackupRequest
    {
        return new RunSystemBackupRequest($now ?? $this->now);
    }

    private function existingBackup(\DateTimeImmutable $startedAt): SystemBackup
    {
        $systemBackup = SystemBackupMother::completed($startedAt);
        $this->systemBackups->add($systemBackup);
        $this->backup->write((string) $systemBackup->dumpPath(), $this->localFile('dump'));
        $this->backup->write((string) $systemBackup->secretsPath(), $this->localFile('secrets'));
        $this->backup->written = [];

        return $systemBackup;
    }

    private function currentBackup(): SystemBackup
    {
        $backups = $this->systemBackups->findByFilter(new SystemBackupFilter(limit: 1));

        $this->assertCount(1, $backups);

        return $backups[0];
    }

    private function onlyBackup(): SystemBackup
    {
        $backups = $this->systemBackups->findByFilter(new SystemBackupFilter());

        $this->assertCount(1, $backups);

        return $backups[0];
    }

    private function row(string $path): SystemBackupFile
    {
        $row = $this->files->findByPaths([$path])[$path] ?? null;

        $this->assertNotNull($row);

        return $row;
    }

    private function putFile(string $path, string $contents): void
    {
        SystemBackupTemporaryDirectory::putFile($this->projectDir . '/' . $path, $contents);
        touch($this->projectDir . '/' . $path, time() + strlen($contents));
        clearstatcache();
    }

    private function localFile(string $contents): string
    {
        $path = $this->projectDir . '/local-' . bin2hex(random_bytes(4));
        file_put_contents($path, $contents);

        return $path;
    }

    private function stored(string $path): string
    {
        $stream = $this->backup->read($path);
        $contents = (string) stream_get_contents($stream);
        fclose($stream);

        return $contents;
    }

    private function decrypt(string $path): string
    {
        $encrypted = $this->localFile($this->stored($path));
        $decrypted = $this->projectDir . '/decrypted-' . bin2hex(random_bytes(4));

        (new SodiumBackupCipher(SodiumBackupCipherTest::key()))->decrypt($encrypted, $decrypted);

        return (string) file_get_contents($decrypted);
    }

    /**
     * @return list<string>
     */
    private function writtenPaths(): array
    {
        return $this->backup->written;
    }

    /**
     * @return list<string>
     */
    private function temporaryFiles(): array
    {
        $files = glob(sys_get_temp_dir() . '/system-backup-run*');

        return false === $files ? [] : $files;
    }
}
