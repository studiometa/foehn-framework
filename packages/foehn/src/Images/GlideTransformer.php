<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Images;

use League\Flysystem\FilesystemOperator;
use Studiometa\Foehn\Config\ProxyCacheConfig;
use Studiometa\Foehn\Contracts\ImageTransformer;
use Studiometa\Foehn\ProxyCache\UploadsProxyCache;
use Throwable;

use function Studiometa\Foehn\multilingual;

/**
 * Transforms served by this site, through `league/glide`.
 *
 * Only the URL is built here. The transform itself happens in `GlideRoute`, once
 * per (image, transform), and the result is written to a cache a webserver can
 * serve without PHP.
 *
 * ## Why these URLs carry no signature
 *
 * A cold transform costs real CPU, so `?w=9999` must not be an instruction the
 * site will follow. Two ways to stop that: sign the URL so only transforms the
 * site asked for exist, or bound what may be asked for at all. This does the
 * second.
 *
 * Bounding it is what lets a browser build these URLs. A signature would have to
 * be computed with a secret, so a client could only ever replay sizes the server
 * chose in advance — which is the thing a responsive image is trying not to do.
 * `GlideConfig::normalise()` is the bound, and it runs on both ends: here to
 * produce a URL that is valid by construction, and in the route to refuse one
 * that is not.
 *
 * What it does not do is cap the *rate*. Walking the bounded space is still work,
 * and the control that fits is a rate limit on the miss path — cache hits never
 * reach PHP, so only transforms are throttled. See docs/guide/images.md.
 */
final readonly class GlideTransformer implements ImageTransformer
{
    /** Where the route lives, in the site's URL space. */
    public const string ROUTE = '_image';

    public function __construct(
        private GlideConfig $config,
        /** The nginx proxy cache in front of the bucket. The default purges nothing. */
        private UploadsProxyCache $proxyCache = new UploadsProxyCache(new ProxyCacheConfig()),
    ) {}

    public function config(): GlideConfig
    {
        return $this->config;
    }

    /**
     * JPEG, PNG and WebP, and AVIF when the driver can write it.
     *
     * Not GIF: Glide keeps only the first frame, so an animated GIF stops moving.
     * Not SVG: Glide cannot read it, and the route answers 404.
     */
    public function supports(string $mimeType): bool
    {
        return match ($mimeType) {
            'image/jpeg', 'image/png', 'image/webp' => true,
            'image/avif' => $this->config->supportsAvif(),
            default => false,
        };
    }

    /**
     * @param array<string, string|int> $transform
     */
    public function url(string $src, array $transform): string
    {
        $chemin = $this->config->relativePath($src);

        // An image from somewhere else — another site, a remote avatar — is not
        // ours to transform. Returning it untouched is the honest answer.
        if ($chemin === null || $transform === []) {
            return $src;
        }

        try {
            $params = $this->config->normalise($transform);
        } catch (Throwable) {
            return $src;
        }

        // A transform this site would refuse to serve is one it should not link
        // to. The source URL is a slower page; a URL that 400s is a broken image.
        if ($params === null) {
            return $src;
        }

        return $this->root() . '/' . self::ROUTE . '/' . $chemin . '?' . $this->query($params);
    }

    /**
     * The root of the route: the home URL without a language, on the host of the page.
     *
     * WPML adds the language of the request to every `home_url()`. A page in a
     * language that is not the default then links to `/en/_image/…`, which matches
     * neither the rewrite rule nor the webserver rules. The route has one place, at the
     * root of the site, whatever the language.
     *
     * The path comes from the `home` option, which neither WPML nor Polylang changes
     * for this code. The scheme and the host come from the home URL of the current
     * language: with a domain or a subdomain for each language, a page links to its own
     * host. Polylang adds the language only to the URL of the home page itself, so its
     * own API gives that URL. The rewrite rule answers on every host of the site, so the
     * route is there too.
     */
    private function root(): string
    {
        $language = multilingual();
        $page = parse_url($language?->url($language->currentLanguage()) ?? home_url('/'));
        $host = is_array($page) ? $page['host'] ?? null : null;

        if ($host === null) {
            return rtrim(home_url(), '/');
        }

        $port = $page['port'] ?? null;
        $path = parse_url((string) get_option('home'), PHP_URL_PATH);

        return (
            ($page['scheme'] ?? 'https')
            . '://'
            . $host
            . ($port !== null ? ':' . $port : '')
            . rtrim(is_string($path) ? $path : '', '/')
        );
    }

    /**
     * Delete the transforms of an image in the bucket, then in the nginx proxy cache.
     *
     * The order is important. A request between a purge and the delete in the bucket
     * gets the old transform from the bucket, and nginx keeps it 30 more days. So the
     * transforms are listed first, deleted in the bucket, and purged from nginx last.
     * The list costs one more request to the bucket, so it is made only when a purge
     * can do something.
     */
    public function forget(string $src): void
    {
        $chemin = $this->config->relativePath($src);

        if ($chemin === null) {
            return;
        }

        try {
            // Glide keys a transform under a directory named after its source, so
            // forgetting an image is deleting that directory — no need to know
            // which transforms were ever asked for.
            $cache = $this->config->cacheFilesystem();

            if (!$cache->directoryExists($chemin)) {
                return;
            }

            $transforms = $this->proxyCache->enabled() ? $this->objectKeys($cache, $chemin) : [];

            $cache->deleteDirectory($chemin);

            $this->proxyCache->forget($transforms);
        } catch (Throwable) {
            // A cache that cannot be pruned is a stale image, not a broken page.
        }
    }

    /**
     * The bucket keys of the transforms under a directory of the cache.
     *
     * @return list<string>
     */
    private function objectKeys(FilesystemOperator $cache, string $directory): array
    {
        $keys = [];

        foreach ($cache->listContents($directory, true) as $item) {
            if (!$item->isFile()) {
                continue;
            }

            $keys[] = GlideConfig::CACHE_PREFIX . '/' . $item->path();
        }

        return $keys;
    }

    /**
     * The query string, with the parameters always in the same order.
     *
     * The order does not change which file is cached — the cache key is built from
     * named parameters, so any order finds the same one. It is fixed so that two
     * templates asking for the same crop emit the same URL, character for
     * character, and a CDN or a browser cache sees one image rather than several.
     *
     * @param array<string, string> $params
     */
    private function query(array $params): string
    {
        $ordered = [];

        foreach (GlideConfig::PARAMS as $cle) {
            $valeur = $params[$cle] ?? null;

            if ($valeur === null) {
                continue;
            }

            $ordered[$cle] = $valeur;
        }

        return http_build_query($ordered);
    }
}
