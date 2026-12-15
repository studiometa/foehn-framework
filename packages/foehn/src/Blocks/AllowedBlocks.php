<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Blocks;

use Studiometa\Foehn\Config\AllowedBlocksConfig;
use WP_Block_Editor_Context;
use WP_Block_Type_Registry;
use WP_Post;

/**
 * Limits the blocks of the block editor to the lists of `AllowedBlocksConfig`.
 *
 * Handler for the `allowed_block_types_all` filter. The editor of a post gets the list
 * of its page template, else of its post type, else the global list. The other block
 * editors (the site editor, the widgets screen) have no post and keep all their blocks.
 * With no list for a post, the value of the filter does not change.
 */
final readonly class AllowedBlocks
{
    public function __construct(
        private AllowedBlocksConfig $config,
    ) {}

    /**
     * Add the `allowed_block_types_all` filter, at the default priority, so a project
     * filter at a later priority still has the last word.
     */
    public function register(): void
    {
        add_filter('allowed_block_types_all', $this->filter(...), 10, 2);
    }

    /**
     * The blocks the editor of the post of the context offers.
     *
     * Not typed: a filter of a plugin can return another type, and a type error here
     * would break the editor.
     *
     * @param mixed $allowed What the earlier filters allow: `true` for all blocks,
     *        `false` for none, or a list of block names.
     * @return mixed The value of the filter, or the list of the post.
     */
    public function filter(mixed $allowed, mixed $context): mixed
    {
        if (!$context instanceof WP_Block_Editor_Context) {
            return $allowed;
        }

        $post = $context->post;

        if (!$post instanceof WP_Post) {
            return $allowed;
        }

        $template = get_page_template_slug($post);
        $entries = $this->config->for(
            $post->post_type,
            is_string($template) && $template !== '' ? self::templateName($template) : null,
        );

        if ($entries === null) {
            return $allowed;
        }

        return self::resolve($entries, self::registeredNames($entries));
    }

    /**
     * The block names of a list of entries: each name as it is, and for each pattern,
     * the registered blocks it matches, in the order of the registry.
     *
     * @param list<string> $entries Block names and patterns with `*`.
     * @param list<string> $registered The names of the registered blocks.
     * @return list<string>
     */
    public static function resolve(array $entries, array $registered): array
    {
        $names = [];

        foreach ($entries as $entry) {
            if (!str_contains($entry, '*')) {
                $names[] = $entry;
                continue;
            }

            $regex = '#^' . str_replace('\*', '.*', preg_quote($entry, '#')) . '$#';

            foreach ($registered as $name) {
                if (preg_match($regex, $name) !== 1) {
                    continue;
                }

                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The name of a page template, as `#[AsTemplateController]` names it: its file
     * without `.php`.
     */
    private static function templateName(string $template): string
    {
        return str_ends_with($template, '.php') ? substr($template, 0, -4) : $template;
    }

    /**
     * The names of the registered blocks, read only when an entry is a pattern.
     *
     * @param list<string> $entries
     * @return list<string>
     */
    private static function registeredNames(array $entries): array
    {
        foreach ($entries as $entry) {
            if (str_contains($entry, '*')) {
                return array_map(strval(...), array_keys(WP_Block_Type_Registry::get_instance()->get_all_registered()));
            }
        }

        return [];
    }
}
