<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

/**
 * The blocks that the block editor offers, for all posts, for a post type or for a
 * page template.
 *
 * ```php
 * // app/allowed-blocks.config.php
 * use Studiometa\Foehn\Config\AllowedBlocksConfig;
 *
 * $content = ['core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'acf/*'];
 *
 * return new AllowedBlocksConfig(
 *     blocks: $content,
 *     postTypes: ['product' => ['core/paragraph', 'acf/product-*']],
 *     templates: ['page-landing' => [...$content, 'core/columns', 'core/column']],
 * );
 * ```
 *
 * The most specific list wins and replaces the others: the list of the page template
 * of the post, else the list of its post type, else `blocks`. To extend a list, spread
 * it into the other one, as `page-landing` does above.
 *
 * An entry is a block name (`core/heading`) or a pattern with `*` (`acf/*`), which
 * matches the registered blocks whose name it matches.
 */
final readonly class AllowedBlocksConfig
{
    /**
     * @param list<string>|null $blocks The blocks of all posts. `null` allows all
     *        the registered blocks.
     * @param array<string, list<string>> $postTypes The blocks of each post type, by
     *        post type name. Replaces `blocks` for the posts of that type.
     * @param array<string, list<string>> $templates The blocks of each page template,
     *        by template name: the file of the template without `.php`, as in
     *        `#[AsTemplateController]` (`page-landing`, `templates/landing`). Replaces
     *        `postTypes` and `blocks` for the posts that select that template.
     */
    public function __construct(
        public ?array $blocks = null,
        public array $postTypes = [],
        public array $templates = [],
    ) {}

    /**
     * The entries that apply to a post, or `null` when no list applies.
     *
     * @param string|null $template The page template of the post, without `.php`.
     * @return list<string>|null
     */
    public function for(string $postType, ?string $template = null): ?array
    {
        if ($template !== null && array_key_exists($template, $this->templates)) {
            return $this->templates[$template];
        }

        return $this->postTypes[$postType] ?? $this->blocks;
    }
}
