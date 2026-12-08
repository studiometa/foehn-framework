<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console\Commands;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Security\Salts;

#[AsCliCommand(name: 'salts:generate', description: 'Generate the WordPress security keys', longDescription: <<<'DOC'
    ## DESCRIPTION

    Writes the eight WordPress security keys to the project's .env, which is where
    wp-config.php reads them from.

    These keys sign authentication cookies and nonces. A site running on guessable
    keys is a site whose login cookies can be forged, so wp-config.php refuses to
    serve a production request when they are missing.

    Without --force, the command writes only the keys that are missing, empty or
    still a change-me- placeholder, and keeps the keys that are set. When all eight
    are set, it writes nothing and succeeds. It changes no key that is set, so it
    runs in each environment, production included, and a deploy can run it each
    time.

    With --force, it replaces all eight keys. This rotates them, and logs every user
    out: the cookies they hold were signed with the keys being replaced.

    Keys already set in the environment — container variables, a vault — are what
    WordPress uses, whatever .env holds. This command writes .env, so a project that
    keeps its secrets elsewhere should put them there instead.

    ## OPTIONS

    [--file=<path>]
    : Write to this file instead of .env. A path ending in .php is written as a PHP
    file of define() calls, the shape wp-config.php requires.

    [--force]
    : Replace all eight keys, including the keys that are set. This logs every user
    out.

    [--dry-run]
    : Write nothing. Say which file would get which keys, and which keys it would
    replace.

    [--yes]
    : Skip the confirmation prompt.

    ## EXAMPLES

        # Write the keys that are missing; a deploy can run this each time
        wp foehn salts:generate --yes

        # Rotate the keys, logging everyone out
        wp foehn salts:generate --force

        # Write a PHP file instead
        wp foehn salts:generate --file=config/wordpress-salts.config.php

        # See which keys would be written, and where
        wp foehn salts:generate --dry-run
    DOC)]
final readonly class SaltsGenerateCommand implements CliCommandInterface
{
    public function __construct(
        private WpCli $cli,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, string> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $root = $this->projectRoot();
        $path = $this->resolvePath($assocArgs, $root);

        if ($path === null) {
            $this->cli->error('Could not work out where to write the keys. Pass --file=<path>.');

            return;
        }

        $isPhp = str_ends_with($path, '.php');
        $contents = is_file($path) ? (string) file_get_contents($path) : '';
        $set = array_filter(
            $isPhp ? $this->phpValues($contents) : $this->envValues($contents),
            static fn(string $value): bool => $value !== '' && !str_starts_with($value, Salts::PLACEHOLDER_PREFIX),
        );
        $force = ($assocArgs['force'] ?? null) !== null;
        $names = $force ? Salts::NAMES : array_values(array_diff(Salts::NAMES, array_keys($set)));
        $replaced = $force ? array_keys($set) : [];

        if ($names === []) {
            $this->cli->success(sprintf(
                'All %d security keys are set in %s. Nothing to do.',
                count(Salts::NAMES),
                $path,
            ));

            return;
        }

        if (($assocArgs['dry-run'] ?? null) !== null) {
            // The keys themselves stay unprinted: a dry run's output ends up in logs.
            $this->cli->log(trim(sprintf(
                'Would write %s to %s. %s',
                $this->describe($names),
                $path,
                $replaced === []
                    ? ''
                    : sprintf('It would replace %s, which logs every user out.', implode(', ', $replaced)),
            )));

            return;
        }

        if ($replaced !== []) {
            // WP-CLI ends the process when the answer is no.
            $this->cli->confirm('Replace the existing keys? Every user will be logged out.', $assocArgs);
        }

        $salts = Salts::generate();

        if ($isPhp) {
            $this->writePhpFile($path, $force ? $salts : $salts->with($set), $names);

            return;
        }

        $this->writeEnvFile($path, $contents, array_intersect_key($salts->values, array_flip($names)), $root);
    }

    /**
     * Write the given keys into a dotenv file, leaving everything else in it alone.
     *
     * @param array<string, string> $values
     */
    private function writeEnvFile(string $path, string $contents, array $values, ?string $root): void
    {
        foreach ($values as $name => $value) {
            $line = sprintf('%s="%s"', $name, $value);
            $pattern = '/^[ \t]*' . $name . '[ \t]*=.*$/m';

            $contents = preg_match($pattern, $contents) === 1
                ? (string) preg_replace($pattern, $line, $contents, 1)
                : $this->append($contents, $line);
        }

        if (file_put_contents($path, $contents) === false) {
            $this->cli->error("Could not write {$path}.");

            return;
        }

        $this->cli->success(sprintf('Wrote %s to %s.', $this->describe(array_keys($values)), $path));
        $this->warnAboutPhpFile($root);
        $this->warnIfReadableByOthers($path);
    }

    /**
     * Append a line under a heading, adding the heading the first time.
     */
    private function append(string $contents, string $line): string
    {
        $heading = '# WordPress security keys — secret, and specific to this install';

        if (!str_contains($contents, $heading)) {
            $contents = rtrim($contents, "\n") . "\n\n" . $heading . "\n";
        }

        return rtrim($contents, "\n") . "\n" . $line . "\n";
    }

    /**
     * Write the PHP file wp-config.php requires.
     *
     * @param list<string> $names The keys this run generates
     */
    private function writePhpFile(string $path, Salts $salts, array $names): void
    {
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0o755, true)) {
            $this->cli->error("Could not create {$directory}.");

            return;
        }

        if (file_put_contents($path, $salts->toPhpFile()) === false) {
            $this->cli->error("Could not write {$path}.");

            return;
        }

        chmod($path, 0o600);

        $this->cli->success(sprintf('Wrote %s to %s.', $this->describe($names), $path));
        $this->cli->log('Keep this file out of version control.');
    }

    /**
     * @return array<string, string> The unquoted value of each key the dotenv file assigns
     */
    private function envValues(string $contents): array
    {
        $values = [];

        foreach (Salts::NAMES as $name) {
            if (preg_match('/^[ \t]*' . $name . '[ \t]*=(.*)$/m', $contents, $match) !== 1) {
                continue;
            }

            $values[$name] = trim(trim($match[1]), '"\'');
        }

        return $values;
    }

    /**
     * @return array<string, string> The value of each key the PHP file defines
     */
    private function phpValues(string $contents): array
    {
        $values = [];

        foreach (Salts::NAMES as $name) {
            $pattern = '/define\(\s*([\'"])' . $name . '\1\s*,\s*([\'"])((?:\\\\.|(?!\2).)*)\2\s*\)/s';

            if (preg_match($pattern, $contents, $match) !== 1) {
                continue;
            }

            $values[$name] = (string) preg_replace('/\\\\([\\\\' . $match[2] . '])/', '$1', $match[3]);
        }

        return $values;
    }

    /**
     * @param list<string> $names
     */
    private function describe(array $names): string
    {
        return count($names) === count(Salts::NAMES)
            ? sprintf('%d security keys', count($names))
            : implode(', ', $names);
    }

    /**
     * Say so when a PHP salts file would win over the keys just written.
     *
     * wp-config.php requires that file before it reads the environment, so rotating
     * .env while one exists changes nothing WordPress will see.
     */
    private function warnAboutPhpFile(?string $root): void
    {
        if ($root === null || !is_file($root . '/config/wordpress-salts.config.php')) {
            return;
        }

        $this->cli->warning(
            'config/wordpress-salts.config.php exists and is read first, so these keys will not be used. '
            . 'Delete it, or rotate it with --file=config/wordpress-salts.config.php.',
        );
    }

    /**
     * A file of secrets that anyone on the host can read is worth mentioning.
     */
    private function warnIfReadableByOthers(string $path): void
    {
        $mode = fileperms($path);

        if ($mode === false || ($mode & 0o077) === 0) {
            return;
        }

        $this->cli->warning(sprintf('%s is readable by other users (%s).', $path, decoct($mode & 0o777)));
    }

    /**
     * Where to write, defaulting to the project's .env.
     *
     * @param array<string, string> $assocArgs
     */
    private function resolvePath(array $assocArgs, ?string $root): ?string
    {
        // An empty --file is a caller that meant to pass one and did not; it falls
        // back rather than writing to the current directory. `--file` and not
        // `--path`: `--path` is a global argument of WP-CLI, which keeps it and
        // never passes it to the command.
        $path = $assocArgs['file'] ?? '';

        if ($path !== '') {
            // A relative path is relative to the project, not to wherever wp ran.
            return str_starts_with($path, '/') || $root === null ? $path : $root . '/' . $path;
        }

        return $root === null ? null : $root . '/.env';
    }

    /**
     * The directory holding the project's .env, worked out from the web root.
     */
    private function projectRoot(): ?string
    {
        if (!defined('WP_CONTENT_DIR')) {
            return null;
        }

        // web/wp-content → the project root two levels up.
        return dirname((string) constant('WP_CONTENT_DIR'), 2);
    }
}
