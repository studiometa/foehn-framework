<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Smoke;

/**
 * The known errors of a project that `wp foehn smoke` reports but does not fail on:
 * `smoke-known-errors.json` at the root of the project.
 *
 * ```json
 * [
 *     {"fingerprint": "3fa2c1b4", "reason": "A plugin warns on PHP 8.5. Fixed in its next release."}
 * ]
 * ```
 *
 * The fingerprint is the one of the error log, as `wp foehn smoke` and `wp foehn
 * errors --format=json` print it. Each entry needs a reason. The command reports each
 * entry that matched no error, so the list stays short.
 */
final readonly class KnownErrors
{
    public const string FILE = 'smoke-known-errors.json';

    /**
     * @param array<string, string> $reasons The reason of each fingerprint
     */
    private function __construct(
        public array $reasons,
    ) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * The known errors of a file. No file gives no known errors. A file that is not
     * valid gives the message that says why.
     */
    public static function fromFile(string $file): self|string
    {
        if (!is_file($file)) {
            return self::none();
        }

        $contents = file_get_contents($file);

        return self::fromJson(is_string($contents) ? $contents : '', basename($file));
    }

    /**
     * The known errors of a JSON list, or the message that says why it is not valid.
     */
    public static function fromJson(string $json, string $name = self::FILE): self|string
    {
        $entries = json_decode($json, true);

        if (!is_array($entries) || !array_is_list($entries)) {
            return sprintf('%s must be a JSON list of {"fingerprint": "…", "reason": "…"} objects.', $name);
        }

        $reasons = [];

        foreach ($entries as $index => $entry) {
            $fingerprint = is_array($entry) ? $entry['fingerprint'] ?? null : null;
            $reason = is_array($entry) ? $entry['reason'] ?? null : null;

            if (!is_string($fingerprint) || preg_match('/^[0-9a-f]{8}$/', $fingerprint) !== 1) {
                return sprintf(
                    '%s, entry %d: "fingerprint" must be 8 hexadecimal characters, as the error log gives it.',
                    $name,
                    $index + 1,
                );
            }

            if (!is_string($reason) || trim($reason) === '') {
                return sprintf('%s, entry %d (%s): give a "reason".', $name, $index + 1, $fingerprint);
            }

            $reasons[$fingerprint] = trim($reason);
        }

        return new self($reasons);
    }

    /**
     * The reason of a known error, or null when the fingerprint is not known.
     */
    public function reason(?string $fingerprint): ?string
    {
        return $fingerprint === null ? null : $this->reasons[$fingerprint] ?? null;
    }

    /**
     * The fingerprints that matched none of the errors seen.
     *
     * @param list<string> $seen The fingerprints of the errors seen
     * @return list<string>
     */
    public function unused(array $seen): array
    {
        return array_values(array_diff(array_keys($this->reasons), $seen));
    }
}
