<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\UI\Console;

use App\Library\Application\SystemBackup\RestoreFiles\RestoreSystemBackupFilesRequest;
use App\Library\Application\SystemBackup\RestoreFiles\RestoreSystemBackupFilesService;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'library:system-backup:restore-files',
    description: 'Restore on disk the backed up files that are missing',
)]
class RestoreSystemBackupFilesCommand extends Command
{
    public function __construct(private readonly RestoreSystemBackupFilesService $restore)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be restored without writing anything')
            ->addOption('overwrite', null, InputOption::VALUE_NONE, 'Also replace the files that exist on disk')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Only restore the files whose path starts with this prefix (e.g. var/uploads/signatures/)')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $dryRun = (bool) $input->getOption('dry-run');

        $response = $this->restore->__invoke(
            new RestoreSystemBackupFilesRequest(
                dryRun: $dryRun,
                overwrite: (bool) $input->getOption('overwrite'),
                pathPrefix: (string) $input->getOption('path'),
            ),
            UserMother::systemUser(),
        );

        $io->title('Restauración de ficheros desde la copia de seguridad del sistema');

        if ($dryRun) {
            $io->note('Dry run: no se ha escrito nada');
        }

        $io->table(
            ['Resultado', 'Ficheros'],
            [
                [$dryRun ? 'a restaurar' : 'restaurados', (string) $response->restored],
                ['ya presentes en disco', (string) $response->alreadyPresent],
                ['no encontrados en la copia', (string) $response->missingInBackup],
                ['excluidos de la copia', (string) $response->excluded],
                ['errores', (string) count($response->failures)],
            ],
        );

        if ($dryRun && [] !== $response->paths) {
            $io->listing($response->paths);
        }

        if ([] !== $response->failures) {
            $io->listing($response->failures);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
