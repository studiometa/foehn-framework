<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Client;
use Studiometa\Foehn\Smoke\Support\Site;

/**
 * A configured hook instance in `FoehnConfig::hooks`.
 *
 * The starter gives `GenericLoginErrors::class`. A `foehn.local.config.php` replaces it
 * with `new GenericLoginErrors(message: ...)`, and the login page must show that
 * message. The discovery cache keeps class names only, so the message must also show
 * with a warm cache, and a new message must show without `discovery:clear`.
 */

const HOOK_OPTIONS_CONFIG = 'theme/app/foehn.local.config.php';

/**
 * Write a `foehn.local.config.php` that gives GenericLoginErrors this message.
 */
function hookOptionsWriteConfig(string $message): void
{
    file_put_contents(Site::path(HOOK_OPTIONS_CONFIG), sprintf(<<<'PHP'
        <?php

        declare(strict_types=1);

        use Studiometa\Foehn\Config\FoehnConfig;
        use Studiometa\Foehn\Hooks\Security\GenericLoginErrors;

        // Written by the smoke suite, removed when it finishes.
        $config = require __DIR__ . '/foehn.config.php';

        return new FoehnConfig(hooks: [
            ...array_values(array_filter(
                $config->hooks,
                static fn(string|object $hook): bool => $hook !== GenericLoginErrors::class,
            )),
            new GenericLoginErrors(message: %s),
        ]);
        PHP, var_export($message, true)));

    // Opcache ignores a file younger than two seconds.
    sleep(3);
}

/**
 * The body of the login page after a failed login.
 */
function hookOptionsFailedLogin(): string
{
    return Client::post(
        Site::url() . '/wp/wp-login.php',
        ['log' => 'no-such-user-' . bin2hex(random_bytes(4)), 'pwd' => 'wrong'],
        ['wordpress_test_cookie' => 'WP Cookie check'],
    )->body;
}

beforeAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    // Restored at the end, as AuthorSitemapWithRankMathTest does.
    $matches = [];
    preg_match('/(\d+)\/(\d+)/', (string) Site::wp('wp foehn discovery:status | grep "Locations cached:"'), $matches);
    $GLOBALS['foehn_hook_options_cache_was_warm'] = ($matches[2] ?? '0') !== '0' && $matches[1] === $matches[2];
});

afterAll(function () {
    if (!Site::isRunning()) {
        return;
    }

    is_file(Site::path(HOOK_OPTIONS_CONFIG)) && unlink(Site::path(HOOK_OPTIONS_CONFIG));
    Site::wp(
        $GLOBALS['foehn_hook_options_cache_was_warm'] ?? false
            ? 'wp foehn discovery:generate'
            : 'wp foehn discovery:clear',
    );
});

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

it('shows the default message with the class name', function () {
    is_file(Site::path(HOOK_OPTIONS_CONFIG)) && unlink(Site::path(HOOK_OPTIONS_CONFIG));
    Site::wp('wp foehn discovery:clear');

    expect(hookOptionsFailedLogin())->toContain('The credentials you entered are incorrect.');
});

it('shows the message of a configured instance', function () {
    hookOptionsWriteConfig('Smoke: the login failed.');
    Site::wp('wp foehn discovery:clear');

    $body = hookOptionsFailedLogin();

    expect($body)->toContain('Smoke: the login failed.');
    expect($body)->not->toContain('The credentials you entered are incorrect.');
});

it('shows the message of a configured instance with a warm discovery cache', function () {
    hookOptionsWriteConfig('Smoke: the login failed.');
    Site::wp('wp foehn discovery:generate');

    expect(hookOptionsFailedLogin())->toContain('Smoke: the login failed.');

    // The cache keeps the class name, not the instance: a new message needs no clear.
    hookOptionsWriteConfig('Smoke: try again.');

    expect(hookOptionsFailedLogin())->toContain('Smoke: try again.');
});
