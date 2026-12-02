<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupCipher;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;

class SodiumBackupCipher implements BackupCipher
{
    private const int CHUNK_SIZE = 65536;

    public function __construct(private readonly string $encryptionKey) {}

    public function encrypt(string $sourcePath, string $targetPath): void
    {
        $key = $this->key();
        $source = $this->open($sourcePath, 'rb');

        try {
            $target = $this->open($targetPath, 'wb');

            try {
                [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);

                $this->write($target, $header, $targetPath);

                $chunk = $this->read($source, self::CHUNK_SIZE);

                while (true) {
                    $next = $this->read($source, self::CHUNK_SIZE);
                    $isLast = '' === $next;

                    $this->write(
                        $target,
                        sodium_crypto_secretstream_xchacha20poly1305_push(
                            $state,
                            $chunk,
                            '',
                            $isLast ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE,
                        ),
                        $targetPath,
                    );

                    if ($isLast) {
                        break;
                    }

                    $chunk = $next;
                }
            } finally {
                fclose($target);
            }
        } finally {
            fclose($source);
            sodium_memzero($key);
        }
    }

    public function decrypt(string $sourcePath, string $targetPath): void
    {
        $key = $this->key();
        $source = $this->open($sourcePath, 'rb');
        $completed = false;

        try {
            if (false === @file_put_contents($targetPath, '') || !@chmod($targetPath, 0o600)) {
                if (is_file($targetPath)) {
                    @unlink($targetPath);
                }

                throw new SystemBackupException(sprintf('Unable to create "%s"', $targetPath));
            }

            $target = $this->open($targetPath, 'wb');

            try {
                $header = $this->read($source, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);

                if (SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES !== strlen($header)) {
                    throw new SystemBackupException(sprintf('The file "%s" is not a valid encrypted backup', $sourcePath));
                }

                $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
                $final = false;

                while (!$final) {
                    $chunk = $this->read($source, self::CHUNK_SIZE + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);

                    if ('' === $chunk) {
                        throw new SystemBackupException(sprintf('The encrypted backup "%s" is truncated', $sourcePath));
                    }

                    $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);

                    if (!is_array($result)) {
                        throw new SystemBackupException(sprintf('Unable to decrypt "%s": wrong key or tampered content', $sourcePath));
                    }

                    [$message, $tag] = $result;

                    $this->write($target, $message, $targetPath);

                    $final = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL === $tag;
                }

                if ('' !== $this->read($source, 1)) {
                    throw new SystemBackupException(sprintf('Unable to decrypt "%s": unexpected data after the end', $sourcePath));
                }

                $completed = true;
            } finally {
                fclose($target);

                if (!$completed && is_file($targetPath)) {
                    @unlink($targetPath);
                }
            }
        } finally {
            fclose($source);
            sodium_memzero($key);
        }
    }

    private function key(): string
    {
        $key = base64_decode(trim($this->encryptionKey), true);

        if (false === $key || SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES !== strlen($key)) {
            throw new SystemBackupException('The system backup encryption key (SYSTEM_BACKUP_ENCRYPTION_KEY) is missing or invalid: it must be 32 bytes encoded in base64');
        }

        return $key;
    }

    /**
     * @return resource
     */
    private function open(string $path, string $mode): mixed
    {
        $handle = @fopen($path, $mode);

        if (false === $handle) {
            throw new SystemBackupException(sprintf('Unable to open "%s"', $path));
        }

        return $handle;
    }

    /**
     * @param resource    $handle
     * @param int<1, max> $length
     */
    private function read(mixed $handle, int $length): string
    {
        $data = '';

        while (strlen($data) < $length && !feof($handle)) {
            $read = fread($handle, max(1, $length - strlen($data)));

            if (false === $read) {
                throw new SystemBackupException('Unable to read the backup file');
            }

            if ('' === $read) {
                break;
            }

            $data .= $read;
        }

        return $data;
    }

    /**
     * @param resource $handle
     */
    private function write(mixed $handle, string $data, string $path): void
    {
        if (false === fwrite($handle, $data)) {
            throw new SystemBackupException(sprintf('Unable to write "%s"', $path));
        }
    }
}
