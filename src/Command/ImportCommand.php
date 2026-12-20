<?php

declare(strict_types=1);

namespace Kikmedia\ContaoH5pBundle\Command;

use Doctrine\DBAL\Connection;
use Kikmedia\ContaoH5pBundle\Package\PackageImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Spielt Pakete mit denselben Prüfungen ein wie der Upload im Backend. Bibliotheken werden nie installiert.
 * Ausgabe je Paket: Inhalts-ID, Tabulator, Dateiname.
 */
#[AsCommand('contao-h5p:import', 'Spielt .h5p-Pakete ein, deren Bibliotheken bereits installiert sind.')]
final class ImportCommand extends Command
{
    public function __construct(
        private readonly PackageImporter $importer,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('files', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Pfade zu .h5p-Dateien')
            ->addOption('publish', null, InputOption::VALUE_NONE, 'Inhalte gleich veröffentlichen')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $filesystem = new Filesystem();
        $failed = false;

        foreach ($input->getArgument('files') as $file) {
            if (!is_file($file)) {
                $output->writeln('<error>Datei nicht gefunden: '.basename($file).'</error>');
                $failed = true;

                continue;
            }

            // Der Import verschiebt die Datei, deshalb mit einer Kopie arbeiten.
            $copy = $filesystem->tempnam(sys_get_temp_dir(), 'h5p');

            try {
                $filesystem->copy($file, $copy, true);
                $result = $this->importer->import(new UploadedFile($copy, basename($file), null, null, true), '', false, false);
            } finally {
                $filesystem->remove($copy);
            }

            if (!$result->success || null === $result->contentId) {
                $output->writeln('<error>'.basename($file).': '.implode(' ', $result->errors).'</error>');
                $failed = true;

                continue;
            }

            if ($input->getOption('publish')) {
                $this->connection->update('tl_h5p_content', ['published' => 1], ['id' => $result->contentId]);
            }

            $output->writeln($result->contentId."\t".basename($file));
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
