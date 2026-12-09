<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * What the project changes in `extra.foehn-scaffold` of its root `composer.json`.
 *
 * ```json
 * "extra": {
 *     "foehn-scaffold": {
 *         "files": {
 *             ".gitlab-ci.yml": false,
 *             "mago.toml": { "mode": "seed" }
 *         }
 *     }
 * }
 * ```
 *
 * `false` opts a file out: the scaffold never writes it. A `mode` replaces the
 * mode that the package gives.
 */
final readonly class ProjectConfig
{
    /**
     * @param list<string>        $excluded The destinations that the project opts out.
     * @param array<string, Mode> $modes    The modes that the project sets, by destination.
     */
    public function __construct(
        public array $excluded = [],
        public array $modes = [],
    ) {}

    /**
     * @param array<array-key, mixed> $extra The `extra` of the root package.
     */
    public static function fromExtra(array $extra): self
    {
        $config = $extra[PackageScaffold::EXTRA_KEY] ?? [];
        $files = is_array($config) ? $config['files'] ?? [] : null;

        if (!is_array($files)) {
            throw new ScaffoldException(sprintf(
                'The root package: extra.%s.files must be an object.',
                PackageScaffold::EXTRA_KEY,
            ));
        }

        $excluded = [];
        $modes = [];

        foreach ($files as $destination => $override) {
            $destination = ScaffoldFile::relativePath((string) $destination, 'The root package');

            if ($override === false) {
                $excluded[] = $destination;

                continue;
            }

            $mode = is_array($override) ? Mode::tryFrom((string) ($override['mode'] ?? '')) : null;

            if ($mode === null) {
                throw new ScaffoldException(sprintf(
                    'The root package: "%s" must be false or { "mode": "managed|seed|merge" }.',
                    $destination,
                ));
            }

            $modes[$destination] = $mode;
        }

        return new self($excluded, $modes);
    }

    public function isExcluded(string $destination): bool
    {
        return in_array($destination, $this->excluded, true);
    }

    public function modeOf(ScaffoldFile $file): Mode
    {
        return $this->modes[$file->destination] ?? $file->mode;
    }
}
