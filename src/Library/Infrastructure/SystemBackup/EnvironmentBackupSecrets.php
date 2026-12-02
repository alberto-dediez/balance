<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupSecrets;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'dev')]
#[When(env: 'prod')]
class EnvironmentBackupSecrets implements BackupSecrets
{
    /**
     * @param list<string> $names
     */
    public function __construct(private readonly array $names) {}

    public function writeTo(string $targetPath): void
    {
        $lines = [];
        $missing = [];

        foreach ($this->names as $name) {
            $name = trim($name);

            if ('' === $name) {
                continue;
            }

            $value = $_SERVER[$name] ?? $_ENV[$name] ?? null;

            if (!is_scalar($value)) {
                $missing[] = $name;

                continue;
            }

            $lines[] = sprintf('%s=%s', $name, $value);
        }

        if ([] !== $missing) {
            throw new SystemBackupException(sprintf('Missing environment variables for the system backup secrets: %s', implode(', ', $missing)));
        }

        if (false === @file_put_contents($targetPath, '') || !@chmod($targetPath, 0o600)) {
            throw new SystemBackupException('Unable to create the system backup secrets file');
        }

        if (false === @file_put_contents($targetPath, [] === $lines ? '' : implode("\n", $lines) . "\n")) {
            throw new SystemBackupException('Unable to write the system backup secrets file');
        }
    }
}
