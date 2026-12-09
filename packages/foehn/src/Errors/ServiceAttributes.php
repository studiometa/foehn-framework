<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

use Closure;
use Composer\InstalledVersions;
use Studiometa\Foehn\Helpers\Env;
use Throwable;

/**
 * The fields that tell which site and which release wrote an error entry, with their
 * OpenTelemetry names: `service.name`, `service.version`, `deployment.environment.name`,
 * plus `foehn.version`.
 *
 * - `service.name`: the `OTEL_SERVICE_NAME` environment variable, then `service.name`
 *   in `OTEL_RESOURCE_ATTRIBUTES`, then the name of the project in its `composer.json`.
 * - `service.version`: `service.version` in `OTEL_RESOURCE_ATTRIBUTES`, then the
 *   version of the project as Composer gives it. A branch gives `dev-main@<commit>`.
 * - `deployment.environment.name`: the environment, as `Env::get()` gives it.
 * - `foehn.version`: the installed version of `studiometa/foehn`.
 *
 * A collector reads them as the resource of the entry. A value that is not known is null.
 */
final readonly class ServiceAttributes
{
    public function __construct(
        public ?string $name,
        public ?string $version,
        public string $environment,
        public ?string $foehnVersion,
    ) {}

    /**
     * The attributes of this site, from the environment and Composer.
     */
    public static function detect(): self
    {
        return self::fromComposer(
            static fn(): array => InstalledVersions::getRootPackage(),
            static fn(): ?string => InstalledVersions::isInstalled('studiometa/foehn')
                ? InstalledVersions::getPrettyVersion('studiometa/foehn')
                : null,
        );
    }

    /**
     * The attributes of this site, from the environment and the two Composer readers.
     * A reader that throws, as when Composer is not loaded, gives null values.
     *
     * @param Closure(): array{name: string, pretty_version: string, reference: string|null, ...} $rootPackage
     * @param Closure(): (string|null) $foehnVersion
     */
    public static function fromComposer(Closure $rootPackage, Closure $foehnVersion): self
    {
        $resource = self::resourceAttributes(Env::value('OTEL_RESOURCE_ATTRIBUTES') ?? '');
        $root = self::rootPackage($rootPackage);

        return new self(
            Env::value('OTEL_SERVICE_NAME') ?? $resource['service.name'] ?? $root['name'],
            $resource['service.version'] ?? $root['version'],
            Env::get(),
            self::foehnVersion($foehnVersion),
        );
    }

    /**
     * @return array{'service.name': string|null, 'service.version': string|null, 'deployment.environment.name': string, 'foehn.version': string|null}
     */
    public function toArray(): array
    {
        return [
            'service.name' => $this->name,
            'service.version' => $this->version,
            'deployment.environment.name' => $this->environment,
            'foehn.version' => $this->foehnVersion,
        ];
    }

    /**
     * The `key=value` pairs of `OTEL_RESOURCE_ATTRIBUTES`, separated by commas.
     *
     * @return array<string, string>
     */
    public static function resourceAttributes(string $value): array
    {
        $attributes = [];

        foreach (explode(',', $value) as $pair) {
            [$key, $attribute] = array_pad(explode('=', $pair, 2), 2, '');
            $key = trim($key);

            if ($key !== '' && trim($attribute) !== '') {
                $attributes[$key] = rawurldecode(trim($attribute));
            }
        }

        return $attributes;
    }

    /**
     * @param Closure(): array{name: string, pretty_version: string, reference: string|null, ...} $read
     * @return array{name: string|null, version: string|null}
     */
    private static function rootPackage(Closure $read): array
    {
        try {
            $root = $read();
        } catch (Throwable) {
            return ['name' => null, 'version' => null];
        }

        $name = $root['name'] !== '' && $root['name'] !== '__root__' ? $root['name'] : null;
        $version = $root['pretty_version'] !== '' ? $root['pretty_version'] : null;

        if ($version !== null && str_starts_with($version, 'dev-') && is_string($root['reference'] ?? null)) {
            $version .= '@' . substr($root['reference'], 0, 7);
        }

        return ['name' => $name, 'version' => $version];
    }

    /**
     * @param Closure(): (string|null) $read
     */
    private static function foehnVersion(Closure $read): ?string
    {
        try {
            return $read();
        } catch (Throwable) {
            return null;
        }
    }
}
