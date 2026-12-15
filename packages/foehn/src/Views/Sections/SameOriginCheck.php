<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Views\Sections;

/**
 * Whether a section `POST` comes from a page of the site that receives it.
 *
 * This check replaces a CSRF token, so that a page with a form, and the form itself,
 * stay in the page cache with no nonce. It follows Go's `http.CrossOriginProtection`:
 *
 * 1. When `Sec-Fetch-Site` is present, it must be `same-origin` or `none`. All current
 *    browsers send it.
 * 2. Else, when `Origin` is present, its host and port must be the `Host` of the request.
 * 3. Else the request is allowed. A client that sends neither header is not a browser,
 *    so it cannot send the cookies of a visitor.
 *
 * The check compares with the `Host` of the request, not with `home_url()`: a site with
 * one domain for each language gets requests on each of its domains.
 */
final readonly class SameOriginCheck
{
    /** The values of `Sec-Fetch-Site` that a page of the same site sends. */
    private const array SAME_SITE_FETCH = ['same-origin', 'none'];

    /**
     * Why the request is refused, or `null` when it is allowed.
     *
     * @param array<string, mixed> $server The request, as `$_SERVER` gives it.
     */
    public function refusal(array $server): ?string
    {
        $fetchSite = $this->header($server, 'HTTP_SEC_FETCH_SITE');

        if ($fetchSite !== null) {
            return in_array(strtolower($fetchSite), self::SAME_SITE_FETCH, true)
                ? null
                : sprintf('Sec-Fetch-Site is "%s"', $fetchSite);
        }

        $origin = $this->header($server, 'HTTP_ORIGIN');

        if ($origin === null) {
            return null;
        }

        $originHost = $this->authority($origin);
        $host = $this->header($server, 'HTTP_HOST');

        if ($originHost === null) {
            return sprintf('Origin "%s" has no host', $origin);
        }

        if ($host === null || $originHost !== strtolower($host)) {
            return sprintf('Origin "%s" does not match Host "%s"', $origin, $host ?? '');
        }

        return null;
    }

    /**
     * @param array<string, mixed> $server
     */
    private function header(array $server, string $key): ?string
    {
        $value = $server[$key] ?? null;

        return is_string($value) ? trim($value) : null;
    }

    /**
     * The host and port of an origin, as a `Host` header writes them, in lowercase.
     *
     * `null` for an origin with no host, such as `null`, which a browser sends from a
     * sandboxed frame or a `data:` URL.
     */
    private function authority(string $origin): ?string
    {
        $parts = parse_url($origin);

        if (!is_array($parts) || ($parts['scheme'] ?? null) === null || ($parts['host'] ?? null) === null) {
            return null;
        }

        $authority = strtolower($parts['host']);
        $port = $parts['port'] ?? null;

        return $port !== null ? $authority . ':' . $port : $authority;
    }
}
