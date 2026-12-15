<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Run\TranslationRun;

#[AsCliCommand(name: 'status', description: 'Show the translation status of the posts', longDescription: <<<'DOC'
    ## DESCRIPTION

    Counts the published posts of the source language by status in each language of
    TranslationConfig, and lists the ids of the outdated posts.

    untranslated: there is no translation. translated: the translation is as the machine wrote it, and
    the source did not change. outdated: the source changed since. edited: a person wrote or changed the
    translation, and the command never overwrites it.

    ## OPTIONS

    [--post-type=<type>]
    : The post type. Default: each translated public post type.

    ## EXAMPLES

        wp foehn-translate status
    DOC)]
final readonly class StatusCommand implements CliCommandInterface
{
    public function __construct(
        private WpCli $cli,
        private TranslationConfig $config,
        private TranslationRun $run,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, string> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $targets = $this->config->targets();

        if ($targets === []) {
            $this->cli->warning('TranslationConfig has no language: there is nothing to translate.');

            return;
        }

        try {
            $posts = $this->run->sources($assocArgs['post-type'] ?? null);
            $statuses = $this->run->statuses($targets, $posts);
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        $this->cli->log(sprintf('%d post%s in the source language.', count($posts), count($posts) === 1 ? '' : 's'));

        $rows = [];

        foreach ($statuses as $code => $byStatus) {
            $row = ['language' => $code];

            foreach (Status::cases() as $status) {
                $row[$status->value] = count($byStatus[$status->value]);
            }

            $rows[] = $row;
        }

        $this->cli->table($rows, ['language', ...array_column(Status::cases(), 'value')]);

        foreach ($statuses as $code => $byStatus) {
            if ($byStatus[Status::Outdated->value] === []) {
                continue;
            }

            $this->cli->log(sprintf('%s outdated: %s', $code, implode(', ', $byStatus[Status::Outdated->value])));
        }
    }
}
