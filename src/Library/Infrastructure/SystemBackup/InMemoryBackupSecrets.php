<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupSecrets;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'test')]
class InMemoryBackupSecrets implements BackupSecrets
{
    private ?string $failure = null;

    /**
     * @param array<string, string> $values
     */
    public function __construct(private readonly array $values = ['APP_SECRET' => 'test-app-secret', 'SIGNATURE_HMAC_SECRET' => 'test-hmac-secret']) {}

    public function failWith(string $message): void
    {
        $this->failure = $message;
    }

    public function writeTo(string $targetPath): void
    {
        if (null !== $this->failure) {
            throw new SystemBackupException($this->failure);
        }

        $lines = [];

        foreach ($this->values as $name => $value) {
            $lines[] = sprintf('%s=%s', $name, $value);
        }

        if (false === file_put_contents($targetPath, implode("\n", $lines) . "\n")) {
            throw new SystemBackupException(sprintf('Unable to write "%s"', $targetPath));
        }
    }
}
