<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\MenuItem;
use Studiometa\Foehn\Translate\Content\MenuTranslator;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Tests\Support\FakeMultilingual;
use Studiometa\Foehn\Translate\Tests\Support\RecordingTranslator;

function menuPost(int $id, string $status = 'publish', string $name = ''): WP_Post
{
    $post = new WP_Post();
    $post->ID = $id;
    $post->post_status = $status;
    $post->post_name = $name !== '' ? $name : 'page-' . $id;
    $GLOBALS['wp_stub_posts'][$id] = $post;

    return $post;
}

function menuTerm(int $id, string $name, string $taxonomy = 'nav_menu'): WP_Term
{
    $term = new WP_Term();
    $term->term_id = $id;
    $term->name = $name;
    $term->taxonomy = $taxonomy;

    return $term;
}

/**
 * An item as wp_get_nav_menu_items() gives it, in the source menu or in another one.
 *
 * @param array<string, mixed> $fields
 */
function menuItem(int $menu, int $id, array $fields = []): stdClass
{
    $item = (object) (
        $fields
        + [
            'ID' => $id,
            'db_id' => $id,
            'menu_item_parent' => '0',
            'menu_order' => $id,
            'type' => 'custom',
            'object' => 'custom',
            'object_id' => $id,
            'post_title' => 'Item ' . $id,
            'attr_title' => '',
            'post_content' => '',
            'url' => 'https://other.test/' . $id,
            'target' => '',
            'classes' => [''],
            'xfn' => '',
        ]
    );
    $GLOBALS['wp_stub_menu_items'][$menu][$id] = $item;

    return $item;
}

/**
 * The titles of the items of a menu, in order, with the title of their parent: "Parent > Child".
 *
 * @return list<string>
 */
function menuTitles(int $menu): array
{
    $items = $GLOBALS['wp_stub_menu_items'][$menu] ?? [];
    uasort($items, static fn(object $a, object $b): int => $a->menu_order <=> $b->menu_order);
    $titles = [];

    foreach ($items as $item) {
        $parent = $items[(int) $item->menu_item_parent] ?? null;
        $titles[] = ($parent !== null ? $parent->post_title . ' > ' : '') . $item->post_title;
    }

    return $titles;
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_posts'] = [];
    $GLOBALS['wp_stub_term_objects'] = [];
    $GLOBALS['wp_stub_term_meta'] = [];
    $GLOBALS['wp_stub_post_meta'] = [];
    menuStubsReset();
    $GLOBALS['wp_stub_archive_links'] = [];
    $GLOBALS['wp_stub_public_post_types'] = ['project'];
    $GLOBALS['wp_stub_permalinks'] = [];

    $this->directory = translateTempDirectory();
    $this->multilingual = new FakeMultilingual();
    $this->language = new TargetLanguage('de', 'de_DE', 'en-de', 'fake');
    $this->recorder = new RecordingTranslator();
    $this->segments = fn(): SegmentTranslator => new SegmentTranslator(
        new TranslationMemory($this->directory),
        $this->recorder,
        $this->language,
        Budget::unlimited(),
    );
    $this->translator = new MenuTranslator($this->multilingual, $this->multilingual, 'en');

    // A page with a published translation, a page without translation and a page with a draft translation.
    foreach ([10 => 110, 12 => 112] as $source => $target) {
        menuPost($source);
        menuPost($target, $target === 112 ? 'draft' : 'publish', 'seite-' . $target);
        $this->multilingual->languageOf[$source] = 'en';
        $this->multilingual->languageOf[$target] = 'de';
        $this->multilingual->groups[$source] =
            $this->multilingual->groups[$target] = ['en' => $source, 'de' => $target];
    }

    menuPost(11);
    $this->multilingual->languageOf[11] = 'en';
    // The page of the posts, with a translation.
    $this->multilingual->languageOf[14] = 'en';
    $this->multilingual->languageOf[114] = 'de';
    $this->multilingual->groups[14] = $this->multilingual->groups[114] = ['en' => 14, 'de' => 114];
    // A post that has no language, as a post of a post type that is not translated.
    menuPost(13);
    // A category with a translation.
    $this->multilingual->languageOf[20] = 'en';
    $this->multilingual->languageOf[120] = 'de';
    $this->multilingual->groups[20] = $this->multilingual->groups[120] = ['en' => 20, 'de' => 120];
    $GLOBALS['wp_stub_term_objects'][20] = menuTerm(20, 'News', 'category');
    $GLOBALS['wp_stub_term_objects'][120] = menuTerm(120, 'Nachrichten', 'category');
    // A tag that has no language, and a category without translation.
    $GLOBALS['wp_stub_term_objects'][21] = menuTerm(21, 'Tag', 'post_tag');
    $GLOBALS['wp_stub_term_objects'][22] = menuTerm(22, 'Lonely', 'category');
    $this->multilingual->languageOf[22] = 'en';

    $GLOBALS['wp_stub_registered_menus'] = ['header' => 'Header', 'footer' => 'Footer'];
    $GLOBALS['wp_stub_menus'][1] = menuTerm(1, 'Main menu');
    $this->multilingual->menus['header']['en'] = 1;
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

/**
 * The source menu of the tests: every kind of item.
 */
function menuSourceItems(): void
{
    $GLOBALS['wp_stub_url_posts'] = [
        'http://example.com/about/' => 10,
        'http://example.com/lonely/' => 11,
        'http://example.com/draft-page/' => 12,
    ];
    $GLOBALS['wp_stub_archive_links'] = [
        'project' => 'http://example.com/projects/',
        'attachment' => 'http://example.com/files/',
    ];
    $GLOBALS['wp_stub_post_meta'][509] = ['_pll_menu_item' => ['show_flags' => 1]];

    menuItem(1, 1, ['type' => 'post_type', 'object' => 'page', 'object_id' => 10, 'post_title' => '']);
    menuItem(1, 2, ['type' => 'post_type', 'object' => 'page', 'object_id' => 11, 'post_title' => 'No translation']);
    menuItem(1, 3, ['menu_item_parent' => '2', 'post_title' => 'Child of nothing']);
    menuItem(1, 4, ['url' => 'http://example.com/projects/#top', 'post_title' => 'Projects']);
    menuItem(1, 5, ['url' => 'http://example.com', 'post_title' => 'Home']);
    menuItem(1, 90, ['url' => 'http://example.com/projects/?page=2#top', 'post_title' => 'Projects page']);
    menuItem(1, 6, ['url' => 'http://example.com/about/#team', 'post_title' => 'About us']);
    menuItem(1, 7, ['type' => 'taxonomy', 'object' => 'category', 'object_id' => 20, 'post_title' => 'The news']);
    menuItem(1, 8, ['type' => 'post_type', 'object' => 'page', 'object_id' => 12, 'post_title' => 'Draft only']);
    menuItem(1, 9, ['url' => '#pll_switcher', 'post_title' => 'Languages']);
    menuItem(1, 10, [
        'url' => 'https://example.org/x#frag',
        'post_title' => 'Visit',
        'attr_title' => 'Go there',
        'post_content' => 'A <em>long</em> text',
        'target' => '_blank',
        'classes' => ['a', 'b'],
        'xfn' => 'nofollow',
    ]);
    menuItem(1, 11, ['menu_item_parent' => '1', 'post_title' => 'Sub']);
    menuItem(1, 12, ['menu_item_parent' => '13', 'post_title' => 'Early child']);
    menuItem(1, 13, ['post_title' => 'Late parent']);
    menuItem(1, 14, ['url' => 'http://example.com/lonely/', 'post_title' => 'Lonely page']);
    menuItem(1, 28, ['url' => 'http://example.com/draft-page/', 'post_title' => 'Draft link']);
    menuItem(1, 15, ['type' => 'post_type', 'object' => 'attachment', 'object_id' => 13, 'post_title' => 'File']);
    menuItem(1, 16, ['type' => 'taxonomy', 'object' => 'post_tag', 'object_id' => 21, 'post_title' => 'A tag']);
    menuItem(1, 17, [
        'type' => 'taxonomy',
        'object' => 'category',
        'object_id' => 22,
        'post_title' => 'Lonely category',
    ]);
    menuItem(1, 18, ['type' => 'taxonomy', 'object' => 'category', 'object_id' => 99, 'post_title' => 'Gone term']);
    menuItem(1, 19, ['type' => 'post_type', 'object' => 'page', 'object_id' => 99, 'post_title' => 'Gone post']);
    menuItem(1, 20, [
        'type' => 'post_type_archive',
        'object' => 'project',
        'object_id' => 0,
        'post_title' => 'Archive',
        'url' => '',
    ]);
    menuItem(1, 21, ['url' => 'http://example.com/files/', 'post_title' => 'Files']);
    menuItem(1, 22, ['menu_item_parent' => '23', 'post_title' => 'Loop A']);
    menuItem(1, 23, ['menu_item_parent' => '22', 'post_title' => 'Loop B']);
    menuItem(1, 24, ['menu_item_parent' => '98', 'post_title' => 'Orphan']);
    menuItem(1, 25, ['url' => '', 'post_title' => 'Empty URL']);
    $GLOBALS['wp_stub_options']['page_for_posts'] = 14;
    menuPost(14);
    menuPost(114);
    $GLOBALS['wp_stub_permalinks'] = [14 => 'http://example.com/journal/', 114 => 'http://example.com/de/zeitschrift/'];
    menuItem(1, 27, ['url' => 'http://example.com/journal/', 'post_title' => 'Journal']);
    menuItem(1, 26, ['url' => 'http://example.com/unknown/', 'post_title' => 'Unknown page']);
    menuItem(1, 30, ['url' => 'http://example.com/?campaign=summer', 'post_title' => 'Campaign']);
    menuItem(1, 31, ['url' => 'http://example.com/?a=1&b=2#top', 'post_title' => 'Campaign anchor']);
    $GLOBALS['wp_stub_menu_items'][1][9]->db_id = 509;
    $GLOBALS['wp_stub_menu_items'][1][9]->ID = 509;
    $GLOBALS['wp_stub_menu_items'][1][9]->menu_order = 9;
}

describe('MenuTranslator', function () {
    it('knows whether a location has a menu in the source language', function () {
        expect($this->translator->hasSource('header'))->toBeTrue();
        expect($this->translator->hasSource('footer'))->toBeFalse();

        $this->multilingual->menus['footer']['en'] = 99;

        expect($this->translator->hasSource('footer'))->toBeFalse();
    });

    it('is untranslated while the location has no menu in the language', function () {
        expect($this->translator->status('header', 'de'))->toBe(Status::Untranslated);
    });

    it('translates a menu with the structure of its source', function () {
        menuSourceItems();
        $this->multilingual->urlsIn = [
            'http://example.com/projects/' => 'http://example.com/de/projects/',
            'http://example.com/projects/?page=2' => 'http://example.com/de/projects/?page=2',
        ];
        $GLOBALS['wp_stub_permalinks'][110] = 'http://example.com/de/ueber-uns/';

        $outcome = $this->translator->translate('header', $this->language, ($this->segments)());

        expect($outcome)->toBe(Outcome::Created);
        expect(wp_stub_get_calls('wp_create_nav_menu')[0]['args']['name'])->toBe('Main menu (de)');
        expect($this->multilingual->menus['header']['de'])->toBe(201);

        $items = array_values($GLOBALS['wp_stub_menu_items'][201]);
        $byTitle = [];

        foreach ($items as $item) {
            $byTitle[$item->post_title] = $item;
        }

        // Items whose target has no published translation are out, with their children. The others keep their order.
        expect(menuTitles(201))->toBe([
            '',
            '[de] Projects',
            '[de] Home',
            '[de] Projects page',
            '[de] About us',
            '[de] The news',
            'Languages',
            '[de] Visit',
            ' > [de] Sub',
            '[de] Late parent > [de] Early child',
            '[de] Late parent',
            '[de] File',
            '[de] A tag',
            '[de] Archive',
            '[de] Files',
            '[de] Empty URL',
            '[de] Journal',
            '[de] Unknown page',
            '[de] Campaign',
            '[de] Campaign anchor',
        ]);

        // A post item with no title of its own keeps none, and points to the translated post.
        $post = $items[0];
        expect([$post->type, $post->object, $post->object_id, $post->post_title])->toBe(['post_type', 'page', 110, '']);

        // The parent of an item is the new item, even when the parent comes later in the menu.
        expect($byTitle['[de] Sub']->menu_item_parent)->toBe((string) $post->db_id);
        expect($byTitle['[de] Early child']->menu_item_parent)->toBe((string) $byTitle['[de] Late parent']->db_id);

        // Custom links: archive, home, translated page with its fragment, and an external link that is untouched.
        expect($byTitle['[de] Projects']->url)->toBe('http://example.com/de/projects/#top');
        expect($byTitle['[de] Home']->url)->toBe('/de/');
        // The query and the fragment of an archive link stay.
        expect($byTitle['[de] Projects page']->url)->toBe('http://example.com/de/projects/?page=2#top');
        expect($byTitle['[de] Campaign']->url)->toBe('/de/?campaign=summer');
        expect($byTitle['[de] Campaign anchor']->url)->toBe('/de/?a=1&b=2#top');
        expect($byTitle['[de] About us']->url)->toBe('http://example.com/de/ueber-uns/#team');
        expect($byTitle['[de] Visit']->url)->toBe('https://example.org/x#frag');
        expect($byTitle['[de] Visit']->attr_title)->toBe('[de] Go there');
        expect($byTitle['[de] Visit']->post_content)->toBe('[de] A <em>long</em> text');
        expect($byTitle['[de] Visit']->target)->toBe('_blank');
        expect($byTitle['[de] Visit']->classes)->toBe(['a', 'b']);
        expect($byTitle['[de] Visit']->xfn)->toBe('nofollow');
        // A link to a page without a published translation is out, as a post item would be. An unknown page, an archive
        // of a post type that Polylang does not translate: the link stays as it is.
        expect($byTitle)->not->toHaveKeys(['[de] Lonely page', '[de] Draft link']);
        expect($byTitle['[de] Unknown page']->url)->toBe('http://example.com/unknown/');
        expect($byTitle['[de] Files']->url)->toBe('http://example.com/files/');
        expect($byTitle['[de] Empty URL']->url)->toBe('');
        // The page of the posts, that WordPress does not give for its URL.
        expect($byTitle['[de] Journal']->url)->toBe('http://example.com/de/zeitschrift/');

        // Terms and posts without language are the same in every language.
        expect($byTitle['[de] The news']->object_id)->toBe(120);
        expect($byTitle['[de] File']->object_id)->toBe(13);
        expect($byTitle['[de] A tag']->object_id)->toBe(21);

        // The language switcher keeps its title and its options.
        expect($byTitle['Languages']->url)->toBe('#pll_switcher');
        expect($GLOBALS['wp_stub_post_meta'][(int) $byTitle['Languages']->db_id]['_pll_menu_item'])->toBe([
            'show_flags' => 1,
        ]);

        // The slashes that WordPress removes are there.
        $call = wp_stub_get_calls('wp_update_nav_menu_item')[0]['args']['args'];
        expect($call['menu-item-status'])->toBe('publish');
        expect($call['menu-item-position'])->toBe(1);

        expect($GLOBALS['wp_stub_term_meta'][201])->toHaveKeys([
            ContentMeta::SOURCE_DIGEST,
            ContentMeta::DIGEST,
            ContentMeta::AI_TRANSLATED,
        ]);
        expect($this->translator->status('header', 'de'))->toBe(Status::Translated);
    });

    it('does nothing for a menu that is as it was written', function () {
        menuSourceItems();
        $this->translator->translate('header', $this->language, ($this->segments)());
        $GLOBALS['wp_stub_calls'] = [];

        expect($this->translator->translate('header', $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);
        expect(wp_stub_get_calls('wp_update_nav_menu_item'))->toBe([]);
    });

    it('writes no menu when the target of each item is a draft, and says which items are left out', function () {
        menuItem(1, 1, ['type' => 'post_type', 'object' => 'page', 'object_id' => 12, 'post_title' => 'Draft only']);
        menuItem(1, 2, ['menu_item_parent' => '1', 'post_title' => 'Child of a draft']);

        expect($this->translator->leftOut('header', 'de'))->toHaveCount(2);
        expect($this->translator->leftOut('footer', 'de'))->toBe([]);
        expect($this->translator->translate('header', $this->language, ($this->segments)()))->toBe(Outcome::Skipped);
        expect(wp_stub_get_calls('wp_create_nav_menu'))->toBe([]);
        expect($this->multilingual->menus['header'])->not->toHaveKey('de');
        expect($this->recorder->calls)->toBe([]);
    });

    it('keeps a menu that has items in the language, and leaves out the items that have no target', function () {
        menuItem(1, 1, ['type' => 'post_type', 'object' => 'page', 'object_id' => 10, 'post_title' => 'About']);
        menuItem(1, 2, ['type' => 'post_type', 'object' => 'page', 'object_id' => 12, 'post_title' => 'Draft only']);

        expect($this->translator->translate('header', $this->language, ($this->segments)()))->toBe(Outcome::Created);
        expect(menuTitles(201))->toBe(['[de] About']);
        expect(array_column(array_map(static fn(MenuItem $item): array => ['title' => $item->title], $this->translator->leftOut('header', 'de')), 'title'))->toBe(['Draft only']);
    });

    it('does not rewrite a menu that has the items of the plan, and says it is up to date', function () {
        menuItem(1, 1, ['type' => 'post_type', 'object' => 'page', 'object_id' => 10, 'post_title' => 'About']);
        menuItem(1, 2, ['menu_item_parent' => '1', 'post_title' => 'Team', 'classes' => ['a', 'b']]);
        menuItem(1, 3, ['post_title' => 'Contact', 'target' => '_blank']);
        $this->translator->translate('header', $this->language, ($this->segments)());
        // A digest that does not match makes a run look at the menu again.
        $GLOBALS['wp_stub_term_meta'][201][ContentMeta::SOURCE_DIGEST] = 'old';
        $GLOBALS['wp_stub_calls'] = [];

        expect($this->translator->status('header', 'de'))->toBe(Status::Outdated);
        expect($this->translator->translate('header', $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);
        expect(wp_stub_get_calls('wp_update_nav_menu_item'))->toBe([]);
        expect(wp_stub_get_calls('wp_delete_post'))->toBe([]);
        expect($this->translator->status('header', 'de'))->toBe(Status::Translated);
    });

    it('does nothing when the location has no source menu', function () {
        expect($this->translator->translate('footer', $this->language, ($this->segments)()))->toBe(Outcome::UpToDate);
        expect(wp_stub_get_calls('wp_create_nav_menu'))->toBe([]);
    });

    it('builds the menu again when the source changed, and removes the old items', function () {
        menuSourceItems();
        $this->translator->translate('header', $this->language, ($this->segments)());
        $old = array_keys($GLOBALS['wp_stub_menu_items'][201]);
        $GLOBALS['wp_stub_menu_items'][1][4]->post_title = 'Our projects';

        expect($this->translator->status('header', 'de'))->toBe(Status::Outdated);
        expect($this->translator->translate('header', $this->language, ($this->segments)()))->toBe(Outcome::Updated);

        $titles = menuTitles(201);

        expect($titles)->toContain('[de] Our projects');
        expect($titles)->not->toContain('[de] Projects');
        expect(array_intersect($old, array_keys($GLOBALS['wp_stub_menu_items'][201])))->toBe([]);
        expect($this->translator->status('header', 'de'))->toBe(Status::Translated);
        // The same menu, not a new one.
        expect(count(wp_stub_get_calls('wp_create_nav_menu')))->toBe(1);
    });

    it('builds the menu again when a target becomes published', function () {
        menuSourceItems();
        $this->translator->translate('header', $this->language, ($this->segments)());

        expect(menuTitles(201))->not->toContain('[de] Draft only');
        expect(menuTitles(201))->not->toContain('[de] Draft link');

        $GLOBALS['wp_stub_posts'][112]->post_status = 'publish';
        $GLOBALS['wp_stub_permalinks'][112] = 'http://example.com/de/entwurf/';

        expect($this->translator->status('header', 'de'))->toBe(Status::Outdated);

        $this->translator->translate('header', $this->language, ($this->segments)());

        expect(menuTitles(201))->toContain('[de] Draft only');
        expect(menuTitles(201))->toContain('[de] Draft link');
        // The link of a page of the site points to the translation, which is published now.
        $link = array_values(array_filter(
            $GLOBALS['wp_stub_menu_items'][201],
            static fn(object $item): bool => $item->post_title === '[de] Draft link',
        ));
        expect($link[0]->url)->toBe('http://example.com/de/entwurf/');
    });

    it('leaves a menu that a person changed', function (string $change) {
        menuSourceItems();
        $this->translator->translate('header', $this->language, ($this->segments)());
        $GLOBALS['wp_stub_menu_items'][1][4]->post_title = 'Our projects';

        match ($change) {
            'title' => $GLOBALS['wp_stub_menu_items'][201][array_key_first(
                $GLOBALS['wp_stub_menu_items'][201],
            )]->post_title = 'Mine',
            'delete' => array_shift($GLOBALS['wp_stub_menu_items'][201]),
            'name' => $GLOBALS['wp_stub_menus'][201]->name = 'Hauptmenue',
            'parent' => $GLOBALS['wp_stub_menu_items'][201][array_key_last(
                $GLOBALS['wp_stub_menu_items'][201],
            )]->menu_item_parent = (string) array_key_first($GLOBALS['wp_stub_menu_items'][201]),
        };
        $GLOBALS['wp_stub_calls'] = [];

        expect($this->translator->status('header', 'de'))->toBe(Status::Edited);
        expect($this->translator->translate('header', $this->language, ($this->segments)()))->toBe(Outcome::Edited);
        expect(wp_stub_get_calls('wp_update_nav_menu_item'))->toBe([]);
        expect(wp_stub_get_calls('wp_delete_post'))->toBe([]);
    })->with(['title', 'delete', 'name', 'parent']);

    it('finds a menu that a person changed and whose source changed since', function () {
        menuSourceItems();
        $this->translator->translate('header', $this->language, ($this->segments)());

        expect($this->translator->editedOutdated('header', 'de'))->toBeNull();

        $GLOBALS['wp_stub_menus'][201]->name = 'Hauptmenue';
        $this->translator->translate('header', $this->language, ($this->segments)());

        expect($this->translator->editedOutdated('header', 'de'))->toBeNull();

        $GLOBALS['wp_stub_menu_items'][1][4]->post_title = 'Our projects';

        expect($this->translator->editedOutdated('header', 'de'))->toBe($GLOBALS['wp_stub_menus'][201]);
    });

    it('does not find an edited and outdated menu when there is no menu, or a menu of a person', function () {
        expect($this->translator->editedOutdated('header', 'de'))->toBeNull();
        expect($this->translator->editedOutdated('footer', 'de'))->toBeNull();

        menuSourceItems();
        $GLOBALS['wp_stub_menus'][50] = menuTerm(50, 'Handmade');
        $this->multilingual->menus['header']['de'] = 50;

        expect($this->translator->editedOutdated('header', 'de'))->toBeNull();
    });

    it('never touches a menu that a person made', function () {
        menuSourceItems();
        $GLOBALS['wp_stub_menus'][50] = menuTerm(50, 'Handmade');
        $this->multilingual->menus['header']['de'] = 50;
        menuItem(50, 600, ['post_title' => 'Mine']);

        expect($this->translator->status('header', 'de'))->toBe(Status::Unmanaged);
        expect($this->translator->translate('header', $this->language, ($this->segments)()))->toBe(Outcome::Unmanaged);
        expect(menuTitles(50))->toBe(['Mine']);
    });

    it('never touches the source menu, even when it is the menu of the language', function () {
        menuSourceItems();
        $this->multilingual->menus['header']['de'] = 1;

        expect($this->translator->translate('header', $this->language, ($this->segments)()))->toBe(Outcome::Unmanaged);
    });

    it('reads a menu without items, and a menu that WordPress cannot read', function () {
        expect($this->translator->translate('header', $this->language, ($this->segments)()))->toBe(Outcome::Created);
        expect($GLOBALS['wp_stub_menu_items'][201] ?? [])->toBe([]);
        expect($this->translator->status('header', 'de'))->toBe(Status::Translated);
    });

    it('stops without writing when the budget ends before the texts are translated', function () {
        menuSourceItems();
        $segments = new SegmentTranslator(
            new TranslationMemory($this->directory),
            $this->recorder,
            $this->language,
            Budget::spent(),
        );

        expect(fn() => $this->translator->translate('header', $this->language, $segments))
            ->toThrow(Studiometa\Foehn\Translate\Exceptions\IncompleteException::class);
        expect(wp_stub_get_calls('wp_create_nav_menu'))->toBe([]);
    });

    it('fails when WordPress does not create the menu', function () {
        menuSourceItems();
        $GLOBALS['wp_stub_create_menu'] = new WP_Error('menu_exists', 'The menu exists.');

        expect(fn() => $this->translator->translate('header', $this->language, ($this->segments)()))
            ->toThrow(TranslatorException::class, 'The menu exists.');
        expect($this->multilingual->menus['header'])->toBe(['en' => 1]);
    });

    it('removes the new menu when an item is not saved', function () {
        menuSourceItems();
        $GLOBALS['wp_stub_menu_item_allowed'] = 3;

        expect(fn() => $this->translator->translate('header', $this->language, ($this->segments)()))
            ->toThrow(TranslatorException::class, 'The item is not saved.');
        expect(wp_stub_get_calls('wp_delete_nav_menu'))->toHaveCount(1);
        expect($GLOBALS['wp_stub_menus'])->toHaveKey(1)->not->toHaveKey(201);
        expect($GLOBALS['wp_stub_menu_items'][201] ?? [])->toBe([]);
        expect($this->multilingual->menus['header'])->toBe(['en' => 1]);
    });

    it('keeps the old menu when its new items are not saved', function () {
        menuSourceItems();
        $this->translator->translate('header', $this->language, ($this->segments)());
        $old = $GLOBALS['wp_stub_menu_items'][201];
        $GLOBALS['wp_stub_menu_items'][1][4]->post_title = 'Our projects';
        $GLOBALS['wp_stub_calls'] = [];
        $GLOBALS['wp_stub_menu_item_allowed'] = 2;

        expect(fn() => $this->translator->translate('header', $this->language, ($this->segments)()))
            ->toThrow(TranslatorException::class);
        expect($GLOBALS['wp_stub_menu_items'][201])->toBe($old);
        expect($GLOBALS['wp_stub_menus'])->toHaveKey(201);
        expect(wp_stub_get_calls('wp_delete_nav_menu'))->toBe([]);

        unset($GLOBALS['wp_stub_menu_item_allowed']);

        expect($this->translator->status('header', 'de'))->toBe(Status::Outdated);
    });

    it('removes the new menu when the plugin does not store it', function () {
        menuSourceItems();
        $this->multilingual->storesMenus = false;

        expect(fn() => $this->translator->translate('header', $this->language, ($this->segments)()))
            ->toThrow(TranslatorException::class, 'did not store the menu');
        expect(wp_stub_get_calls('wp_delete_nav_menu'))->toHaveCount(1);
    });

    it('fails when the new menu is not readable', function () {
        menuSourceItems();
        // The plugin stores a menu id that WordPress does not know.
        $this->multilingual->onSetMenu = static function (int $menuId): void {
            unset($GLOBALS['wp_stub_menus'][$menuId]);
        };

        expect(fn() => $this->translator->translate('header', $this->language, ($this->segments)()))
            ->toThrow(TranslatorException::class, 'is not readable');
    });
});

describe('MenuTranslator learning', function () {
    beforeEach(function () {
        $this->entry = fn(string $source): ?array => (
            new TranslationMemory($this->directory)->getEntries(
                'en',
                'de',
                Studiometa\Foehn\Translate\Format::Text,
                [$source],
            )[$source] ?? null
        );
        // The title of an item of the translated menu, that a person changes.
        $this->rename = function (string $from, string $to): void {
            foreach ($GLOBALS['wp_stub_menu_items'][201] as $item) {
                if ($item->post_title === $from) {
                    $item->post_title = $to;
                }
            }
        };
    });

    it('learns what a person wrote in the items of a menu of Føhn', function () {
        menuSourceItems();
        $this->translator->translate('header', $this->language, ($this->segments)());
        ($this->rename)('[de] Projects', 'Vorhaben');
        $segments = ($this->segments)();

        expect($this->translator->translate('header', $this->language, $segments))->toBe(Outcome::Edited);
        // The test double lists the items in the order of their creation, not in the order of the menu: the
        // children that come before their parent in the source menu are paired with other items.
        expect($segments->harvest->learned)->toBeGreaterThan(0);
        expect(($this->entry)('Projects'))->toBe(['Vorhaben', 'human']);
    });

    it('learns nothing from a menu whose source changed since', function () {
        menuSourceItems();
        $this->translator->translate('header', $this->language, ($this->segments)());
        ($this->rename)('[de] Projects', 'Vorhaben');
        $GLOBALS['wp_stub_menu_items'][1][4]->post_title = 'Our projects';
        $segments = ($this->segments)();

        $this->translator->translate('header', $this->language, $segments);

        expect($segments->harvest->learned)->toBe(0);
        expect($segments->harvest->unaligned)->toBe(['menu header']);
    });

    it('learns nothing from a menu with another structure', function () {
        menuSourceItems();
        $this->translator->translate('header', $this->language, ($this->segments)());
        ($this->rename)('[de] Projects', '');
        $segments = ($this->segments)();

        $this->translator->translate('header', $this->language, $segments);

        expect($segments->harvest->unaligned)->toBe(['menu header']);
    });

    it('learns nothing from a menu that Føhn did not write, even with the marker of a machine', function () {
        menuSourceItems();
        $GLOBALS['wp_stub_menus'][50] = menuTerm(50, 'Handmade');
        $this->multilingual->menus['header']['de'] = 50;
        menuItem(50, 600, ['post_title' => 'Mine']);
        $GLOBALS['wp_stub_term_meta'][50][ContentMeta::AI_TRANSLATED] = '1';
        $segments = ($this->segments)();

        expect($this->translator->translate('header', $this->language, $segments))->toBe(Outcome::Unmanaged);
        expect($segments->harvest->learned)->toBe(0);
        expect($segments->harvest->unaligned)->toBe([]);
    });

    it('learns nothing from a menu that a person made', function () {
        menuSourceItems();
        $GLOBALS['wp_stub_menus'][50] = menuTerm(50, 'Handmade');
        $this->multilingual->menus['header']['de'] = 50;
        menuItem(50, 600, ['post_title' => 'Mine']);
        $segments = ($this->segments)();

        expect($this->translator->translate('header', $this->language, $segments))->toBe(Outcome::Unmanaged);
        expect($segments->harvest->learned)->toBe(0);
        expect($segments->harvest->unaligned)->toBe([]);
    });
});
