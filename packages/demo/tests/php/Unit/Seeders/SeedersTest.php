<?php

declare(strict_types=1);

use Demo\Patterns\CommissionPattern;
use Demo\Seeders\JournalSeeder;
use Demo\Seeders\LanguageSeeder;
use Demo\Seeders\MediaSeeder;
use Demo\Seeders\MenuSeeder;
use Demo\Seeders\PageSeeder;
use Demo\Seeders\Photographs;
use Demo\Seeders\PlaceSeeder;
use Demo\Seeders\PressSeeder;
use Demo\Seeders\ProjectSeeder;
use Demo\Seeders\SettingsSeeder;
use Demo\Seeders\TestimonialSeeder;
use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;

// The seeders give each post its language and link it to its translation with the
// functions of Polylang, which the WordPress stubs do not have.
if (!function_exists('pll_set_post_language')) {
    function pll_set_post_language(int $id, string $language): void
    {
        wp_stub_record('pll_set_post_language', compact('id', 'language'));
    }
}

if (!function_exists('pll_save_post_translations')) {
    /**
     * @param array<string, int> $translations
     */
    function pll_save_post_translations(array $translations): void
    {
        wp_stub_record('pll_save_post_translations', compact('translations'));
    }
}

// PageSeeder looks for the sample page of `wp core install`, which a stub site has not.
if (!function_exists('get_page_by_path')) {
    function get_page_by_path(string $path, string $output = 'OBJECT', string|array $postType = 'page'): ?WP_Post
    {
        return null;
    }
}

// PageSeeder sets the About thumbnail when it finds the studio photographs.
if (!function_exists('set_post_thumbnail')) {
    function set_post_thumbnail(int $post, int $thumbnailId): bool
    {
        return true;
    }
}

/**
 * PageSeeder with a view engine that renders the commission pattern as one block.
 */
function createPageSeeder(): PageSeeder
{
    return new PageSeeder(
        createFakeViewEngine(static fn(): string => '<!-- wp:theme/section /-->'),
        new CommissionPattern(),
    );
}

beforeEach(fn() => wp_stub_reset());

describe('Seeders', function () {
    it('run in the order the content depends on', function () {
        // The languages first: every other seeder writes English and French.
        $seeders = [
            LanguageSeeder::class,
            MediaSeeder::class,
            ProjectSeeder::class,
            PressSeeder::class,
            PageSeeder::class,
            JournalSeeder::class,
            TestimonialSeeder::class,
            PlaceSeeder::class,
            SettingsSeeder::class,
            MenuSeeder::class,
        ];

        $orders = [];

        foreach ($seeders as $class) {
            $reflection = new ReflectionClass($class);
            $attributes = $reflection->getAttributes(AsSeeder::class);

            expect($attributes)->toHaveCount(1);
            expect($reflection->implementsInterface(SeederInterface::class))->toBeTrue();
            expect($attributes[0]->newInstance()->description)->not->toBe('');

            $orders[] = $attributes[0]->newInstance()->order;
        }

        $sorted = $orders;
        sort($sorted);

        expect($orders)->toBe($sorted);
        expect(array_unique($orders))->toHaveCount(count($orders));
    });

    it('find a photograph for every file in credits.json, in a series that exists', function () {
        $credits = Photographs::credits();
        $series = [...array_keys(new ReflectionClass(ProjectSeeder::class)->getConstant('PROJECTS')), '_studio'];

        expect($credits)->toHaveCount(30);

        foreach ($credits as $entry) {
            expect(Photographs::directory() . '/' . $entry['file'])->toBeFile();
            expect($series)->toContain($entry['project']);
        }
    });

    it('write the pages by slug, in English and in French, the Legal page the footer links to included', function () {
        createPageSeeder()->run();

        $posts = array_column(array_column(wp_stub_get_calls('wp_insert_post'), 'args'), 'postarr');

        expect(array_column($posts, 'post_name'))->toBe([
            'home',
            'accueil',
            'about',
            'a-propos',
            'journal',
            'carnet',
            'legal',
            'mentions-legales',
            'accessibility-draft',
        ]);

        // Each French page is linked to its English page: four pairs.
        expect(wp_stub_get_calls('pll_save_post_translations'))->toHaveCount(4);

        // The About page is block markup: the hero, the reading-time binding and the
        // commission pattern are on a page a visitor sees.
        $about = $posts[2]['post_content'];

        expect($about)->toContain('<!-- wp:theme/hero {"title":"About"');
        expect($about)->toContain('"source":"theme/reading-time"');
        expect($about)->toContain('<!-- wp:theme/section /-->');

        // Two scheduled paragraphs: one visible now, one from a date in the future.
        expect($about)->toContain(
            '<!-- wp:paragraph {"visibleFrom":"2026-01-01T09:00","visibleUntil":"2099-01-01T09:00"} -->',
        );
        expect($about)->toContain('<!-- wp:paragraph {"visibleFrom":"2099-01-01T09:00"} -->');

        // The French About page has the same blocks, with French text.
        $propos = $posts[3]['post_content'];

        expect($propos)->toContain('<!-- wp:theme/hero {"title":"À propos"');
        expect($propos)->toContain('"source":"theme/reading-time"');
        expect($propos)->toContain('<!-- wp:theme/section /-->');
        expect($propos)->toContain('[edition size="15" paper="baryté" format="40x50 cm"]');
        expect($propos)->toContain('{"question":"Combien coûte une commande ?"');
    });

    it('write a draft that the pre-publish checks refuse to publish', function () {
        // The photographs of the studio, found by their Unsplash id; no page exists yet.
        $GLOBALS['wp_stub_get_posts'] = static fn(array $args): array => (
            ($args['post_type'] ?? '') === 'attachment' ? [7] : []
        );
        $GLOBALS['wp_stub_attachments'][7] = ['url' => 'https://example.test/studio.jpg'];

        try {
            createPageSeeder()->run();
        } finally {
            unset($GLOBALS['wp_stub_get_posts']);
            $GLOBALS['wp_stub_attachments'] = [];
        }

        $posts = array_column(array_column(wp_stub_get_calls('wp_insert_post'), 'args'), 'postarr');
        $draft = array_values(array_filter(
            $posts,
            static fn(array $post): bool => $post['post_name'] === 'accessibility-draft',
        ))[0];

        expect($draft['post_status'])->toBe('draft');

        $content = $draft['post_content'];

        // Two level 1 headings: the hero and a core heading.
        expect($content)->toContain('<!-- wp:theme/hero {"title":"Accessibility draft","headingLevel":1');
        expect($content)->toContain('<!-- wp:heading {"level":1} -->');
        // A jump from h2 to h4.
        expect($content)->toContain('<!-- wp:heading {"level":2} -->');
        expect($content)->toContain('<!-- wp:heading {"level":4} -->');
        // An image with no alternative text.
        expect($content)->toContain('<!-- wp:image {"id":7,"sizeSlug":"large"} -->');
        expect($content)->toContain('<img src="https://example.test/studio.jpg" alt="" class="wp-image-7"/>');
    });

    it('write the testimonials by slug, each with its French translation', function () {
        new TestimonialSeeder()->run();

        $posts = array_column(array_column(wp_stub_get_calls('wp_insert_post'), 'args'), 'postarr');

        expect(array_column($posts, 'post_name'))->toBe([
            'water-journal',
            'water-journal-fr',
            'grille',
            'grille-fr',
            'contrejour',
            'contrejour-fr',
        ]);
        expect(array_unique(array_column($posts, 'post_type')))->toBe(['testimonial']);
        expect($posts[1]['post_content'])->toStartWith('Elle a photographié quatre numéros pour nous.');
        expect(wp_stub_get_calls('pll_save_post_translations'))->toHaveCount(3);
    });
});
