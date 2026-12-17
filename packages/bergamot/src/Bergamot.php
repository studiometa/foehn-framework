<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

/**
 * Translates texts with the `foehn-bergamot` binary that the Composer plugin installs.
 *
 * One call starts the engine once and translates the whole batch. A pair is a language code pair
 * like `en-fr`.
 */
final class Bergamot
{
    public const BINARY = 'foehn-bergamot';

    private readonly string $directory;

    /**
     * @param string|null $directory The package directory, with `bin/` and `models/`. Default: where Composer
     *        installed this package, which is not always `vendor/`.
     */
    public function __construct(?string $directory = null)
    {
        $this->directory = rtrim($directory ?? PackageDirectory::resolve(), '/');
    }

    /**
     * Whether `translate()` can run for this pair.
     */
    public function available(string $pair): bool
    {
        return $this->unavailableReason($pair) === null;
    }

    /**
     * Why `translate()` cannot run for this pair, or null when it can.
     */
    public function unavailableReason(string $pair): ?string
    {
        if (!self::isPair($pair)) {
            return sprintf('"%s" is not a language pair like "en-fr".', $pair);
        }

        if (!function_exists('proc_open')) {
            return 'PHP cannot run the engine: proc_open() is disabled.';
        }

        if (!is_executable($this->binary())) {
            return sprintf(
                'The engine is not installed at %s. Run "composer install" with the plugin allowed.',
                $this->binary(),
            );
        }

        if (!is_file($this->config($pair))) {
            return sprintf(
                'The models of "%s" are not installed. Add the pair to extra.foehn-bergamot.languages.',
                $pair,
            );
        }

        foreach ($this->files($pair) as $path) {
            if (!is_file($path)) {
                return sprintf('The model file "%s" of "%s" is missing. Run "composer install" again.', $path, $pair);
            }
        }

        return null;
    }

    /**
     * The files that the config of the pair lists under `models`, `vocabs` and `shortlist`. A relative name is
     * in the directory of the config, as `relative-paths: true` tells the engine.
     *
     * @return list<string>
     */
    private function files(string $pair): array
    {
        $lines = file($this->config($pair), FILE_IGNORE_NEW_LINES) ?: [];
        $files = [];
        $section = null;

        foreach ($lines as $line) {
            if (preg_match('/^([a-z-]+):/', $line, $matches) === 1) {
                $section = $matches[1];

                continue;
            }

            if (!in_array($section, ['models', 'vocabs', 'shortlist'], true)) {
                continue;
            }

            $value = trim((string) preg_replace('/^\s*-\s*/', '', $line, 1, $count));

            if ($count === 1 && $value !== '' && !in_array($value, ['true', 'false'], true) && !is_numeric($value)) {
                $files[] = str_starts_with($value, '/') ? $value : dirname($this->config($pair)) . '/' . $value;
            }
        }

        return $files;
    }

    public function binary(): string
    {
        return $this->directory . '/bin/' . self::BINARY;
    }

    public function config(string $pair): string
    {
        return $this->directory . '/models/' . $pair . '/config.yml';
    }

    /**
     * Translate a batch of texts.
     *
     * @param list<string> $texts
     * @param Format|list<Format> $formats One format for all texts, or one for each text.
     * @param int $timeout Seconds, for the whole batch.
     *
     * @return list<string> The translations, in the order of the texts.
     *
     * @throws UnavailableException When the engine or the models are missing.
     * @throws TranslationException When the engine fails or times out.
     */
    public function translate(
        string $pair,
        array $texts,
        Format|array $formats = Format::Text,
        int $timeout = 60,
    ): array {
        $reason = $this->unavailableReason($pair);

        if ($reason !== null) {
            throw new UnavailableException($reason);
        }

        if ($texts === []) {
            return [];
        }

        $formats = $formats instanceof Format ? array_fill(0, count($texts), $formats) : array_values($formats);
        $input = Records::encode($texts, $formats);

        [$exit, $output, $errors] = $this->run($pair, $input, $timeout);

        if ($exit !== 0) {
            throw new TranslationException(sprintf('The engine exited with code %d: %s', $exit, trim($errors)));
        }

        return Records::decode($output, count($texts));
    }

    public static function isPair(string $pair): bool
    {
        return preg_match('/^[a-z]{2,3}-[a-z]{2,3}$/', $pair) === 1;
    }

    /**
     * @return array{int, string, string} The exit code, stdout and stderr.
     */
    private function run(string $pair, string $input, int $timeout): array
    {
        $pipes = [];
        $process = proc_open(
            [$this->binary(), '--model-config-paths', $this->config($pair)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        $stdin = $pipes[0] ?? null;
        $stdout = $pipes[1] ?? null;
        $stderr = $pipes[2] ?? null;

        if (!is_resource($process) || !is_resource($stdin) || !is_resource($stdout) || !is_resource($stderr)) {
            throw new TranslationException('PHP could not start the engine.');
        }

        stream_set_blocking($stdin, false);
        stream_set_blocking($stdout, false);
        stream_set_blocking($stderr, false);

        $stdinOpen = true;
        $output = '';
        $errors = '';
        $deadline = hrtime(true) + ($timeout * 1_000_000_000);

        // One loop reads and writes, so a full pipe never blocks the engine or PHP.
        while (!feof($stdout) || !feof($stderr)) {
            if (hrtime(true) > $deadline) {
                proc_terminate($process, 9);
                $this->close([$stdin, $stdout, $stderr], $process);

                throw new TranslationException(sprintf('The engine took more than %d seconds.', $timeout));
            }

            if ($input === '' && $stdinOpen) {
                fclose($stdin);
                $stdinOpen = false;
            }

            $read = array_values(array_filter([$stdout, $stderr], static fn($pipe): bool => !feof($pipe)));
            $write = $input !== '' ? [$stdin] : [];
            $except = [];

            if (stream_select($read, $write, $except, 0, 200_000) === false) {
                break;
            }

            if ($write !== []) {
                $written = fwrite($stdin, substr($input, 0, 65_536));
                $input = substr($input, $written === false ? 0 : $written);
            }

            foreach ($read as $pipe) {
                $chunk = fread($pipe, 65_536);

                if ($chunk === false || $chunk === '') {
                    continue;
                }

                if ($pipe === $stdout) {
                    $output .= $chunk;

                    continue;
                }

                $errors .= $chunk;
            }
        }

        $this->close([$stdin, $stdout, $stderr], null);

        return [proc_close($process), $output, $errors];
    }

    /**
     * @param list<resource> $pipes
     * @param resource|null $process Closed too when given.
     */
    private function close(array $pipes, $process): void
    {
        foreach ($pipes as $pipe) {
            if (!is_resource($pipe)) {
                continue;
            }

            fclose($pipe);
        }

        if ($process !== null) {
            proc_close($process);
        }
    }
}
