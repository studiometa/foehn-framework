<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Hooks\HooksCheck;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Run\TranslationRun;

#[AsCliCommand(
    name: 'run',
    description: 'Translate the strings, the terms, the options, the content and the menus within a time budget',
    longDescription: <<<'DOC'
        ## DESCRIPTION

        Translates the strings of the theme, then the terms, then the options (the strings of Polylang and the
        translatable settings), then the content, then the menus, with one time budget. The terms come before the
        content, so that the translated posts get the translated terms. The
        menus come after the content, because their items point to the translated posts. It stops cleanly when
        the budget is spent, and the next run goes on from there. Only one run works at a time.

        Run it from a system cron. The terms, the options, the content and the menus need Polylang: with another plugin, only the strings
        are translated.

        ## OPTIONS

        [--language=<code>]
        : The language codes to translate into, as in TranslationConfig::$languages, separated by commas. Default: all.

        [--time-limit=<seconds>]
        : The seconds after which the run stops. Default: TranslationConfig::$timeBudget. 0 is no limit.

        ## EXAMPLES

            wp foehn-translate run --time-limit=600

            wp foehn-translate run --language=de
        DOC,
)]
final readonly class RunCommand implements CliCommandInterface
{
    public function __construct(
        private WpCli $cli,
        private TranslationConfig $config,
        private TranslationRun $run,
        private ?HooksCheck $hooks = null,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, string> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $this->hooks?->warn($this->cli);

        $seconds = ($assocArgs['time-limit'] ?? null) !== null
            ? max(0, (int) $assocArgs['time-limit'])
            : $this->config->timeBudget;

        try {
            $targets = Languages::select($this->config, $assocArgs);
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        $report = $this->run->run(Budget::seconds($seconds), new CliOutput($this->cli), $targets);

        if ($report === null) {
            return;
        }

        $this->cli->success($report->summary());
    }
}
