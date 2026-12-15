<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

use InvalidArgumentException;
use JsonException;

/**
 * The `engine.lock.json` file: the engine release and the models that the plugin downloads.
 */
final class Lock
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(
        private readonly array $data,
    ) {}

    public static function fromFile(string $path): self
    {
        $json = is_file($path) ? file_get_contents($path) : false;

        if ($json === false) {
            throw new InvalidArgumentException(sprintf('The lock file %s cannot be read.', $path));
        }

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException(sprintf('The lock file %s is not valid JSON.', $path), 0, $exception);
        }

        if (!is_array($data)) {
            throw new InvalidArgumentException(sprintf('The lock file %s must hold an object.', $path));
        }

        return new self($data);
    }

    /**
     * The tag of the engine release, or null while no engine is released.
     */
    public function engineTag(): ?string
    {
        $tag = $this->data['engine']['tag'] ?? null;

        return is_string($tag) && $tag !== '' ? $tag : null;
    }

    /**
     * The binary of a platform, or null when no release or no hash is pinned for it.
     */
    public function binary(string $platform): ?LockedFile
    {
        $tag = $this->engineTag();
        $binary = $this->data['engine']['binaries'][$platform] ?? null;
        $template = $this->data['engine']['url'] ?? null;

        if ($tag === null || !is_array($binary) || !is_string($template)) {
            return null;
        }

        $file = $binary['file'] ?? null;
        $hash = $binary['sha256'] ?? null;

        if (!is_string($file) || !is_string($hash) || $hash === '') {
            return null;
        }

        return new LockedFile(
            'binary',
            $file,
            strtr($template, ['{tag}' => $tag, '{file}' => $file]),
            self::hash($hash),
        );
    }

    /**
     * The pairs that the lock pins.
     *
     * @return list<string>
     */
    public function pairs(): array
    {
        $pairs = $this->data['models']['pairs'] ?? [];

        return is_array($pairs) ? array_map(strval(...), array_keys($pairs)) : [];
    }

    /**
     * The files of a pair, or null when the lock does not pin the pair.
     *
     * @return list<LockedFile>|null
     */
    public function modelFiles(string $pair): ?array
    {
        $entry = $this->data['models']['pairs'][$pair] ?? null;
        $template = $this->data['models']['url'] ?? null;

        if (!is_array($entry) || !is_string($template) || !is_array($entry['files'] ?? null)) {
            return null;
        }

        $files = [];

        foreach ($entry['files'] as $file) {
            if (
                !is_array($file)
                || !is_string($file['role'] ?? null)
                || !is_string($file['name'] ?? null)
                || !is_string($file['location'] ?? null)
            ) {
                throw new InvalidArgumentException(sprintf('A file of "%s" in the lock file is not valid.', $pair));
            }

            $compression = $file['compression'] ?? null;

            $files[] = new LockedFile(
                $file['role'],
                $file['name'],
                strtr($template, ['{location}' => $file['location']]),
                self::hash((string) ($file['sha256'] ?? '')),
                is_string($compression) ? $compression : null,
            );
        }

        return $files;
    }

    private static function hash(string $hash): string
    {
        if (preg_match('/^[a-f0-9]{64}$/', $hash) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a SHA-256 hash.', $hash));
        }

        return $hash;
    }
}
