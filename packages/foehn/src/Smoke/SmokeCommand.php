<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Smoke;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Errors\EntryText;
use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Trace\SignedRequest;

#[AsCliCommand(
    name: 'smoke',
    description: 'Request the pages the site discovered and fail on any PHP error they record',
    longDescription: <<<'DOC'
        ## DESCRIPTION

        Requests the pages of the site over HTTP, then reads the errors that each
        request recorded, displayed or not, in any environment. Use it after a
        deploy, or in CI after a dependency update, before an automerge.

        The URLs come from the site and from what Føhn discovered:

        - the home page;
        - the archive and the most recent post of each public post type;
        - one term of each public taxonomy;
        - a URL of each template a controller claims, as `wp foehn inspect`
          gives it, such as `/foehn-not-found/` for `404`;
        - each `#[AsRewriteRule]` and each GET `#[AsRestRoute]` with no
          parameter. A route with a parameter is skipped, with a message, and
          so is a template that no sample URL renders.

        Each request is signed with the `X-Foehn-Smoke` header, so the site traces
        it and records its errors even where error recording is off. The keys
        are the `AUTH_KEY` and `AUTH_SALT` of the site. The command reads the
        errors of each request in the error log, by the id in its
        `X-Foehn-Request-Id` response header. Run it on the server of the site,
        where the error log is.

        It prints one line per URL: the status, the time and the errors. It exits
        with 1 when a URL returns a status of 500 or more, when a response has no
        request id, or when a request recorded an error at or above --fail-on.

        Known errors: `smoke-known-errors.json` at the root of the project lists
        the errors to report without a failure, each with its fingerprint and a
        reason:

            [{"fingerprint": "3fa2c1b4", "reason": "A plugin warns on PHP 8.5."}]

        The command reports each entry that matched no error, so the list stays
        short.

        ## OPTIONS

        [--url=<base>]
        : Request the site at this base URL: its scheme, host and port replace
          those of each URL. For example the internal address of a container.

        [--output=<path>]
        : Write a JSON report to this file, for CI.

        [--fail-on=<level>]
        : The lowest level of a recorded error that fails: deprecated, notice,
          warning, exception or fatal. Defaults to warning.

        [--dry-run]
        : Print the URLs and the skipped routes, and request nothing.

        ## EXAMPLES

            # Request the pages of the site and fail on a warning
            wp foehn smoke

            # In a container, through its own web server, with a report for CI
            wp foehn smoke --url=http://localhost:8080 --output=smoke-report.json

            # Fail on exceptions and fatal errors only
            wp foehn smoke --fail-on=exception

            # The URLs it would request
            wp foehn smoke --dry-run
        DOC,
)]
final readonly class SmokeCommand implements CliCommandInterface
{
    public function __construct(
        private WpCli $cli,
        private ErrorLog $log,
        private DiscoveryRunner $runner,
        private DiscoveryLocations $locations,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $this->smoke($assocArgs, SignedRequest::fromSalts());
    }

    /**
     * Run the command with the signer of its requests, or null when the salts of the
     * site are not set. A parameter, so a test can sign without the salts.
     *
     * @param array<string, mixed> $assocArgs
     */
    public function smoke(array $assocArgs, ?SignedRequest $signer): void
    {
        $failOn = FailOn::fromLevel(is_string($assocArgs['fail-on'] ?? null) ? $assocArgs['fail-on'] : FailOn::DEFAULT);

        if ($failOn === null) {
            $this->cli->error(sprintf('--fail-on must be one of: %s.', implode(', ', FailOn::levels())));

            return;
        }

        $base = $assocArgs['url'] ?? null;

        if ($base !== null && (!is_string($base) || preg_match('#^https?://[^/]+#i', $base) !== 1)) {
            $this->cli->error('--url must be a URL such as http://localhost:8080.');

            return;
        }

        $targets = SmokeTargets::from(SmokeSources::fromWordPress($this->runner));

        if (($assocArgs['dry-run'] ?? null) !== null) {
            $this->dryRun($targets, $base);

            return;
        }

        $known = $this->knownErrors();

        if (is_string($known)) {
            $this->cli->error($known);

            return;
        }

        if ($signer === null) {
            $this->cli->error(
                'The AUTH_KEY and AUTH_SALT constants are not set: the command cannot sign its requests.',
            );

            return;
        }

        $report = new SmokeRunner($this->log, $signer, $failOn, $known, $base)->run($targets);

        foreach (self::lines($report, $targets->skipped, $known) as $line) {
            $line === '' ? $this->cli->line('') : $this->cli->log($line);
        }

        $output = $assocArgs['output'] ?? null;

        if (is_string($output) && $output !== '') {
            $this->writeReport($output, [
                'failOn' => $failOn->level,
                ...$report,
                'skipped' => $targets->skipped,
            ]);
        }

        if ($report['failed']) {
            $this->cli->error(sprintf(
                '%d of %d URLs failed.',
                count(array_filter($report['urls'], static fn(array $url): bool => $url['failed'])),
                count($report['urls']),
            ));

            return;
        }

        $this->cli->success(sprintf('%d URLs, no error at or above %s.', count($report['urls']), $failOn->level));
    }

    /**
     * The text of a report: one line per URL, then its errors, the skipped routes and
     * the known errors that matched nothing.
     *
     * @param array{urls: list<array{url: string, source: string, status: int|null, timeMs: int, requestId: string|null, problem: string|null, errors: list<array<string, mixed>>, failed: bool}>, unusedKnownErrors: list<string>, failed: bool} $report
     * @param list<array{source: string, reason: string}> $skipped
     * @return list<string>
     */
    public static function lines(array $report, array $skipped, KnownErrors $known): array
    {
        $lines = [];

        foreach ($report['urls'] as $url) {
            $count = count($url['errors']);
            $lines[] = sprintf(
                '%s %s %5d ms  %s%s',
                $url['failed'] ? 'FAIL' : 'ok  ',
                $url['status'] === null ? '---' : (string) $url['status'],
                $url['timeMs'],
                $url['url'],
                $count === 0 ? '' : sprintf('  %d %s', $count, $count === 1 ? 'error' : 'errors'),
            );

            if ($url['problem'] !== null) {
                $lines[] = '     ' . $url['problem'];
            }

            foreach ($url['errors'] as $error) {
                $lines[] = sprintf(
                    '     %s %s: %s%s · fingerprint %s%s',
                    EntryText::text($error['level'] ?? null),
                    EntryText::text($error['type'] ?? null),
                    EntryText::cut(EntryText::text($error['message'] ?? null)),
                    is_string($error['file'] ?? null)
                        ? sprintf(' · %s:%d', EntryText::clean($error['file']), (int) ($error['line'] ?? 0))
                        : '',
                    EntryText::text($error['fingerprint'] ?? null),
                    is_string($error['known'] ?? null) ? ' · known: ' . EntryText::clean($error['known']) : '',
                );
            }
        }

        foreach ($skipped as $skip) {
            $lines[] = sprintf('skip %s: %s', $skip['source'], $skip['reason']);
        }

        foreach ($report['unusedKnownErrors'] as $fingerprint) {
            $lines[] = sprintf(
                'The known error %s (%s) matched no error. Remove it from %s.',
                $fingerprint,
                (string) $known->reason($fingerprint),
                KnownErrors::FILE,
            );
        }

        $ids = array_filter(array_column($report['urls'], 'requestId'));

        if ($ids !== []) {
            $lines[] = '';
            $lines[] =
                'Every field of an error: wp foehn errors --request=<id> --format=json. Ids: ' . implode(', ', $ids);
        }

        return $lines;
    }

    private function dryRun(SmokeTargets $targets, ?string $base): void
    {
        foreach ($targets->targets as $target) {
            $this->cli->log(sprintf('%s  (%s)', SmokeRunner::withBase($target['url'], $base), $target['source']));
        }

        foreach ($targets->skipped as $skip) {
            $this->cli->log(sprintf('skip %s: %s', $skip['source'], $skip['reason']));
        }
    }

    /**
     * The known errors of the project, or the message that says why the file is not valid.
     */
    private function knownErrors(): KnownErrors|string
    {
        $root = $this->locations->resolveRootPath();

        return $root === null ? KnownErrors::none() : KnownErrors::fromFile($root . '/' . KnownErrors::FILE);
    }

    /**
     * @param array<string, mixed> $report
     */
    private function writeReport(string $path, array $report): void
    {
        $json = json_encode(
            $report,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $directory = dirname($path);

        if (
            $json === false
            || !is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)
            || file_put_contents($path, $json . "\n") === false
        ) {
            $this->cli->warning(sprintf('Could not write the report to %s.', $path));

            return;
        }

        $this->cli->log(sprintf('Report: %s', $path));
    }
}
