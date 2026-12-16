<?php

declare(strict_types=1);

/**
 * WordPress function stubs for unit testing.
 *
 * These stubs allow testing apply() code paths without a real WordPress installation.
 * Functions record their calls in a global array for assertion.
 */

// Global call recorder
$GLOBALS['wp_stub_calls'] = [];

// Registered filter callbacks, by hook then priority.
$GLOBALS['wp_stub_filters'] = [];

function wp_stub_reset(): void
{
    $GLOBALS['wp_stub_calls'] = [];
    $GLOBALS['wp_stub_failing_options'] = [];
    // A status a test set stays set for the rest of the PHP process, as the status of a
    // request does: start each test from the status a request starts with.
    if (!headers_sent()) {
        http_response_code(200);
    }
    // Registered filter callbacks run for real, so they have to be cleared: one left
    // behind would rewrite a value in a later, unrelated test.
    $GLOBALS['wp_stub_filters'] = [];
    $GLOBALS['wp_stub_taken_slugs'] = [];
    $GLOBALS['wp_stub_current_action'] = '';
    $GLOBALS['wp_stub_logged_in'] = false;
    $GLOBALS['wp_stub_user_can'] = [];
    $GLOBALS['wp_stub_acf_fields'] = [];
    $GLOBALS['wp_stub_acf_field_objects'] = [];
    $GLOBALS['wp_stub_acf_field_types'] = [];
    $GLOBALS['wp_stub_acf_stores'] = [];
    $GLOBALS['wp_stub_options'] = [];
    $GLOBALS['wp_stub_object_cache'] = [];
    $GLOBALS['wp_stub_transients'] = [];
    $GLOBALS['wp_stub_ext_object_cache'] = false;
    $GLOBALS['wp_stub_taxonomies'] = [];
    $GLOBALS['wp_stub_post_types'] = [];
    $GLOBALS['wp_stub_public_post_types'] = [];
    $GLOBALS['wp_stub_public_taxonomies'] = [];
    $GLOBALS['wp_stub_site_options'] = [];
    $GLOBALS['wp_stub_plugins'] = [];
    $GLOBALS['wp_stub_mu_plugins'] = [];
    // WordPress keeps add_theme_support() in this global, and nothing else lists it.
    $GLOBALS['_wp_theme_features'] = [];
    $GLOBALS['wp_stub_attachments'] = [];
    $GLOBALS['wp_stub_post_meta'] = [];
    $GLOBALS['wp_stub_post_fields'] = [];
    $GLOBALS['wp_stub_terms'] = [];
    $GLOBALS['wp_stub_terms_args'] = [];
    $GLOBALS['wp_stub_query_posts'] = [];
    $GLOBALS['wp_stub_block_supports'] = [];
    $GLOBALS['wp_stub_block_types'] = [];
    unset($GLOBALS['wp_stub_get_posts'], $GLOBALS['wp_stub_insert_post'], $GLOBALS['wp_stub_home_url']);
    if (!function_exists('wp_get_additional_image_sizes')) {
        /**
         * @return array<string, array<string, mixed>>
         */
        function wp_get_additional_image_sizes(): array
        {
            return $GLOBALS['_wp_additional_image_sizes'] ?? [];
        }
    }

    if (!function_exists('wp_get_environment_type')) {
        function wp_get_environment_type(): string
        {
            return $GLOBALS['wp_stub_environment_type'] ?? 'production';
        }
    }

    $GLOBALS['wp_stub_as_has_scheduled'] = [];
    // Pending actions `as_get_scheduled_actions()` answers with, by hook.
    $GLOBALS['wp_stub_as_scheduled_actions'] = [];
    $GLOBALS['wp_stub_timezone'] = 'UTC';
    // The scheduled-event queue `_get_cron_array()` answers with. Reset, because a
    // backlog left behind by one test would make the next one report a site in trouble.
    $GLOBALS['wp_stub_cron_events'] = [];

    // The page cache asks a dozen template conditionals whether this request is an
    // ordinary page. A leaked `true` would make an eligibility test pass for the
    // wrong reason, which is the one kind of green this feature cannot afford.
    $GLOBALS['wp_stub_conditionals'] = [];
    $GLOBALS['wp_stub_is_admin'] = false;
    $GLOBALS['wp_stub_status_headers'] = [];
    $GLOBALS['wp_stub_template'] = 'index';
    $GLOBALS['wp_stub_posts'] = [];
    $GLOBALS['wp_stub_comments'] = [];
    $GLOBALS['wp_stub_permalinks'] = [];
    $GLOBALS['wp_stub_archive_links'] = [];
    $GLOBALS['wp_stub_author_slugs'] = [];
    $GLOBALS['wp_stub_object_taxonomies'] = [];
    $GLOBALS['wp_stub_private_taxonomies'] = [];
    $GLOBALS['wp_stub_post_terms'] = [];
    $GLOBALS['wp_stub_post_ancestors'] = [];
    $GLOBALS['wp_stub_adjacent_posts'] = [];
    $GLOBALS['wp_stub_sitemap_urls'] = [];
    unset(
        $GLOBALS['wp_stub_sitemap_providers'],
        $GLOBALS['wp_stub_remote_status'],
        $GLOBALS['wp_stub_remote_error'],
        $GLOBALS['wp_stub_remote_headers'],
        $GLOBALS['wp_stub_remote_bodies'],
        $GLOBALS['wp_stub_num_queries'],
    );

    // Rank Math, as tests/rank-math-stubs.php answers for it: no module on, no breadcrumbs.
    $GLOBALS['rank_math_stub_modules'] = [];
    $GLOBALS['rank_math_stub_settings'] = [];
    $GLOBALS['rank_math_stub_crumbs'] = null;
    $GLOBALS['rank_math_stub_loaded'] = null;

    // Polylang, as tests/polylang-stubs.php answers for it: no language, so not active.
    $GLOBALS['pll_stub_languages'] = [];
    $GLOBALS['pll_stub_current'] = null;
    $GLOBALS['pll_stub_post_translations'] = [];
    $GLOBALS['pll_stub_term_translations'] = [];
    $GLOBALS['pll_stub_untranslated_post_types'] = [];
    $GLOBALS['pll_stub_untranslated_taxonomies'] = [];
    $GLOBALS['pll_stub_switcher_urls'] = [];
    $GLOBALS['wpml_stub_languages'] = [];
    $GLOBALS['wpml_stub_current'] = null;
    $GLOBALS['wpml_stub_post_translations'] = [];
    $GLOBALS['wpml_stub_term_translations'] = [];
    $GLOBALS['wpml_stub_term_taxonomy_ids'] = [];
    $GLOBALS['wpml_stub_untranslated_post_types'] = [];
    $GLOBALS['wpml_stub_untranslated_taxonomies'] = [];
    $GLOBALS['wpml_stub_switcher_urls'] = [];
    $GLOBALS['wp_stub_current_time'] = '2026-11-16 10:00:00';

    // The admin controls read all four. A referer left behind would make a redirect land
    // somewhere a later test never set up, and a leaked screen, queried object or global
    // post would make the admin bar's current-item entry appear for a request that has no
    // post to clear.
    unset(
        $GLOBALS['wp_stub_referer'],
        $GLOBALS['wp_stub_current_screen'],
        $GLOBALS['wp_stub_queried_object'],
        $GLOBALS['wp_stub_post'],
    );

    // Theme paths fall back to their stub defaults, so a test that points them at
    // a fixture directory cannot leak that into the next one.
    unset($GLOBALS['wp_stub_template_directory'], $GLOBALS['wp_stub_template_directory_uri']);
    unset($GLOBALS['wp_stub_stylesheet']);

    // The Icons API registry: icon name => SVG markup wp_get_icon() answers with.
    $GLOBALS['wp_stub_icons'] = [];

    // The WordPress version wp_get_wp_version() answers with.
    unset($GLOBALS['wp_stub_wp_version']);
}

/**
 * @return array<int, array<string, mixed>>
 */
function wp_stub_get_calls(string $function): array
{
    return array_values(array_filter($GLOBALS['wp_stub_calls'], fn(array $call) => $call['function'] === $function));
}

function wp_stub_record(string $function, array $args): void
{
    $GLOBALS['wp_stub_calls'][] = ['function' => $function, 'args' => $args];
}

// ──────────────────────────────────────────────
// WordPress constants
// ──────────────────────────────────────────────

if (!defined('WP_CONTENT_DIR')) {
    // Under a `web/` directory, as a real install has it: code that walks up from
    // wp-content to the project root then lands in the test directory rather than in
    // the system temp directory itself.
    define('WP_CONTENT_DIR', sys_get_temp_dir() . '/foehn-tests/web/wp-content');
}

if (!defined('WP_LANG_DIR')) {
    define('WP_LANG_DIR', WP_CONTENT_DIR . '/languages');
}

if (!defined('WP_CONTENT_URL')) {
    define('WP_CONTENT_URL', 'http://example.com/wp-content');
}

if (!defined('ABSPATH')) {
    // WordPress in a subdirectory, as this layout installs it: the document root is the
    // directory above ABSPATH, which is what the generated server snippets derive.
    define('ABSPATH', dirname(WP_CONTENT_DIR) . '/wp/');
}

if (!defined('WP_HOME')) {
    // The page cache validates a request's Host header against this rather than
    // trusting it, so a test that keys a request needs the site's own host to exist.
    // The same value `home_url()` falls back to, so the two never disagree.
    define('WP_HOME', 'http://example.com');
}

if (!defined('TIMBER_LOADED')) {
    // Keep Timber out of the unit suite, which it has always been in practice — and now
    // has to be said out loud. `Timber::init()` returns early unless `ABSPATH` is defined
    // *and* a `WP` class exists, and until now no run of this suite had both: the `WP`
    // stub arrived with one change and `ABSPATH` with another. Together they open the gate,
    // and Timber then calls `get_home_url()`, which nothing here stubs — fifteen Kernel and
    // view-engine tests failed on a function neither change went anywhere near.
    //
    // Stubbing that one function would let Timber initialise for real, pulling Twig and the
    // integration layer into tests that mock WordPress with plain functions. Declaring it
    // loaded keeps the boundary where it was.
    define('TIMBER_LOADED', true);
}

// ──────────────────────────────────────────────
// WordPress classes (minimal stubs for test runtime)
// ──────────────────────────────────────────────

if (!class_exists('WP_Post_Type')) {
    class WP_Post_Type
    {
        public string $name;

        public function __construct(string $name = '')
        {
            $this->name = $name;
        }
    }
}

/**
 * WP-CLI output recorder.
 *
 * WpCli is final, so a command under test cannot be handed a double: it writes
 * through the real WpCli into this stub, and tests read the recorded calls.
 * error() records instead of exiting, so a failing command can be asserted on.
 */
if (!class_exists('WP_CLI')) {
    class WP_CLI
    {
        private static ?object $logger = null;

        public static function set_logger(?object $logger): void
        {
            self::$logger = $logger;
        }

        public static function get_logger(): ?object
        {
            return self::$logger;
        }

        public static function log(string $message): void
        {
            wp_stub_record('wp_cli_log', compact('message'));
        }

        public static function success(string $message): void
        {
            wp_stub_record('wp_cli_success', compact('message'));
        }

        /**
         * As WP-CLI: a logger set with set_logger() prints the message. WP_CLI\Runner
         * gives the exception it caught, which WP-CLI prints as `<class>: <message>`.
         */
        public static function error(string|Throwable $message, bool $exit = true): void
        {
            // A new variable: the logger reads the exception from the arguments of this frame.
            $text = $message instanceof Throwable
                ? sprintf('%s: %s', $message::class, $message->getMessage())
                : $message;

            wp_stub_record('wp_cli_error', ['message' => $text, 'exit' => $exit]);
            self::$logger?->error($text);
        }

        public static function warning(string $message): void
        {
            wp_stub_record('wp_cli_warning', compact('message'));
        }

        // Records instead of exiting, like error() above: a test asserting which status a
        // command chose cannot assert it from a process that has already ended.
        public static function halt(int $status): void
        {
            wp_stub_record('wp_cli_halt', compact('status'));
        }

        public static function runcommand(string $command, array $options = []): mixed
        {
            wp_stub_record('wp_cli_runcommand', compact('command', 'options'));

            return null;
        }

        public static function confirm(string $question): void
        {
            wp_stub_record('wp_cli_confirm', compact('question'));
        }

        public static function line(string $message = ''): void
        {
            wp_stub_record('wp_cli_line', compact('message'));
        }

        public static function colorize(string $string): string
        {
            return $string;
        }

        public static function add_command(string $name, mixed $callback, array $args = []): void
        {
            wp_stub_record('wp_cli_add_command', compact('name', 'callback', 'args'));
        }
    }
}

if (!class_exists('WP_Taxonomy')) {
    class WP_Taxonomy
    {
        public string $name;

        public function __construct(
            string $name = '',
            public bool $public = true,
        ) {
            $this->name = $name;
        }
    }
}

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        public function __construct(
            public string $code = '',
            public string $message = '',
            public mixed $data = '',
        ) {}

        public function get_error_code(): string
        {
            return $this->code;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }

        public function get_error_data(): mixed
        {
            return $this->data;
        }
    }
}

if (!class_exists('WP_Post')) {
    class WP_Post
    {
        public int $ID = 0;
        public string $post_name = '';
        public string $post_type = 'post';
        public string $post_status = 'publish';
        public int $post_author = 1;
        public string $post_date = '2026-08-19 12:00:00';
        public string $post_date_gmt = '';
        public string $post_title = '';
        public string $post_content = '';
        public string $post_excerpt = '';
        public string $post_password = '';
        public int $post_parent = 0;
        public int $menu_order = 0;
        public string $comment_status = 'open';
        public string $ping_status = 'open';
    }
}

if (!class_exists('WP_Block')) {
    class WP_Block
    {
        /**
         * @param array<string, mixed> $attributes
         * @param array<int, mixed> $inner_blocks
         */
        /**
         * @param array<string, mixed> $context Block context, which is what a
         *   binding source asked for through `uses_context`
         */
        public function __construct(
            public array $attributes = [],
            public string $name = '',
            public array $inner_blocks = [],
            public array $context = [],
        ) {}
    }
}

if (!class_exists('WP_Block_Editor_Context')) {
    class WP_Block_Editor_Context
    {
        public string $name = 'core/edit-post';
        public ?WP_Post $post = null;

        /**
         * @param array{name?: string, post?: WP_Post} $settings
         */
        public function __construct(array $settings = [])
        {
            $this->name = $settings['name'] ?? $this->name;
            $this->post = $settings['post'] ?? null;
        }
    }
}

if (!class_exists('WP_Block_Type_Registry')) {
    /**
     * The registered blocks are the names in `$GLOBALS['wp_stub_block_types']`.
     */
    class WP_Block_Type_Registry
    {
        public static function get_instance(): self
        {
            return new self();
        }

        /**
         * @return array<string, object>
         */
        public function get_all_registered(): array
        {
            $types = [];

            foreach ($GLOBALS['wp_stub_block_types'] ?? [] as $name) {
                $types[$name] = (object) ['name' => $name];
            }

            return $types;
        }
    }
}

if (!class_exists('WP_Term')) {
    class WP_Term
    {
        public int $term_id = 0;
        public int $term_taxonomy_id = 0;
        public string $slug = '';
        public string $taxonomy = '';
        public string $name = '';
        public string $description = '';
        public int $parent = 0;
        public int $count = 0;
    }
}

if (!class_exists('WP_Query')) {
    class WP_Query
    {
        private bool $is_main = true;
        // Public, as it is on the real WP_Query — `Query\Facets` reads it the way
        // WordPress lets any consumer read it.
        public array $query_vars = [];
        public array $posts = [];
        public int $post_count = 0;
        public int $found_posts = 0;
        public int $max_num_pages = 0;
        public bool $is_search = false;

        /**
         * A secondary query, as `new WP_Query($vars)` builds in `Query\Facets`.
         *
         * The posts come from `$GLOBALS['wp_stub_query_posts']`, which a test sets to
         * either a list or a callable taking the vars — the callable is what lets a test
         * assert that a facet was counted with its own filter lifted.
         */
        public function __construct(array $vars = [])
        {
            $this->query_vars = $vars;

            if ($vars === []) {
                return;
            }

            $this->is_main = false;
            $posts = $GLOBALS['wp_stub_query_posts'] ?? [];
            $this->posts = is_callable($posts) ? $posts($vars) : $posts;
            $this->post_count = count($this->posts);
        }

        public function is_main_query(): bool
        {
            return $this->is_main;
        }

        public function is_search(): bool
        {
            return $this->is_search;
        }

        public function set_main_query(bool $is_main): void
        {
            $this->is_main = $is_main;
        }

        public function get(string $key, mixed $default = ''): mixed
        {
            return $this->query_vars[$key] ?? $default;
        }

        public function set(string $key, mixed $value): void
        {
            $this->query_vars[$key] = $value;
        }

        public function get_query_vars(): array
        {
            return $this->query_vars;
        }
    }
}

if (!class_exists('WP_Rewrite')) {
    class WP_Rewrite
    {
        public string $pagination_base = 'page';
    }
}

if (!class_exists('WP_User')) {
    class WP_User
    {
        public int $ID = 0;
        public string $user_login = '';
        public string $user_email = '';
        public string $display_name = '';
    }
}

if (!class_exists('WP_Customize_Manager')) {
    /**
     * Records the sections, settings and controls added to it.
     */
    class WP_Customize_Manager
    {
        /** @var array<string, array<string, mixed>> */
        public array $sections = [];

        /** @var array<string, array<string, mixed>> */
        public array $settings = [];

        /** @var array<string, array<string, mixed>> */
        public array $controls = [];

        /**
         * @param list<string> $sections Ids of the sections that already exist
         */
        public function __construct(array $sections = [])
        {
            foreach ($sections as $id) {
                $this->sections[$id] = ['core' => true];
            }
        }

        /**
         * @param array<string, mixed> $args
         */
        public function add_section(string $id, array $args = []): void
        {
            $this->sections[$id] = $args;
        }

        /**
         * @return array<string, mixed>|null
         */
        public function get_section(string $id): ?array
        {
            return $this->sections[$id] ?? null;
        }

        /**
         * @param array<string, mixed> $args
         */
        public function add_setting(string $id, array $args = []): void
        {
            $this->settings[$id] = $args;
        }

        /**
         * @param array<string, mixed> $args
         */
        public function add_control(string $id, array $args = []): void
        {
            $this->controls[$id] = $args;
        }
    }
}

if (!class_exists('WP_Block_Supports')) {
    /**
     * Answers no support attributes, as core does outside a block render. A test sets
     * `$GLOBALS['wp_stub_block_supports']` to answer others. Each call is recorded.
     */
    class WP_Block_Supports
    {
        public static function get_instance(): self
        {
            return new self();
        }

        /**
         * @return array<string, string>
         */
        public function apply_block_supports(): array
        {
            wp_stub_record('apply_block_supports', []);

            return $GLOBALS['wp_stub_block_supports'] ?? [];
        }
    }
}

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request
    {
        private array $params = [];

        public function __construct(
            private string $method = '',
            private string $route = '',
        ) {}

        public function get_method(): string
        {
            return $this->method;
        }

        public function get_route(): string
        {
            return $this->route;
        }

        public function get_param(string $key): mixed
        {
            return $this->params[$key] ?? null;
        }

        public function get_params(): array
        {
            return $this->params;
        }

        public function set_param(string $key, mixed $value): void
        {
            $this->params[$key] = $value;
        }

        public function has_param(string $key): bool
        {
            return isset($this->params[$key]);
        }

        /** @var array<string, string> */
        private array $headers = [];

        private string $body = '';

        public function get_header(string $key): ?string
        {
            return $this->headers[strtolower(str_replace('-', '_', $key))] ?? null;
        }

        public function set_header(string $key, string $value): void
        {
            $this->headers[strtolower(str_replace('-', '_', $key))] = $value;
        }

        public function get_body(): string
        {
            return $this->body;
        }

        public function set_body(string $body): void
        {
            $this->body = $body;
        }
    }
}

if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response
    {
        /** @var array<string, string> */
        private array $headers = [];

        public function __construct(
            private mixed $data = null,
            private int $status = 200,
        ) {}

        public function get_data(): mixed
        {
            return $this->data;
        }

        public function get_status(): int
        {
            return $this->status;
        }

        public function header(string $key, string $value): void
        {
            $this->headers[$key] = $value;
        }

        public function get_headers(): array
        {
            return $this->headers;
        }
    }
}

if (!function_exists('get_terms')) {
    function get_terms(array $args = []): array
    {
        $GLOBALS['wp_stub_terms_args'] = $args;
        $taxonomy = $args['taxonomy'] ?? '';

        return $GLOBALS['wp_stub_terms'][$taxonomy] ?? [];
    }
}

if (!function_exists('get_taxonomy')) {
    function get_taxonomy(string $taxonomy): object
    {
        return (object) ['name' => $taxonomy, 'query_var' => $taxonomy];
    }
}

if (!class_exists('wpdb')) {
    class wpdb
    {
        public string $prefix = 'wp_';
        public string $posts = 'wp_posts';
        public string $postmeta = 'wp_postmeta';
        public string $users = 'wp_users';
        public string $usermeta = 'wp_usermeta';
        public string $options = 'wp_options';
        public string $term_relationships = 'wp_term_relationships';
        public string $term_taxonomy = 'wp_term_taxonomy';

        /** Rows the next `get_results()` returns, set by a test. */
        public array $results = [];

        /** Every query this saw, so a test can assert what was asked for. */
        public array $queries = [];

        public function get_results(string $query): array
        {
            $this->queries[] = $query;

            return $this->results;
        }

        public function prepare(string $query, mixed ...$args): string
        {
            return sprintf($query, ...$args);
        }

        public function query(string $query): int|bool
        {
            $this->queries[] = $query;

            return 0;
        }

        /** The column the next `get_col()` returns, set by a test. */
        public array $column = [];

        public function get_col(string $query): array
        {
            $this->queries[] = $query;

            return $this->column;
        }

        public function esc_like(string $text): string
        {
            return addcslashes($text, '_%\\');
        }
    }
}

// ──────────────────────────────────────────────
// Hooks
// ──────────────────────────────────────────────

if (!function_exists('add_action')) {
    function add_action(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): void
    {
        wp_stub_record('add_action', compact('hook', 'callback', 'priority', 'acceptedArgs'));
    }
}

if (!function_exists('current_action')) {
    function current_action(): string
    {
        return $GLOBALS['wp_stub_current_action'] ?? '';
    }
}

if (!function_exists('do_action')) {
    function do_action(string $hook, mixed ...$args): void
    {
        wp_stub_record('do_action', compact('hook', 'args'));
    }
}

if (!function_exists('do_action_deprecated')) {
    function do_action_deprecated(string $hook, array $args, string $version, string $replacement = ''): void
    {
        wp_stub_record('do_action_deprecated', compact('hook', 'args', 'version', 'replacement'));
    }
}

if (!function_exists('add_filter')) {
    function add_filter(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): void
    {
        wp_stub_record('add_filter', compact('hook', 'callback', 'priority', 'acceptedArgs'));

        $GLOBALS['wp_stub_filters'][$hook][$priority][] = $callback;
        ksort($GLOBALS['wp_stub_filters'][$hook]);
    }
}

if (!function_exists('has_filter')) {
    /**
     * Whether a callback is registered for the hook, from the callbacks add_filter() keeps.
     * The priority of a callback is not looked up: true stands for any callback.
     */
    function has_filter(string $hook, callable|string|false $callback = false): bool
    {
        return ($GLOBALS['wp_stub_filters'][$hook] ?? []) !== [];
    }
}

if (!function_exists('remove_action')) {
    function remove_action(string $hook, callable|string $callback, int $priority = 10): bool
    {
        wp_stub_record('remove_action', compact('hook', 'callback', 'priority'));

        return true;
    }
}

if (!function_exists('remove_filter')) {
    function remove_filter(string $hook, callable|string $callback, int $priority = 10): bool
    {
        wp_stub_record('remove_filter', compact('hook', 'callback', 'priority'));

        return true;
    }
}

if (!function_exists('add_shortcode')) {
    function add_shortcode(string $tag, callable $callback): void
    {
        wp_stub_record('add_shortcode', compact('tag', 'callback'));
    }
}

// ──────────────────────────────────────────────
// Post types & Taxonomies
// ──────────────────────────────────────────────

if (!function_exists('register_post_type')) {
    function register_post_type(string $postType, array $args = []): WP_Post_Type|WP_Error
    {
        wp_stub_record('register_post_type', compact('postType', 'args'));

        return new WP_Post_Type($postType);
    }
}

if (!function_exists('register_taxonomy')) {
    function register_taxonomy(string $taxonomy, $objectType = null, array $args = []): WP_Taxonomy|WP_Error
    {
        wp_stub_record('register_taxonomy', compact('taxonomy', 'objectType', 'args'));

        return new WP_Taxonomy($taxonomy);
    }
}

if (!function_exists('taxonomy_exists')) {
    /**
     * Core's own taxonomies, and the ones a test adds to $GLOBALS['wp_stub_taxonomies'].
     */
    function taxonomy_exists(string $taxonomy): bool
    {
        return in_array($taxonomy, ['category', 'post_tag', ...($GLOBALS['wp_stub_taxonomies'] ?? [])], true);
    }
}

if (!function_exists('post_type_exists')) {
    /**
     * Core's own post types, and the ones a test adds to $GLOBALS['wp_stub_post_types'].
     */
    function post_type_exists(string $postType): bool
    {
        return in_array($postType, ['post', 'page', 'attachment', ...($GLOBALS['wp_stub_post_types'] ?? [])], true);
    }
}

if (!function_exists('get_post_types')) {
    /**
     * Core's public post types, and the ones a test adds to
     * $GLOBALS['wp_stub_public_post_types'], keyed by name as WordPress gives them.
     *
     * A call without `public` also gives the types that are not public: the ones a test adds to
     * $GLOBALS['wp_stub_private_post_types'], and the internal `revision` and `nav_menu_item`.
     */
    function get_post_types(array|string $args = [], string $output = 'names', string $operator = 'and'): array
    {
        $types = ['post', 'page', 'attachment', ...($GLOBALS['wp_stub_public_post_types'] ?? [])];

        if (!is_array($args) || ($args['public'] ?? null) !== true && !array_key_exists('show_ui', $args)) {
            $types = [...$types, 'revision', 'nav_menu_item', ...($GLOBALS['wp_stub_private_post_types'] ?? [])];
        }

        return array_combine($types, $types);
    }
}

if (!function_exists('get_taxonomies')) {
    /**
     * Core's public taxonomies, and the ones a test adds to
     * $GLOBALS['wp_stub_public_taxonomies'], keyed by name as WordPress gives them.
     */
    function get_taxonomies(array $args = [], string $output = 'names', string $operator = 'and'): array
    {
        $taxonomies = ['category', 'post_tag', ...($GLOBALS['wp_stub_public_taxonomies'] ?? [])];

        return array_combine($taxonomies, $taxonomies);
    }
}

if (!function_exists('register_meta')) {
    /**
     * @param array<string, mixed> $args
     */
    function register_meta(string $objectType, string $metaKey, array $args = []): bool
    {
        wp_stub_record('register_meta', compact('objectType', 'metaKey', 'args'));

        return true;
    }
}

// ──────────────────────────────────────────────
// Rewrite rules
// ──────────────────────────────────────────────

if (!class_exists('WP')) {
    class WP
    {
        /** @var array<string, mixed> */
        public array $query_vars = [];
    }
}

if (!function_exists('add_rewrite_rule')) {
    function add_rewrite_rule(string $regex, string|array $query, string $after = 'bottom'): void
    {
        wp_stub_record('add_rewrite_rule', compact('regex', 'query', 'after'));
    }
}

if (!function_exists('flush_rewrite_rules')) {
    function flush_rewrite_rules(bool $hard = true): void
    {
        wp_stub_record('flush_rewrite_rules', compact('hard'));
    }
}

// ──────────────────────────────────────────────
// Menus
// ──────────────────────────────────────────────

if (!function_exists('register_nav_menus')) {
    function register_nav_menus(array $locations): void
    {
        wp_stub_record('register_nav_menus', compact('locations'));
    }
}

if (!function_exists('has_nav_menu')) {
    function has_nav_menu(string $location): bool
    {
        wp_stub_record('has_nav_menu', compact('location'));

        return $GLOBALS['wp_stub_nav_menus'][$location] ?? false;
    }
}

if (!function_exists('get_nav_menu_locations')) {
    /**
     * The menu of each location, from `$GLOBALS['wp_stub_nav_menu_locations']`.
     *
     * @return array<string, int>
     */
    function get_nav_menu_locations(): array
    {
        return $GLOBALS['wp_stub_nav_menu_locations'] ?? [];
    }
}

// ──────────────────────────────────────────────
// Blocks
// ──────────────────────────────────────────────

if (!function_exists('register_block_type')) {
    function register_block_type(string $blockName, array $args = []): void
    {
        wp_stub_record('register_block_type', compact('blockName', 'args'));
    }
}

if (!function_exists('register_block_style')) {
    function register_block_style(string|array $blockName, array $styleProperties): bool
    {
        wp_stub_record('register_block_style', compact('blockName', 'styleProperties'));

        return true;
    }
}

if (!function_exists('register_block_pattern')) {
    function register_block_pattern(string $name, array $config = []): void
    {
        wp_stub_record('register_block_pattern', compact('name', 'config'));
    }
}

if (!function_exists('acf_register_block_type')) {
    function acf_register_block_type(array $config): void
    {
        wp_stub_record('acf_register_block_type', compact('config'));
    }
}

if (!function_exists('acf_add_local_field_group')) {
    function acf_add_local_field_group(array $group): void
    {
        wp_stub_record('acf_add_local_field_group', compact('group'));
    }
}

if (!function_exists('acf_add_options_page')) {
    function acf_add_options_page(array $config): array
    {
        wp_stub_record('acf_add_options_page', compact('config'));

        return $config;
    }
}

if (!function_exists('acf_add_options_sub_page')) {
    function acf_add_options_sub_page(array $config): array
    {
        wp_stub_record('acf_add_options_sub_page', compact('config'));

        return $config;
    }
}

if (!function_exists('get_field')) {
    function get_field(string $selector, mixed $postId = false, bool $formatValue = true): mixed
    {
        wp_stub_record('get_field', compact('selector', 'postId', 'formatValue'));

        return $GLOBALS['wp_stub_acf_fields'][$postId][$selector] ?? null;
    }
}

if (!function_exists('get_fields')) {
    function get_fields(mixed $postId = false, bool $formatValue = true): array|false
    {
        wp_stub_record('get_fields', compact('postId', 'formatValue'));

        return $GLOBALS['wp_stub_acf_fields'][$postId] ?? false;
    }
}

if (!function_exists('get_field_object')) {
    function get_field_object(string $selector, mixed $postId = false, bool $formatValue = true): array|false
    {
        wp_stub_record('get_field_object', compact('selector', 'postId', 'formatValue'));

        return $GLOBALS['wp_stub_acf_field_objects'][$postId][$selector] ?? false;
    }
}

if (!class_exists('acf_field')) {
    class acf_field
    {
        public function format_value(mixed $value, mixed $postId, array $field): mixed
        {
            return $value;
        }
    }
}

if (!function_exists('acf_get_field_type')) {
    function acf_get_field_type(string $name): ?acf_field
    {
        return $GLOBALS['wp_stub_acf_field_types'][$name] ?? null;
    }
}

if (!class_exists('ACF_Data')) {
    class ACF_Data
    {
        public function __construct(
            public array $data = [],
        ) {}

        public function get(string|false $name = false): mixed
        {
            return $name === false ? $this->data : $this->data[$name] ?? null;
        }

        public function remove(string $name = ''): static
        {
            unset($this->data[$name]);

            return $this;
        }
    }
}

if (!function_exists('acf_get_store')) {
    function acf_get_store(string $name = ''): ACF_Data
    {
        return $GLOBALS['wp_stub_acf_stores'][$name] ??= new ACF_Data();
    }
}

if (!function_exists('sanitize_title')) {
    function sanitize_title(string $title): string
    {
        return trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $title) ?? $title), '-');
    }
}

if (!function_exists('wp_unique_post_slug')) {
    /**
     * Adds "-2" to a slug that a test lists in `$GLOBALS['wp_stub_taken_slugs']`.
     */
    function wp_unique_post_slug(string $slug, int $post_id, string $post_status, string $post_type, int $post_parent): string
    {
        wp_stub_record('wp_unique_post_slug', compact('slug', 'post_id', 'post_status', 'post_type', 'post_parent'));

        return in_array($slug, $GLOBALS['wp_stub_taken_slugs'] ?? [], true) ? $slug . '-2' : $slug;
    }
}

// ──────────────────────────────────────────────
// REST API
// ──────────────────────────────────────────────

if (!function_exists('register_rest_route')) {
    function register_rest_route(string $namespace, string $route, array $args = []): void
    {
        wp_stub_record('register_rest_route', compact('namespace', 'route', 'args'));
    }
}

// ──────────────────────────────────────────────
// Abilities API
// ──────────────────────────────────────────────

if (!function_exists('wp_register_ability')) {
    function wp_register_ability(string $name, array $args): ?object
    {
        wp_stub_record('wp_register_ability', compact('name', 'args'));

        return null;
    }
}

if (!function_exists('wp_get_wp_version')) {
    function wp_get_wp_version(): string
    {
        return $GLOBALS['wp_stub_wp_version'] ?? '7.1';
    }
}

// ──────────────────────────────────────────────
// Template conditionals
// ──────────────────────────────────────────────

if (!function_exists('is_404')) {
    function is_404(): bool
    {
        return $GLOBALS['wp_stub_template'] === '404';
    }
}

if (!function_exists('is_search')) {
    function is_search(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'search';
    }
}

if (!function_exists('is_front_page')) {
    function is_front_page(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'front-page';
    }
}

if (!function_exists('is_home')) {
    function is_home(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'home';
    }
}

if (!function_exists('is_singular')) {
    function is_singular(): bool
    {
        return in_array($GLOBALS['wp_stub_template'] ?? '', ['single', 'page', 'attachment', 'singular'], true);
    }
}

if (!function_exists('is_single')) {
    function is_single(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'single';
    }
}

if (!function_exists('get_page_template_slug')) {
    function get_page_template_slug(int|WP_Post|null $post = null): string|false
    {
        $id = $post instanceof WP_Post ? $post->ID : (int) $post;
        $template = $GLOBALS['wp_stub_post_meta'][$id]['_wp_page_template'] ?? '';

        return $template === 'default' ? '' : (string) $template;
    }
}

if (!function_exists('is_page')) {
    function is_page(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'page';
    }
}

if (!function_exists('is_attachment')) {
    function is_attachment(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'attachment';
    }
}

if (!function_exists('is_archive')) {
    function is_archive(): bool
    {
        return in_array(
            $GLOBALS['wp_stub_template'] ?? '',
            ['archive', 'category', 'tag', 'taxonomy', 'author', 'date'],
            true,
        );
    }
}

if (!function_exists('is_post_type_archive')) {
    function is_post_type_archive(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'archive';
    }
}

if (!function_exists('is_category')) {
    function is_category(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'category';
    }
}

if (!function_exists('is_tag')) {
    function is_tag(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'tag';
    }
}

if (!function_exists('is_tax')) {
    function is_tax(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'taxonomy';
    }
}

if (!function_exists('is_author')) {
    function is_author(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'author';
    }
}

if (!function_exists('is_date')) {
    function is_date(): bool
    {
        return $GLOBALS['wp_stub_template'] === 'date';
    }
}

if (!function_exists('is_user_logged_in')) {
    function is_user_logged_in(): bool
    {
        return $GLOBALS['wp_stub_logged_in'] ?? false;
    }
}

if (!function_exists('current_user_can')) {
    function current_user_can(string $capability, mixed ...$args): bool
    {
        wp_stub_record('current_user_can', compact('capability', 'args'));

        return $GLOBALS['wp_stub_user_can'][$capability] ?? false;
    }
}

// ──────────────────────────────────────────────
// Query functions
// ──────────────────────────────────────────────

if (!function_exists('get_post_type')) {
    function get_post_type(): string|false
    {
        return $GLOBALS['wp_stub_post_type'] ?? 'post';
    }
}

if (!function_exists('get_queried_object')) {
    function get_queried_object(): ?object
    {
        return $GLOBALS['wp_stub_queried_object'] ?? null;
    }
}

if (!function_exists('get_query_var')) {
    function get_query_var(string $var, mixed $default = ''): mixed
    {
        return $GLOBALS['wp_stub_query_vars'][$var] ?? $default;
    }
}

/**
 * The scheme and host of a URL, or an empty string when it has none.
 *
 * WordPress's own `add_query_arg()` and `remove_query_arg()` return an absolute URL when
 * they were given one, and the admin controls rely on that: a redirect target that lost
 * its host would be a relative `Location` header. Every earlier caller in this suite
 * passes a bare path, which still comes back a bare path.
 */
function wp_stub_url_origin(string $url): string
{
    $parsed = parse_url($url);
    $scheme = $parsed['scheme'] ?? null;
    $host = $parsed['host'] ?? null;

    if (!is_string($scheme) || !is_string($host)) {
        return '';
    }

    $port = $parsed['port'] ?? null;

    return $scheme . '://' . $host . ($port === null ? '' : ':' . $port);
}

if (!function_exists('add_query_arg')) {
    function add_query_arg(array|string $key, mixed $value = null, ?string $url = null): string
    {
        // Simple implementation for testing
        if (is_array($key)) {
            $args = $key;
            $url = is_string($value) ? $value : $_SERVER['REQUEST_URI'] ?? '/';
        } else {
            $args = [$key => $value];
            $url = $url ?? $_SERVER['REQUEST_URI'] ?? '/';
        }

        $parsed = parse_url($url);
        $path = wp_stub_url_origin($url) . ($parsed['path'] ?? '/');
        parse_str($parsed['query'] ?? '', $existing);

        $merged = array_merge($existing, $args);
        $query = http_build_query($merged);

        return $query !== '' ? "{$path}?{$query}" : $path;
    }
}

if (!function_exists('remove_query_arg')) {
    function remove_query_arg(array|string $keys, ?string $url = null): string
    {
        $url = $url ?? $_SERVER['REQUEST_URI'] ?? '/';
        $keys = (array) $keys;

        $parsed = parse_url($url);
        $path = wp_stub_url_origin($url) . ($parsed['path'] ?? '/');
        parse_str($parsed['query'] ?? '', $existing);

        foreach ($keys as $key) {
            unset($existing[$key]);
        }

        $query = http_build_query($existing);

        return $query !== '' ? "{$path}?{$query}" : $path;
    }
}

if (!function_exists('esc_url')) {
    function esc_url(string $url): string
    {
        return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    }
}

// ──────────────────────────────────────────────
// Scripts & Styles
// ──────────────────────────────────────────────

if (!function_exists('wp_enqueue_style')) {
    function wp_enqueue_style(
        string $handle,
        string $src = '',
        array $deps = [],
        ?string $ver = null,
        string $media = 'all',
    ): void {
        wp_stub_record('wp_enqueue_style', compact('handle', 'src', 'deps', 'ver', 'media'));
    }
}

if (!function_exists('wp_register_style')) {
    function wp_register_style(
        string $handle,
        string $src = '',
        array $deps = [],
        ?string $ver = null,
        string $media = 'all',
    ): bool {
        wp_stub_record('wp_register_style', compact('handle', 'src', 'deps', 'ver', 'media'));

        return true;
    }
}

if (!function_exists('wp_register_script_module')) {
    function wp_register_script_module(
        string $id,
        string $src = '',
        array $deps = [],
        string|bool|null $version = false,
        array $args = [],
    ): void {
        wp_stub_record('wp_register_script_module', compact('id', 'src', 'deps', 'version', 'args'));
    }
}

if (!function_exists('wp_register_script')) {
    function wp_register_script(
        string $handle,
        string $src = '',
        array $deps = [],
        ?string $ver = null,
        bool $inFooter = false,
    ): bool {
        wp_stub_record('wp_register_script', compact('handle', 'src', 'deps', 'ver', 'inFooter'));

        return true;
    }
}

if (!function_exists('wp_enqueue_script')) {
    function wp_enqueue_script(
        string $handle,
        string $src = '',
        array $deps = [],
        ?string $ver = null,
        bool $in_footer = false,
    ): void {
        wp_stub_record('wp_enqueue_script', compact('handle', 'src', 'deps', 'ver', 'in_footer'));
    }
}

if (!function_exists('wp_add_inline_script')) {
    function wp_add_inline_script(string $handle, string $data, string $position = 'after'): bool
    {
        wp_stub_record('wp_add_inline_script', compact('handle', 'data', 'position'));

        return true;
    }
}

if (!function_exists('wp_dequeue_style')) {
    function wp_dequeue_style(string $handle): void
    {
        wp_stub_record('wp_dequeue_style', compact('handle'));
    }
}

if (!function_exists('wp_dequeue_script')) {
    function wp_dequeue_script(string $handle): void
    {
        wp_stub_record('wp_dequeue_script', compact('handle'));
    }
}

// ──────────────────────────────────────────────
// Theme directories
// ──────────────────────────────────────────────

if (!function_exists('get_template_directory')) {
    function get_template_directory(): string
    {
        return $GLOBALS['wp_stub_template_directory'] ?? '/var/www/wp-content/themes/theme';
    }
}

if (!function_exists('get_template_directory_uri')) {
    function get_template_directory_uri(): string
    {
        return $GLOBALS['wp_stub_template_directory_uri'] ?? 'http://example.com/wp-content/themes/theme';
    }
}

if (!function_exists('get_theme_file_path')) {
    function get_theme_file_path(string $file = ''): string
    {
        $directory = $GLOBALS['wp_stub_template_directory'] ?? '/var/www/wp-content/themes/theme';

        return $file === '' ? $directory : $directory . '/' . ltrim($file, '/');
    }
}

if (!function_exists('get_theme_file_uri')) {
    function get_theme_file_uri(string $file = ''): string
    {
        $uri = $GLOBALS['wp_stub_template_directory_uri'] ?? 'http://example.com/wp-content/themes/theme';

        return $file === '' ? $uri : $uri . '/' . ltrim($file, '/');
    }
}

if (!function_exists('get_stylesheet')) {
    function get_stylesheet(): string
    {
        return $GLOBALS['wp_stub_stylesheet'] ?? 'theme';
    }
}

if (!function_exists('get_stylesheet_directory')) {
    function get_stylesheet_directory(): string
    {
        return $GLOBALS['wp_stub_stylesheet_directory'] ?? '/var/www/wp-content/themes/child-theme';
    }
}

if (!function_exists('get_stylesheet_directory_uri')) {
    function get_stylesheet_directory_uri(): string
    {
        return $GLOBALS['wp_stub_stylesheet_directory_uri'] ?? 'http://example.com/wp-content/themes/child-theme';
    }
}

// ──────────────────────────────────────────────
// Transients (Cache)
// ──────────────────────────────────────────────

if (!function_exists('get_transient')) {
    function get_transient(string $transient): mixed
    {
        wp_stub_record('get_transient', compact('transient'));

        return $GLOBALS['wp_stub_transients'][$transient] ?? false;
    }
}

if (!function_exists('set_transient')) {
    function set_transient(string $transient, mixed $value, int $expiration = 0): bool
    {
        wp_stub_record('set_transient', compact('transient', 'value', 'expiration'));

        // A test sets this to false to get the answer WordPress gives for an unchanged value.
        if (($GLOBALS['wp_stub_set_transient_result'] ?? true) === false) {
            return false;
        }

        $GLOBALS['wp_stub_transients'][$transient] = $value;

        return true;
    }
}

if (!function_exists('wp_using_ext_object_cache')) {
    function wp_using_ext_object_cache(?bool $using = null): bool
    {
        return $GLOBALS['wp_stub_ext_object_cache'] ?? false;
    }
}

if (!function_exists('delete_transient')) {
    function delete_transient(string $transient): bool
    {
        wp_stub_record('delete_transient', compact('transient'));

        if (!isset($GLOBALS['wp_stub_transients'][$transient])) {
            return false;
        }

        unset($GLOBALS['wp_stub_transients'][$transient]);

        return true;
    }
}

// ──────────────────────────────────────────────
// Logging
// ──────────────────────────────────────────────

if (!defined('WP_DEBUG_LOG')) {
    define('WP_DEBUG_LOG', false);
}

if (!defined('WP_DEBUG')) {
    define('WP_DEBUG', false);
}

// ──────────────────────────────────────────────
// Misc
// ──────────────────────────────────────────────

if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        return $GLOBALS['wp_stub_is_admin'] ?? false;
    }
}

if (!function_exists('status_header')) {
    function status_header(int $code, string $description = ''): void
    {
        $GLOBALS['wp_stub_status_headers'][] = compact('code', 'description');
        http_response_code($code);
    }
}

if (!function_exists('wp_get_current_user')) {
    function wp_get_current_user(): WP_User
    {
        return $GLOBALS['wp_stub_current_user'] ?? new WP_User();
    }
}

if (!function_exists('esc_html')) {
    function esc_html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_attr')) {
    function esc_attr(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field(string $str): string
    {
        return trim(strip_tags($str));
    }
}

if (!function_exists('sanitize_key')) {
    function sanitize_key(string $key): string
    {
        return preg_replace('/[^a-z0-9_\-]/', '', strtolower($key)) ?? '';
    }
}

if (!function_exists('absint')) {
    function absint(mixed $value): int
    {
        return abs((int) $value);
    }
}

// ──────────────────────────────────────────────
// Block bindings
// ──────────────────────────────────────────────

if (!function_exists('get_post_field')) {
    function get_post_field(string $field, int|WP_Post $post = 0, string $context = 'display'): string
    {
        $id = $post instanceof WP_Post ? $post->ID : $post;

        return (string) ($GLOBALS['wp_stub_post_fields'][$id][$field] ?? '');
    }
}

if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags(string $text, bool $removeBreaks = false): string
    {
        $text = (string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $text);
        $text = strip_tags($text);

        return trim($text);
    }
}

if (!function_exists('register_block_bindings_source')) {
    /**
     * @param array<string, mixed> $sourceProperties
     */
    function register_block_bindings_source(string $sourceName, array $sourceProperties): void
    {
        wp_stub_record('register_block_bindings_source', compact('sourceName', 'sourceProperties'));
    }
}

// ──────────────────────────────────────────────
// Icons API (WordPress 7.1)
// ──────────────────────────────────────────────

if (!function_exists('wp_register_icon_collection')) {
    /**
     * @param array<string, string> $args
     */
    function wp_register_icon_collection(string $slug, array $args): bool
    {
        wp_stub_record('wp_register_icon_collection', compact('slug', 'args'));

        return true;
    }
}

if (!function_exists('wp_register_icon')) {
    /**
     * @param array<string, string> $args
     */
    function wp_register_icon(string $icon_name, array $args): bool
    {
        wp_stub_record('wp_register_icon', compact('icon_name', 'args'));

        return true;
    }
}

if (!function_exists('wp_get_icon')) {
    /**
     * @param array<string, mixed> $args
     */
    function wp_get_icon(string $name, array $args = []): string
    {
        wp_stub_record('wp_get_icon', compact('name', 'args'));

        return $GLOBALS['wp_stub_icons'][$name] ?? '';
    }
}

// ──────────────────────────────────────────────
// Settings API
// ──────────────────────────────────────────────

if (!function_exists('register_setting')) {
    /**
     * @param array<string, mixed> $args
     */
    function register_setting(string $optionGroup, string $optionName, array $args = []): void
    {
        wp_stub_record('register_setting', compact('optionGroup', 'optionName', 'args'));
    }
}

if (!function_exists('add_menu_page')) {
    function add_menu_page(
        string $pageTitle,
        string $menuTitle,
        string $capability,
        string $menuSlug,
        ?callable $callback = null,
        string $icon = '',
        int|float|null $position = null,
    ): string {
        wp_stub_record('add_menu_page', compact(
            'pageTitle',
            'menuTitle',
            'capability',
            'menuSlug',
            'callback',
            'icon',
            'position',
        ));

        return 'toplevel_page_' . $menuSlug;
    }
}

if (!function_exists('add_submenu_page')) {
    function add_submenu_page(
        string $parentSlug,
        string $pageTitle,
        string $menuTitle,
        string $capability,
        string $menuSlug,
        ?callable $callback = null,
        int|float|null $position = null,
    ): string|false {
        wp_stub_record('add_submenu_page', compact(
            'parentSlug',
            'pageTitle',
            'menuTitle',
            'capability',
            'menuSlug',
            'callback',
            'position',
        ));

        return $parentSlug . '_page_' . $menuSlug;
    }
}

if (!function_exists('settings_fields')) {
    function settings_fields(string $optionGroup): void
    {
        wp_stub_record('settings_fields', compact('optionGroup'));

        echo '<input type="hidden" name="option_page" value="' . esc_attr($optionGroup) . '" />';
    }
}

if (!function_exists('add_settings_section')) {
    /**
     * @param array<string, mixed> $args
     */
    function add_settings_section(string $id, string $title, ?callable $callback, string $page, array $args = []): void
    {
        wp_stub_record('add_settings_section', compact('id', 'title', 'callback', 'page', 'args'));
    }
}

if (!function_exists('add_settings_field')) {
    /**
     * @param array<string, mixed> $args
     */
    function add_settings_field(
        string $id,
        string $title,
        callable $callback,
        string $page,
        string $section = 'default',
        array $args = [],
    ): void {
        wp_stub_record('add_settings_field', compact('id', 'title', 'callback', 'page', 'section', 'args'));
    }
}

if (!function_exists('do_settings_sections')) {
    /**
     * Print the fields added to the page as rows, as WordPress does.
     */
    function do_settings_sections(string $page): void
    {
        wp_stub_record('do_settings_sections', compact('page'));

        echo '<table class="form-table" role="presentation">';

        foreach (wp_stub_get_calls('add_settings_field') as $call) {
            if ($call['args']['page'] !== $page) {
                continue;
            }

            echo '<tr><th scope="row">' . $call['args']['title'] . '</th><td>';
            $call['args']['callback']();
            echo '</td></tr>';
        }

        echo '</table>';
    }
}

if (!function_exists('settings_errors')) {
    function settings_errors(): void
    {
        wp_stub_record('settings_errors', []);
    }
}

if (!function_exists('submit_button')) {
    function submit_button(?string $text = null): void
    {
        wp_stub_record('submit_button', compact('text'));

        echo '<button type="submit">' . esc_html($text ?? 'Save Changes') . '</button>';
    }
}

if (!function_exists('rest_sanitize_boolean')) {
    function rest_sanitize_boolean(mixed $value): bool
    {
        if (is_string($value)) {
            return !in_array(strtolower($value), ['', '0', 'false', 'off', 'no'], true);
        }

        return (bool) $value;
    }
}

// ──────────────────────────────────────────────
// Timber stubs for testing
// ──────────────────────────────────────────────

$GLOBALS['wp_stub_timber_posts'] = [];
$GLOBALS['wp_stub_timber_terms'] = [];

/**
 * Set a mock Timber post for testing.
 *
 * @param int $id Post ID
 * @param \Timber\Post|null $post Post object or null
 */
function wp_stub_set_timber_post(int $id, ?\Timber\Post $post): void
{
    $GLOBALS['wp_stub_timber_posts'][$id] = $post;
}

/**
 * Set a mock Timber term for testing.
 *
 * @param string $key Term key (e.g., "id:5:category")
 * @param \Timber\Term|null $term Term object or null
 */
function wp_stub_set_timber_term(string $key, ?\Timber\Term $term): void
{
    $GLOBALS['wp_stub_timber_terms'][$key] = $term;
}

if (!function_exists('get_body_class')) {
    /**
     * @return list<string>
     */
    function get_body_class(): array
    {
        return $GLOBALS['wp_stub_body_class'] ?? [];
    }
}

if (!function_exists('wp_title')) {
    function wp_title(string $sep = '&raquo;', bool $display = true, string $seplocation = ''): string
    {
        return $GLOBALS['wp_stub_wp_title'] ?? '';
    }
}

if (!function_exists('is_multisite')) {
    function is_multisite(): bool
    {
        return $GLOBALS['wp_stub_is_multisite'] ?? false;
    }
}

if (!function_exists('get_bloginfo')) {
    function get_bloginfo(string $show = '', string $filter = 'raw'): string
    {
        return match ($show) {
            'name' => $GLOBALS['wp_stub_bloginfo_name'] ?? 'Test Site',
            'description' => $GLOBALS['wp_stub_bloginfo_description'] ?? 'Just another WordPress site',
            'url', 'wpurl', 'siteurl' => $GLOBALS['wp_stub_bloginfo_url'] ?? 'http://example.com',
            'admin_email' => $GLOBALS['wp_stub_bloginfo_admin_email'] ?? 'admin@example.com',
            'charset' => 'UTF-8',
            'language' => 'en-US',
            'version' => '6.0',
            default => '',
        };
    }
}

if (!function_exists('current_time')) {
    function current_time(string $type, bool $gmt = false): string|int
    {
        return $GLOBALS['wp_stub_current_time'] ?? '2026-11-16 10:00:00';
    }
}

if (!function_exists('maybe_unserialize')) {
    function maybe_unserialize(mixed $data): mixed
    {
        if (!is_string($data)) {
            return $data;
        }

        $value = @unserialize(trim($data), ['allowed_classes' => false]);

        return $value === false && $data !== 'b:0;' ? $data : $value;
    }
}

if (!function_exists('rest_url')) {
    function rest_url(string $path = '', string $scheme = 'rest'): string
    {
        $url = ($GLOBALS['wp_stub_home_url'] ?? 'http://example.com') . '/wp-json/';

        return $url . ltrim($path, '/');
    }
}

if (!function_exists('wp_print_inline_script_tag')) {
    /**
     * @param array<string, string|bool> $attributes
     */
    function wp_print_inline_script_tag(string $data, array $attributes = []): void
    {
        wp_stub_record('wp_print_inline_script_tag', ['data' => $data, 'attributes' => $attributes]);

        $html = '';

        foreach ($attributes as $name => $value) {
            $html .= sprintf(' %s="%s"', $name, htmlspecialchars((string) $value, ENT_QUOTES));
        }

        echo sprintf("<script%s>%s</script>\n", $html, $data);
    }
}

if (!function_exists('home_url')) {
    function home_url(string $path = '', ?string $scheme = null): string
    {
        $url = $GLOBALS['wp_stub_home_url'] ?? 'http://example.com';

        return $path ? rtrim($url, '/') . '/' . ltrim($path, '/') : $url;
    }
}

if (!function_exists('site_url')) {
    function site_url(string $path = '', ?string $scheme = null): string
    {
        $url = $GLOBALS['wp_stub_site_url'] ?? 'http://example.com';

        return $path ? rtrim($url, '/') . '/' . ltrim($path, '/') : $url;
    }
}

if (!function_exists('content_url')) {
    function content_url(string $path = ''): string
    {
        $url = $GLOBALS['wp_stub_content_url'] ?? WP_CONTENT_URL;

        return $path ? rtrim($url, '/') . '/' . ltrim($path, '/') : $url;
    }
}

if (!function_exists('admin_url')) {
    function admin_url(string $path = '', string $scheme = 'admin'): string
    {
        // `/wp/wp-admin/`, as a Bedrock-style install has it — the layout the constants
        // above describe. A test asserting a redirect target reads this string, so it has
        // to be the one a real install would produce.
        $base = rtrim($GLOBALS['wp_stub_home_url'] ?? 'http://example.com', '/') . '/wp/wp-admin/';

        return $base . ltrim($path, '/');
    }
}

if (!function_exists('wp_json_encode')) {
    function wp_json_encode(mixed $data, int $flags = 0, int $depth = 512): string|false
    {
        return json_encode($data, $flags, $depth);
    }
}

if (!function_exists('get_option')) {
    function get_option(string $option, mixed $default = false): mixed
    {
        return $GLOBALS['wp_stub_options'][$option] ?? $default;
    }
}

if (!function_exists('get_site_option')) {
    function get_site_option(string $option, mixed $default = false): mixed
    {
        return $GLOBALS['wp_stub_site_options'][$option] ?? $default;
    }
}

if (!function_exists('get_plugins')) {
    /**
     * @return array<string, array<string, string>>
     */
    function get_plugins(string $plugin_folder = ''): array
    {
        return $GLOBALS['wp_stub_plugins'] ?? [];
    }
}

if (!function_exists('get_mu_plugins')) {
    /**
     * @return array<string, array<string, string>>
     */
    function get_mu_plugins(): array
    {
        return $GLOBALS['wp_stub_mu_plugins'] ?? [];
    }
}

if (!function_exists('update_option')) {
    function update_option(string $option, mixed $value, string|bool|null $autoload = null): bool
    {
        wp_stub_record('update_option', compact('option', 'value', 'autoload'));

        // As WordPress: update_option() runs sanitize_option(), so the sanitiser of register_setting() applies.
        $value = apply_filters("sanitize_option_{$option}", $value, $option, $value);

        // A failed database write: WordPress returns false and keeps the old value.
        if (in_array($option, $GLOBALS['wp_stub_failing_options'] ?? [], true)) {
            return false;
        }

        $GLOBALS['wp_stub_options'][$option] = $value;

        return true;
    }
}

if (!function_exists('wp_cache_get')) {
    function wp_cache_get(int|string $key, string $group = ''): mixed
    {
        return $GLOBALS['wp_stub_object_cache'][$group][$key] ?? false;
    }
}

if (!function_exists('wp_cache_set')) {
    function wp_cache_set(int|string $key, mixed $data, string $group = '', int $expire = 0): bool
    {
        wp_stub_record('wp_cache_set', compact('key', 'data', 'group'));
        $GLOBALS['wp_stub_object_cache'][$group][$key] = $data;

        return true;
    }
}

if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete(int|string $key, string $group = ''): bool
    {
        wp_stub_record('wp_cache_delete', compact('key', 'group'));
        unset($GLOBALS['wp_stub_object_cache'][$group][$key]);

        return true;
    }
}

if (!function_exists('delete_option')) {
    function delete_option(string $option): bool
    {
        wp_stub_record('delete_option', compact('option'));
        unset($GLOBALS['wp_stub_options'][$option]);

        return true;
    }
}

if (!function_exists('apply_filters')) {
    function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
    {
        wp_stub_record('apply_filters', compact('hook', 'value', 'args'));

        // Callbacks registered through add_filter() actually run, as they do in
        // WordPress. A stub that recorded the call and returned the value unchanged
        // could not test a filter seam at all — the code under test would look wired
        // up while nothing it offered was reachable.
        foreach ($GLOBALS['wp_stub_filters'][$hook] ?? [] as $callbacks) {
            foreach ($callbacks as $callback) {
                $value = $callback($value, ...$args);
            }
        }

        return $value;
    }
}

if (!function_exists('apply_filters_deprecated')) {
    function apply_filters_deprecated(string $hook, array $args, string $version, string $replacement = ''): mixed
    {
        wp_stub_record('apply_filters_deprecated', compact('hook', 'args', 'version', 'replacement'));

        return $args[0] ?? null;
    }
}

if (!function_exists('get_theme_support')) {
    function get_theme_support(string $feature): mixed
    {
        return $GLOBALS['wp_stub_theme_support'][$feature] ?? false;
    }
}

if (!function_exists('trailingslashit')) {
    function trailingslashit(string $value): string
    {
        return rtrim($value, '/\\') . '/';
    }
}

if (!function_exists('untrailingslashit')) {
    function untrailingslashit(string $value): string
    {
        return rtrim($value, '/\\');
    }
}

// ──────────────────────────────────────────────
// Attachments & Media
// ──────────────────────────────────────────────

if (!function_exists('wp_get_attachment_image_url')) {
    function wp_get_attachment_image_url(int $attachmentId, string $size = 'thumbnail'): string|false
    {
        wp_stub_record('wp_get_attachment_image_url', compact('attachmentId', 'size'));

        return $GLOBALS['wp_stub_attachments'][$attachmentId]['url'] ?? false;
    }
}

if (!function_exists('wp_get_attachment_url')) {
    function wp_get_attachment_url(int $attachmentId): string|false
    {
        wp_stub_record('wp_get_attachment_url', compact('attachmentId'));

        return $GLOBALS['wp_stub_attachments'][$attachmentId]['url'] ?? false;
    }
}

if (!function_exists('wp_get_original_image_url')) {
    /**
     * WordPress answers with the attachment URL when no `original_image` is
     * recorded, and so does the stub without an `original` entry.
     */
    function wp_get_original_image_url(int $attachmentId): string|false
    {
        wp_stub_record('wp_get_original_image_url', compact('attachmentId'));

        $attachment = $GLOBALS['wp_stub_attachments'][$attachmentId] ?? [];

        return $attachment['original'] ?? $attachment['url'] ?? false;
    }
}

if (!function_exists('wp_get_attachment_metadata')) {
    /**
     * @return array<string, mixed>|false
     */
    function wp_get_attachment_metadata(int $attachmentId): array|false
    {
        wp_stub_record('wp_get_attachment_metadata', compact('attachmentId'));

        return $GLOBALS['wp_stub_attachments'][$attachmentId]['meta'] ?? false;
    }
}

if (!function_exists('get_post_mime_type')) {
    function get_post_mime_type(int $post = 0): string|false
    {
        return $GLOBALS['wp_stub_attachments'][$post]['mime'] ?? false;
    }
}

if (!function_exists('wp_check_filetype')) {
    /**
     * The image types WordPress allows for upload by default. SVG is not one, so
     * WordPress, and this stub, answer `false` for it.
     *
     * @param array<string, string>|null $mimes
     * @return array{ext: string|false, type: string|false}
     */
    function wp_check_filetype(string $filename, ?array $mimes = null): array
    {
        $types = [
            'jpg|jpeg|jpe' => 'image/jpeg',
            'gif' => 'image/gif',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
        ];

        foreach ($mimes ?? $types as $extensions => $type) {
            if (preg_match('!\.(' . $extensions . ')$!i', $filename, $match) === 1) {
                return ['ext' => $match[1], 'type' => $type];
            }
        }

        return ['ext' => false, 'type' => false];
    }
}

if (!function_exists('get_post_meta')) {
    function get_post_meta(int $postId, string $key = '', bool $single = false): mixed
    {
        wp_stub_record('get_post_meta', compact('postId', 'key', 'single'));

        if ($key === '') {
            return $GLOBALS['wp_stub_post_meta'][$postId] ?? [];
        }

        $value = $GLOBALS['wp_stub_post_meta'][$postId][$key] ?? null;

        if ($single) {
            return $value ?? '';
        }

        return $value !== null ? [$value] : [];
    }
}

if (!function_exists('update_post_meta')) {
    function update_post_meta(int $postId, string $key, mixed $value): bool
    {
        wp_stub_record('update_post_meta', compact('postId', 'key', 'value'));

        // WordPress expects slashed data here: update_metadata() unslashes it.
        $GLOBALS['wp_stub_post_meta'][$postId][$key] = wp_unslash($value);

        return true;
    }
}

if (!function_exists('delete_post_meta')) {
    function delete_post_meta(int $postId, string $key, mixed $value = ''): bool
    {
        wp_stub_record('delete_post_meta', compact('postId', 'key', 'value'));

        unset($GLOBALS['wp_stub_post_meta'][$postId][$key]);

        return true;
    }
}

if (!function_exists('add_meta_box')) {
    function add_meta_box(
        string $id,
        string $title,
        callable $callback,
        string|array|null $screen = null,
        string $context = 'advanced',
        string $priority = 'default',
        ?array $callbackArgs = null,
    ): void {
        wp_stub_record('add_meta_box', compact('id', 'title', 'callback', 'screen', 'context', 'priority'));
    }
}

if (!function_exists('get_posts')) {
    /**
     * Answers with `$GLOBALS['wp_stub_get_posts']`, whatever the arguments, or with
     * what it returns for them when it is a closure.
     */
    function get_posts(array $args = []): array
    {
        wp_stub_record('get_posts', compact('args'));
        $posts = $GLOBALS['wp_stub_get_posts'] ?? [];

        return $posts instanceof Closure ? $posts($args) : $posts;
    }
}

if (!function_exists('wp_insert_post')) {
    /**
     * Answers with `$GLOBALS['wp_stub_insert_post']` when a test sets it (a WP_Error,
     * for example), with the ID of the post it updates, or with 100.
     */
    function wp_insert_post(array $postarr, bool $wp_error = false): int|WP_Error
    {
        wp_stub_record('wp_insert_post', compact('postarr', 'wp_error'));

        return $GLOBALS['wp_stub_insert_post'] ?? $postarr['ID'] ?? 100;
    }
}

if (!function_exists('wp_update_post')) {
    /**
     * Answers with the ID it updates, or with `$GLOBALS['wp_stub_insert_post']` when a test sets it.
     */
    function wp_update_post(array $postarr, bool $wp_error = false): int|WP_Error
    {
        wp_stub_record('wp_update_post', compact('postarr', 'wp_error'));

        return $GLOBALS['wp_stub_insert_post'] ?? $postarr['ID'] ?? 0;
    }
}

$GLOBALS['wp_stub_attachments'] = [];
$GLOBALS['wp_stub_post_meta'] = [];

// ──────────────────────────────────────────────
// Locale & i18n
// ──────────────────────────────────────────────

if (!function_exists('get_locale')) {
    function get_locale(): string
    {
        return $GLOBALS['wp_stub_locale'] ?? 'en_US';
    }
}

if (!function_exists('determine_locale')) {
    function determine_locale(): string
    {
        return get_locale();
    }
}

if (!function_exists('load_textdomain')) {
    function load_textdomain(string $domain, string $mofile, ?string $locale = null): bool
    {
        wp_stub_record('load_textdomain', compact('domain', 'mofile', 'locale'));

        return true;
    }
}

if (!function_exists('load_theme_textdomain')) {
    function load_theme_textdomain(string $domain, string|false $path = false): bool
    {
        wp_stub_record('load_theme_textdomain', compact('domain', 'path'));

        return true;
    }
}

if (!function_exists('number_format_i18n')) {
    function number_format_i18n(float $number, int $decimals = 0): string
    {
        return number_format($number, $decimals);
    }
}

if (!function_exists('__')) {
    function __(string $text, string $domain = 'default'): string
    {
        return $text;
    }
}

if (!function_exists('_e')) {
    function _e(string $text, string $domain = 'default'): void
    {
        echo $text;
    }
}

if (!function_exists('_x')) {
    function _x(string $text, string $context, string $domain = 'default'): string
    {
        return $text;
    }
}

if (!function_exists('_n')) {
    function _n(string $single, string $plural, int $number, string $domain = 'default'): string
    {
        return $number === 1 ? $single : $plural;
    }
}

if (!function_exists('esc_html__')) {
    function esc_html__(string $text, string $domain = 'default'): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_attr__')) {
    function esc_attr__(string $text, string $domain = 'default'): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}

if (!class_exists('WP_Theme')) {
    class WP_Theme
    {
        private array $data = [];

        public function __construct(string $theme_dir = '', string $theme_root = '')
        {
            $this->data = [
                'Name' => 'Test Theme',
                'Version' => '1.0.0',
                'ThemeURI' => 'http://example.com',
                'Description' => 'A test theme',
                'Author' => 'Test Author',
                'AuthorURI' => 'http://example.com',
                'TextDomain' => 'test-theme',
            ];
        }

        public function get(string $header): string
        {
            return $this->data[$header] ?? '';
        }

        public function get_stylesheet(): string
        {
            return 'test-theme';
        }

        public function get_template_directory_uri(): string
        {
            return 'http://example.com/wp-content/themes/test-theme';
        }

        public function parent(): ?WP_Theme
        {
            return null;
        }

        public function exists(): bool
        {
            return true;
        }
    }
}

if (!function_exists('wp_get_theme')) {
    function wp_get_theme(?string $stylesheet = null): WP_Theme
    {
        return new WP_Theme();
    }
}

if (!function_exists('wp_timezone')) {
    function wp_timezone(): DateTimeZone
    {
        return new DateTimeZone($GLOBALS['wp_stub_timezone'] ?? 'UTC');
    }
}

if (!function_exists('is_ssl')) {
    function is_ssl(): bool
    {
        return false;
    }
}

// ──────────────────────────────────────────────
// Action Scheduler stubs
// ──────────────────────────────────────────────

if (!function_exists('as_schedule_single_action')) {
    function as_schedule_single_action(
        int $timestamp,
        string $hook,
        array $args = [],
        string $group = '',
        bool $unique = false,
    ): int {
        wp_stub_record('as_schedule_single_action', compact('timestamp', 'hook', 'args', 'group', 'unique'));

        return random_int(1, 99999);
    }
}

if (!function_exists('as_schedule_recurring_action')) {
    function as_schedule_recurring_action(
        int $timestamp,
        int $intervalInSeconds,
        string $hook,
        array $args = [],
        string $group = '',
        bool $unique = false,
    ): int {
        wp_stub_record('as_schedule_recurring_action', compact(
            'timestamp',
            'intervalInSeconds',
            'hook',
            'args',
            'group',
            'unique',
        ));

        return random_int(1, 99999);
    }
}

if (!function_exists('as_has_scheduled_action')) {
    function as_has_scheduled_action(string $hook, ?array $args = null, string $group = ''): bool
    {
        wp_stub_record('as_has_scheduled_action', compact('hook', 'args', 'group'));

        return $GLOBALS['wp_stub_as_has_scheduled'][$hook] ?? false;
    }
}

if (!function_exists('as_get_scheduled_actions')) {
    /**
     * @param array<string, mixed> $args
     * @return array<int, object>
     */
    function as_get_scheduled_actions(array $args = [], string $return_format = 'OBJECT'): array
    {
        wp_stub_record('as_get_scheduled_actions', compact('args', 'return_format'));

        return $GLOBALS['wp_stub_as_scheduled_actions'][$args['hook'] ?? ''] ?? [];
    }
}

if (!function_exists('as_get_datetime_object')) {
    // Same as Action Scheduler's: every date it makes is in UTC.
    function as_get_datetime_object(mixed $date_string = null, string $timezone = 'UTC'): DateTime
    {
        if ($date_string instanceof DateTime) {
            return new ActionScheduler_DateTime($date_string->format('Y-m-d H:i:s'), new DateTimeZone($timezone));
        }

        if (is_numeric($date_string)) {
            return new ActionScheduler_DateTime('@' . $date_string, new DateTimeZone($timezone));
        }

        return new ActionScheduler_DateTime($date_string ?? 'now', new DateTimeZone($timezone));
    }
}

if (!class_exists('ActionScheduler', false)) {
    /**
     * The one Action Scheduler entry point Føhn calls outside the `as_*()` functions.
     */
    final class ActionScheduler
    {
        public static function is_initialized(?string $function_name = null): bool
        {
            return true;
        }

        public static function store(): object
        {
            return new class {
                public function save_action(ActionScheduler_Action $action): int
                {
                    wp_stub_record('ActionScheduler::store()->save_action', compact('action'));

                    return random_int(1, 99999);
                }
            };
        }
    }
}

if (!function_exists('as_unschedule_all_actions')) {
    function as_unschedule_all_actions(string $hook, ?array $args = null, string $group = ''): void
    {
        wp_stub_record('as_unschedule_all_actions', compact('hook', 'args', 'group'));
    }
}

if (!function_exists('wp_get_environment_type')) {
    function wp_get_environment_type(): string
    {
        return $GLOBALS['wp_stub_environment_type'] ?? 'production';
    }
}

// ──────────────────────────────────────────────
// Page cache: request context and purge targets
// ──────────────────────────────────────────────

/**
 * The template conditionals the page cache asks about, all off by default.
 *
 * A stub that answered `true` here would make every eligibility test pass for the
 * wrong reason, so the default is the state of an ordinary front-end page request.
 */
$GLOBALS['wp_stub_conditionals'] = [];

function wp_stub_set_conditional(string $name, bool $value): void
{
    $GLOBALS['wp_stub_conditionals'][$name] = $value;
}

function wp_stub_conditional(string $name): bool
{
    return $GLOBALS['wp_stub_conditionals'][$name] ?? false;
}

if (!function_exists('wp_doing_ajax')) {
    function wp_doing_ajax(): bool
    {
        return wp_stub_conditional('wp_doing_ajax');
    }
}

if (!function_exists('wp_doing_cron')) {
    function wp_doing_cron(): bool
    {
        return wp_stub_conditional('wp_doing_cron');
    }
}

/**
 * The scheduled-event queue, in core's own shape: `timestamp => hook => key => args`.
 *
 * The private function rather than `wp_get_ready_cron_jobs()`, because that one applies
 * core's gate and answers an empty array while `DISABLE_WP_CRON` is on — which on a
 * production site is always, and production verification still has to read the queue.
 */
if (!function_exists('_get_cron_array')) {
    function _get_cron_array(): array
    {
        return $GLOBALS['wp_stub_cron_events'] ?? [];
    }
}

/**
 * The next time a hook is queued for, read from the same queue `_get_cron_array()` answers.
 */
if (!function_exists('wp_next_scheduled')) {
    function wp_next_scheduled(string $hook, array $args = []): int|false
    {
        foreach ($GLOBALS['wp_stub_cron_events'] ?? [] as $timestamp => $hooks) {
            if (isset($hooks[$hook])) {
                return (int) $timestamp;
            }
        }

        return false;
    }
}

/**
 * Queue a recurring event, in core's shape, so `wp_next_scheduled()` then finds it.
 */
if (!function_exists('wp_schedule_event')) {
    function wp_schedule_event(int $timestamp, string $recurrence, string $hook, array $args = []): bool
    {
        wp_stub_record('wp_schedule_event', compact('timestamp', 'recurrence', 'hook', 'args'));

        $GLOBALS['wp_stub_cron_events'][$timestamp][$hook][md5(serialize($args))] = [
            'schedule' => $recurrence,
            'args' => $args,
        ];

        return true;
    }
}

if (!function_exists('is_feed')) {
    function is_feed(mixed $feeds = ''): bool
    {
        return wp_stub_conditional('is_feed');
    }
}

if (!function_exists('is_trackback')) {
    function is_trackback(): bool
    {
        return wp_stub_conditional('is_trackback');
    }
}

if (!function_exists('is_robots')) {
    function is_robots(): bool
    {
        return wp_stub_conditional('is_robots');
    }
}

if (!function_exists('is_favicon')) {
    function is_favicon(): bool
    {
        return wp_stub_conditional('is_favicon');
    }
}

if (!function_exists('is_embed')) {
    function is_embed(): bool
    {
        return wp_stub_conditional('is_embed');
    }
}

if (!function_exists('is_preview')) {
    function is_preview(): bool
    {
        return wp_stub_conditional('is_preview');
    }
}

if (!function_exists('is_customize_preview')) {
    function is_customize_preview(): bool
    {
        return wp_stub_conditional('is_customize_preview');
    }
}

if (!function_exists('post_password_required')) {
    function post_password_required(mixed $post = null): bool
    {
        return wp_stub_conditional('post_password_required');
    }
}

if (!function_exists('get_post')) {
    function get_post(mixed $post = null, string $output = 'OBJECT'): ?WP_Post
    {
        if ($post instanceof WP_Post) {
            return $post;
        }

        $id = (int) $post;

        // Called with nothing, WordPress answers with the global post — which is how an
        // edit screen hands the row it has already loaded to code that never named an id.
        // The admin-bar controls depend on that, so the stub has to have it.
        if ($id === 0) {
            return $GLOBALS['wp_stub_post'] ?? null;
        }

        return $GLOBALS['wp_stub_posts'][$id] ?? null;
    }
}

if (!function_exists('get_comment')) {
    function get_comment(mixed $comment = null, string $output = 'OBJECT'): ?object
    {
        return $GLOBALS['wp_stub_comments'][(int) $comment] ?? null;
    }
}

if (!function_exists('get_permalink')) {
    function get_permalink(mixed $post = 0, bool $leavename = false): string|false
    {
        $id = $post instanceof WP_Post ? $post->ID : (int) $post;
        $name = $post instanceof WP_Post ? $post->post_name : $GLOBALS['wp_stub_posts'][$id]->post_name ?? '';

        return $GLOBALS['wp_stub_permalinks'][$id] ?? home_url('/' . $name . '/');
    }
}

if (!function_exists('get_the_title')) {
    /**
     * The title of a WP_Post, or of the post `$GLOBALS['wp_stub_posts']` has for an ID.
     */
    function get_the_title(int|WP_Post $post = 0): string
    {
        $post = $post instanceof WP_Post ? $post : $GLOBALS['wp_stub_posts'][$post] ?? null;

        return $post?->post_title ?? '';
    }
}

if (!function_exists('get_post_status')) {
    function get_post_status(mixed $post = null): string|false
    {
        $id = $post instanceof WP_Post ? $post->ID : (int) $post;
        $stored = $GLOBALS['wp_stub_posts'][$id] ?? null;

        return $stored instanceof WP_Post ? $stored->post_status : 'publish';
    }
}

if (!function_exists('get_post_type_archive_link')) {
    function get_post_type_archive_link(string $postType): string|false
    {
        return $GLOBALS['wp_stub_archive_links'][$postType] ?? false;
    }
}

if (!function_exists('get_author_posts_url')) {
    function get_author_posts_url(int $authorId, string $authorNicename = ''): string
    {
        return home_url('/author/' . ($GLOBALS['wp_stub_author_slugs'][$authorId] ?? $authorId) . '/');
    }
}

if (!function_exists('get_month_link')) {
    function get_month_link(int $year, int $month): string
    {
        return home_url(sprintf('/%04d/%02d/', $year, $month));
    }
}

if (!function_exists('get_object_taxonomies')) {
    function get_object_taxonomies(mixed $object, string $output = 'names'): array
    {
        $type = is_string($object) ? $object : $object->post_type ?? 'post';
        $names = $GLOBALS['wp_stub_object_taxonomies'][$type] ?? [];

        if ($output !== 'objects') {
            return $names;
        }

        // Public, unless a test names it in $GLOBALS['wp_stub_private_taxonomies'].
        $objects = [];

        foreach ($names as $name) {
            $objects[$name] = new WP_Taxonomy(
                $name,
                !in_array($name, $GLOBALS['wp_stub_private_taxonomies'] ?? [], true),
            );
        }

        return $objects;
    }
}

if (!function_exists('wp_get_post_terms')) {
    function wp_get_post_terms(int $postId, mixed $taxonomy = 'post_tag', array $args = []): array
    {
        return $GLOBALS['wp_stub_post_terms'][$postId][(string) $taxonomy] ?? [];
    }
}

if (!function_exists('get_post_ancestors')) {
    function get_post_ancestors(mixed $post): array
    {
        $id = $post instanceof WP_Post ? $post->ID : (int) $post;

        return $GLOBALS['wp_stub_post_ancestors'][$id] ?? [];
    }
}

if (!function_exists('get_adjacent_post')) {
    function get_adjacent_post(
        bool $inSameTerm = false,
        string $excludedTerms = '',
        bool $previous = true,
        string $taxonomy = 'category',
    ): mixed {
        $id = $GLOBALS['post'] instanceof WP_Post ? $GLOBALS['post']->ID : 0;

        return $GLOBALS['wp_stub_adjacent_posts'][$id][$previous ? 'previous' : 'next'] ?? null;
    }
}

if (!function_exists('get_term_link')) {
    function get_term_link(mixed $term, string $taxonomy = ''): string|false
    {
        $slug = $term instanceof WP_Term ? $term->slug : (string) $term;
        $taxonomy = $term instanceof WP_Term && $term->taxonomy !== '' ? $term->taxonomy : $taxonomy;

        if ($slug === '') {
            return false;
        }

        return home_url('/' . ($taxonomy !== '' ? $taxonomy . '/' : '') . $slug . '/');
    }
}

$GLOBALS['wp_stub_posts'] = [];
$GLOBALS['wp_stub_comments'] = [];
$GLOBALS['wp_stub_permalinks'] = [];
$GLOBALS['wp_stub_archive_links'] = [];
$GLOBALS['wp_stub_author_slugs'] = [];
$GLOBALS['wp_stub_object_taxonomies'] = [];
$GLOBALS['wp_stub_post_terms'] = [];
$GLOBALS['wp_stub_post_ancestors'] = [];
$GLOBALS['wp_stub_adjacent_posts'] = [];

// ──────────────────────────────────────────────
// HTTP and sitemaps, for the page cache warmer
// ──────────────────────────────────────────────

if (!function_exists('wp_remote_get')) {
    function wp_remote_get(string $url, array $args = []): array|WP_Error
    {
        wp_stub_record('wp_remote_get', compact('url', 'args'));

        if ($GLOBALS['wp_stub_remote_error'] ?? false) {
            return new WP_Error('http_request_failed', 'stubbed failure');
        }

        // With bodies set, a URL that has none answers 404, like a sitemap that is not there.
        $bodies = $GLOBALS['wp_stub_remote_bodies'] ?? null;

        if (is_array($bodies) && !array_key_exists($url, $bodies)) {
            return ['response' => ['code' => 404], 'headers' => [], 'body' => ''];
        }

        return [
            'response' => ['code' => $GLOBALS['wp_stub_remote_status'] ?? 200],
            'headers' => array_change_key_case($GLOBALS['wp_stub_remote_headers'] ?? []),
            'body' => is_array($bodies) ? $bodies[$url] : '',
        ];
    }
}

if (!function_exists('wp_remote_retrieve_body')) {
    function wp_remote_retrieve_body(mixed $response): string
    {
        return is_array($response) ? (string) ($response['body'] ?? '') : '';
    }
}

if (!function_exists('get_num_queries')) {
    function get_num_queries(): int
    {
        return $GLOBALS['wp_stub_num_queries'] ?? 0;
    }
}

if (!function_exists('wp_remote_retrieve_header')) {
    function wp_remote_retrieve_header(mixed $response, string $header): array|string
    {
        return is_array($response) ? $response['headers'][strtolower($header)] ?? '' : '';
    }
}

if (!function_exists('wp_remote_retrieve_response_code')) {
    function wp_remote_retrieve_response_code(mixed $response): int|string
    {
        return is_array($response) ? $response['response']['code'] ?? 0 : 0;
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error(mixed $thing): bool
    {
        return $thing instanceof WP_Error;
    }
}

if (!function_exists('wp_get_sitemap_providers')) {
    function wp_get_sitemap_providers(): array
    {
        if (isset($GLOBALS['wp_stub_sitemap_providers'])) {
            return $GLOBALS['wp_stub_sitemap_providers'];
        }

        return [
            new class {
                public function get_sitemap_type_data(): array
                {
                    return [['name' => 'post', 'pages' => 1]];
                }

                public function get_url_list(int $page, string $type = ''): array
                {
                    return $GLOBALS['wp_stub_sitemap_urls'] ?? [];
                }
            },
        ];
    }
}

$GLOBALS['wp_stub_sitemap_urls'] = [];

$GLOBALS['wp_stub_as_has_scheduled'] = [];

// Default template state
$GLOBALS['wp_stub_template'] = 'index';
$GLOBALS['wp_stub_logged_in'] = false;
$GLOBALS['wp_stub_post_type'] = 'post';
$GLOBALS['wp_stub_queried_object'] = null;
$GLOBALS['wp_stub_query_vars'] = [];
$GLOBALS['wp_stub_is_admin'] = false;
$GLOBALS['wp_stub_user_can'] = [];
$GLOBALS['wp_stub_nav_menus'] = [];
$GLOBALS['wp_stub_locale'] = 'en_US';
$GLOBALS['wp_stub_environment_type'] = 'production';
$GLOBALS['wp_stub_post_fields'] = [];

if (!function_exists('wp_get_upload_dir')) {
    /**
     * @return array{basedir: string, baseurl: string}
     */
    function wp_get_upload_dir(): array
    {
        return [
            'basedir' => $GLOBALS['wp_stub_upload_basedir'] ?? '/tmp/uploads',
            'baseurl' => $GLOBALS['wp_stub_upload_baseurl'] ?? 'http://example.com/wp-content/uploads',
        ];
    }
}

// ──────────────────────────────────────────────
// Admin mutations: nonces, redirects and the admin bar
// ──────────────────────────────────────────────

if (!function_exists('wp_create_nonce')) {
    /**
     * A token that is only valid for the action string it was created with.
     *
     * The action goes *into* the token rather than being ignored, because that is the
     * property the cache handlers depend on: a nonce minted for "clear everything" must
     * not authorise "clear this post". A stub that returned one constant would make the
     * test for that pass whether or not the code checks anything.
     */
    function wp_create_nonce(string $action = '-1'): string
    {
        return 'nonce:' . $action;
    }
}

if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce(string $nonce, string $action = '-1'): int|false
    {
        return $nonce === wp_create_nonce($action) ? 1 : false;
    }
}

if (!function_exists('wp_nonce_field')) {
    function wp_nonce_field(
        string $action = '-1',
        string $name = '_wpnonce',
        bool $referer = true,
        bool $display = true,
    ): string {
        wp_stub_record('wp_nonce_field', compact('action', 'name', 'referer', 'display'));

        $field = sprintf(
            '<input type="hidden" name="%s" value="%s">',
            esc_attr($name),
            esc_attr(wp_create_nonce($action)),
        );

        if ($display) {
            echo $field;
        }

        return $field;
    }
}

if (!function_exists('wp_unslash')) {
    function wp_unslash(mixed $value): mixed
    {
        return is_string($value) ? stripslashes($value) : $value;
    }
}

if (!function_exists('wp_slash')) {
    function wp_slash(mixed $value): mixed
    {
        return is_string($value) ? addslashes($value) : $value;
    }
}

if (!function_exists('wp_get_referer')) {
    function wp_get_referer(): string|false
    {
        return $GLOBALS['wp_stub_referer'] ?? false;
    }
}

if (!function_exists('wp_validate_redirect')) {
    /**
     * Only a target on the site's own host survives.
     *
     * The real function compares the host against `allowed_redirect_hosts`; this compares
     * it against `home_url()`, which is the same rule for a single site. A relative target
     * is allowed, as WordPress allows it.
     */
    function wp_validate_redirect(string $location, string $default = ''): string
    {
        $location = trim($location);

        if ($location === '') {
            return $default;
        }

        $host = parse_url($location, PHP_URL_HOST);

        if (!is_string($host)) {
            return str_starts_with($location, '/') ? $location : $default;
        }

        return $host === parse_url(home_url('/'), PHP_URL_HOST) ? $location : $default;
    }
}

if (!function_exists('wp_safe_redirect')) {
    function wp_safe_redirect(string $location, int $status = 302, string|false $xRedirectBy = 'WordPress'): bool
    {
        wp_stub_record('wp_safe_redirect', compact('location', 'status'));

        return true;
    }
}

if (!function_exists('wp_die')) {
    /**
     * Records rather than exits, so a refusal can be asserted.
     *
     * The real function ends the request. A test that could not observe a refusal is a
     * test that cannot tell a handler which refuses from one which does nothing, and the
     * refusals are the behaviour worth proving here.
     *
     * @param array<string, mixed> $args
     */
    function wp_die(string $message = '', string $title = '', array $args = []): void
    {
        wp_stub_record('wp_die', compact('message', 'title', 'args'));
    }
}

if (!function_exists('is_post_publicly_viewable')) {
    function is_post_publicly_viewable(mixed $post = null): bool
    {
        $resolved = $post instanceof WP_Post ? $post : get_post($post);

        return $resolved instanceof WP_Post && $resolved->post_status === 'publish';
    }
}

if (!class_exists('WP_Screen')) {
    class WP_Screen
    {
        public function __construct(
            public string $base = '',
            public string $action = '',
            public bool $blockEditor = false,
        ) {}

        public function is_block_editor(): bool
        {
            return $this->blockEditor;
        }
    }
}

if (!function_exists('get_current_screen')) {
    function get_current_screen(): ?WP_Screen
    {
        return $GLOBALS['wp_stub_current_screen'] ?? null;
    }
}

if (!class_exists('WP_Admin_Bar')) {
    /**
     * Collects the nodes rather than rendering them.
     *
     * Keyed by id and kept in insertion order, which is what the assertions need: that a
     * node exists, which parent it hangs off, and — the one that matters — that no href
     * on it is a URL that would change anything if a browser followed it.
     */
    class WP_Admin_Bar
    {
        /** @var array<string, array<string, mixed>> */
        public array $nodes = [];

        /**
         * @param array<string, mixed> $node
         */
        public function add_node(array $node): void
        {
            $id = (string) ($node['id'] ?? '');

            $this->nodes[$id] = $node;
        }

        /**
         * @param array<string, mixed> $node
         */
        public function add_menu(array $node): void
        {
            $this->add_node($node);
        }
    }
}

// ──────────────────────────────────────────────
// Human-readable formatting
// ──────────────────────────────────────────────

if (!function_exists('size_format')) {
    function size_format(int|float|string $bytes, int $decimals = 0): string|false
    {
        $bytes = (float) $bytes;

        if ($bytes < 0) {
            return false;
        }

        foreach ([['GB', 1024 ** 3], ['MB', 1024 ** 2], ['KB', 1024]] as [$unit, $size]) {
            if ($bytes >= $size) {
                return number_format($bytes / $size, $decimals) . ' ' . $unit;
            }
        }

        return number_format($bytes, 0) . ' B';
    }
}

if (!function_exists('human_time_diff')) {
    function human_time_diff(int $from, int $to = 0): string
    {
        $seconds = abs(($to === 0 ? time() : $to) - $from);

        foreach ([['hour', 3600], ['min', 60]] as [$unit, $size]) {
            if ($seconds >= $size) {
                return intdiv($seconds, $size) . ' ' . $unit . 's';
            }
        }

        return $seconds . ' secs';
    }
}
