<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\SystemBackup;

use App\Library\Domain\Model\SystemBackup\BackupSourceFile;
use App\Library\Domain\Model\SystemBackup\BackupSourceFiles;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;

class FilesystemBackupSourceFiles implements BackupSourceFiles
{
    /** @var list<string> */
    private array $unreadable = [];

    /** @var list<string> */
    private array $excluded = [];

    /** @var list<string>|null */
    private ?array $resolvedDirectories = null;

    /** @var list<string>|null */
    private ?array $resolvedExcludedDirectories = null;

    /**
     * @param list<string> $directories
     * @param list<string> $excludedDirectories
     */
    public function __construct(
        private readonly string $projectDir,
        private readonly array $directories,
        private readonly string $mediaDir,
        private readonly bool $mediaBackupEnabled,
        private readonly array $excludedDirectories = [],
    ) {}

    /**
     * @return iterable<BackupSourceFile>
     */
    public function files(): iterable
    {
        $this->unreadable = [];
        $this->excluded = $this->excludedDirectories();

        foreach ($this->configuredDirectories() as $directory) {
            if (!is_dir($directory) || is_link($directory)) {
                continue;
            }

            if (!is_readable($directory) || !is_executable($directory)) {
                $this->unreadable[] = $this->relativePath($directory);

                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                    $this->skipDirectory(...),
                ),
                \RecursiveIteratorIterator::LEAVES_ONLY,
                \RecursiveIteratorIterator::CATCH_GET_CHILD,
            );

            /** @var \SplFileInfo $file */
            foreach ($iterator as $file) {
                if ($file->isLink() || !$file->isFile()) {
                    continue;
                }

                $absolutePath = $file->getPathname();

                if (self::isInsideAny($absolutePath, $this->excluded)) {
                    continue;
                }

                yield new BackupSourceFile(
                    path: $this->relativePath($absolutePath),
                    absolutePath: $absolutePath,
                    size: (int) $file->getSize(),
                    modifiedAt: (new \DateTimeImmutable())->setTimestamp((int) $file->getMTime()),
                );
            }
        }
    }

    /**
     * @return list<string>
     */
    public function unreadable(): array
    {
        return $this->unreadable;
    }

    public function exists(string $path): bool
    {
        $absolutePath = $this->absolutePath($path);

        return $this->isInScope($absolutePath) && is_file($absolutePath) && !is_link($absolutePath);
    }

    public function isExcluded(string $path): bool
    {
        $absolutePath = $this->absolutePath($path);

        return self::isInsideAny($absolutePath, $this->configuredDirectories())
            && self::isInsideAny($absolutePath, $this->excludedDirectories());
    }

    public function write(string $path, string $localPath): void
    {
        $absolutePath = $this->absolutePath($path);

        if (!$this->isInScope($absolutePath)) {
            throw new SystemBackupException(sprintf('The path "%s" is outside the system backup directories or excluded', $path));
        }

        $directory = dirname($absolutePath);

        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new SystemBackupException(sprintf('Unable to create the directory "%s"', $directory));
        }

        if (false === @copy($localPath, $absolutePath)) {
            throw new SystemBackupException(sprintf('Unable to write the file "%s"', $path));
        }
    }

    private function skipDirectory(\SplFileInfo $file): bool
    {
        if (!$file->isDir() || $file->isLink()) {
            return true;
        }

        if (self::isInsideAny($file->getPathname(), $this->excluded)) {
            return false;
        }

        if ($file->isReadable() && $file->isExecutable()) {
            return true;
        }

        $this->unreadable[] = $this->relativePath($file->getPathname());

        return false;
    }

    private function isInScope(string $absolutePath): bool
    {
        return self::isInsideAny($absolutePath, $this->configuredDirectories())
            && !self::isInsideAny($absolutePath, $this->excludedDirectories());
    }

    /**
     * @return list<string>
     */
    private function configuredDirectories(): array
    {
        if (null !== $this->resolvedDirectories) {
            return $this->resolvedDirectories;
        }

        $directories = [];

        foreach ($this->directories as $directory) {
            $absolute = $this->resolveDirectory($directory, 'The system backup directory "%s" is outside the project');

            if (null !== $absolute) {
                $directories[] = $absolute;
            }
        }

        $directories = array_values(array_unique($directories));

        return $this->resolvedDirectories = array_values(array_filter(
            $directories,
            static fn(string $directory): bool => !self::isInsideAny(
                $directory,
                array_values(array_filter($directories, static fn(string $other): bool => $other !== $directory)),
            ),
        ));
    }

    /**
     * @return list<string>
     */
    private function excludedDirectories(): array
    {
        if (null !== $this->resolvedExcludedDirectories) {
            return $this->resolvedExcludedDirectories;
        }

        $sources = $this->configuredDirectories();
        $excluded = $this->mediaBackupEnabled ? [self::normalize($this->mediaDir)] : [];

        foreach ($this->excludedDirectories as $directory) {
            $absolute = $this->resolveDirectory($directory, 'The system backup excluded directory "%s" is outside the project');

            if (null === $absolute) {
                continue;
            }

            foreach ($sources as $source) {
                if (self::isInside($source, $absolute)) {
                    throw new SystemBackupException(sprintf('The system backup excluded directory "%s" covers the whole source directory "%s"', trim($directory), $this->relativePath($source)));
                }
            }

            $excluded[] = $absolute;
        }

        return $this->resolvedExcludedDirectories = array_values(array_unique($excluded));
    }

    private function resolveDirectory(string $directory, string $message): ?string
    {
        $directory = trim($directory);

        if ('' === $directory) {
            return null;
        }

        $projectDir = self::normalize($this->projectDir);
        $absolute = self::normalize(str_starts_with($directory, '/') ? $directory : $projectDir . '/' . $directory);

        if (!self::isInside($absolute, $projectDir) || $absolute === $projectDir) {
            throw new SystemBackupException(sprintf($message, $directory));
        }

        return $absolute;
    }

    private function absolutePath(string $path): string
    {
        return self::normalize(self::normalize($this->projectDir) . '/' . ltrim($path, '/'));
    }

    private function relativePath(string $absolutePath): string
    {
        return substr(self::normalize($absolutePath), strlen(rtrim(self::normalize($this->projectDir), '/')) + 1);
    }

    /**
     * @param list<string> $directories
     */
    private static function isInsideAny(string $path, array $directories): bool
    {
        foreach ($directories as $directory) {
            if (self::isInside(self::normalize($path), $directory)) {
                return true;
            }
        }

        return false;
    }

    private static function isInside(string $path, string $directory): bool
    {
        return $path === $directory || str_starts_with($path, rtrim($directory, '/') . '/');
    }

    private static function normalize(string $path): string
    {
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

        return '/' . implode('/', $segments);
    }
}
