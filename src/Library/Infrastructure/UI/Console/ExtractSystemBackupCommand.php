<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\UI\Console;

use App\Library\Application\SystemBackup\Extract\ExtractSystemBackupRequest;
use App\Library\Application\SystemBackup\Extract\ExtractSystemBackupService;
use App\Library\Domain\Model\Media\NotStoredMediaException;
use App\Library\Domain\Model\SystemBackup\SystemBackupException;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'library:system-backup:extract',
    description: 'Download and decrypt a file of the system backup (the latest database dump by default)',
)]
class ExtractSystemBackupCommand extends Command
{
    public function __construct(private readonly ExtractSystemBackupService $extract)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Path in the backup storage, including the platform (e.g. hydra/database/2026/11/20261130-043000.sql.gz.enc)')
            ->addOption('input', null, InputOption::VALUE_REQUIRED, 'Local encrypted file downloaded by hand; the backup storage and the database are not used')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Local file where the decrypted contents are written')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $path = (string) $input->getOption('path');
        $inputPath = (string) $input->getOption('input');
        $outputPath = (string) $input->getOption('output');

        if ('' !== $path && '' !== $inputPath) {
            $io->error('Las opciones --path y --input no se pueden usar a la vez');

            return Command::FAILURE;
        }

        if ('' === $outputPath) {
            $io->error('La opción --output es obligatoria');

            return Command::FAILURE;
        }

        try {
            $response = $this->extract->__invoke(
                new ExtractSystemBackupRequest(outputPath: $outputPath, path: $path, inputPath: $inputPath),
                UserMother::systemUser(),
            );
        } catch (SystemBackupException|NotStoredMediaException|\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('%s descifrado en %s (%d bytes)', $response->source, $response->outputPath, $response->size));

        return Command::SUCCESS;
    }
}
