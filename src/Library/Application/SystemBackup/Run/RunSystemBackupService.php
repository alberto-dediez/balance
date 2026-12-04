<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\Run;

use App\Library\Application\SystemBackup\SystemBackupPaths;
use App\Library\Application\SystemBackup\SystemBackupRetentionPolicy;
use App\Library\Domain\Model\Media\MediaStorage;
use App\Library\Domain\Model\SystemBackup\BackupCipher;
use App\Library\Domain\Model\SystemBackup\BackupDestination;
use App\Library\Domain\Model\SystemBackup\BackupFailure;
use App\Library\Domain\Model\SystemBackup\BackupSecrets;
use App\Library\Domain\Model\SystemBackup\BackupSourceFile;
use App\Library\Domain\Model\SystemBackup\BackupSourceFiles;
use App\Library\Domain\Model\SystemBackup\DatabaseDumper;
use App\Library\Domain\Model\SystemBackup\SystemBackup;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use App\Library\Domain\Model\SystemBackup\SystemBackupFile;
use App\Library\Domain\Model\SystemBackup\SystemBackupFileRepository;
use App\Library\Domain\Model\SystemBackup\SystemBackupId;
use App\Library\Domain\Model\SystemBackup\SystemBackupRepository;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;
use App\Shared\Application\Persistence\UnitOfWorkReleaser;
use Psr\Log\LoggerInterface;

class RunSystemBackupService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    private const string TEMPORARY_PREFIX = 'system-backup-run';

    private const int MAX_CAUSES = 5;

    private const string CAUSE_SEPARATOR = ' ← ';

    private int $filesCopied = 0;

    private int $filesUnchanged = 0;

    private int $filesRemoved = 0;

    private int $filesFailed = 0;

    private int $dumpsPurged = 0;

    private int $filesPurged = 0;

    private bool $excludedPurgeFailed = false;

    /** @var list<BackupFailure> */
    private array $failures = [];

    /** @var list<string> */
    private array $temporaryFiles = [];

    public function __construct(
        private readonly SystemBackupRepository $systemBackups,
        private readonly SystemBackupFileRepository $files,
        private readonly BackupSourceFiles $sourceFiles,
        private readonly DatabaseDumper $dumper,
        private readonly BackupCipher $cipher,
        private readonly BackupSecrets $secrets,
        private readonly MediaStorage $backup,
        private readonly BackupDestination $destination,
        private readonly SystemBackupPaths $paths,
        private readonly SystemBackupRetentionPolicy $retentionPolicy,
        private readonly UnitOfWorkReleaser $unitOfWorkReleaser,
        private readonly LoggerInterface $logger,
        private readonly bool $enabled,
        private readonly int $retentionDays,
        private readonly int $monthlyRetentionMonths,
    ) {}

    public function __invoke(RunSystemBackupRequest $request, User $user): RunSystemBackupResponse
    {
        $this->filesCopied = 0;
        $this->filesUnchanged = 0;
        $this->filesRemoved = 0;
        $this->filesFailed = 0;
        $this->dumpsPurged = 0;
        $this->filesPurged = 0;
        $this->excludedPurgeFailed = false;
        $this->failures = [];
        $this->temporaryFiles = [];

        if (!$this->enabled) {
            return $this->response(false, null);
        }

        $id = SystemBackupId::generate();
        $this->systemBackups->add(SystemBackup::start($id, $request->now, $this->destination->driver(), $this->destination->location()));

        try {
            try {
                $this->paths->assertConfigured();
                $this->assertCipher();
            } catch (\Throwable $exception) {
                return $this->fail($id, $request, 'configuration', $exception);
            }

            $this->copyFiles($request);
            $secretsPath = $this->copySecrets($request);

            try {
                [$dumpPath, $dumpSize, $dumpChecksum] = $this->dump($request);
            } catch (\Throwable $exception) {
                return $this->fail($id, $request, 'database', $exception);
            }

            $systemBackup = $this->load($id);
            $systemBackup->complete(
                dumpPath: $dumpPath,
                dumpSize: $dumpSize,
                dumpChecksum: $dumpChecksum,
                secretsPath: $secretsPath,
                filesCopied: $this->filesCopied,
                filesUnchanged: $this->filesUnchanged,
                filesRemoved: $this->filesRemoved,
                filesFailed: $this->filesFailed,
                failures: $this->failures,
                finishedAt: $this->finishedAt($request),
            );
            $this->systemBackups->add($systemBackup);

            if ($this->retentionDays > 0) {
                $this->purge($id, $request);
            }

            $this->recordPurge($id);

            $systemBackup = $this->load($id);

            $this->logger->info('System backup run', [
                'status' => $systemBackup->status()->value,
                'dumpSize' => $dumpSize,
                'filesCopied' => $this->filesCopied,
                'filesUnchanged' => $this->filesUnchanged,
                'filesRemoved' => $this->filesRemoved,
                'filesFailed' => $this->filesFailed,
                'dumpsPurged' => $this->dumpsPurged,
                'filesPurged' => $this->filesPurged,
            ]);

            return $this->response(true, $systemBackup);
        } finally {
            $this->removeTemporaryFiles();
        }
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof RunSystemBackupRequest;
    }

    private function assertCipher(): void
    {
        $this->cipher->encrypt($this->temporaryFile(), $this->temporaryFile());
    }

    private function copyFiles(RunSystemBackupRequest $request): void
    {
        $batchSize = max(1, $request->batchSize);
        $batch = [];
        $completed = true;

        try {
            foreach ($this->sourceFiles->files() as $file) {
                $batch[] = $file;

                if (count($batch) < $batchSize) {
                    continue;
                }

                $completed = $this->copyBatch($batch, $request);
                $batch = [];

                if (!$completed) {
                    break;
                }
            }

            if ($completed && [] !== $batch) {
                $completed = $this->copyBatch($batch, $request);
            }

            $unreadable = $this->sourceFiles->unreadable();

            foreach ($unreadable as $directory) {
                ++$this->filesFailed;
                $this->recordFailure($directory, new SystemBackupException('Unable to read the directory'));
            }

            if ($completed && [] === $unreadable) {
                $this->markRemovedFiles($request);
            }
        } catch (\Throwable $exception) {
            $this->recordFailure('files', $exception);
        }
    }

    /**
     * @param list<BackupSourceFile> $batch
     */
    private function copyBatch(array $batch, RunSystemBackupRequest $request): bool
    {
        $rows = $this->files->findByPaths(array_values(array_filter(
            array_map(static fn(BackupSourceFile $file): string => $file->path, $batch),
            static fn(string $path): bool => strlen($path) <= SystemBackupFile::MAX_PATH_BYTES,
        )));

        foreach ($batch as $file) {
            try {
                if (strlen($file->path) > SystemBackupFile::MAX_PATH_BYTES) {
                    throw new SystemBackupException(sprintf('The path is longer than %d bytes', SystemBackupFile::MAX_PATH_BYTES));
                }

                $row = $rows[$file->path] ?? null;

                if (null !== $row && !$row->needsCopy($file)) {
                    ++$this->filesUnchanged;

                    continue;
                }

                $encrypted = $this->temporaryFile();
                $this->cipher->encrypt($file->absolutePath, $encrypted);
                $this->backup->write($this->paths->file($file->path), $encrypted);
                $this->removeTemporaryFile($encrypted);

                if (null === $row) {
                    $row = new SystemBackupFile($file->path, $file->size, $file->modifiedAt, $request->now);
                } else {
                    $row->refresh($file, $request->now);
                }

                $this->files->save($row);
                ++$this->filesCopied;
            } catch (\Throwable $exception) {
                ++$this->filesFailed;
                $this->recordFailure($file->path, $exception);

                if ($this->filesFailed >= max(1, $request->maxFailures)) {
                    $this->unitOfWorkReleaser->release();

                    return false;
                }
            }
        }

        $this->unitOfWorkReleaser->release();

        return true;
    }

    private function markRemovedFiles(RunSystemBackupRequest $request): void
    {
        $afterPath = '';

        while (true) {
            $rows = $this->files->findNotRemoved(max(1, $request->batchSize), $afterPath);

            if ([] === $rows) {
                return;
            }

            foreach ($rows as $row) {
                $afterPath = $row->path();

                if ($this->sourceFiles->exists($row->path())) {
                    continue;
                }

                if ($this->retentionDays > 0 && $this->sourceFiles->isExcluded($row->path())) {
                    if ($this->excludedPurgeFailed) {
                        continue;
                    }

                    $this->purgeExcluded($row);

                    continue;
                }

                $row->markRemoved($request->now);
                $this->files->save($row);
                ++$this->filesRemoved;
            }

            $this->unitOfWorkReleaser->release();
        }
    }

    private function purgeExcluded(SystemBackupFile $row): void
    {
        try {
            $this->backup->delete($this->paths->file($row->path()));
            $this->files->remove($row);
            ++$this->filesPurged;
        } catch (\Throwable $exception) {
            $this->excludedPurgeFailed = true;
            $this->recordFailure($row->path(), $exception);
        }
    }

    private function copySecrets(RunSystemBackupRequest $request): ?string
    {
        try {
            $plain = $this->temporaryFile();
            $encrypted = $this->temporaryFile();

            try {
                $this->secrets->writeTo($plain);
                $this->cipher->encrypt($plain, $encrypted);
            } finally {
                $this->removeTemporaryFile($plain);
            }

            $path = $this->paths->secrets($request->now);
            $this->backup->write($path, $encrypted);
            $this->removeTemporaryFile($encrypted);

            return $path;
        } catch (\Throwable $exception) {
            $this->recordFailure('secrets', $exception);

            return null;
        }
    }

    /**
     * @return array{string, int, string}
     */
    private function dump(RunSystemBackupRequest $request): array
    {
        $plain = $this->temporaryFile();
        $encrypted = $this->temporaryFile();

        try {
            $this->dumper->dump($plain);
            $this->cipher->encrypt($plain, $encrypted);
        } finally {
            $this->removeTemporaryFile($plain);
        }

        clearstatcache(true, $encrypted);

        $size = filesize($encrypted);
        $checksum = hash_file('sha256', $encrypted);

        if (false === $size || false === $checksum) {
            throw new SystemBackupException('Unable to read the encrypted database dump');
        }

        $path = $this->paths->dump($request->now);
        $this->backup->write($path, $encrypted);
        $this->removeTemporaryFile($encrypted);

        return [$path, $size, $checksum];
    }

    private function purge(SystemBackupId $id, RunSystemBackupRequest $request): void
    {
        $monthlyLimit = $request->now->modify(sprintf('-%d months', max(0, $this->monthlyRetentionMonths)));
        $from = $monthlyLimit->setTimezone(new \DateTimeZone('UTC'))->modify('first day of this month')->setTime(0, 0);

        try {
            $purgeable = $this->retentionPolicy->purgeable(
                $this->systemBackups->findWithDump(),
                $this->systemBackups->findSuccessfulStartedBetween($from, $request->now),
                $request->now,
            );

            foreach ($purgeable as $systemBackup) {
                $this->backup->delete((string) $systemBackup->dumpPath());

                if (null !== $systemBackup->secretsPath()) {
                    $this->backup->delete($systemBackup->secretsPath());
                }

                $systemBackup->markDumpPurged($request->now);
                $this->systemBackups->add($systemBackup);
                ++$this->dumpsPurged;
            }

            $this->unitOfWorkReleaser->release();

            while (true) {
                $expired = $this->files->findRemovedBefore($monthlyLimit, max(1, $request->batchSize));

                if ([] === $expired) {
                    return;
                }

                foreach ($expired as $file) {
                    $this->backup->delete($this->paths->file($file->path()));
                    $this->files->remove($file);
                    ++$this->filesPurged;
                }

                $this->unitOfWorkReleaser->release();
            }
        } catch (\Throwable $exception) {
            $this->recordFailure('purge', $exception);

            $systemBackup = $this->load($id);
            $systemBackup->reportPurgeFailure(self::describe($exception));
            $this->systemBackups->add($systemBackup);
        }
    }

    private function fail(SystemBackupId $id, RunSystemBackupRequest $request, string $subject, \Throwable $exception): RunSystemBackupResponse
    {
        $this->recordFailure($subject, $exception);

        $systemBackup = $this->load($id);
        $systemBackup->fail(
            error: self::describe($exception),
            failures: $this->failures,
            filesCopied: $this->filesCopied,
            filesUnchanged: $this->filesUnchanged,
            filesRemoved: $this->filesRemoved,
            filesFailed: $this->filesFailed,
            finishedAt: $this->finishedAt($request),
        );
        $this->systemBackups->add($systemBackup);

        $this->recordPurge($id);

        $this->logger->error('System backup failed', [
            'systemBackupId' => (string) $id,
            'exception' => $exception,
        ]);

        return $this->response(true, $systemBackup);
    }

    private function recordPurge(SystemBackupId $id): void
    {
        if ($this->dumpsPurged + $this->filesPurged <= 0) {
            return;
        }

        $systemBackup = $this->load($id);
        $systemBackup->recordPurge($this->dumpsPurged, $this->filesPurged);
        $this->systemBackups->add($systemBackup);
    }

    private function load(SystemBackupId $id): SystemBackup
    {
        $systemBackup = $this->systemBackups->find($id);

        if (null === $systemBackup) {
            throw new SystemBackupException(sprintf('System backup "%s" not found', $id));
        }

        return $systemBackup;
    }

    private function finishedAt(RunSystemBackupRequest $request): \DateTimeImmutable
    {
        $now = new \DateTimeImmutable('NOW');

        return $now < $request->now ? $request->now : $now;
    }

    private function recordFailure(string $subject, \Throwable $exception): void
    {
        $this->failures[] = new BackupFailure($subject, self::describe($exception));

        $this->logger->error('System backup failure', [
            'subject' => $subject,
            'exception' => $exception,
        ]);
    }

    private static function describe(\Throwable $exception): string
    {
        $messages = [];
        $current = $exception;

        for ($level = 0; null !== $current && $level < self::MAX_CAUSES; ++$level) {
            $message = trim((string) preg_replace('/\s+/u', ' ', $current->getMessage()));

            if ('' !== $message && $message !== end($messages)) {
                $messages[] = $message;
            }

            $current = $current->getPrevious();
        }

        if ([] === $messages) {
            return (new \ReflectionClass($exception))->getShortName();
        }

        return implode(self::CAUSE_SEPARATOR, $messages);
    }

    private function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), self::TEMPORARY_PREFIX);

        if (false === $path) {
            throw new SystemBackupException('Unable to create a temporary file');
        }

        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function removeTemporaryFile(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }

        $this->temporaryFiles = array_values(array_filter(
            $this->temporaryFiles,
            static fn(string $temporaryFile): bool => $temporaryFile !== $path,
        ));
    }

    private function removeTemporaryFiles(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        $this->temporaryFiles = [];
    }

    private function response(bool $enabled, ?SystemBackup $systemBackup): RunSystemBackupResponse
    {
        return new RunSystemBackupResponse(
            enabled: $enabled,
            status: $systemBackup?->status(),
            dumpPath: $systemBackup?->hasDump() ? $systemBackup->dumpPath() : null,
            dumpSize: $systemBackup?->hasDump() ? $systemBackup->dumpSize() : null,
            filesCopied: $this->filesCopied,
            filesUnchanged: $this->filesUnchanged,
            filesRemoved: $this->filesRemoved,
            filesFailed: $this->filesFailed,
            dumpsPurged: $this->dumpsPurged,
            filesPurged: $this->filesPurged,
            failures: array_map(static fn(BackupFailure $failure): string => (string) $failure, $this->failures),
        );
    }
}
