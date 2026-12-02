<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\SystemBackup;

class SystemBackupTemporaryDirectory
{
    public static function create(): string
    {
        $directory = sys_get_temp_dir() . '/system-backup-test-' . bin2hex(random_bytes(6));

        mkdir($directory, 0o775, true);

        return $directory;
    }

    public static function remove(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }

        rmdir($directory);
    }

    public static function putFile(string $path, string $contents): void
    {
        $directory = dirname($path);

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        file_put_contents($path, $contents);
    }
}
