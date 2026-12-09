<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * One file that a package ships to the project.
 */
final readonly class ScaffoldFile
{
    /**
     * @param string $destination The path in the project, relative to its root.
     * @param string $source      The path in the package, relative to its root.
     * @param Mode   $mode        Who owns the file.
     * @param string $package     The name of the package that ships the file.
     */
    public function __construct(
        public string $destination,
        public string $source,
        public Mode $mode,
        public string $package,
    ) {}

    /**
     * Normalize a path of a declaration, and refuse a path that leaves its root.
     *
     * A scaffold writes into the project. A destination such as `../.bashrc` or
     * `/etc/hosts` must never get there.
     */
    public static function relativePath(string $path, string $package): string
    {
        $normalized = preg_replace('#/+#', '/', trim(str_replace('\\', '/', $path))) ?? '';
        $segments = array_values(array_filter(
            explode('/', $normalized),
            static fn(string $segment): bool => $segment !== '.' && $segment !== '',
        ));

        $outside =
            $segments === []
            || str_starts_with($normalized, '/')
            || preg_match('#^[a-zA-Z]:#', $normalized) === 1
            || in_array('..', $segments, true);

        if ($outside) {
            throw new ScaffoldException(sprintf(
                '%s: the path "%s" must be relative and stay in its root.',
                $package,
                $path,
            ));
        }

        return implode('/', $segments);
    }
}
