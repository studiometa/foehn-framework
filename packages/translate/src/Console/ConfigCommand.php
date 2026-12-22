<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\FoehnBlocks;
use Studiometa\Foehn\Translate\Wpml\DeclaredFields;
use Studiometa\Foehn\Translate\Wpml\Generated;
use Studiometa\Foehn\Translate\Wpml\SuggestedMode;
use Studiometa\Foehn\Translate\Wpml\WpmlConfig;

#[AsCliCommand(
    name: 'config',
    description: 'Write wpml-config.xml from the translation modes of the fields',
    longDescription: <<<'DOC'
        ## DESCRIPTION

        Writes wpml-config.xml, the file that Polylang and WPML read, from the declarations of the project:
        the `translation` of #[AsPostMeta], the `translation` setting of the ACF fields (and the default of
        #[AsAcfFieldGroup]), and the translatable attributes of the Føhn blocks. The file is for the active
        theme, or for TranslationConfig::$wpmlConfigFile. The output is sorted, so a change of the file is a change
        of a declaration.

        A hand-written wpml-config.base.xml next to it is merged in: its admin texts, its shortcodes and its other
        entries stay. When a field is in the base file and is declared, the declaration wins and a warning says so.

        The command lists the fields that have no mode, with the mode that fits their type. They are the fields of
        #[AsPostMeta] and of ACF that nobody decided on.

        ## OPTIONS

        [--check]
        : Do not write the file. Exit with status 1 and a summary of the difference when the file is not up to date, or when a field has no mode. For CI.

        [--strict]
        : Exit with status 1 when a field has no mode.

        ## EXAMPLES

            # Write wpml-config.xml
            wp foehn-translate config

            # In CI: fail when the file is not what the declarations give
            wp foehn-translate config --check
        DOC,
)]
final readonly class ConfigCommand implements CliCommandInterface
{
    /** The most lines of difference that --check prints. */
    private const int DIFF_LINES = 20;

    public function __construct(
        private WpCli $cli,
        private TranslationConfig $config,
        private DeclaredFields $declared,
        private FoehnBlocks $blocks,
        private WpmlConfig $generator = new WpmlConfig(),
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, string> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $check = array_key_exists('check', $assocArgs);
        $strict = $check || array_key_exists('strict', $assocArgs);
        $path = $this->config->wpmlConfigPath();
        $base = $this->config->wpmlBasePath();

        foreach ($this->declared->warnings() as $warning) {
            $this->cli->warning($warning);
        }

        try {
            $generated = $this->generator->generate(
                $this->declared->all(),
                $this->blocks->all(),
                is_file($base) ? (string) file_get_contents($base) : null,
            );
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        foreach ($generated->warnings as $warning) {
            $this->cli->warning($warning);
        }

        $this->undeclared($generated);
        $failures = [];

        if ($strict && $generated->undeclared !== []) {
            $failures[] = sprintf(
                '%d field%s no translation mode.',
                count($generated->undeclared),
                count($generated->undeclared) === 1 ? ' has' : 's have',
            );
        }

        if ($check) {
            $stale = $this->stale($path, $generated->xml);

            if ($stale !== null) {
                $failures[] = $stale;
            }
        } else {
            $this->write($path, $generated->xml);
        }

        if ($failures !== []) {
            $this->cli->error(implode(' ', $failures));

            return;
        }

        $this->cli->success($check ? sprintf('%s is up to date.', $path) : sprintf('Wrote %s.', $path));
    }

    /**
     * Say which fields have no mode, and which mode fits their type.
     */
    private function undeclared(Generated $generated): void
    {
        if ($generated->undeclared === []) {
            return;
        }

        $this->cli->log(sprintf(
            '%d field%s no translation mode. The suggestion is for a person to read: it is not applied.',
            count($generated->undeclared),
            count($generated->undeclared) === 1 ? ' has' : 's have',
        ));

        foreach ($generated->undeclared as $field) {
            $this->cli->log(sprintf(
                '  %s (%s, %s): suggested %s. %s',
                $field->key,
                $field->type === '' ? 'no type' : $field->type,
                $field->objectType,
                SuggestedMode::for($field->type, $field->key)->value ?? 'none, it is a choice',
                $field->source,
            ));
        }
    }

    private function write(string $path, string $xml): void
    {
        $directory = dirname($path);

        if (
            !is_dir($directory)
            && !self::attempt(static fn(): bool => mkdir($directory, 0o755, true))
            && !is_dir($directory)
        ) {
            $this->cli->error(sprintf('The folder %s does not exist and cannot be made.', $directory));

            return;
        }

        if (!self::attempt(static fn(): int|false => file_put_contents($path, $xml))) {
            $this->cli->error(sprintf('%s cannot be written.', $path));
        }
    }

    /**
     * Run a file operation that may fail, without a PHP warning: the command says what failed.
     *
     * @param callable(): mixed $operation
     */
    private static function attempt(callable $operation): bool
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $operation() !== false;
        } finally {
            restore_error_handler();
        }
    }

    /**
     * What is wrong with the file, or null when it is the generated content.
     */
    private function stale(string $path, string $xml): ?string
    {
        if (!is_file($path)) {
            return sprintf('%s does not exist. Run "wp foehn-translate config" to write it.', $path);
        }

        $current = (string) file_get_contents($path);

        if ($current === $xml) {
            return null;
        }

        $old = explode("\n", $current);
        $new = explode("\n", $xml);
        $removed = array_values(array_diff($old, $new));
        $added = array_values(array_diff($new, $old));

        foreach (array_slice($removed, 0, self::DIFF_LINES) as $line) {
            $this->cli->log('- ' . $line);
        }

        foreach (array_slice($added, 0, self::DIFF_LINES) as $line) {
            $this->cli->log('+ ' . $line);
        }

        return sprintf(
            '%s is out of date: %d line%s to remove, %d line%s to add. Run "wp foehn-translate config" to write it.',
            $path,
            count($removed),
            count($removed) === 1 ? '' : 's',
            count($added),
            count($added) === 1 ? '' : 's',
        );
    }
}
