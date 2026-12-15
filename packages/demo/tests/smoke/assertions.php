<?php

declare(strict_types=1);

/**
 * Integration assertions, run inside a booted WordPress via `wp eval-file`.
 *
 * These cover the wiring that the unit suites cannot see: the unit tests run against
 * function stubs, so a discovery that never registers anything still passes them.
 * Every check here failed at some point against a real install.
 *
 * Exits non-zero on the first failure so CI stops with a readable message.
 */

use Demo\Logging\LevelLogger;
use Psr\Log\LoggerInterface;
use Studiometa\Foehn\Blocks\PrepublishChecks;
use Studiometa\Foehn\Config\DiscoveryConfig;
use Studiometa\Foehn\Config\ErrorsConfig;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Config\ImageConfig;
use Studiometa\Foehn\Config\TraceConfig;
use Studiometa\Foehn\Contracts\ImageTransformer;
use Studiometa\Foehn\Discovery;
use Studiometa\Foehn\Discovery\CliCommandDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;
use Studiometa\Foehn\Images\GlideTransformer;
use Studiometa\Foehn\Kernel;
use Studiometa\Foehn\Security\Salts;
use Studiometa\Foehn\Settings\Settings;

// `wp eval-file` runs this inside a function, so the results live in an object
// rather than in globals a top-level `global` statement would not reach.
$results = new class {
    public int $passed = 0;

    /** @var list<string> */
    public array $failures = [];

    public function same(string $label, mixed $expected, mixed $actual): void
    {
        if ($expected === $actual) {
            $this->passed++;

            return;
        }

        $this->failures[] = sprintf(
            "%s\n    expected: %s\n    actual:   %s",
            $label,
            var_export($expected, true),
            var_export($actual, true),
        );
    }

    public function true(string $label, bool $actual): void
    {
        $this->same($label, true, $actual);
    }

    /**
     * @param list<string> $expected
     * @param list<string> $actual
     */
    public function containsAll(string $label, array $expected, array $actual): void
    {
        $missing = array_values(array_diff($expected, $actual));

        $this->same($label . ($missing === [] ? '' : ' (missing: ' . implode(', ', $missing) . ')'), [], $missing);
    }
};

// ──────────────────────────────────────────────
// Kernel and config files
// ──────────────────────────────────────────────

$config = Kernel::get(FoehnConfig::class);

// The hooks the kernel runs are the ones theme/app/foehn.config.php names. Before
// config files were loaded this list was empty, and every security hook in the theme
// was silently inert.
$declared = require get_template_directory() . '/app/foehn.config.php';

// Compare the class names: the file gives new instances each time it is read.
$results->same('foehn.config.php is loaded (opt-in hooks)', $declared->hookClasses(), $config->hookClasses());

// An instance in `hooks` is the object that the container gives for its class, so its
// options apply.
$results->same(
    'a configured hook instance keeps its options',
    CleanHeadTags::EXTENDED,
    Kernel::get(CleanHeadTags::class)->tags,
);
$results->true(
    'CleanHeadTags::EXTENDED removes the resource hints',
    has_action('wp_head', 'wp_resource_hints') === false,
);

// In ddev and CI the environment is `local`, so foehn.local.config.php replaces the
// FoehnConfig of the shared file, and the `local` files of the errors and the traces
// turn the developer options on.
$results->true('foehn.local.config.php is the one loaded in local', $config->debug);
$results->true(
    'errors.local.config.php is the one loaded in local',
    Kernel::get(ErrorsConfig::class)->recordErrors === true,
);
$results->true(
    'trace.local.config.php is the one loaded in local',
    Kernel::get(TraceConfig::class)->traceRequests === true,
);

// The file of one environment changes its own config only: errors.config.php still
// turns the browser errors on in every environment, and discovery.config.php the cache.
$results->true('the browser errors are recorded', Kernel::get(ErrorsConfig::class)->recordsBrowserErrors());
$results->true(
    'discovery.config.php turns the discovery cache on',
    Kernel::get(DiscoveryConfig::class)->isCacheEnabled(),
);

$results->true('opt-in security hooks are applied', has_filter('xmlrpc_enabled') !== false);

// DisableFileEditor defines the constant on `init`, which has run by now.
$results->true('DisableFileEditor turns off the file editor', defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT);

// The config also names a driver, and naming one is the whole of the opt-in: with
// none, image_url() hands back the source URL and every page still renders — so
// nothing on the front end would look wrong if this silently reverted.
$results->same(
    'an image transformer is configured',
    GlideTransformer::class,
    Kernel::get(ImageConfig::class)->transformer,
);
$results->true('the container resolves it', Kernel::get(ImageTransformer::class) instanceof GlideTransformer);

// logger.config.php gives the logger of the demo, which writes the level and the context.
$results->true('logger.config.php sets the PSR-3 logger', Kernel::get(LoggerInterface::class) instanceof LevelLogger);

// ──────────────────────────────────────────────
// Vendor discovery: the framework's own classes
// ──────────────────────────────────────────────

$twig = new Timber\Loader()->get_twig();

// Registered by the framework's own #[AsTwigExtension] classes, which live in
// vendor/ and were never scanned. The templates use both toolkit and section helpers.
$results->containsAll(
    'framework Twig functions are registered',
    [
        'html_attributes',
        'html_classes',
        'html_styles',
        'foehn_section',
        'foehn_section_url',
        'wp_interactive',
        'wp_context',
        'video_embed',
    ],
    array_map(static fn(Twig\TwigFunction $function): string => $function->getName(), $twig->getFunctions()),
);

// The theme's own #[AsTwigExtension], found in theme/app like any other class.
$results->containsAll('the theme Twig filter is registered', ['plural'], array_map(
    static fn(Twig\TwigFilter $filter): string => $filter->getName(),
    $twig->getFilters(),
));

// Nothing lists the discovery classes any more: each is found because it
// implements Discovery inside a scanned location. A location that stops being
// scanned — or a cache entry restored without them — leaves the framework
// registering nothing at all, and every unit test still passes.
$results->containsAll(
    'every framework discovery is found by scanning',
    [
        Discovery\AdminListDiscovery::class,
        Discovery\BlockCategoryDiscovery::class,
        Discovery\BlockDiscovery::class,
        Discovery\BlockPatternDiscovery::class,
        Discovery\BlockStyleDiscovery::class,
        Discovery\BlockVariationDiscovery::class,
        Discovery\CliCommandDiscovery::class,
        Discovery\ContextProviderDiscovery::class,
        Discovery\CronDiscovery::class,
        Discovery\HookDiscovery::class,
        Discovery\ImageSizeDiscovery::class,
        Discovery\JobDiscovery::class,
        Discovery\MenuDiscovery::class,
        Discovery\PostTypeDiscovery::class,
        Discovery\RestRouteDiscovery::class,
        Discovery\ShortcodeDiscovery::class,
        Discovery\TaxonomyDiscovery::class,
        Discovery\TemplateControllerDiscovery::class,
        Discovery\TimberModelDiscovery::class,
        Discovery\TwigExtensionDiscovery::class,
    ],
    array_keys(Kernel::get(DiscoveryRunner::class)->getDiscoveries()),
);

// studiometa/foehn-acf runs on the free ACF plugin: a field group and its fragments
// need no Pro feature, so this path runs in CI like every other.
$results->true('ACF is active', function_exists('acf_get_field_group'));
$results->true(
    'the #[AsAcfFieldGroup] on projects is registered with ACF',
    function_exists('acf_get_field_group') && is_array(acf_get_field_group('group_project_press')),
);
$results->true(
    'the ButtonLinkBuilder fragment adds its link field inside the group',
    function_exists('acf_get_field') && is_array(acf_get_field('field_project_press_press_link_link')),
);
// The flexible content field of pages needs ACF Pro to show in the editor, but its
// field group registers on the free plugin: AcfLayouts::of() built its layouts.
$results->true(
    'the #[AsAcfFieldGroup] with the page sections is registered with ACF',
    function_exists('acf_get_field_group') && is_array(acf_get_field_group('group_page_sections')),
);

// The framework's #[AsCliCommand] classes live in the same vendor package. WP-CLI
// defers command registration, so its command tree cannot be read from inside
// `wp eval-file`; what the discovery found is the readable half, and run.sh
// invokes a real command for the other half.
$commands = Kernel::get(DiscoveryRunner::class)->getDiscoveries()[CliCommandDiscovery::class];

$results->containsAll(
    'framework CLI commands are discovered under wp foehn',
    ['foehn make:block', 'foehn make:post-type', 'foehn discovery:generate', 'foehn discovery:clear'],
    array_map($commands->commandName(...), iterator_to_array($commands->getItems())),
);

// Command stubs carry real attributes and are marked #[SkipDiscovery]. If the
// scanner ignores that attribute, scanning vendor/ registers junk post types.
$results->same(
    'command stubs are not discovered',
    [],
    array_values(array_filter(
        array_keys(get_post_types()),
        static fn(string $type): bool => str_contains($type, 'dummy') || str_contains($type, 'stub'),
    )),
);

// ──────────────────────────────────────────────
// Security keys
// ──────────────────────────────────────────────

// A site whose keys are guessable is a site whose login cookies can be forged. The
// installer generates them; before it did, every install ran on
// 'change-me-AUTH_KEY-' . md5(__DIR__), derived from a predictable path.
$results->same(
    'no security key is a placeholder',
    [],
    array_values(array_filter(
        Salts::NAMES,
        static fn(string $name): bool => (
            !defined($name) || str_starts_with((string) constant($name), Salts::PLACEHOLDER_PREFIX)
        ),
    )),
);

// ──────────────────────────────────────────────
// App discovery: the demo theme's own classes
// ──────────────────────────────────────────────

$results->containsAll('demo post types are registered', ['project', 'testimonial'], array_keys(get_post_types()));

$results->containsAll(
    'demo taxonomies are registered',
    ['project_category', 'project_tag'],
    array_keys(get_taxonomies()),
);

$results->containsAll(
    'demo blocks are registered',
    [
        'theme/section',
        'theme/callout',
        'theme/hero',
        'theme/contact-sheet',
        'theme/related-projects',
        'theme/press-kit',
        'theme/facts',
        'theme/fact',
        'theme/faq',
        'theme/faq-question',
        'theme/photo-licence',
    ],
    array_keys(WP_Block_Type_Registry::get_instance()->get_all_registered()),
);

$blockTypes = WP_Block_Type_Registry::get_instance();

// `parent` keeps a fact out of the inserter everywhere but inside a facts block.
$results->same(
    'a fact goes in a facts block only',
    ['theme/facts'],
    $blockTypes->get_registered('theme/fact')?->parent,
);

$results->same(
    'a FAQ question goes in a FAQ block only',
    ['theme/faq'],
    $blockTypes->get_registered('theme/faq-question')?->parent,
);

$results->true(
    'the contact sheet declares interactivity support',
    ($blockTypes->get_registered('theme/contact-sheet')?->supports['interactivity'] ?? false) === true,
);

// `blockHooks` reaches the block type, where the Block Hooks API reads it.
$results->same(
    'the photo licence is hooked after each contact sheet',
    ['theme/contact-sheet' => 'after'],
    $blockTypes->get_registered('theme/photo-licence')?->block_hooks,
);

// Demo\Blocks\FieldNote declares a style and a variation of a core block.
$results->true('the field note block style is registered on the core group block', WP_Block_Styles_Registry::get_instance()->is_registered(
    'core/group',
    'field-note',
));

$results->true('the field note block variation is a variation of the core group block', in_array(
    'field-note',
    array_column($blockTypes->get_registered('core/group')?->get_variations() ?? [], 'name'),
    true,
));

$results->same(
    'the contact sheet loads its own view script module',
    ['theme/contact-sheet/view'],
    $blockTypes->get_registered('theme/contact-sheet')?->view_script_module_ids,
);

// A pattern is rendered from its Twig template when it is registered, so a template
// that fails to render is a pattern that is not there.
$commission = WP_Block_Patterns_Registry::get_instance()->get_registered('theme/commission');

$results->true(
    'the block pattern is registered, as block markup from its Twig template',
    is_array($commission) && str_starts_with(trim($commission['content']), '<!-- wp:theme/section'),
);

// The unit tests run the filter against a stub. This reads the list the editor
// gets from WordPress itself: the demo's `layout` goes first, and core keeps its
// own `theme` category, which the demo does not declare.
$blockCategories = get_block_categories(new WP_Block_Editor_Context());

$results->same(
    'the demo block category leads the inserter',
    ['slug' => 'layout', 'title' => 'Layout', 'icon' => 'layout'],
    $blockCategories[0] ?? null,
);

$results->same(
    'every block category slug is registered once',
    array_values(array_unique(array_column($blockCategories, 'slug'))),
    array_column($blockCategories, 'slug'),
);

// `allowed-blocks.config.php`: the editor of a post gets the list of its post type,
// with `theme/*` expanded to the registered demo blocks. A page has no list.
$allowedBlocks = static function (string $postType): array|bool {
    $post = get_posts(['post_type' => $postType, 'numberposts' => 1, 'post_status' => 'any'])[0] ?? null;

    return $post instanceof WP_Post ? get_allowed_block_types(new WP_Block_Editor_Context(['post' => $post])) : false;
};

$results->same('a testimonial offers paragraphs only', ['core/paragraph'], $allowedBlocks('testimonial'));

$results->containsAll(
    'a project offers the demo blocks through the theme/* pattern',
    ['core/paragraph', 'core/group', 'theme/section', 'theme/contact-sheet', 'theme/facts'],
    (array) $allowedBlocks('project'),
);

$results->true('a page offers all the blocks', $allowedBlocks('page') === true);

$results->containsAll(
    'demo menus are registered',
    ['header', 'footer', 'legal'],
    array_keys(get_registered_nav_menus()),
);

// #[AsAdminColumn] and #[AsAdminFilter] on Project. WP-CLI is not the admin, so the
// list table hooks are not added here: this asserts what the discovery found. The
// framework smoke suite runs the real list table.
$projectListTables = array_values(array_filter(
    Kernel::get(DiscoveryRunner::class)->getDiscoveries()[Discovery\AdminListDiscovery::class]->tables(),
    static fn(Studiometa\Foehn\Admin\PostListTable $table): bool => $table->postType === 'project',
));
$results->same(
    'the project list has the admin columns and filters',
    [['year', 'client', 'photographs'], ['capture_format', 'has_film']],
    $projectListTables === []
        ? []
        : [
            array_map(static fn($column): string => $column->key, $projectListTables[0]->columns),
            array_map(static fn($filter): string => $filter->key, $projectListTables[0]->filters),
        ],
);

// A meta key registered against every post type instead of one is the mistake
// #[AsPostMeta] exists to prevent, so the subtype is what is asserted rather
// than the key alone.
$results->containsAll(
    'demo post meta is registered against its post type',
    [
        'client',
        'year',
        'location',
        'camera',
        'capture_format',
        'film',
        'credits',
        'prints',
        'prints_email',
        'prints_phone',
    ],
    array_keys(get_registered_meta_keys('post', 'project')),
);

// The keys with a control get a field in the "Fields" meta box of the edit screen.
// add_meta_box() is in the admin includes, and the box is only added for a user who
// can edit its fields — WP-CLI runs with none, so this asks as an administrator.
require_once ABSPATH . 'wp-admin/includes/template.php';
wp_set_current_user(1);
$projectId = (int) (get_posts(['post_type' => 'project', 'name' => 'corridors', 'fields' => 'ids'])[0] ?? 0);
do_action('add_meta_boxes_project', get_post($projectId));
$metaBox =
    $GLOBALS['wp_meta_boxes']['project']['advanced']['default'][Studiometa\Foehn\PostTypes\PostMetaBox::ID] ?? null;
$results->true('a project has the Fields meta box', is_array($metaBox));

// Drawn as the edit screen draws it, with the values ProjectSeeder saved.
ob_start();
if (is_array($metaBox)) {
    call_user_func($metaBox['callback'], get_post($projectId));
}
$metaBoxForm = (string) ob_get_clean();
wp_set_current_user(0);

$results->true(
    'the Fields meta box selects the saved option of the format select',
    str_contains($metaBoxForm, '<select id="foehn_meta[capture_format]" name="foehn_meta[capture_format]"')
    && str_contains($metaBoxForm, '<option value="medium" selected="selected">Medium format film</option>'),
);
$results->true(
    'the Fields meta box draws the email, url and tel inputs',
    str_contains($metaBoxForm, '<input type="email" id="foehn_meta[prints_email]"')
    && str_contains($metaBoxForm, '<input type="url" id="foehn_meta[film]"')
    && str_contains(
        $metaBoxForm,
        '<input type="tel" id="foehn_meta[prints_phone]" name="foehn_meta[prints_phone]" value="+33 3 88 00 00 01"',
    ),
);
$results->true('the Fields meta box checks the checkbox the seeder saved as 1', str_contains(
    $metaBoxForm,
    'name="foehn_meta[prints]" value="1" checked="checked"',
));
$results->true(
    'the Fields meta box puts the credits in a textarea',
    (bool) preg_match('~<textarea id="foehn_meta\[credits\]"[^>]*>Prints: Atelier Lumière~', $metaBoxForm),
);
$results->true(
    'the Fields meta box draws no field for the camera, which a block binding edits',
    $metaBoxForm !== '' && !str_contains($metaBoxForm, 'foehn_meta[camera]'),
);

$results->containsAll(
    'testimonial meta is registered against its post type',
    ['author_name', 'author_role', 'company', 'rating'],
    array_keys(get_registered_meta_keys('post', 'testimonial')),
);

$results->same(
    'the testimonial rating is an integer meta',
    'integer',
    get_registered_meta_keys('post', 'testimonial')['rating']['type'] ?? null,
);

// The point of registering it: without show_in_rest the key is invisible to the
// block editor and cannot be bound through core/post-meta.
$results->true(
    'demo post meta is exposed to REST',
    (get_registered_meta_keys('post', 'project')['client']['show_in_rest'] ?? false) !== false,
);

// #[AsTimberModel] maps a type the theme does not register: every attachment Timber
// builds is a Photograph, with the credit the templates print.
$photographId = (int) (
    get_posts([
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'meta_key' => 'unsplash_id',
        'posts_per_page' => 1,
        'fields' => 'ids',
    ])[0] ?? 0
);
$photograph = Timber\Timber::get_post($photographId);

$results->true('an attachment is built as the Photograph model', $photograph instanceof Demo\Models\Photograph);
$results->true(
    'a photograph carries its credit',
    $photograph instanceof Demo\Models\Photograph && $photograph->credit()?->title !== null,
);

// ──────────────────────────────────────────────
// Settings
// ──────────────────────────────────────────────

// register_setting() is what makes options.php accept a save at all: a setting
// registered under the wrong group, or not registered, is silently discarded
// and the page looks like it simply did not work.
$registered = get_registered_settings();

$results->containsAll(
    'demo settings are registered',
    ['demo_contact_email', 'demo_show_banner', 'demo_banner_text', 'demo_posts_per_archive'],
    array_keys($registered),
);

// The group is what options.php checks a save against. With Polylang, the page of
// each other language has its own group, which saves the translation of a
// translatable setting: demo_banner_text_fr in theme-settings_fr.
$groups = $GLOBALS['new_allowed_options'] ?? [];

$results->true('demo settings are grouped under the page slug', in_array(
    'demo_show_banner',
    $groups['theme-settings'] ?? [],
    true,
));

$results->true(
    'the French page saves the French banner text',
    in_array('demo_banner_text_fr', $groups['theme-settings_fr'] ?? [], true)
    && !in_array('demo_banner_text', $groups['theme-settings_fr'] ?? [], true),
);

// The declared default, which get_option() alone does not answer with until the
// option has been saved once.
$results->same('a declared default is readable before any save', 3, Settings::get('demo_posts_per_archive'));

// A sanitizer named as a method of the page class is that method: a page size the
// archive does not offer is refused on save, not stored.
$results->same(
    'a page size outside the list is refused on save',
    3,
    apply_filters('sanitize_option_demo_posts_per_archive', '999', 'demo_posts_per_archive', '999'),
);

// Settings are configuration, sometimes credentials. Exposure is opt-in, which
// is the opposite of what #[AsPostMeta] does.
$results->same(
    'demo settings are not exposed through REST',
    [],
    array_values(array_filter(
        ['demo_contact_email', 'demo_show_banner', 'demo_banner_text', 'demo_posts_per_archive'],
        static fn(string $name): bool => ($registered[$name]['show_in_rest'] ?? false) !== false,
    )),
);

// The menu entry is the other half of a settings page, and it is registered on
// `admin_menu`, which neither a front-end request nor this file ever reaches on
// its own. WP-CLI also runs with no user, and add_submenu_page() refuses a page
// the current user cannot see — so this asks as an administrator.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
// add_settings_field() and do_settings_sections(), which the admin loads before
// `admin_menu`.
require_once ABSPATH . 'wp-admin/includes/template.php';

wp_set_current_user(1);

$GLOBALS['menu'] = [];
$GLOBALS['submenu'] = [];

do_action('admin_menu');

$results->true('the settings page is added under Appearance', in_array(
    'theme-settings',
    array_column($GLOBALS['submenu']['themes.php'] ?? [], 2),
    true,
));

// Føhn draws the form with add_settings_field(), and do_settings_sections() is
// what the page prints. Drawing it here is the only way to know the fields reach
// WordPress's own table — the unit suite draws through stubs.
// The value is filtered, not saved: a save would empty the page cache.
$bannerText = static fn(): string => 'A "demo" site';
add_filter('pre_option_demo_banner_text', $bannerText);

ob_start();
do_settings_sections('theme-settings');
$settingsForm = (string) ob_get_clean();

remove_filter('pre_option_demo_banner_text', $bannerText);

$results->true(
    'the settings form draws a native field for each setting',
    str_contains($settingsForm, '<input type="email" id="demo_contact_email" name="demo_contact_email"')
    && str_contains($settingsForm, '<select id="demo_posts_per_archive" name="demo_posts_per_archive">')
    && str_contains($settingsForm, '<label for="demo_banner_text">Banner text</label>'),
);

// A quote in the banner text that reached the attribute raw would end it, and the
// next save would store the text cut at the quote.
$results->true('the settings form escapes a quote in a text value', str_contains(
    $settingsForm,
    'value="A &quot;demo&quot; site"',
));

// A Customizer section registers its settings on `init`, as a settings page does,
// under the section id. Its controls are added on `customize_register`, which only
// the Customizer fires: firing it here with a real manager is the only way to know
// the section, the settings and the controls reach WordPress's own classes.
$results->true('Customizer settings are grouped under the section id', in_array(
    'demo_studio_address',
    $groups['demo_studio'] ?? [],
    true,
));

require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';

$customizer = new WP_Customize_Manager();
do_action('customize_register', $customizer);

$results->true('the Studio section is added to the Customizer', $customizer->get_section('demo_studio') !== null);
$results->same(
    'a Customizer control has the type of its setting',
    'textarea',
    $customizer->get_control('demo_studio_address')?->type,
);
$results->same(
    'a field for an existing section goes in that section',
    'title_tagline',
    $customizer->get_control('demo_signature')?->section,
);
$results->same(
    'a Customizer setting is stored as an option',
    'option',
    $customizer->get_setting('demo_instagram')?->type,
);

// CleanImageSizes: of the core sizes, WordPress writes only the thumbnail on upload.
$imageSizes = get_intermediate_image_sizes();

$results->true(
    'the thumbnail is the only core image size written on upload',
    in_array('thumbnail', $imageSizes, true)
    && array_intersect(['medium', 'medium_large', 'large'], $imageSizes) === [],
);

// ──────────────────────────────────────────────
// Block bindings
// ──────────────────────────────────────────────

// A source WordPress does not know about is not a source: a block bound to it
// renders with whatever the author typed, and says nothing about why.
$results->true(
    'the theme block binding source is registered',
    WP_Block_Bindings_Registry::get_instance()->is_registered('theme/reading-time'),
);

// The value is computed when a bound block renders, through the class the
// container builds. Rendering the markup is the only way to see all of that
// happen at once — and it needs a post in scope, because render_block() takes
// the `postId` context a source asks for from the global post and nowhere else.
$posts = get_posts(['numberposts' => 1, 'post_status' => 'publish']);

if ($posts !== []) {
    $GLOBALS['post'] = $posts[0];

    setup_postdata($posts[0]);
}

$results->true(
    'a bound block renders the computed value',
    $posts !== []
    && str_contains(
        do_blocks(
            '<!-- wp:paragraph {"metadata":{"bindings":{"content":'
            . '{"source":"theme/reading-time"}}}} --><p>unbound</p><!-- /wp:paragraph -->',
        ),
        'read',
    ),
);

wp_reset_postdata();

// Declared meta needs no source of its own: core/post-meta binds it already,
// which is the point the guide leads with.
$results->true(
    'core/post-meta is there for declared meta, with no source of our own',
    WP_Block_Bindings_Registry::get_instance()->is_registered('core/post-meta'),
);

// ──────────────────────────────────────────────
// Object storage for uploads
// ──────────────────────────────────────────────

// Passed by run.sh, which imports the fixture. Nothing here is provable against the
// WordPress stubs: the unit suite has no bucket, and a filter that rewrites no URL
// at all still passes it.
$attachmentId = isset($args[0]) ? (int) $args[0] : 0;

$results->true('run.sh imported the uploads fixture', $attachmentId > 0);

if ($attachmentId > 0) {
    // Same origin as the site, not the bucket's: S3_UPLOADS_DISABLE_REPLACE_UPLOAD_URL
    // stops the plugin rewriting URLs, and .ddev/nginx/uploads-proxy.conf maps
    // /wp-content/uploads/ to the bucket instead. A URL carrying a bucket hostname
    // here means the constant stopped being defined.
    $uploadsBase = home_url('/wp-content/uploads/');

    $results->true('the attachment URL is served from the site itself', str_starts_with(
        wp_get_attachment_url($attachmentId),
        $uploadsBase,
    ));

    // A sub-size builds its URL from the uploads base rather than from the filter
    // above, which is why it gets asked separately.
    $results->true('a generated size is served from the site itself', str_starts_with(
        (string) wp_get_attachment_image_url($attachmentId, 'card'),
        $uploadsBase,
    ));

    // #[AsImageSize] on CardImageSize registers `card` at 800x600, so its presence is
    // what proves a Føhn-declared size offloads like any other — the sub-sizes are
    // written through the stream wrapper as they are generated. CleanImageSizes keeps
    // the thumbnail as the only core size: Glide sizes the plates from the original.
    $metadata = wp_get_attachment_metadata($attachmentId);
    $keys = array_keys($metadata['sizes'] ?? []);

    $results->containsAll('the declared image sizes were generated', ['thumbnail', 'card'], $keys);
    $results->same(
        'no other core size was generated',
        [],
        array_values(array_intersect(['medium', 'medium_large', 'large'], $keys)),
    );

    $s3 = S3_Uploads\Plugin::get_instance()->s3();
    $listing = $s3->listObjectsV2(['Bucket' => S3_UPLOADS_BUCKET, 'Prefix' => 'uploads/']);

    $objects = [];

    foreach ($listing['Contents'] ?? [] as $object) {
        $objects[] = basename((string) $object['Key']);
    }

    $expected = [basename((string) get_post_meta($attachmentId, '_wp_attached_file', true))];

    foreach ($metadata['sizes'] ?? [] as $size) {
        $expected[] = $size['file'];
    }

    $results->containsAll('the original and every sub-size are in the bucket', $expected, $objects);

    // The reason the feature exists. A deploy replaces the container; anything still
    // on its disk goes with it.
    //
    // Asked of this attachment's own files rather than of the whole uploads
    // directory, which would also fail on anything left there by an earlier run with
    // the plugin off — a true statement about the directory and a confusing one
    // about the feature.
    $directory = dirname((string) get_post_meta($attachmentId, '_wp_attached_file', true));
    $stillLocal = [];

    foreach ($expected as $file) {
        if (file_exists(WP_CONTENT_DIR . '/uploads/' . $directory . '/' . $file)) {
            $stillLocal[] = $file;
        }
    }

    $results->same('none of its files were left on local disk', [], $stillLocal);
}

// ──────────────────────────────────────────────
// Filtering the projects archive
//
// The filter form emits nothing WordPress does not already parse, and that claim is
// only worth anything against a real WP_Query. Both spellings a browser can produce
// are checked, because a checkbox group posts one and a hand-written link the other.
// ──────────────────────────────────────────────

$series = get_terms(['taxonomy' => 'project_category', 'hide_empty' => true, 'fields' => 'slugs']);

if (is_array($series) && count($series) >= 2) {
    [$first, $second] = $series;

    $filtered = static function (mixed $value) use ($first): array {
        // Exactly what WordPress receives from the URL: the taxonomy's own query var,
        // no hook and no custom parameter in sight.
        $query = new WP_Query([
            'post_type' => 'project',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'project_category' => $value,
        ]);

        return $query->posts;
    };

    $one = $filtered($first);

    $results->true('filtering by one series returns something', $one !== []);

    // The array form is what `project_category[]` checkboxes post, and the comma form
    // is what a link carries. WP_Query sorts and joins both before parsing, so they
    // are the same query — this asserts it rather than trusting it.
    //
    // Sorted before comparing: both fixture posts share a date, the query orders by
    // date, and MySQL returns ties in whatever order it likes — same set, unordered.
    $sortedIds = static function (array $ids): array {
        sort($ids);

        return $ids;
    };

    $results->same(
        'the checkbox and the comma spellings are one query',
        $sortedIds($filtered([$first, $second])),
        $sortedIds($filtered($first . ',' . $second)),
    );

    $both = $filtered([$first, $second]);

    $results->true('filtering by two series returns at least as many', count($both) >= count($one));

    // A slug nobody registered must return nothing rather than everything: a filter
    // that silently ignores what it does not understand is a filter that shows the
    // unfiltered archive while claiming otherwise.
    $results->same('an unknown series returns nothing', [], $filtered('not-a-series'));
}

// ──────────────────────────────────────────────
// Facet counts
//
// The claim worth testing against a real database is the disjunctive one: a facet is
// counted with its own filter lifted, so picking one series does not make every other
// series report zero. A unit test proves the vars are right; only this proves the
// counts are.
// ──────────────────────────────────────────────

$facets = new Studiometa\Foehn\Query\Facets();

$unfiltered = new WP_Query(['post_type' => 'project', 'posts_per_page' => 3]);
$options = $facets->for('project_category', $unfiltered);

$results->true('every series is offered as an option', count($options) >= 2);

$counted = array_sum(array_map(static fn(object $o): int => (int) $o->count, $options));

// Each project carries exactly one series in this fixture, so the counts add up to the
// number of projects — and to more than the three on the page, which is the other half
// of the claim: options come from the whole filtered set, not the current page.
$published = new WP_Query(['post_type' => 'project', 'posts_per_page' => -1, 'fields' => 'ids']);

$results->same('the counts cover every project, not the page', count($published->posts), $counted);

$first = $options[0];

$filtered = new WP_Query([
    'post_type' => 'project',
    'posts_per_page' => 3,
    'project_category' => $first->term->slug,
]);

$filteredOptions = $facets->for('project_category', $filtered);

$results->same(
    'filtering one series leaves the other counts alone',
    array_map(static fn(object $o): ?int => $o->count, $options),
    array_map(static fn(object $o): ?int => $o->count, $filteredOptions),
);

$results->true('the filtered series is marked active', $filteredOptions[0]->active);

$results->same('the other series are not', false, $filteredOptions[1]->active ?? true);

// ──────────────────────────────────────────────
// Query filters: the one var WordPress will not read from a URL
// ──────────────────────────────────────────────

$filtersConfig = Kernel::container()->get(Studiometa\Foehn\Config\QueryFiltersConfig::class);

$results->same(
    'query-filters.config.php exposes posts_per_page, bounded',
    [3, 6, 12],
    $filtersConfig->publicVars['posts_per_page'] ?? null,
);

$results->true('an allowed page size passes', $filtersConfig->validatePublicVar('posts_per_page', '6'));
$results->true('one outside the list does not', !$filtersConfig->validatePublicVar('posts_per_page', '999'));

// ──────────────────────────────────────────────
// Cron jobs, on Action Scheduler
//
// Discovery schedules each #[AsCron] class once, on the first request that finds it
// missing. Without Action Scheduler it schedules nothing and says nothing, so the
// plugin is checked first.
// ──────────────────────────────────────────────

$results->true('Action Scheduler is active', function_exists('as_get_scheduled_actions'));

/** The pending action of a cron job of the demo, or null. */
$pendingCron = static function (string $hook): ?ActionScheduler_Action {
    $actions = as_get_scheduled_actions(['hook' => $hook, 'group' => 'demo', 'status' => 'pending']);

    return $actions === [] ? null : array_values($actions)[0];
};

$newYear = $pendingCron('foehn/demo/jobs/flush_page_cache_at_new_year');
$newYearSchedule = $newYear?->get_schedule();

$results->true(
    'FlushPageCacheAtNewYear is scheduled on the site timezone',
    $newYearSchedule instanceof Studiometa\Foehn\Jobs\SiteTimezoneCronSchedule,
);

// A schedule built now, from the stored one's expression. The stored date can be an
// hour off: it was computed at the first request, which can come before SettingsSeeder
// sets the timezone, and a date already scheduled does not move with it.
$results->same(
    'its expression runs at midnight on 1 January in Europe/Paris',
    '01-01 00:00 Europe/Paris',
    $newYearSchedule === null
        ? null
        : new Studiometa\Foehn\Jobs\SiteTimezoneCronSchedule(
            as_get_datetime_object(),
            $newYearSchedule->get_recurrence(),
        )
            ->get_date()
            ?->setTimezone(wp_timezone())
            ->format('m-d H:i e'),
);

$newYearMonitor =
    Kernel::get(Studiometa\Foehn\Jobs\JobRegistry::class)->getCrons(
        'foehn/demo/jobs/flush_page_cache_at_new_year',
    )[0]['monitor'] ?? null;

$results->same(
    'it has a Sentry cron monitor with the slug from its hook and its expression',
    ['foehn-demo-jobs-flush_page_cache_at_new_year', '0 0 1 1 *'],
    $newYearMonitor === null ? null : [$newYearMonitor->slug, $newYearMonitor->expression],
);

// ──────────────────────────────────────────────
// Venue locator (studiometa/foehn-places)
//
// The dump holds the venues, in English and in French. The unit suites render the
// package templates over stubs; this checks the registration in WordPress.
// ──────────────────────────────────────────────

$results->true('the place post type is registered', post_type_exists('place'));
$results->same('its archive is at /venues/', home_url('/venues/'), get_post_type_archive_link('place'));
$results->true('the project facet taxonomy is attached to place', is_object_in_taxonomy('place', 'venue_region'));

$venues = Studiometa\Foehn\Places\Models\Place::query()->limit(-1)->get();

$results->true('the venues are seeded', count($venues) >= 9);
$results->true('Place::query() gives the project subclass', ($venues[0] ?? null) instanceof Demo\Models\Venue);
// WP-CLI has no current language, so the query reads both: eight venues in each.
$results->same(
    'the venue without coordinates is not locatable, in either language',
    16,
    count(Studiometa\Foehn\Places\Models\Place::locatable()),
);

$placesLocations = apply_filters('timber/locations', []);

$results->true('PlacesHooks registers the @places namespace', isset($placesLocations['places']));
$results->same(
    'the theme override comes before the package template',
    get_template_directory() . '/templates/places',
    $placesLocations['places'][0] ?? null,
);
$results->same(
    'the facet taxonomies of the demo exist on place',
    ['place_type', 'venue_region'],
    Studiometa\Foehn\Kernel::get(Studiometa\Foehn\Places\Search\PlaceSearch::class)->facetTaxonomies(),
);

// ──────────────────────────────────────────────
// Pre-publish accessibility checks
//
// The block post editor gets the checks with their configuration inlined before
// them. The configuration must name the image and heading level attributes of the
// demo blocks: a block it leaves out is a block the checks do not see. Last, because
// the current screen it sets makes is_admin() true.
// ──────────────────────────────────────────────

require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';

$editorScreen = WP_Screen::get('post');
$editorScreen->is_block_editor(true);
$editorScreen->set_current_screen();

do_action('enqueue_block_editor_assets');

$prepublishScript = (string) wp_scripts()->get_inline_script_data(PrepublishChecks::HANDLE, 'before');
$prepublish = json_decode(
    // WordPress appends a sourceURL comment to an inline script.
    (string) preg_replace(
        '/^window\.foehnPrepublishChecks = (.*?);\s*(?:\/\/# sourceURL=\S*\s*)?$/s',
        '$1',
        $prepublishScript,
    ),
    true,
);

$results->true('the pre-publish checks are enqueued in the block editor', wp_script_is(
    PrepublishChecks::HANDLE,
    'enqueued',
));

// prepublish-checks.config.php has no file for `local`, so in ddev too the checks refuse
// to publish a post with an accessibility issue.
$results->same('accessibility issues block publication', true, $prepublish['blockPublication'] ?? null);

$results->same(
    'the checks read the hero background image and heading level',
    ['images' => ['backgroundId' => 'Background image'], 'headings' => ['headingLevel']],
    $prepublish['blocks']['theme/hero'] ?? null,
);

$results->same(
    'the checks read the callout icon',
    ['images' => ['iconId' => 'Icon'], 'headings' => []],
    $prepublish['blocks']['theme/callout'] ?? null,
);

$results->same(
    'the checks read the contact sheet photographs',
    ['images' => ['imageIds' => 'Photographs'], 'headings' => []],
    $prepublish['blocks']['theme/contact-sheet'] ?? null,
);

// ──────────────────────────────────────────────
// Report
// ──────────────────────────────────────────────

if ($results->failures !== []) {
    printf("%d passed, %d FAILED\n\n", $results->passed, count($results->failures));

    foreach ($results->failures as $failure) {
        printf("  ✗ %s\n\n", $failure);
    }

    exit(1);
}

printf("%d assertions passed\n", $results->passed);
