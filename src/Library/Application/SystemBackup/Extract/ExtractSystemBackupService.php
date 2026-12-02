<?php

declare(strict_types=1);

namespace App\Library\Application\SystemBackup\Extract;

use App\Library\Domain\Model\Media\MediaStorage;
use App\Library\Domain\Model\SystemBackup\BackupCipher;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use App\Library\Domain\Model\SystemBackup\SystemBackupRepository;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;

class ExtractSystemBackupService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    public function __construct(
        private readonly SystemBackupRepository $systemBackups,
        private readonly MediaStorage $backup,
        private readonly BackupCipher $cipher,
    ) {}

    public function __invoke(ExtractSystemBackupRequest $request, User $user): ExtractSystemBackupResponse
    {
        if ('' !== $request->path && '' !== $request->inputPath) {
            throw new \InvalidArgumentException('Use either a path in the backup storage or a local input file, not both');
        }

        if ('' === trim($request->outputPath)) {
            throw new \InvalidArgumentException('The output path is required');
        }

        if (file_exists($request->outputPath)) {
            throw new \InvalidArgumentException(sprintf('The file "%s" already exists', $request->outputPath));
        }

        if ('' !== $request->inputPath) {
            if (!is_file($request->inputPath) || !is_readable($request->inputPath)) {
                throw new SystemBackupException(sprintf('Unable to read the file "%s"', $request->inputPath));
            }

            $this->cipher->decrypt($request->inputPath, $request->outputPath);

            return $this->response($request->inputPath, $request->outputPath);
        }

        $source = '' !== $request->path ? $request->path : $this->latestDumpPath();
        $encrypted = tempnam(sys_get_temp_dir(), 'system-backup-extract');

        if (false === $encrypted) {
            throw new SystemBackupException('Unable to create a temporary file');
        }

        try {
            $this->download($source, $encrypted);
            $this->cipher->decrypt($encrypted, $request->outputPath);
        } finally {
            @unlink($encrypted);
        }

        return $this->response($source, $request->outputPath);
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof ExtractSystemBackupRequest;
    }

    private function latestDumpPath(): string
    {
        $dumpPath = $this->systemBackups->findLatestSuccessful()?->dumpPath();

        if (null === $dumpPath) {
            throw new SystemBackupException('There is no successful system backup');
        }

        return $dumpPath;
    }

    private function download(string $path, string $target): void
    {
        $stream = $this->backup->read($path);
        $output = @fopen($target, 'wb');

        if (false === $output) {
            fclose($stream);

            throw new SystemBackupException(sprintf('Unable to write the file "%s"', $target));
        }

        try {
            if (false === stream_copy_to_stream($stream, $output)) {
                throw new SystemBackupException(sprintf('Unable to download "%s"', $path));
            }
        } finally {
            fclose($stream);
            fclose($output);
        }
    }

    private function response(string $source, string $outputPath): ExtractSystemBackupResponse
    {
        clearstatcache(true, $outputPath);

        return new ExtractSystemBackupResponse(
            source: $source,
            outputPath: $outputPath,
            size: (int) filesize($outputPath),
        );
    }
}
