<?php

declare(strict_types=1);

namespace App\Library\Domain\Model\SystemBackup;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
class SystemBackupFailure
{
    public const array PHASES = ['configuration', 'database', 'secrets', 'purge', 'files'];

    public function __construct(
        private SystemBackup $systemBackup,
        private int $position,
        private string $subject,
        private string $message,
        private ?int $id = null,
    ) {}

    public function id(): ?int
    {
        return $this->id;
    }

    public function systemBackup(): SystemBackup
    {
        return $this->systemBackup;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function subject(): string
    {
        return $this->subject;
    }

    public function message(): string
    {
        return $this->message;
    }

    public function isPhase(): bool
    {
        return in_array($this->subject, self::PHASES, true);
    }
}
