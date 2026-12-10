<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console\Commands;

use Psr\Cache\CacheItemPoolInterface;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Config\DiscoveryConfig;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Discovery\DiscoveryFingerprint;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Discovery\DiscoveryRunner;

#[AsCliCommand(name: 'discovery:status', description: 'Show discovery cache status', longDescription: <<<'DOC'
    ## DESCRIPTION

    Displays the current status of the discovery cache, including:
    - Whether caching is enabled
    - The cache strategy in use
    - Cache file location
    - Whether cache is valid
    - The fingerprint of the code, and the fingerprint the cache was written for
    - The classes discovery skipped, with the reason and the fix

    ## EXAMPLES

        # Show discovery cache status
        wp foehn discovery:status
    DOC)]
final class DiscoveryStatusCommand implements CliCommandInterface
{
    public function __construct(
        private readonly WpCli $cli,
        private readonly CacheItemPoolInterface $pool,
        private readonly DiscoveryLocations $locations,
        private readonly DiscoveryConfig $config,
        private readonly DiscoveryRunner $runner,
        private readonly DiscoveryFingerprint $fingerprint,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, string> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $this->cli->line('Discovery Cache Status');
        $this->cli->line('======================');
        $this->cli->line('');

        // Strategy
        $strategy = $this->config->cacheStrategy;
        $this->cli->log("Strategy: {$strategy->value}");

        // Enabled
        $enabled = $this->config->isCacheEnabled();
        $enabledText = $enabled ? 'Yes' : 'No';
        $this->cli->log("Enabled: {$enabledText}");

        // Cache path
        $cachePath = $this->config->getCachePath();
        $this->cli->log("Cache path: {$cachePath}");

        // The cache is written per discovery location, so a partly warmed cache is
        // a real state: one location can be cached while another is scanned.
        $locations = $this->locations->all();
        $cached = 0;

        foreach ($locations as $location) {
            $isCached = $this->pool->getItem($location->key)->isHit();
            $cached += $isCached ? 1 : 0;

            $this->cli->log(sprintf('  %s %s', $isCached ? '✓' : '·', $this->locations->label($location)));
        }

        $this->cli->log(sprintf('Locations cached: %d/%d', $cached, count($locations)));

        // Read the cache state before the problems check: it runs discovery, which
        // clears an outdated cache and stores the current fingerprint.
        $outdated = $this->fingerprint->isOutdated($this->pool, $locations);
        $this->reportFingerprint();
        $this->cli->line('');

        $this->reportProblems();

        if (!$enabled) {
            $this->cli->log('Discovery cache is disabled. Discoveries run at runtime.');

            return;
        }

        if ($outdated) {
            $this->cli->warning(
                'Discovery cache was written for other code. Discovery clears it and scans again: this command did it when it checked the problems.',
            );

            return;
        }

        if ($cached < count($locations)) {
            $this->cli->warning('Discovery cache is enabled but incomplete. Run: wp foehn discovery:generate');

            return;
        }

        $this->cli->success('Discovery cache is active and valid.');
    }

    /**
     * The fingerprint of the code that runs now, with the values it is made of, and
     * the fingerprint the cache was written for. When they are not the same, the next
     * request scans again.
     */
    private function reportFingerprint(): void
    {
        $current = $this->fingerprint->value();
        $stored = $this->fingerprint->stored($this->pool);

        $this->cli->log(sprintf('Fingerprint: %s', $current));

        foreach ($this->fingerprint->parts() as $name => $value) {
            $this->cli->log(sprintf('  %s: %s', $name, $value ?? '(none)'));
        }

        $this->cli->log(sprintf('Cache written for: %s', match ($stored) {
            null => '(none)',
            $current => 'this fingerprint',
            default => $stored,
        }));
    }

    /**
     * The classes discovery skipped. Each one is something the project declares
     * that WordPress does not have, so it is printed whatever the cache state.
     */
    private function reportProblems(): void
    {
        $problems = $this->runner->problems();

        $this->cli->log(sprintf('Problems: %d', count($problems)));

        foreach ($problems as $problem) {
            $this->cli->log('  ' . DiscoveryProblems::format($problem));
        }

        $this->cli->line('');
    }
}
