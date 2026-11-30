<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Storage;

use App\Library\Domain\Model\Media\MediaStorage;

final class SystemBackupStorageFactory
{
    private const string LOCAL_DRIVER = 'local';

    /**
     * @param array<string, string> $primaryLocations
     * @param array<string, string> $mediaBackupLocations
     * @param array<string, string> $systemBackupLocations
     * @param list<string>          $sourceDirectories
     */
    public function __construct(
        private readonly MediaStorageRegistry $registry,
        private readonly string $primaryDriver,
        private readonly string $mediaBackupDriver,
        private readonly string $systemBackupDriver,
        private readonly array $primaryLocations,
        private readonly array $mediaBackupLocations,
        private readonly array $systemBackupLocations,
        private readonly string $fallbackDir,
        private readonly string $projectDir,
        private readonly array $sourceDirectories,
    ) {}

    public function create(): MediaStorage
    {
        if (
            $this->sameLocation($this->primaryDriver, $this->primaryLocations)
            || $this->sameLocation($this->mediaBackupDriver, $this->mediaBackupLocations)
            || $this->overlapsALocalDirectory()
            || $this->isInsideASourceDirectory()
        ) {
            throw new \InvalidArgumentException('The system backup storage must not use the same location as the library storage, its backup or the backed up directories');
        }

        return $this->registry->get($this->systemBackupDriver);
    }

    /**
     * @param array<string, string> $locations
     */
    private function sameLocation(string $driver, array $locations): bool
    {
        if ($driver !== $this->systemBackupDriver || !isset($locations[$driver], $this->systemBackupLocations[$driver])) {
            return false;
        }

        if (self::LOCAL_DRIVER === $driver) {
            return self::overlaps(self::normalize($locations[$driver]), $this->systemBackupDir());
        }

        return rtrim($locations[$driver], '/') === rtrim($this->systemBackupLocations[$driver], '/');
    }

    private function overlapsALocalDirectory(): bool
    {
        if (!$this->isLocal()) {
            return false;
        }

        $directories = [$this->fallbackDir];

        foreach ([$this->primaryLocations, $this->mediaBackupLocations] as $locations) {
            if (isset($locations[self::LOCAL_DRIVER])) {
                $directories[] = $locations[self::LOCAL_DRIVER];
            }
        }

        foreach ($directories as $directory) {
            if (self::overlaps(self::normalize($directory), $this->systemBackupDir())) {
                return true;
            }
        }

        return false;
    }

    private function isInsideASourceDirectory(): bool
    {
        if (!$this->isLocal()) {
            return false;
        }

        $backupDir = $this->systemBackupDir();

        foreach ($this->sourceDirectories as $directory) {
            $directory = trim($directory);

            if ('' === $directory) {
                continue;
            }

            $sourceDir = self::normalize(str_starts_with($directory, '/') ? $directory : rtrim($this->projectDir, '/') . '/' . $directory);

            if ($backupDir === $sourceDir || str_starts_with($backupDir, rtrim($sourceDir, '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    private function isLocal(): bool
    {
        return self::LOCAL_DRIVER === $this->systemBackupDriver && isset($this->systemBackupLocations[self::LOCAL_DRIVER]);
    }

    private function systemBackupDir(): string
    {
        return self::normalize($this->systemBackupLocations[self::LOCAL_DRIVER] ?? '');
    }

    private static function overlaps(string $first, string $second): bool
    {
        return $first === $second
            || str_starts_with($first, rtrim($second, '/') . '/')
            || str_starts_with($second, rtrim($first, '/') . '/');
    }

    private static function normalize(string $path): string
    {
        $realPath = realpath($path);

        if (false !== $realPath) {
            return $realPath;
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ('' === $segment || '.' === $segment) {
                continue;
            }

            if ('..' === $segment) {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return (str_starts_with($path, '/') ? '/' : '') . implode('/', $segments);
    }
}
