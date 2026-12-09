<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold\Command;

use Composer\Command\BaseCommand;
use Studiometa\FoehnScaffold\ComposerScaffold;
use Studiometa\FoehnScaffold\LockComparison;
use Studiometa\FoehnScaffold\Plugin;
use Studiometa\FoehnScaffold\ScaffoldException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `composer foehn:scaffold`: write the scaffold files of the installed packages.
 */
final class ScaffoldCommand extends BaseCommand
{
    protected function configure(): void
    {
        $this
            ->setName('foehn:scaffold')
            ->setDescription('Write the scaffold files of the installed packages.')
            ->addOption(
                'check',
                null,
                InputOption::VALUE_NONE,
                'Write nothing. Exit with 1 when a file is not in the state that the packages ask for.',
            )
            ->addOption(
                'conflicts',
                null,
                InputOption::VALUE_NONE,
                'Write the conflict markers in the files, to resolve them by hand.',
            )
            ->addOption(
                'from-lock',
                null,
                InputOption::VALUE_OPTIONAL,
                'Apply the changes of the packages that changed since the composer.lock of this Git reference.',
                false,
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = $this->getIO();
        $composer = $this->requireComposer();
        $projectRoot = Plugin::projectRoot();
        $scaffold = new ComposerScaffold($composer, $io, $projectRoot);

        // `--from-lock` alone gives null, and no `--from-lock` gives false.
        $reference = $input->getOption('from-lock');

        try {
            $previous = $reference === false
                ? []
                : new LockComparison($composer, $projectRoot)->previousVersions((string) ($reference ?? 'HEAD'));

            $valid = $scaffold->run(
                previous: $previous,
                check: $input->getOption('check') === true,
                withConflicts: $input->getOption('conflicts') === true,
            );
        } catch (ScaffoldException $exception) {
            $io->writeError('<error>Foehn: ' . $exception->getMessage() . '</error>');

            return self::FAILURE;
        }

        if (!$valid) {
            $io->writeError(
                '<error>Foehn: the files above are not in the state that the packages ask for. Run composer foehn:scaffold.</error>',
            );

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
