<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold\Command;

use Composer\Command\BaseCommand;
use Composer\Util\ProcessExecutor;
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
        $option = $input->getOption('from-lock');
        $reference = $option === false ? null : (string) ($option ?? 'HEAD');

        // The hints give this command again, with the same reference.
        $command =
            'composer foehn:scaffold' . ($reference === null ? '' : ' --from-lock=' . self::argument($reference));

        try {
            $previous = $reference === null
                ? []
                : new LockComparison($composer, $projectRoot)->previousVersions($reference);

            $valid = $scaffold->run(
                previous: $previous,
                check: $input->getOption('check') === true,
                withConflicts: $input->getOption('conflicts') === true,
                command: $command,
            );
        } catch (ScaffoldException $exception) {
            $io->writeError('<error>Foehn: ' . $exception->getMessage() . '</error>');

            return self::FAILURE;
        }

        if (!$valid) {
            $io->writeError(sprintf(
                '<error>Foehn: the files above are not in the state that the packages ask for. Run %s.</error>',
                $command,
            ));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * A Git reference as a shell argument, quoted only when the shell would change it.
     */
    private static function argument(string $reference): string
    {
        return preg_match('#^[\w./@-]+$#', $reference) === 1 ? $reference : ProcessExecutor::escape($reference);
    }
}
