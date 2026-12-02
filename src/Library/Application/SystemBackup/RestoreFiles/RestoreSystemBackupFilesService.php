<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\RestoreFiles;

use App\Library\Application\SystemBackup\SystemBackupPaths;
use App\Library\Domain\Model\Media\MediaStorage;
use App\Library\Domain\Model\SystemBackup\BackupCipher;
use App\Library\Domain\Model\SystemBackup\BackupSourceFiles;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use App\Library\Domain\Model\SystemBackup\SystemBackupFileRepository;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;
use Psr\Log\LoggerInterface;

class RestoreSystemBackupFilesService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    private const string TEMPORARY_PREFIX = 'system-backup-restore';

    public function __construct(
        private readonly SystemBackupFileRepository $files,
        private readonly BackupSourceFiles $sourceFiles,
        private readonly MediaStorage $backup,
        private readonly BackupCipher $cipher,
        private readonly SystemBackupPaths $paths,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(RestoreSystemBackupFilesRequest $request, User $user): RestoreSystemBackupFilesResponse
    {
        $restored = 0;
        $alreadyPresent = 0;
        $missingInBackup = 0;
        $excluded = 0;
        $failures = [];
        $paths = [];
        $afterPath = '';
        $maxFailures = max(1, $request->maxFailures);

        while (true) {
            $rows = $this->files->findNotRemoved(max(1, $request->batchSize), $afterPath);

            if ([] === $rows) {
                break;
            }

            foreach ($rows as $row) {
                $path = $row->path();
                $afterPath = $path;

                if ('' !== $request->pathPrefix && !str_starts_with($path, $request->pathPrefix)) {
                    continue;
                }

                try {
                    if ($this->sourceFiles->isExcluded($path)) {
                        ++$excluded;

                        continue;
                    }

                    if (!$request->overwrite && $this->sourceFiles->exists($path)) {
                        ++$alreadyPresent;

                        continue;
                    }

                    if (!$this->backup->exists($this->paths->file($path))) {
                        ++$missingInBackup;

                        continue;
                    }

                    if (!$request->dryRun) {
                        $this->restore($path);
                    }

                    $paths[] = $path;
                    ++$restored;
                } catch (\Throwable $exception) {
                    $failures[] = sprintf('%s: %s', $path, $exception->getMessage());

                    $this->logger->error('System backup restore failure', [
                        'path' => $path,
                        'exception' => $exception,
                    ]);

                    if (count($failures) >= $maxFailures) {
                        break 2;
                    }
                }
            }
        }

        return new RestoreSystemBackupFilesResponse(
            restored: $restored,
            alreadyPresent: $alreadyPresent,
            missingInBackup: $missingInBackup,
            excluded: $excluded,
            failures: $failures,
            paths: $paths,
        );
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof RestoreSystemBackupFilesRequest;
    }

    private function restore(string $path): void
    {
        $encrypted = $this->temporaryFile();
        $plain = $this->temporaryFile();

        try {
            $stream = $this->backup->read($this->paths->file($path));
            $output = @fopen($encrypted, 'wb');

            if (false === $output) {
                fclose($stream);

                throw new SystemBackupException('Unable to write a temporary file');
            }

            try {
                if (false === stream_copy_to_stream($stream, $output)) {
                    throw new SystemBackupException('Unable to download the file');
                }
            } finally {
                fclose($stream);
                fclose($output);
            }

            $this->cipher->decrypt($encrypted, $plain);
            $this->sourceFiles->write($path, $plain);
        } finally {
            @unlink($encrypted);
            @unlink($plain);
        }
    }

    private function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), self::TEMPORARY_PREFIX);

        if (false === $path) {
            throw new SystemBackupException('Unable to create a temporary file');
        }

        return $path;
    }
}
