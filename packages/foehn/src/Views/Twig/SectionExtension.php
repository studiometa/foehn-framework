<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Views\Twig;

use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Studiometa\Foehn\Attributes\AsTwigExtension;
use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Views\Sections\SectionCollector;
use Studiometa\Foehn\Views\Sections\SectionRenderer;
use Studiometa\Foehn\Views\Sections\SectionRequest;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Declares page-local HTML sections and creates URLs that select them.
 */
#[AsTwigExtension]
final class SectionExtension extends AbstractExtension
{
    public function __construct(
        private readonly SectionRequest $request,
        private readonly SectionCollector $collector,
        private readonly SectionRenderer $renderer,
        private readonly PageCacheConfig $pageCacheConfig,
        private readonly LoggerInterface $logger,
    ) {}

    public function getName(): string
    {
        return 'foehn_section';
    }

    /** @return list<TwigFunction> */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('foehn_section', $this->section(...), [
                'needs_context' => true,
                'is_safe' => ['html'],
            ]),
            new TwigFunction('foehn_section_url', $this->url(...)),
            new TwigFunction('foehn_section_params', $this->params(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * The `params` option of a `Fetch` link or form that asks for sections of its destination.
     *
     * ```twig
     * <a href="{{ page.link }}" data-component="Fetch" data-option-history
     *   data-option-params="{{ foehn_section_params('posts') }}">
     * ```
     *
     * Use it rather than `data-option-src="{{ foehn_section_url(…) }}"` on an element that
     * writes history. `Fetch` replays an entry with its `src`, so a `src` built from the
     * destination makes back and forward load that page again instead of the restored
     * one, and `@studiometa/ui` 2 warns with `fetch.src-copy-of-page`. `params` adds the
     * selection to each request only: the address bar and the history keep the page URL.
     *
     * Ask for one section when the page cache is on. `Fetch` writes `params` with
     * `URLSearchParams`, which encodes the comma of `list,count` as `%2C`, and the cache
     * does not key a `%`, so a selection of several sections is never served from a file.
     *
     * The JSON comes back escaped for an HTML attribute and marked safe. Timber turns
     * autoescape off, and a bare `"` would end the attribute at `{`.
     */
    public function params(string $selection): string
    {
        $names = explode(',', $selection);

        if (!SectionRequest::isSafeSelection($names)) {
            throw new InvalidArgumentException('Invalid section selection.');
        }

        $json = json_encode([SectionRequest::PARAMETER => implode(',', $names)], JSON_THROW_ON_ERROR);

        return htmlspecialchars($json, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param array<string, mixed> $activeContext
     * @param array<string, mixed> $context
     */
    public function section(array $activeContext, string $name, array $context = [], bool $lazy = false): string
    {
        $this->assertSafeName($name);

        if ($this->renderer->isRendering()) {
            throw new \LogicException('Sections cannot be nested.');
        }

        $context = array_merge($activeContext, $context);

        if ($this->request->isSelected() && !$this->renderer->isRenderingSelected()) {
            if (in_array($name, $this->request->names(), true) && !$this->collector->declare($name, $context)) {
                throw new \LogicException("Section '{$name}' is declared more than once on this page.");
            }

            return '';
        }

        if (!$this->request->isSelected() && !$this->collector->declare($name, $context)) {
            $this->logger->warning("section '{$name}' is declared more than once; skipping the duplicate.", [
                'section' => $name,
            ]);

            return '';
        }

        if ($lazy && !$this->request->isSelected()) {
            return $this->lazyPlaceholder($name);
        }

        return $this->renderer->render($name, $context);
    }

    /**
     * The URL that renders a selection of this page's sections instead of the page.
     *
     * `$selection` is one name or several separated by commas, which is the parameter's
     * own grammar rather than a second one — `foehn_section_url('list,count')` and
     * `?foehn_sections=list,count` are the same string. One name was the whole signature
     * until a page needed to swap two regions at once: a filter form that updates a
     * listing and the result count beside it can either name both here, or fetch the
     * entire page for the one div it keeps.
     */
    public function url(string $selection, ?string $targetUrl = null): string
    {
        $names = explode(',', $selection);

        if (!SectionRequest::isSafeSelection($names)) {
            throw new InvalidArgumentException('Invalid section selection.');
        }

        [$path, $query, $fragment] = $this->urlParts($targetUrl);
        $path = preg_replace('/[\x00-\x1F\x7F]/', '', str_replace('\\', '/', $path)) ?? '';
        $path = '/' . ltrim($path, '/');
        $ignoredQueryArgs = $this->pageCacheConfig->enabled && $this->pageCacheConfig->allowsEnvironment()
            ? $this->pageCacheConfig->getIgnoredQueryArgs()
            : [];
        $pairs = array_values(array_filter(explode('&', $query), static function (string $pair) use (
            $ignoredQueryArgs,
        ): bool {
            $parameter = explode('=', $pair, 2)[0];

            return $pair !== ''
            && $parameter !== SectionRequest::PARAMETER
            && !in_array($parameter, $ignoredQueryArgs, true);
        }));
        // Joined with a literal comma, not an encoded one. `%2C` would be the same value
        // to PHP and a different one to nginx, whose `$arg_foehn_sections` is the raw
        // query string: the two readers would compute two filenames for one response and
        // the fast path would never find what the recorder wrote. The names are
        // `[a-z0-9-]` by {@see SectionRequest::NAME_PATTERN}, so there is nothing else
        // here an encoder would have had to touch.
        $pairs[] = SectionRequest::PARAMETER . '=' . implode(',', $names);
        $url = $path . '?' . implode('&', $pairs);

        return $fragment !== '' ? $url . '#' . $fragment : $url;
    }

    /** @return array{string, string, string} */
    private function urlParts(?string $targetUrl): array
    {
        $currentUri = $_SERVER['REQUEST_URI'] ?? '/';

        if ($targetUrl === null) {
            [$uri, $fragment] = array_pad(explode('#', $currentUri, 2), 2, '');
            [$path, $query] = array_pad(explode('?', $uri, 2), 2, '');

            return [$path, $query, $fragment];
        }

        [$currentUri] = explode('#', $currentUri, 2);
        [$currentPath] = explode('?', $currentUri, 2);
        $parts = parse_url(str_replace('\\', '/', $targetUrl));
        $parts = is_array($parts) ? $parts : [];

        return [$parts['path'] ?? $currentPath, $parts['query'] ?? '', $parts['fragment'] ?? ''];
    }

    private function assertSafeName(string $name): void
    {
        if (!SectionRequest::isSafeName($name)) {
            throw new InvalidArgumentException('Invalid section name.');
        }
    }

    private function lazyPlaceholder(string $name): string
    {
        $url = htmlspecialchars($this->url($name), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return sprintf(
            '<div data-component="Defer" data-foehn-lazy-section data-option-src="%s"><span data-ref="error" role="alert" style="display: none">%s</span><span data-ref="loading" role="status">%s</span></div>',
            $url,
            esc_html__('Unable to load this section.', 'foehn'),
            esc_html__('Loading…', 'foehn'),
        );
    }
}
