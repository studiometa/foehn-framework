<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ErrorsConfig;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Errors\BrowserErrorStore;
use Studiometa\Foehn\Errors\ErrorLog;
use Studiometa\Foehn\Errors\ErrorsCommand;

/**
 * An entry as the recorder writes it.
 *
 * @param array<string, mixed> $fields
 * @return array<string, mixed>
 */
function errorEntry(array $fields = []): array
{
    return [
        'time' => '2026-11-12T10:00:00Z',
        'level' => 'exception',
        'class' => 'Studiometa\\Foehn\\Views\\ViewRenderingFailed',
        'message' => "Rendering the view 'pages/product' failed in partials/card.twig at line 3: Variable \"price\" does not exist.",
        'file' => 'theme/app/Controllers/ProductController.php',
        'line' => 24,
        'twig' => 'partials/card.twig:3',
        'previous' => ['Twig\\Error\\RuntimeError: Variable "price" does not exist.'],
        'stack' => [
            'theme/app/Controllers/ProductController.php:24 App\\Controllers\\ProductController->handle()',
            '+31 other frames',
        ],
        'method' => 'GET',
        'url' => '/products/lamp/',
        'template' => 'single-product',
        'controller' => 'App\\Controllers\\ProductController',
        'view' => 'pages/product.twig',
        'context' => ['post', 'site', 'user'],
        'requestId' => null,
        ...$fields,
    ];
}

/**
 * What the command printed with log() and line(), in order of call within each.
 *
 * @return list<string>
 */
function errorsOutput(): array
{
    return array_column(array_column(wp_stub_get_calls('wp_cli_log'), 'args'), 'message');
}

describe('wp foehn errors', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->directory = errorLogDirectory();
        $this->log = new ErrorLog($this->directory);
        $this->command = new ErrorsCommand(
            new WpCli(),
            $this->log,
            new ErrorsConfig(recordErrors: true),
            new BrowserErrorStore(errorLogDirectory()),
        );
    });

    afterEach(fn() => removeErrorLogDirectory($this->directory));

    it('prints the last entry in a few lines', function () {
        $this->log->append(errorEntry(['message' => 'Older']));
        $this->log->append(errorEntry());

        ($this->command)([], []);

        expect(errorsOutput())->toBe([
            "Studiometa\\Foehn\\Views\\ViewRenderingFailed: Rendering the view 'pages/product' failed in partials/card.twig at line 3: Variable \"price\" does not exist.",
            '  exception at 2026-11-12 10:00:00 UTC in theme/app/Controllers/ProductController.php:24',
            '  twig partials/card.twig:3',
            '  caused by Twig\\Error\\RuntimeError: Variable "price" does not exist.',
            '  GET /products/lamp/ · template single-product · controller App\\Controllers\\ProductController · view pages/product.twig',
            '  context post, site, user',
            '    theme/app/Controllers/ProductController.php:24 App\\Controllers\\ProductController->handle()',
            '    +31 other frames',
            '1 more: wp foehn errors --limit=2. Every field: --format=json.',
        ]);
    });

    it('marks a reported exception as handled, with its source', function () {
        $this->log->append(errorEntry(['handled' => true, 'source' => 'report']));

        ($this->command)([], []);

        expect(errorsOutput()[1])
            ->toBe(
                '  exception, handled (report) at 2026-11-12 10:00:00 UTC in theme/app/Controllers/ProductController.php:24',
            );
    });

    it('says when nothing is recorded, and when recording is off', function () {
        new ErrorsCommand(
            new WpCli(),
            $this->log,
            new ErrorsConfig(),
            new BrowserErrorStore(errorLogDirectory()),
        )([], []);

        expect(errorsOutput())->toBe([
            'No errors recorded.',
            'Errors are not recorded in the production environment. Set FOEHN_RECORD_ERRORS=1, or recordErrors: true in app/errors.config.php, to record them.',
        ]);
    });

    it('prints the entries as JSON on one line', function () {
        $this->log->append(errorEntry(['message' => 'First']));
        $this->log->append(errorEntry(['message' => 'Second']));

        ($this->command)([], ['format' => 'json', 'limit' => '5']);

        $lines = array_column(array_column(wp_stub_get_calls('wp_cli_line'), 'args'), 'message');

        expect($lines)->toHaveCount(1);
        expect(array_column(json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR), 'message'))->toBe([
            'Second',
            'First',
        ]);
    });

    it('cuts a long message in the text, and keeps it whole in JSON', function () {
        $message = str_repeat('a', 1500);
        $this->log->append(errorEntry(['message' => $message, 'previous' => ['RuntimeException: ' . $message]]));

        ($this->command)([], []);
        $output = errorsOutput();

        expect($output[0])->toBe('Studiometa\\Foehn\\Views\\ViewRenderingFailed: ' . str_repeat('a', 300) . '…');
        expect($output[3])->toBe('  caused by ' . mb_substr('RuntimeException: ' . $message, 0, 300) . '…');

        ($this->command)([], ['format' => 'json']);
        $lines = array_column(array_column(wp_stub_get_calls('wp_cli_line'), 'args'), 'message');

        expect(json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR)[0]['message'])->toBe($message);
    });

    it('filters by level and by date', function () {
        $this->log->append(errorEntry([
            'level' => 'warning',
            'message' => 'Old warning',
            'time' => '2026-11-12T08:00:00Z',
        ]));
        $this->log->append(errorEntry(['level' => 'fatal', 'message' => 'Fatal']));
        $this->log->append(errorEntry(['level' => 'warning', 'message' => 'New warning']));

        ($this->command)([], ['format' => 'json', 'limit' => '10', 'level' => 'warning']);
        ($this->command)([], ['format' => 'json', 'limit' => '10', 'since' => '2026-11-12 09:00']);
        ($this->command)([], ['format' => 'json', 'limit' => '10', 'level' => 'fatal,exception']);

        $printed = array_map(
            static fn(string $line): array => array_column(
                json_decode($line, true, flags: JSON_THROW_ON_ERROR),
                'message',
            ),
            array_column(array_column(wp_stub_get_calls('wp_cli_line'), 'args'), 'message'),
        );

        expect($printed)->toBe([
            ['New warning', 'Old warning'],
            ['New warning', 'Fatal'],
            ['Fatal'],
        ]);
    });

    it('filters by the id of a traced request', function () {
        $this->log->append(errorEntry(['message' => 'Other request', 'requestId' => 'bbbbbb']));
        $this->log->append(errorEntry(['message' => 'Traced request', 'requestId' => 'aaaaaa']));
        $this->log->append(errorEntry(['message' => 'Not traced']));

        ($this->command)([], ['format' => 'json', 'limit' => '10', 'request' => 'aaaaaa']);

        $lines = array_column(array_column(wp_stub_get_calls('wp_cli_line'), 'args'), 'message');

        expect(array_column(json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR), 'message'))->toBe([
            'Traced request',
        ]);
    });

    it('refuses an unknown level, format, limit, date or request id', function (array $options, string $message) {
        ($this->command)([], $options);

        expect(wp_stub_get_calls('wp_cli_error')[0]['args']['message'])->toBe($message);
    })->with([
        'level' => [['level' => 'error'], "Unknown level 'error'. Use exception, fatal, warning, notice."],
        'format' => [['format' => 'yaml'], 'Unknown format. Use text or json.'],
        'limit' => [['limit' => '0'], '--limit must be a number of 1 or more.'],
        'date' => [['since' => 'not a date'], "'not a date' is not a date."],
        'request' => [
            ['request' => 'about'],
            '--request must be the id of a traced request: 6 characters such as 3fa2c1.',
        ],
    ]);

    it('warns when the site cannot write the error log', function () {
        new ErrorsCommand(
            new WpCli(),
            new ErrorLog(''),
            new ErrorsConfig(recordErrors: true),
            new BrowserErrorStore(errorLogDirectory()),
        )([], []);

        // No directory above an empty path exists, so the site cannot make it.
        expect(wp_stub_get_calls('wp_cli_warning')[0]['args']['message'])
            ->toBe(
                'The site cannot write the error log in . Make the directory writable by the PHP user, or set FOEHN_ERROR_LOG_DIR.',
            );
    });

    it('does not warn when the directory of the log can be made', function () {
        ($this->command)([], []);

        expect(wp_stub_get_calls('wp_cli_warning'))->toBe([]);
    });

    it('clears the log', function () {
        $this->log->append(errorEntry());

        ($this->command)([], ['clear' => true]);

        expect($this->log->entries())->toBe([]);
        expect(wp_stub_get_calls('wp_cli_success')[0]['args']['message'])->toBe('Deleted the error log.');
    });
});

describe('wp foehn errors --browser', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->theme = errorLogDirectory();
        $this->collector = errorLogDirectory();
        $GLOBALS['wp_stub_template_directory'] = $this->theme;
        $this->browserLog = new ErrorLog($this->theme . '/dist', ErrorLog::BROWSER);
        $this->store = new BrowserErrorStore($this->collector);
        $this->command = new ErrorsCommand(
            new WpCli(),
            new ErrorLog(errorLogDirectory()),
            new ErrorsConfig(recordErrors: false, recordBrowserErrors: true),
            $this->store,
        );
    });

    afterEach(function () {
        removeErrorLogDirectory($this->theme . '/dist/.vite');
        removeErrorLogDirectory($this->theme . '/dist');
        removeErrorLogDirectory($this->theme);
        removeErrorLogDirectory($this->collector);
        wp_stub_reset();
    });

    it('prints the last entry the Vite dev server wrote, and says that entries are untrusted', function () {
        $this->browserLog->append(['time' => '2026-11-12T09:59:00Z', 'level' => 'console', 'class' => 'console.warn']);
        $this->browserLog->append([
            'time' => '2026-11-12T10:00:00Z',
            'level' => 'error',
            'class' => 'TypeError',
            'message' => 'card is null',
            'file' => 'theme/assets/js/components/Card.js',
            'line' => 12,
            'stack' => ['theme/assets/js/components/Card.js:12 Card.mounted()', '+3 other frames'],
        ]);

        ($this->command)([], ['browser' => true]);

        expect(errorsOutput())->toBe([
            'TypeError: card is null',
            '  error at 2026-11-12 10:00:00 UTC in theme/assets/js/components/Card.js:12',
            '    theme/assets/js/components/Card.js:12 Card.mounted()',
            '    +3 other frames',
            '1 more: wp foehn errors --browser --limit=2. Every field: --format=json.',
            ErrorsCommand::UNTRUSTED,
        ]);
    });

    it('merges the collector samples and the Vite log by time', function () {
        $this->browserLog->append(['time' => '2026-11-12T10:00:00Z', 'level' => 'error', 'message' => 'Vite']);
        $this->store->record([browserStoreEntry(['message' => 'Collector'])], strtotime('2026-11-12 10:00:30 UTC'));
        $this->browserLog->append(['time' => '2026-11-12T10:01:00Z', 'level' => 'error', 'message' => 'Vite later']);

        ($this->command)([], ['browser' => true, 'format' => 'json', 'limit' => '5']);

        $lines = array_column(array_column(wp_stub_get_calls('wp_cli_line'), 'args'), 'message');

        expect(array_column(json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR), 'message'))->toBe([
            'Vite later',
            'Collector',
            'Vite',
        ]);
    });

    it('prints the source frames of a sample of the current build, and the built frames of an earlier one', function () {
        // The fixture theme is read, never written: the theme of afterEach() stays the temporary one.
        $GLOBALS['wp_stub_template_directory'] = SOURCE_MAP_THEME;
        $frame = builtFrame('textContent', 'e');
        $now = strtotime('2026-11-12 10:00:00 UTC');

        $this->store->record([browserStoreEntry([
            'fingerprint' => 'old00001',
            'file' => SOURCE_MAP_FILE,
            'build' => 'old00001',
            'stack' => [$frame],
        ])], $now);
        $this->store->record([browserStoreEntry([
            'fingerprint' => 'new00001',
            'file' => SOURCE_MAP_FILE,
            'build' => sourceMapBuild(),
            'stack' => [$frame],
        ])], $now + 1);

        ($this->command)([], ['browser' => true, 'limit' => '2']);

        expect(errorsOutput())->toBe([
            'TypeError: x is undefined',
            '  error at 2026-11-12 10:00:01 UTC in assets/js/app.js:2',
            sprintf(
                '  https://site.test/about/ · Chrome 131 · build %s · frames mapped · fingerprint new00001',
                sourceMapBuild(),
            ),
            '    assets/js/app.js:2:41 mountCard()',
            'TypeError: x is undefined',
            '  error at 2026-11-12 10:00:00 UTC in ' . SOURCE_MAP_FILE . ':1',
            '  https://site.test/about/ · Chrome 131 · build old00001 · frames not mapped: earlier build · fingerprint old00001',
            '    ' . $frame,
            ErrorsCommand::UNTRUSTED,
        ]);
    });

    it('removes ANSI escapes and control characters from the text', function () {
        $this->store->record([browserStoreEntry([
            'class' => "Type\e[2JError",
            'message' => "red \e[31mtext\e[0m\e]0;title\x07 and\nnew line\x00",
            'url' => "https://site.test/\e[1mabout/",
        ])], strtotime('2026-11-12 10:00:00 UTC'));

        ($this->command)([], ['browser' => true]);
        ($this->command)([], ['group' => true]);

        $output = implode("\n", errorsOutput());

        expect($output)->not->toContain("\e");
        expect($output)->not->toContain("\x07");
        expect($output)->not->toContain("\x00");
        expect(errorsOutput()[0])->toBe('TypeError: red text and new line ');
    });

    it('filters by the levels of the browser', function () {
        $this->browserLog->append(['time' => '2026-11-12T10:00:00Z', 'level' => 'error', 'message' => 'Uncaught']);
        $this->browserLog->append(['time' => '2026-11-12T10:00:01Z', 'level' => 'console', 'message' => 'Logged']);

        ($this->command)([], ['browser' => true, 'level' => 'error,rejection', 'format' => 'json']);

        $lines = array_column(array_column(wp_stub_get_calls('wp_cli_line'), 'args'), 'message');

        expect(array_column(json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR), 'message'))->toBe([
            'Uncaught',
        ]);
    });

    it('says where the browser errors come from, when there are none', function () {
        ($this->command)([], ['browser' => true]);

        expect(errorsOutput())->toBe([
            'No browser errors recorded.',
            sprintf(
                'The pages send their errors to %s/browser-errors.jsonl. While `npm run dev` runs, the Vite dev server writes them to %s/dist/browser-errors.jsonl (Vite 8 and @studiometa/foehn-vite-plugin).',
                $this->collector,
                $this->theme,
            ),
        ]);
    });

    it('says how to collect the browser errors when the pages do not send them', function () {
        $command = new ErrorsCommand(
            new WpCli(),
            new ErrorLog(errorLogDirectory()),
            new ErrorsConfig(recordBrowserErrors: false),
            $this->store,
        );

        $command([], ['browser' => true]);

        expect(errorsOutput()[1])
            ->toStartWith(
                'The pages do not send their errors in the production environment: set recordBrowserErrors: true',
            );
    });

    it('groups the issues by fingerprint, sorted by count, and tags those of earlier builds only', function () {
        mkdir($this->theme . '/dist/.vite', 0o775, true);
        file_put_contents($this->theme . '/dist/.vite/manifest.json', '{}');
        $current = substr(hash('xxh128', '{}'), 0, 8);
        $now = strtotime('2026-11-12 10:00:00 UTC');

        $this->store->record([
            browserStoreEntry(['fingerprint' => 'rare0001', 'message' => 'Rare', 'count' => 1, 'build' => $current]),
            browserStoreEntry(['fingerprint' => 'old00001', 'message' => 'Old', 'count' => 3, 'build' => 'build001']),
        ], $now);

        ($this->command)([], ['browser' => true, 'group' => true]);

        expect(errorsOutput())->toBe([
            'old00001  3×  error  TypeError: Old',
            '  first seen 2026-11-12 10:00:00 UTC · last seen 2026-11-12 10:00:00 UTC · builds build001 (only earlier builds)',
            '  in dist/assets/app-B1x_9aQz.js:1',
            '  https://site.test/about/ (3)',
            '  Chrome 131 (3)',
            'rare0001  1×  error  TypeError: Rare',
            sprintf('  first seen 2026-11-12 10:00:00 UTC · last seen 2026-11-12 10:00:00 UTC · builds %s', $current),
            '  in dist/assets/app-B1x_9aQz.js:1',
            '  https://site.test/about/ (1)',
            '  Chrome 131 (1)',
            'Samples of one issue: wp foehn errors --browser --fingerprint=<id>. Every field: --format=json.',
            ErrorsCommand::UNTRUSTED,
        ]);

        ($this->command)([], ['group' => true, 'format' => 'json']);

        $lines = array_column(array_column(wp_stub_get_calls('wp_cli_line'), 'args'), 'message');
        $issues = json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);

        expect(array_column($issues, 'onlyInEarlierBuilds', 'fingerprint'))->toBe([
            'old00001' => true,
            'rare0001' => false,
        ]);
    });

    it('prints the samples of one fingerprint', function () {
        $now = strtotime('2026-11-12 10:00:00 UTC');
        $this->store->record([browserStoreEntry(['fingerprint' => 'aaaa0001', 'message' => 'One'])], $now);
        $this->store->record([browserStoreEntry(['fingerprint' => 'bbbb0001', 'message' => 'Two'])], $now + 1);

        ($this->command)([], ['fingerprint' => 'aaaa0001', 'format' => 'json', 'limit' => '5']);

        $lines = array_column(array_column(wp_stub_get_calls('wp_cli_line'), 'args'), 'message');

        expect(array_column(json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR), 'message'))->toBe(['One']);
    });

    it('refuses a level of the PHP log, a request id and a bad fingerprint', function (
        array $options,
        string $message,
    ) {
        ($this->command)([], ['browser' => true, ...$options]);

        expect(wp_stub_get_calls('wp_cli_error')[0]['args']['message'])->toBe($message);
    })->with([
        'level' => [
            ['level' => 'exception'],
            "Unknown level 'exception'. Use error, rejection, resource, csp, console.",
        ],
        'request' => [
            ['request' => '3fa2c1'],
            '--request does not apply to --browser: browser entries have no request id.',
        ],
        'fingerprint' => [
            ['fingerprint' => '../etc'],
            '--fingerprint must be the id of a browser issue: 8 characters such as 3fa2c1b4.',
        ],
    ]);

    it('clears the browser logs and the issues, not the error log', function () {
        $this->browserLog->append(['level' => 'error']);
        $this->store->record([browserStoreEntry()], time());

        ($this->command)([], ['browser' => true, 'clear' => true]);

        expect($this->browserLog->entries())->toBe([]);
        expect($this->store->issues())->toBe([]);
        expect($this->store->samples()->entries())->toBe([]);
        expect(wp_stub_get_calls('wp_cli_success')[0]['args']['message'])->toBe('Deleted the browser log.');
    });
});
