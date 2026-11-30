<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\SystemBackup;

use App\Library\Infrastructure\Storage\InMemoryMediaStorage;

class RecordingMediaStorage extends InMemoryMediaStorage
{
    /** @var list<string> */
    public array $written = [];

    public function write(string $path, string $localPath): void
    {
        parent::write($path, $localPath);

        $this->written[] = $path;
    }
}
