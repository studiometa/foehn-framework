<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use InvalidArgumentException;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Review\ReviewItems;
use Studiometa\Foehn\Translate\Run\TranslationRun;

/**
 * What `wp foehn-translate status --review` prints: one line for each translation that needs a person, or the
 * items for a machine with `--format`.
 */
final readonly class ReviewReport
{
    /**
     * The formats of `--format`: the formats of WP-CLI that fit a list of items.
     */
    private const array FORMATS = ['table', 'json', 'csv', 'yaml', 'count'];

    public function __construct(
        private WpCli $cli,
        private ReviewItems $items,
        private TranslationRun $run,
    ) {}

    /**
     * List the translations that need a person.
     *
     * @param array<string, \Studiometa\Foehn\Translate\Config\TargetLanguage> $targets
     * @param array<string, string> $assocArgs
     */
    public function print(array $targets, array $assocArgs, bool $showPosts, bool $showTerms, bool $showSite): void
    {
        try {
            $rows = [
                ...(
                    $showPosts
                        ? $this->items->posts($targets, $this->run->sources($assocArgs['post-type'] ?? null))
                        : []
                ),
                ...(
                    $showTerms
                        ? $this->items->terms($targets, $this->run->termSources($assocArgs['taxonomy'] ?? null))
                        : []
                ),
                ...($showSite ? $this->items->menus($targets, $this->run->menuSources()) : []),
                ...($showSite ? $this->items->options($targets, $this->run->optionSources()) : []),
            ];
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        $format = $assocArgs['format'] ?? null;

        if ($format !== null) {
            if (!in_array($format, self::FORMATS, true)) {
                $this->cli->error(sprintf(
                    'The format "%s" is not known. Use %s.',
                    $format,
                    implode(', ', self::FORMATS),
                ));

                return;
            }

            $this->cli->table(
                $rows,
                ['type', 'language', 'id', 'title', 'review', 'edit', 'source', 'command'],
                $format,
            );

            return;
        }

        if ($rows === []) {
            $this->cli->success('No translation needs a person.');

            return;
        }

        $this->cli->log(sprintf(
            '%d translation%s need%s a person.',
            count($rows),
            count($rows) === 1 ? '' : 's',
            count($rows) === 1 ? 's' : '',
        ));

        // One line for each item: the link is last, so that it wraps alone in a narrow terminal.
        foreach (ReviewItems::report($rows) as $line) {
            $this->cli->log($line);
        }
    }
}
