<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\DatabaseDumper;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'test')]
class InMemoryDatabaseDumper implements DatabaseDumper
{
    public const string CONTENTS = "-- Hydra test dump\nCREATE TABLE test (id INT);\n";

    private ?string $failure = null;

    public function failWith(string $message): void
    {
        $this->failure = $message;
    }

    public function dump(string $targetPath): void
    {
        if (null !== $this->failure) {
            throw new SystemBackupException($this->failure);
        }

        $contents = gzencode(self::CONTENTS);

        if (false === $contents || false === file_put_contents($targetPath, $contents)) {
            throw new SystemBackupException(sprintf('Unable to write "%s"', $targetPath));
        }
    }
}
