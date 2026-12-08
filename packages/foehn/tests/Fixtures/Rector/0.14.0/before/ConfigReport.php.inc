<?php

declare(strict_types=1);

namespace App\Cli;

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
            'discovery cache' => Kernel::get(FoehnConfig::class)->discoveryCacheStrategy->value,
            'discovery cache on' => Kernel::get(FoehnConfig::class)->isDiscoveryCacheEnabled(),
            'discovery cache path' => $kernel->getFoehnConfig()->getDiscoveryCachePath(),
            'discovery cache path option' => get(FoehnConfig::class)->discoveryCachePath,
            'image transformer' => $kernel->get(FoehnConfig::class)->imageTransformer,
            'errors' => Kernel::get(FoehnConfig::class)->recordErrors,
            'errors on' => $kernel->getFoehnConfig()->recordsErrors(),
            'browser errors' => get(FoehnConfig::class)->recordBrowserErrors,
            'browser errors on' => Kernel::getInstance()->getFoehnConfig()->recordsBrowserErrors(),
            'traces' => Kernel::get(FoehnConfig::class)->traceRequests,
            'traces on' => get(FoehnConfig::class)->tracesRequests(),
            'block publication' => $kernel->getFoehnConfig()->blockPublicationOnAccessibilityIssues,
            // The values that stay in FoehnConfig.
            'debug' => Kernel::get(FoehnConfig::class)->debug,
            'cli namespace' => $kernel->getFoehnConfig()->cliNamespace,
            // A read on an injected FoehnConfig stays: the class must inject the new config.
            'injected traces' => $this->config->tracesRequests(),
        ];

        foreach ($values as $name => $value) {
            printf("%s: %s\n", $name, var_export($value, true));
        }
    }
}
