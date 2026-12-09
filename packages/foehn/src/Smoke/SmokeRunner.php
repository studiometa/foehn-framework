<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Smoke;

use Studiometa\Foehn\Errors\EntryText;
use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Trace\SignedRequest;

/**
 * Requests each URL of `wp foehn smoke` with a signed `X-Foehn-Smoke` header, then
 * reads the errors each request recorded, by the id in its `X-Foehn-Request-Id` header.
 *
 * A URL fails when:
 *
 * - the request fails, or the status is 500 or more;
 * - the response has no request id: the site did not run the request, or did not
 *   accept the signature, so its errors cannot be read;
 * - the request recorded an error at or above `--fail-on` that is not a known error.
 */
final readonly class SmokeRunner
{
    /** How long to wait after the last request, for the errors written at shutdown. */
    private const int SETTLE_MICROSECONDS = 200_000;

    public function __construct(
        private ErrorLog $log,
        private SignedRequest $signer,
        private FailOn $failOn,
        private KnownErrors $known,
        private ?string $base = null,
        private int $settle = self::SETTLE_MICROSECONDS,
    ) {}

    /**
     * Request each URL and read its errors.
     *
     * @return array{
     *     urls: list<array{url: string, source: string, status: int|null, timeMs: int, requestId: string|null, problem: string|null, errors: list<array<string, mixed>>, failed: bool}>,
     *     unusedKnownErrors: list<string>,
     *     failed: bool,
     * }
     */
    public function run(SmokeTargets $targets): array
    {
        $responses = [];

        foreach ($targets->targets as $target) {
            $responses[] = [
                ...$this->request(self::withBase($target['url'], $this->base)),
                'source' => $target['source'],
            ];
        }

        if ($this->settle > 0) {
            usleep($this->settle);
        }

        $entries = $this->log->entries();
        $urls = [];
        $seen = [];

        foreach ($responses as $response) {
            $errors = [];

            foreach ($entries as $entry) {
                if (
                    $response['requestId'] === null
                    || EntryText::field($entry, 'http.request.id') !== $response['requestId']
                ) {
                    continue;
                }

                $error = $this->error($entry);
                $errors[] = $error;

                if (is_string($error['fingerprint'])) {
                    $seen[] = $error['fingerprint'];
                }
            }

            $problem = $response['problem'];
            $failed =
                $problem !== null
                || ($response['status'] ?? 0) >= 500
                || array_filter($errors, static fn(array $error): bool => $error['fails']) !== [];

            $urls[] = [
                'url' => $response['url'],
                'source' => $response['source'],
                'status' => $response['status'],
                'timeMs' => $response['timeMs'],
                'requestId' => $response['requestId'],
                'problem' => $problem,
                // Oldest first: the order the request raised them.
                'errors' => array_reverse($errors),
                'failed' => $failed,
            ];
        }

        return [
            'urls' => $urls,
            'unusedKnownErrors' => $this->known->unused(array_values(array_unique($seen))),
            'failed' => array_filter($urls, static fn(array $url): bool => $url['failed']) !== [],
        ];
    }

    /**
     * A URL with the scheme, the host and the port of `--url`, when it is given.
     */
    public static function withBase(string $url, ?string $base): string
    {
        if ($base === null) {
            return $url;
        }

        $scheme = parse_url($base, PHP_URL_SCHEME);
        $host = parse_url($base, PHP_URL_HOST);
        $port = parse_url($base, PHP_URL_PORT);
        $scheme = is_string($scheme) ? $scheme : 'https';
        $host = is_string($host) ? $host : '';
        $port = is_int($port) ? ':' . $port : '';

        return $scheme . '://' . $host . $port . SignedRequest::target($url);
    }

    /**
     * @return array{url: string, status: int|null, timeMs: int, requestId: string|null, problem: string|null}
     */
    private function request(string $url): array
    {
        $start = microtime(true);

        // No cookies and no redirects: an anonymous visit to that URL. The certificate is
        // not checked: a local or preview site often has one WordPress does not know.
        $response = wp_remote_get($url, [
            'timeout' => 30,
            'cookies' => [],
            'redirection' => 0,
            'sslverify' => false,
            'headers' => [SignedRequest::HEADER => $this->signer->header('GET', $url)],
        ]);
        $timeMs = (int) round((microtime(true) - $start) * 1000);

        if (is_wp_error($response)) {
            return [
                'url' => $url,
                'status' => null,
                'timeMs' => $timeMs,
                'requestId' => null,
                'problem' => 'the request failed: ' . $response->get_error_message(),
            ];
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $id = wp_remote_retrieve_header($response, SignedRequest::REQUEST_ID_HEADER);
        $id = is_string($id) && preg_match('/^[0-9a-f]{6}$/', $id) === 1 ? $id : null;

        return [
            'url' => $url,
            'status' => $status,
            'timeMs' => $timeMs,
            'requestId' => $id,
            'problem' => $id === null
                ? sprintf(
                    'no %s header: the site did not run the request, or did not accept the signature',
                    SignedRequest::REQUEST_ID_HEADER,
                )
                : null,
        ];
    }

    /**
     * The fields of a recorded error that the report gives.
     *
     * @param array<string, mixed> $entry
     * @return array{level: string, type: string, message: string, file: string|null, line: int, fingerprint: string|null, known: string|null, fails: bool}
     */
    private function error(array $entry): array
    {
        $level = is_string($entry['level'] ?? null) ? $entry['level'] : 'unknown';
        $fingerprint = is_string($entry['fingerprint'] ?? null) ? $entry['fingerprint'] : null;
        $known = $this->known->reason($fingerprint);

        return [
            'level' => $level,
            'type' => EntryText::text(EntryText::field($entry, 'exception.type')),
            'message' => EntryText::text(EntryText::field($entry, 'exception.message')),
            'file' => is_string($entry['file'] ?? null) ? $entry['file'] : null,
            'line' => is_int($entry['line'] ?? null) ? $entry['line'] : 0,
            'fingerprint' => $fingerprint,
            'known' => $known,
            'fails' => $known === null && $this->failOn->fails($level),
        ];
    }
}
