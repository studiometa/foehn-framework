<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

use Studiometa\Foehn\Assets\ViteManifest;
use Studiometa\Foehn\Attributes\AsRestRoute;
use Studiometa\Foehn\Config\ErrorsConfig;
use Studiometa\Foehn\Contracts\Multilingual;
use WP_REST_Request;
use WP_REST_Response;

use function Studiometa\Foehn\multilingual;

/**
 * `POST /wp-json/foehn/v1/browser-errors`: the reports of the browser error collector.
 *
 * Registered only when `ErrorsConfig::recordsBrowserErrors()` is true. It accepts the
 * `text/plain` body that `navigator.sendBeacon()` sends, and JSON. It refuses a body
 * larger than `MAX_BODY` bytes (413) and an `Origin` that is not a host of the site
 * (403): the host of `home_url()`, and on a multilingual site the host of each language,
 * for a site with one domain per language. It
 * answers 204 to any other report, also when it keeps none of its entries, so a
 * forged report learns nothing. BrowserEntries decides what is kept.
 */
final readonly class BrowserErrorEndpoint
{
    public const int MAX_BODY = 16 * 1024;

    public function __construct(
        private BrowserErrorStore $store,
        private ErrorsConfig $config,
    ) {}

    #[AsRestRoute(
        namespace: 'foehn/v1',
        route: '/browser-errors',
        method: 'POST',
        permission: 'public',
        when: 'isEnabled',
    )]
    public function receive(WP_REST_Request $request): WP_REST_Response
    {
        return $this->handle($request, multilingual());
    }

    /**
     * Check and store a report, with the multilingual adapter of the site, if any.
     */
    public function handle(WP_REST_Request $request, ?Multilingual $multilingual): WP_REST_Response
    {
        $body = $request->get_body();

        if (strlen($body) > self::MAX_BODY) {
            return new WP_REST_Response(null, 413);
        }

        $hosts = self::hosts($multilingual);
        $origin = parse_url((string) $request->get_header('origin'), PHP_URL_HOST);

        if (!is_string($origin) || !in_array(strtolower($origin), $hosts, true)) {
            return new WP_REST_Response(null, 403);
        }

        $payload = json_decode($body, true);

        if (!is_array($payload)) {
            return new WP_REST_Response(null, 400);
        }

        $entries = new BrowserEntries($hosts, ViteManifest::fromTheme()->distUri())->fromPayload(
            $payload,
            (string) $request->get_header('user_agent'),
        );

        $this->store->record($entries, time());

        return new WP_REST_Response(null, 204);
    }

    /**
     * The hosts of the site, lowercase: the host of `home_url()`, and the host of the
     * home page of each language, for a multilingual site with one domain per language.
     *
     * @return list<string>
     */
    public static function hosts(?Multilingual $multilingual): array
    {
        $urls = [home_url()];

        foreach (array_keys($multilingual?->languages() ?? []) as $language) {
            $urls[] = $multilingual?->url((string) $language) ?? '';
        }

        $hosts = array_map(static fn(string $url): string => strtolower((string) parse_url($url, PHP_URL_HOST)), $urls);

        return array_values(array_unique(array_filter($hosts, static fn(string $host): bool => $host !== '')));
    }

    /**
     * Whether the route is registered: the `when` of the route.
     */
    public function isEnabled(): bool
    {
        return $this->config->recordsBrowserErrors();
    }
}
