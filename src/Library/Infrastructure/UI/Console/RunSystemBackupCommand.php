<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\UI\Console;

use App\Library\Application\SystemBackup\Run\RunSystemBackupRequest;
use App\Library\Application\SystemBackup\Run\RunSystemBackupService;
use App\Library\Domain\Model\SystemBackup\SystemBackupStatus;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'library:system-backup:run',
    description: 'Copy the database, the secrets and the configured folders to the system backup storage',
)]
class RunSystemBackupCommand extends Command
{
    public function __construct(private readonly RunSystemBackupService $backup)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $response = $this->backup->__invoke(
            new RunSystemBackupRequest(new \DateTimeImmutable('NOW')),
            UserMother::systemUser(),
        );

        $io->title('Copia de seguridad del sistema');

        if (!$response->enabled) {
            $io->warning('La copia de seguridad del sistema está desactivada (SYSTEM_BACKUP_ENABLED)');

            return Command::SUCCESS;
        }

        $io->table(
            ['Resultado', 'Valor'],
            [
                ['estado', $response->status->value ?? '---'],
                ['volcado de la base de datos', null === $response->dumpSize ? '---' : sprintf('%d bytes', $response->dumpSize)],
                ['ficheros copiados', (string) $response->filesCopied],
                ['ficheros sin cambios', (string) $response->filesUnchanged],
                ['ficheros eliminados', (string) $response->filesRemoved],
                ['ficheros con error', (string) $response->filesFailed],
                ['volcados purgados', (string) $response->dumpsPurged],
                ['ficheros purgados', (string) $response->filesPurged],
            ],
        );

        if ([] !== $response->failures) {
            $io->listing($response->failures);
        }

        return SystemBackupStatus::Completed === $response->status ? Command::SUCCESS : Command::FAILURE;
    }
}
