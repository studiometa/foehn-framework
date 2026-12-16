<?php

declare(strict_types=1);

namespace Studiometa\Foehn;

if (!function_exists('Studiometa\Foehn\app')) {
    /**
     * Get the kernel instance or a service from the container.
     *
     * @template T of object
     * @param class-string<T>|null $class
     * @return ($class is null ? Kernel : T)
     */
    function app(?string $class = null): object
    {
        if ($class === null) {
            return Kernel::getInstance();
        }

        return Kernel::get($class);
    }
}

if (!function_exists('Studiometa\Foehn\dispatch')) {
    /**
     * Dispatch a job DTO for async processing.
     *
     * The job will be serialized and processed in the background
     * by its corresponding `#[AsJob]` handler via Action Scheduler.
     *
     * @param object $job The job DTO to dispatch
     * @param int|null $delay Optional delay in seconds before the job runs
     */
    function dispatch(object $job, ?int $delay = null): void
    {
        app(Contracts\JobDispatcher::class)->dispatch($job, $delay);
    }
}

if (!function_exists('Studiometa\Foehn\report')) {
    /**
     * Report an exception that the code caught, and go on.
     *
     * Each discovered `ExceptionReporter` gets it, with the context and `source: report`.
     * The error recorder gets it too when it runs, so `wp foehn errors` shows it as
     * handled. With no reporter and the recorder off, it does nothing: it does not
     * write to `error_log()`. It never throws.
     *
     * ```php
     * try {
     *     $response = $client->fetch($url);
     * } catch (RuntimeException $e) {
     *     report($e, ['url' => $url]);
     *     $response = null;
     * }
     * ```
     *
     * @param array<string, scalar|null> $context Flat. Wins over the context of the exception.
     */
    function report(\Throwable $e, array $context = []): void
    {
        try {
            app(Errors\Reporting::class)->report($e, [...$context, 'source' => 'report']);
        } catch (\Throwable) {
            return;
        }
    }
}

if (!function_exists('Studiometa\Foehn\multilingual')) {
    /**
     * The adapter of the multilingual plugin of the site, or null on a site with one
     * language.
     *
     * The Polylang adapter when Polylang is active, else the WPML adapter when WPML is
     * active. A site does not run both.
     */
    function multilingual(): ?Contracts\Multilingual
    {
        if (Integrations\Polylang\Polylang::isActive()) {
            return new Integrations\Polylang\Polylang();
        }

        return Integrations\Wpml\Wpml::isActive() ? new Integrations\Wpml\Wpml() : null;
    }
}

if (!function_exists('Studiometa\Foehn\multilingualWriter')) {
    /**
     * The writer of the multilingual plugin of the site, or null when the plugin has none.
     *
     * Only the Polylang adapter writes, so this gives it when Polylang is active, and
     * null with WPML or on a site with one language.
     */
    function multilingualWriter(): ?Contracts\MultilingualWriter
    {
        return Integrations\Polylang\Polylang::isActive() ? new Integrations\Polylang\Polylang() : null;
    }
}

if (!function_exists('Studiometa\Foehn\languages')) {
    /**
     * The language switcher of the current request, for the theme to write its own markup.
     *
     * One item for each language: its `code`, its `name`, the `url` of the same page
     * in that language, whether it is the `current` language and whether the page is
     * `translated` in it. The same page is the translation of a post or a term, or the
     * archive, the search or the front page of the language. A language without a
     * translation has `translated` false and links to its home page. Empty on a site with
     * one language.
     *
     * @return list<array{code: string, name: string, url: string, current: bool, translated: bool}>
     */
    function languages(): array
    {
        return multilingual()?->switcher() ?? [];
    }
}

if (!function_exists('Studiometa\Foehn\breadcrumbs')) {
    /**
     * The breadcrumb trail of the current request, for the theme to write its own markup.
     *
     * Each item has a plain-text `label` and a `url`. The current page, the last item,
     * has no URL. The items come from Rank Math, and the list is empty when Rank Math or
     * its breadcrumbs are off.
     *
     * @return list<array{label: string, url: string|null}>
     */
    function breadcrumbs(): array
    {
        return Integrations\RankMath\RankMath::breadcrumbs();
    }
}
