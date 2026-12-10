<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Trace;

use SensitiveParameter;

/**
 * The signed `X-Foehn-Smoke` header: a request that asks to be traced, in any
 * environment.
 *
 * The value is `<expiry>.<signature>`. The expiry is a Unix time at most `MAX_TTL`
 * seconds after now. The signature is an HMAC-SHA256 of the method, the path with its
 * query string, and the expiry, with a key derived from the `AUTH_KEY` and `AUTH_SALT`
 * constants of `wp-config.php`. Only a caller that has these keys can sign: WP-CLI on
 * the server, or a CI job that runs `wp foehn smoke` against the site.
 *
 * A request with a valid signature is traced, records its errors (without the rate
 * limit of the log) and sends its id in the `X-Foehn-Request-Id` header, whatever
 * `TraceConfig` and `ErrorsConfig` say. A request with a wrong or expired signature is
 * a normal request.
 *
 * The page cache bypasses each request that has the header, signed or not: nginx
 * cannot check a signature, and a visitor can already bypass the cache with a cookie.
 *
 * The host is not signed: a proxy in front of the site can change it, and the key is
 * different on each site.
 */
final readonly class SignedRequest
{
    public const string HEADER = 'X-Foehn-Smoke';

    /** The header in `$_SERVER`. */
    public const string SERVER_KEY = 'HTTP_X_FOEHN_SMOKE';

    /** The response header that gives the id of a signed request. */
    public const string REQUEST_ID_HEADER = 'X-Foehn-Request-Id';

    /** The longest time a signature is valid, in seconds. */
    public const int MAX_TTL = 60;

    /** The default value WordPress puts in `wp-config-sample.php`. */
    private const string PLACEHOLDER = 'put your unique phrase here';

    public function __construct(
        #[SensitiveParameter]
        private string $key,
    ) {}

    /**
     * The signer of this site, with a key derived from its `AUTH_KEY` and `AUTH_SALT`
     * constants, or null when one of them is not defined, empty or the placeholder.
     */
    public static function fromSalts(): ?self
    {
        return self::fromSecrets(
            defined('AUTH_KEY') ? constant('AUTH_KEY') : null,
            defined('AUTH_SALT') ? constant('AUTH_SALT') : null,
        );
    }

    /**
     * The signer for the values of `AUTH_KEY` and `AUTH_SALT`, or null when one of them
     * is not a string, is empty or is the placeholder.
     */
    public static function fromSecrets(
        #[SensitiveParameter]
        mixed $authKey,
        #[SensitiveParameter]
        mixed $authSalt,
    ): ?self {
        $secret = '';

        foreach ([$authKey, $authSalt] as $value) {
            if (!is_string($value) || $value === '' || $value === self::PLACEHOLDER) {
                return null;
            }

            $secret .= $value;
        }

        return new self(hash_hmac('sha256', 'foehn-smoke', $secret));
    }

    /**
     * The value of the header for a request: `<expiry>.<signature>`.
     *
     * @param string $url The URL of the request, or its path with the query string
     */
    public function sign(string $method, string $url, int $expiry): string
    {
        return $expiry . '.' . hash_hmac('sha256', self::message($method, $url, $expiry), $this->key);
    }

    /**
     * The value of the header for a request made now, valid `MAX_TTL` seconds.
     *
     * @param string $url The URL of the request, or its path with the query string
     */
    public function header(string $method, string $url, ?int $now = null): string
    {
        return $this->sign($method, $url, ($now ?? time()) + self::MAX_TTL);
    }

    /**
     * Whether a header value is a valid signature of a request: right signature, expiry
     * not passed and not more than `MAX_TTL` seconds after now.
     *
     * @param string $url The URL of the request, or its path with the query string
     */
    public function verify(string $value, string $method, string $url, ?int $now = null): bool
    {
        $matches = [];

        if (preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $value, $matches) !== 1) {
            return false;
        }

        $now ??= time();
        $expiry = (int) $matches[1];

        if ($expiry < $now || $expiry > ($now + self::MAX_TTL)) {
            return false;
        }

        return hash_equals($this->sign($method, $url, $expiry), $value);
    }

    /**
     * Whether the current request, as `$_SERVER` gives it, has a valid signature.
     *
     * @param array<string, mixed> $server
     */
    public function matches(array $server, ?int $now = null): bool
    {
        $value = $server[self::SERVER_KEY] ?? null;
        $method = $server['REQUEST_METHOD'] ?? null;
        $uri = $server['REQUEST_URI'] ?? null;

        return is_string($value) && is_string($method) && is_string($uri) && $this->verify($value, $method, $uri, $now);
    }

    /**
     * Whether `$_SERVER` has the header, signed or not.
     *
     * @param array<string, mixed> $server
     */
    public static function hasHeader(array $server): bool
    {
        return is_string($server[self::SERVER_KEY] ?? null) && $server[self::SERVER_KEY] !== '';
    }

    /**
     * The part of a URL that is signed: the path and the query string.
     */
    public static function target(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return (is_string($path) && $path !== '' ? $path : '/') . (is_string($query) ? '?' . $query : '');
    }

    private static function message(string $method, string $url, int $expiry): string
    {
        return strtoupper($method) . "\n" . self::target($url) . "\n" . $expiry;
    }
}
