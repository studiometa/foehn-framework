<?php

declare(strict_types=1);

/**
 * A post with one block of each core block that Føhn translates, and what became of it, for
 * `TranslateContentTest`, through `wp eval-file`.
 *
 * - `installed`: 1 when studiometa/foehn-translate is installed, else 0.
 * - `setup`: English (default) and French in Polylang, and the source post, in English. Prints its id.
 * - `compare <id>`: the blocks of the source and of its French translation, as JSON: the shapes (block
 *   names, attributes and the number of inner blocks) are `same`, the translated content is `stable`
 *   (parsed and serialized again it does not change), the title and the meta keys.
 * - `change-source <id>`: changes the content of the source.
 * - `edit-translation <id>`: appends a paragraph to the French translation, as a person would.
 * - `lock`: takes the lock of the run. `unlock` removes it.
 * - `teardown`: removes the posts and the languages.
 *
 * Prints one line, because `Site::wp()` hands back the last line.
 */

use Studiometa\Foehn\Translate\Config\TranslationConfig;

/**
 * What a post has to keep when it is translated: its blocks, without the text.
 *
 * @param array<int, array<string, mixed>> $blocks
 *
 * @return list<array<string, mixed>>
 */
function smokeShape(array $blocks): array
{
    $shape = [];

    foreach ($blocks as $block) {
        if ($block['blockName'] === null && trim($block['innerHTML']) === '') {
            continue;
        }

        $shape[] = [
            'name' => $block['blockName'],
            'attrs' => $block['attrs'],
            'inner' => smokeShape($block['innerBlocks']),
        ];
    }

    return $shape;
}

function smokeTranslation(int $id): ?WP_Post
{
    $translationId = pll_get_post($id, 'fr');

    return $translationId ? get_post($translationId) : null;
}

/** @var list<string> $args */
if (($args[0] ?? '') === 'installed') {
    echo class_exists(TranslationConfig::class) ? 1 : 0;

    return;
}

$model = PLL()->model;

switch ($args[0] ?? '') {
    case 'setup':
        foreach ([['English', 'en', 'en_US', 'us'], ['Français', 'fr', 'fr_FR', 'fr']] as [$name, $slug, $locale, $flag]) {
            if (!$model->languages->get($slug)) {
                $model->languages->add([
                    'name' => $name,
                    'slug' => $slug,
                    'locale' => $locale,
                    'rtl' => false,
                    'term_group' => 0,
                    'flag' => $flag,
                ]);
            }
        }

        $content = implode("\n\n", [
            '<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Welcome home</h2><!-- /wp:heading -->',
            '<!-- wp:paragraph --><p>First <strong>bold</strong> line<br>second line</p><!-- /wp:paragraph -->',
            '<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>One</li><!-- /wp:list-item --><!-- wp:list-item --><li>Two</li><!-- /wp:list-item --></ul><!-- /wp:list -->',
            '<!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:paragraph --><p>Quoted words</p><!-- /wp:paragraph --><cite>Someone</cite></blockquote><!-- /wp:quote -->',
            '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Click here</a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
            '<!-- wp:image {"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="https://example.com/a.jpg" alt="A red door"/><figcaption class="wp-element-caption">Front door</figcaption></figure><!-- /wp:image -->',
            '<!-- wp:html --><p>Raw markup</p><!-- /wp:html -->',
        ]);

        $id = wp_insert_post([
            'post_title' => 'Smoke translation',
            'post_name' => 'smoke-translation',
            'post_status' => 'publish',
            'post_type' => 'post',
            'post_excerpt' => 'A short text',
            // Serialized again, so that the source is the form WordPress writes.
            'post_content' => wp_slash(serialize_blocks(parse_blocks($content))),
        ]);
        pll_set_post_language($id, 'en');

        echo $id;

        break;
    case 'compare':
        $source = get_post((int) $args[1]);
        $translation = smokeTranslation($source->ID);

        echo json_encode([
            'found' => $translation !== null,
            'status' => $translation?->post_status,
            'language' => $translation ? pll_get_post_language($translation->ID) : null,
            'title' => $translation?->post_title,
            'same' => $translation !== null
                && smokeShape(parse_blocks($source->post_content)) === smokeShape(parse_blocks($translation->post_content)),
            'stable' => $translation !== null
                && serialize_blocks(parse_blocks($translation->post_content)) === $translation->post_content,
            'translated' => $translation !== null && str_contains($translation->post_content, '[fr] '),
            'alt' => $translation !== null && str_contains($translation->post_content, 'alt="[fr] A red door"'),
            'raw' => $translation !== null && str_contains($translation->post_content, '<p>Raw markup</p>'),
            'meta' => $translation ? array_keys(array_filter([
                '_foehn_translate_ai_translated' => get_post_meta($translation->ID, '_foehn_translate_ai_translated', true),
                '_foehn_translate_digest' => get_post_meta($translation->ID, '_foehn_translate_digest', true),
                '_foehn_translate_source_digest' => get_post_meta($translation->ID, '_foehn_translate_source_digest', true),
            ])) : [],
        ], JSON_UNESCAPED_UNICODE);

        break;
    case 'change-source':
        wp_update_post(['ID' => (int) $args[1], 'post_content' => wp_slash(get_post((int) $args[1])->post_content . "\n\n<!-- wp:paragraph --><p>One more paragraph</p><!-- /wp:paragraph -->")]);

        echo 'done';

        break;
    case 'edit-translation':
        $translation = smokeTranslation((int) $args[1]);
        wp_update_post(['ID' => $translation->ID, 'post_content' => wp_slash($translation->post_content . "\n\n<!-- wp:paragraph --><p>Written by a person</p><!-- /wp:paragraph -->")]);

        echo 'done';

        break;
    case 'lock':
        add_option('foehn_translate_lock', time() . ':smoke', '', false);

        echo 'done';

        break;
    case 'unlock':
        delete_option('foehn_translate_lock');

        echo 'done';

        break;
    case 'teardown':
        foreach (get_posts(['post_type' => 'post', 'post_status' => 'any', 'name' => 'smoke-translation', 'numberposts' => -1, 'lang' => '']) as $post) {
            $translation = smokeTranslation($post->ID);
            $translation && wp_delete_post($translation->ID, true);
            wp_delete_post($post->ID, true);
        }

        foreach (['en', 'fr'] as $slug) {
            $language = $model->languages->get($slug);
            $language && $model->languages->delete($language->term_id);
        }

        delete_option('foehn_translate_lock');

        echo 'done';

        break;
}
