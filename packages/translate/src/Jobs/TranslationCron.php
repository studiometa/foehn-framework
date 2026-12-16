<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Jobs;

use Studiometa\Foehn\Attributes\AsCron;
use Studiometa\Foehn\Jobs\CronInterval;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Run\MemoryOutput;
use Studiometa\Foehn\Translate\Run\TranslationRun;

/**
 * The daily job that does what `wp foehn-translate run` does, for a site with no system cron.
 *
 * Framework `#[AsCron]` classes are scheduled on every install. The job does nothing unless
 * {@see TranslationConfig::$cron} is on, and then it works for {@see TranslationConfig::$cronTimeBudget}
 * seconds: a few posts a day, and the translation memory keeps the rest for the next day.
 */
#[AsCron(CronInterval::Daily)]
final readonly class TranslationCron
{
    public function __construct(
        private TranslationConfig $config,
        private TranslationRun $run,
    ) {}

    public function __invoke(): void
    {
        if (!$this->config->cron || $this->config->targets() === []) {
            return;
        }

        $this->run->run(Budget::seconds($this->config->cronTimeBudget), new MemoryOutput());
    }
}
