<?php

declare(strict_types=1);

namespace App\Cli;

use Studiometa\Foehn\Config\DiscoveryConfig;
use Studiometa\Foehn\Config\ImageConfig;
use Studiometa\Foehn\Config\ErrorsConfig;
use Studiometa\Foehn\Config\TraceConfig;
use Studiometa\Foehn\Config\PrepublishChecksConfig;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Kernel;

use function Tempest\Container\get;

#[AsCliCommand('config-report', 'Print the values of the config.')]
final class ConfigReport
{
    public function __construct(
        private readonly FoehnConfig $config,
    ) {}

    public function __invoke(): void
    {
        $kernel = Kernel::getInstance();

        $values = [
            'discovery cache' => Kernel::get(DiscoveryConfig::class)->cacheStrategy->value,
            'discovery cache on' => Kernel::get(DiscoveryConfig::class)->isCacheEnabled(),
            'discovery cache path' => $kernel->get(DiscoveryConfig::class)->getCachePath(),
            'discovery cache path option' => get(DiscoveryConfig::class)->cachePath,
            'image transformer' => $kernel->get(ImageConfig::class)->transformer,
            'errors' => Kernel::get(ErrorsConfig::class)->recordErrors,
            'errors on' => $kernel->get(ErrorsConfig::class)->recordsErrors(),
            'browser errors' => get(ErrorsConfig::class)->recordBrowserErrors,
            'browser errors on' => Kernel::getInstance()->get(ErrorsConfig::class)->recordsBrowserErrors(),
            'traces' => Kernel::get(TraceConfig::class)->traceRequests,
            'traces on' => get(TraceConfig::class)->tracesRequests(),
            'block publication' => $kernel->get(PrepublishChecksConfig::class)->blockPublication,
            // The values that stay in FoehnConfig.
            'debug' => Kernel::get(FoehnConfig::class)->debug,
            'cli namespace' => $kernel->get(FoehnConfig::class)->cliNamespace,
            // A read on an injected FoehnConfig stays: the class must inject the new config.
            'injected traces' => $this->config->tracesRequests(),
        ];

        foreach ($values as $name => $value) {
            printf("%s: %s\n", $name, var_export($value, true));
        }
    }
}
