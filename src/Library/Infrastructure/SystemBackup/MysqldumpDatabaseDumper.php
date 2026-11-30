<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\DatabaseDumper;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\Process\Process;

#[When(env: 'dev')]
#[When(env: 'prod')]
class MysqldumpDatabaseDumper implements DatabaseDumper
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $binary,
    ) {}

    public function dump(string $targetPath): void
    {
        if (!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            throw new SystemBackupException('The system backup database dump only supports MySQL and MariaDB');
        }

        $params = $this->connection->getParams();
        $database = (string) ($params['dbname'] ?? '');

        if ('' === $database) {
            throw new SystemBackupException('The database name is not configured');
        }

        $defaultsFile = $this->temporaryFile('system-backup-my');

        try {
            $this->writeDefaultsFile($defaultsFile, $params);

            $process = new Process([
                $this->binary,
                '--defaults-extra-file=' . $defaultsFile,
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--no-tablespaces',
                '--default-character-set=utf8mb4',
                $database,
            ]);
            $process->setTimeout(null);

            try {
                $process->start();
            } catch (\Throwable $exception) {
                throw new SystemBackupException(sprintf('Unable to run "%s": %s', $this->binary, $exception->getMessage()), 0, $exception);
            }

            try {
                $this->compress($process, $targetPath);
            } finally {
                if ($process->isRunning()) {
                    $process->stop(0);
                }
            }

            if (!$process->isSuccessful()) {
                throw new SystemBackupException(sprintf('The database dump failed (exit code %s): %s', (string) $process->getExitCode(), trim($process->getErrorOutput())));
            }
        } finally {
            @unlink($defaultsFile);
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private function writeDefaultsFile(string $path, array $params): void
    {
        $options = [
            'user' => $params['user'] ?? null,
            'password' => $params['password'] ?? null,
            'host' => $params['host'] ?? null,
            'port' => $params['port'] ?? null,
            'socket' => $params['unix_socket'] ?? null,
        ];

        $lines = ['[client]'];

        foreach ($options as $name => $value) {
            if (null === $value || '' === $value || !is_scalar($value)) {
                continue;
            }

            $lines[] = sprintf('%s="%s"', $name, addcslashes((string) $value, '\\"'));
        }

        if (!@chmod($path, 0o600) || false === @file_put_contents($path, implode("\n", $lines) . "\n")) {
            throw new SystemBackupException('Unable to write the database credentials file');
        }
    }

    private function compress(Process $process, string $targetPath): void
    {
        $target = @gzopen($targetPath, 'wb6');

        if (false === $target) {
            throw new SystemBackupException(sprintf('Unable to write "%s"', $targetPath));
        }

        try {
            foreach ($process->getIterator(Process::ITER_SKIP_ERR) as $chunk) {
                if ('' !== $chunk && false === gzwrite($target, $chunk)) {
                    throw new SystemBackupException(sprintf('Unable to write "%s"', $targetPath));
                }
            }

            $process->wait();
        } finally {
            gzclose($target);
        }
    }

    private function temporaryFile(string $prefix): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);

        if (false === $path) {
            throw new SystemBackupException('Unable to create a temporary file');
        }

        return $path;
    }
}
