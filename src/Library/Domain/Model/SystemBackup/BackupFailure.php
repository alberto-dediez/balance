<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

final readonly class BackupFailure implements \Stringable
{
    public function __construct(
        public string $subject,
        public string $message,
    ) {}

    public function __toString(): string
    {
        return sprintf('%s: %s', $this->subject, $this->message);
    }
}
