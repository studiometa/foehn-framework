<?php

declare(strict_types=1);

use Studiometa\Foehn\Console\Commands\SaltsGenerateCommand;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Security\Salts;

beforeEach(function () {
    wp_stub_reset();

    // WP_CONTENT_DIR is <temp>/foehn-tests/web/wp-content, so the project root the
    // command works out is <temp>/foehn-tests — where a real install keeps its .env.
    $this->root = dirname((string) constant('WP_CONTENT_DIR'), 2);
    $this->env = $this->root . '/.env';
    $this->php = $this->root . '/config/wordpress-salts.config.php';
    $this->command = new SaltsGenerateCommand(new WpCli());

    $this->logged = fn(): string => implode("\n", array_column(
        array_column(wp_stub_get_calls('wp_cli_warning'), 'args'),
        'message',
    ));
});

afterEach(function () {
    foreach ([$this->env, $this->php] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

describe('salts:generate', function () {
    it('writes the keys to .env by default', function () {
        ($this->command)([], []);

        expect($this->env)->toBeFile();

        foreach (Salts::NAMES as $name) {
            expect(file_get_contents($this->env))->toMatch('/^' . $name . '="[^"]{64,}"$/m');
        }

        expect(wp_stub_get_calls('wp_cli_success'))->toHaveCount(1);
    });

    it('leaves the rest of .env untouched', function () {
        file_put_contents($this->env, "DB_NAME=db\nWP_DEBUG=true\n");

        ($this->command)([], []);

        expect(file_get_contents($this->env))->toContain('DB_NAME=db')->toContain('WP_DEBUG=true');
    });

    it('fills in a name that .env lists empty rather than adding it twice', function () {
        file_put_contents($this->env, "AUTH_KEY=\nDB_NAME=db\n");

        ($this->command)([], []);

        expect(preg_match_all('/^AUTH_KEY=/m', file_get_contents($this->env)))->toBe(1);
        expect(file_get_contents($this->env))->toMatch('/^AUTH_KEY="[^"]{64,}"$/m');
    });

    it('keeps the keys that are set and writes only the others', function () {
        file_put_contents($this->env, "AUTH_KEY=\"mine\"\nNONCE_KEY=\"\"\nAUTH_SALT='change-me-1'\n");

        ($this->command)([], []);

        $contents = file_get_contents($this->env);

        expect($contents)->toContain('AUTH_KEY="mine"');
        expect(preg_match_all('/^[A-Z_]+="[^"]{64,}"$/m', $contents))->toBe(7);
        expect(preg_match_all('/^NONCE_KEY=/m', $contents))->toBe(1);
        expect(preg_match_all('/^AUTH_SALT=/m', $contents))->toBe(1);
        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
        expect(wp_stub_get_calls('wp_cli_success')[0]['args']['message'])
            ->toBe(
                "Wrote SECURE_AUTH_KEY, LOGGED_IN_KEY, NONCE_KEY, AUTH_SALT, SECURE_AUTH_SALT, LOGGED_IN_SALT, NONCE_SALT to {$this->env}.",
            );
    });

    it('writes nothing and succeeds when all the keys are set', function () {
        ($this->command)([], []);
        $first = file_get_contents($this->env);

        wp_stub_reset();
        ($this->command)([], ['yes' => true]);

        expect(file_get_contents($this->env))->toBe($first);
        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
        expect(wp_stub_get_calls('wp_cli_success')[0]['args']['message'])
            ->toBe("All 8 security keys are set in {$this->env}. Nothing to do.");
    });

    it('replaces them when forced', function () {
        file_put_contents($this->env, "AUTH_KEY=\"mine\"\n");

        ($this->command)([], ['force' => true, 'yes' => true]);

        expect(file_get_contents($this->env))->not->toContain('AUTH_KEY="mine"');
        expect(file_get_contents($this->env))->toMatch('/^AUTH_KEY="[^"]{64,}"$/m');
    });

    it('generates different keys each time it runs', function () {
        ($this->command)([], []);
        $first = file_get_contents($this->env);

        ($this->command)([], ['force' => true, 'yes' => true]);

        expect(file_get_contents($this->env))->not->toBe($first);
    });

    it('writes a PHP file when the path asks for one', function () {
        ($this->command)([], ['file' => 'config/wordpress-salts.config.php']);

        expect($this->php)->toBeFile();
        expect(file_get_contents($this->php))->toContain("define('AUTH_KEY',");
        expect(decoct(fileperms($this->php) & 0o777))->toBe('600');
    });

    it('replaces a PHP file when forced', function () {
        ($this->command)([], ['file' => 'config/wordpress-salts.config.php']);
        $first = file_get_contents($this->php);

        ($this->command)([], ['file' => 'config/wordpress-salts.config.php', 'force' => true, 'yes' => true]);

        expect(file_get_contents($this->php))->not->toBe($first);
    });

    it('keeps a PHP file whose keys are all set', function () {
        ($this->command)([], ['file' => 'config/wordpress-salts.config.php']);
        $first = file_get_contents($this->php);

        wp_stub_reset();
        ($this->command)([], ['file' => 'config/wordpress-salts.config.php']);

        expect(file_get_contents($this->php))->toBe($first);
        expect(wp_stub_get_calls('wp_cli_error'))->toBe([]);
        expect(wp_stub_get_calls('wp_cli_success')[0]['args']['message'])->toContain('Nothing to do.');
    });

    it('fills a PHP file that misses a key, and keeps the others', function () {
        ($this->command)([], ['file' => 'config/wordpress-salts.config.php']);
        $without = preg_replace("/^define\('NONCE_SALT'.*\n/m", '', file_get_contents($this->php));
        file_put_contents($this->php, $without);

        wp_stub_reset();
        ($this->command)([], ['file' => 'config/wordpress-salts.config.php']);

        expect(file_get_contents($this->php))
            ->toStartWith($without)
            ->toMatch("/^define\('NONCE_SALT', '[^']{64,}'\);\n\z/m");
        expect(wp_stub_get_calls('wp_cli_success')[0]['args']['message'])->toBe("Wrote NONCE_SALT to {$this->php}.");
    });

    it('keeps the keys of a PHP file written with double quotes', function () {
        is_dir(dirname($this->php)) || mkdir(dirname($this->php), 0o777, true);
        file_put_contents($this->php, "<?php\ndefine(\"AUTH_KEY\", \"mine\");\ndefine( 'NONCE_KEY' , \"it\\\"s\" );\n");

        ($this->command)([], ['file' => 'config/wordpress-salts.config.php']);

        expect(file_get_contents($this->php))
            ->toContain("define('AUTH_KEY', 'mine');")
            ->toContain("define('NONCE_KEY', 'it\"s');");
        expect(wp_stub_get_calls('wp_cli_success')[0]['args']['message'])
            ->toBe(
                "Wrote SECURE_AUTH_KEY, LOGGED_IN_KEY, AUTH_SALT, SECURE_AUTH_SALT, LOGGED_IN_SALT, NONCE_SALT to {$this->php}.",
            );
    });

    it('keeps a PHP key whose value holds an escaped quote', function () {
        is_dir(dirname($this->php)) || mkdir(dirname($this->php), 0o777, true);
        file_put_contents($this->php, "<?php\ndefine('AUTH_KEY', 'it\\'s\\\\');\n");

        ($this->command)([], ['file' => 'config/wordpress-salts.config.php']);

        expect(file_get_contents($this->php))->toContain("define('AUTH_KEY', 'it\\'s\\\\');");
    });

    it('asks before a forced run, even when no key is set', function () {
        ($this->command)([], ['force' => true]);

        expect(wp_stub_get_calls('wp_cli_confirm'))->toHaveCount(1);
    });

    it('does not ask before a forced run with --yes', function () {
        ($this->command)([], ['force' => true, 'yes' => true]);

        expect(wp_stub_get_calls('wp_cli_confirm'))->toBe([]);
    });

    it('does not ask when it only fills the missing keys', function () {
        file_put_contents($this->env, "AUTH_KEY=\"mine\"\n");

        ($this->command)([], []);

        expect(wp_stub_get_calls('wp_cli_confirm'))->toBe([]);
    });

    it('says nothing about permissions on a file only its owner can read', function () {
        ($this->command)([], []);
        chmod($this->env, 0o600);

        wp_stub_reset();
        ($this->command)([], ['force' => true, 'yes' => true]);

        expect(($this->logged)())->not->toContain('readable by other users');
    });

    it('says so when the keys landed in a file others can read', function () {
        ($this->command)([], []);
        chmod($this->env, 0o644);

        wp_stub_reset();
        ($this->command)([], ['force' => true, 'yes' => true]);

        expect(($this->logged)())->toContain('readable by other users');
    });

    it('takes a relative path as relative to the project', function () {
        ($this->command)([], ['file' => 'my.env']);

        expect($this->root . '/my.env')->toBeFile();

        unlink($this->root . '/my.env');
    });

    it('says so when a PHP file would win over the keys it just wrote', function () {
        if (!is_dir(dirname($this->php))) {
            mkdir(dirname($this->php), 0o777, true);
        }

        file_put_contents($this->php, "<?php\n");

        ($this->command)([], []);

        // wp-config.php requires that file before reading the environment, so the
        // keys in .env would change nothing WordPress sees.
        expect(($this->logged)())->toContain('read first');
    });

    it('says nothing about a PHP file that is not there', function () {
        ($this->command)([], []);

        expect(($this->logged)())->not->toContain('read first');
    });

    it('falls back to the default when handed an empty path', function () {
        ($this->command)([], ['file' => '']);

        expect($this->env)->toBeFile();
    });

    it('writes nothing on a dry run, and says where the keys would go', function () {
        ($this->command)([], ['dry-run' => true]);

        $log = implode("\n", array_column(array_column(wp_stub_get_calls('wp_cli_log'), 'args'), 'message'));

        expect($this->env)->not->toBeFile();
        expect($log)->toBe("Would write 8 security keys to {$this->env}.");
    });

    it('names the missing keys a dry run would write', function () {
        file_put_contents(
            $this->env,
            implode("\n", array_map(static fn(string $name): string => $name === 'NONCE_SALT'
                ? 'NONCE_SALT='
                : "{$name}=\"set\"", Salts::NAMES)),
        );

        ($this->command)([], ['dry-run' => true]);

        expect(wp_stub_get_calls('wp_cli_log')[0]['args']['message'])->toBe("Would write NONCE_SALT to {$this->env}.");
    });

    it('names the keys a forced dry run would replace, and keeps them', function () {
        file_put_contents($this->env, "AUTH_KEY=\"mine\"\n");

        ($this->command)([], ['dry-run' => true, 'force' => true]);

        $log = implode("\n", array_column(array_column(wp_stub_get_calls('wp_cli_log'), 'args'), 'message'));

        expect($log)->toContain('It would replace AUTH_KEY, which logs every user out.');
        expect(file_get_contents($this->env))->toBe("AUTH_KEY=\"mine\"\n");
        expect(wp_stub_get_calls('wp_cli_success'))->toBe([]);
    });

    it('writes no PHP file on a dry run', function () {
        ($this->command)([], ['dry-run' => true, 'file' => 'config/wordpress-salts.config.php']);

        expect($this->php)->not->toBeFile();
        expect(wp_stub_get_calls('wp_cli_log')[0]['args']['message'])
            ->toBe("Would write 8 security keys to {$this->php}.");
    });
});
