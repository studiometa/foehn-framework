<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

use Closure;
use Composer\IO\IOInterface;
use RuntimeException;
use Throwable;

/**
 * Puts the engine binary and the models of the wanted pairs in the package directory.
 *
 * It never throws for a missing release, an unsupported platform or a failed download: it writes a
 * warning and goes on, so that an install of the project does not fail for a translation feature.
 * A file is written only after its SHA-256 matches the lock file.
 */
final class Installer
{
    /**
     * @param Closure(string, string): void $download Saves a URL to a file path, or throws.
     */
    public function __construct(
        private readonly IOInterface $io,
        private readonly Lock $lock,
        private readonly string $directory,
        private readonly string $cacheDirectory,
        private readonly Closure $download,
        private readonly ?string $platform,
    ) {}

    /**
     * @param list<string> $pairs
     */
    public function install(array $pairs): void
    {
        if ($pairs === []) {
            return;
        }

        if ($this->platform === null) {
            $this->warn(
                'The engine has no binary for this system (Linux x86_64 and arm64 only). No translation runs here.',
            );

            return;
        }

        if ($this->lock->engineTag() === null) {
            $this->warn('No engine is released yet. The binary and the models are not downloaded.');

            return;
        }

        $this->installBinary();

        foreach ($pairs as $pair) {
            $this->installPair($pair);
        }
    }

    private function installBinary(): void
    {
        $binary = $this->lock->binary((string) $this->platform);

        if ($binary === null) {
            $this->warn(sprintf('The engine release has no binary for %s.', $this->platform));

            return;
        }

        $target = $this->directory . '/bin/' . Bergamot::BINARY;

        try {
            $this->fetch($binary, $target, true);

            // The licence of the engine (MPL-2.0) and the link to its source go with the binary.
            foreach (['LICENSE-MPL', 'NOTICE'] as $name) {
                $this->copy($this->directory . '/' . $name, $this->directory . '/bin/' . $name);
            }
        } catch (Throwable $throwable) {
            $this->warn(sprintf('The engine is not installed: %s', $throwable->getMessage()));
        }
    }

    private function installPair(string $pair): void
    {
        if (!Bergamot::isPair($pair)) {
            $this->warn(sprintf('"%s" is not a language pair like "en-fr". Skipped.', $pair));

            return;
        }

        try {
            $files = $this->lock->modelFiles($pair);

            if ($files === null) {
                $this->warn(sprintf('The lock file has no models for "%s". Skipped.', $pair));

                return;
            }

            $directory = $this->directory . '/models/' . $pair;

            foreach ($files as $file) {
                $this->fetch($file, $directory . '/' . $file->name, false);
            }

            $this->write($directory . '/config.yml', ModelConfig::render($directory, $files));
        } catch (Throwable $throwable) {
            $this->warn(sprintf('The models of "%s" are not installed: %s', $pair, $throwable->getMessage()));
        }
    }

    /**
     * Put a verified file at its target. The cache keeps the verified download for the next project.
     */
    private function fetch(LockedFile $file, string $target, bool $executable): void
    {
        // A compressed download has another hash than the file on disk: it goes through the cache.
        if ($file->compression === null && is_file($target) && hash_file('sha256', $target) === $file->sha256) {
            $executable && chmod($target, 0o755);

            return;
        }

        $cached = $this->cacheDirectory . '/' . $file->sha256;

        if (!is_file($cached) || hash_file('sha256', $cached) !== $file->sha256) {
            $this->ensureDirectory($this->cacheDirectory);
            $part = $cached . '.part';

            $this->io->writeError(sprintf('  - Downloading <info>%s</info>', $file->name));
            ($this->download)($file->url, $part);

            if (!is_file($part) || hash_file('sha256', $part) !== $file->sha256) {
                $this->remove($part);

                throw new RuntimeException(sprintf('The SHA-256 of %s does not match the lock file.', $file->name));
            }

            rename($part, $cached);
        }

        $this->ensureDirectory(dirname($target));
        $part = $target . '.part';

        $source = match ($file->compression) {
            null => $cached,
            'gzip' => 'compress.zlib://' . $cached,
            default => throw new RuntimeException(sprintf('Unknown compression "%s".', $file->compression)),
        };

        if (!copy($source, $part)) {
            $this->remove($part);

            throw new RuntimeException(sprintf('%s cannot be written.', $target));
        }

        rename($part, $target);

        // Only a verified file gets the executable bit.
        $executable && chmod($target, 0o755);
    }

    private function remove(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function copy(string $from, string $to): void
    {
        if (is_file($from)) {
            $this->ensureDirectory(dirname($to));
            copy($from, $to);
        }
    }

    private function write(string $path, string $content): void
    {
        $this->ensureDirectory(dirname($path));
        file_put_contents($path, $content);
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !mkdir($directory, 0o777, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('%s cannot be created.', $directory));
        }
    }

    private function warn(string $message): void
    {
        $this->io->writeError('<warning>foehn-bergamot: ' . $message . '</warning>');
    }
}
