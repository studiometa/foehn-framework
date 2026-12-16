<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * The strings of a theme, from its PHP classes and its Twig templates, for one text domain.
 */
final class ThemeStrings
{
    /**
     * The directories that hold no string of the theme.
     *
     * @var list<string>
     */
    public const array EXCLUDED = ['vendor', 'node_modules', 'dist', 'assets', 'languages', 'tests', '.git'];

    /**
     * The files that could not be read, with the reason. Filled by `extract()`.
     *
     * @var list<string>
     */
    public array $problems = [];

    public function __construct(
        private readonly PhpExtractor $php = new PhpExtractor(),
        private readonly TwigExtractor $twig = new TwigExtractor(),
    ) {}

    /**
     * The strings of a directory, by key, in the order of their keys.
     *
     * A string that has a plural form in one place and none in another keeps the plural form.
     *
     * @return array<string, ExtractedString>
     */
    public function extract(string $directory, string $domain): array
    {
        $this->problems = [];
        $strings = [];

        foreach ($this->files($directory) as $file) {
            $code = file_get_contents($file->getPathname());

            if ($code === false) {
                continue;
            }

            try {
                $found = $file->getExtension() === 'twig'
                    ? $this->twig->extract($code, $domain, $file->getPathname())
                    : $this->php->extract($code, $domain);
            } catch (Throwable $throwable) {
                $this->problems[] = $file->getPathname() . ': ' . $throwable->getMessage();

                continue;
            }

            foreach ($found as $string) {
                if (
                    !(
                        !array_key_exists($string->key(), $strings)
                        || $strings[$string->key()]->plural === null
                        && $string->plural !== null
                    )
                ) {
                    continue;
                }

                $strings[$string->key()] = $string;
            }
        }

        ksort($strings);

        return $strings;
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private function files(string $directory): iterable
    {
        if (!is_dir($directory)) {
            return [];
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                static fn(mixed $item): bool => !$item instanceof SplFileInfo
                || !$item->isDir()
                || !in_array($item->getFilename(), self::EXCLUDED, true),
            ),
        );
        $files = [];

        foreach ($iterator as $file) {
            if (!($file instanceof SplFileInfo && in_array($file->getExtension(), ['php', 'twig'], true))) {
                continue;
            }

            $files[] = $file;
        }

        usort($files, static fn(SplFileInfo $a, SplFileInfo $b): int => strcmp($a->getPathname(), $b->getPathname()));

        return $files;
    }
}
