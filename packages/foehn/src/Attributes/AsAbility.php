<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Attributes;

use Attribute;

/**
 * Register a class as a WordPress ability, with `wp_register_ability()`.
 *
 * The class has a public `__invoke()` method. Its one parameter, when it has one, is
 * an input DTO: Føhn makes the JSON Schema of the input from the typed constructor of
 * that class, and the output schema from the return type when it is a DTO.
 *
 * The docblock summary of a constructor property is its description in the schema.
 *
 * Usage:
 *
 *     final readonly class SummarisePostInput
 *     {
 *         public function __construct(
 *             public int $postId,
 *             public int $maxWords = 60,
 *         ) {}
 *     }
 *
 *     #[AsAbility(
 *         name: 'theme/summarise-post',
 *         label: 'Summarise a post',
 *         description: 'Returns a short plain-text summary of a published post.',
 *         capability: 'edit_posts',
 *         readonly: true,
 *     )]
 *     final readonly class SummarisePost
 *     {
 *         public function __invoke(SummarisePostInput $input): string { ... }
 *     }
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsAbility
{
    /**
     * @param string $name The ability name, `namespace/name`: lowercase letters, digits and dashes
     * @param string $label The human-readable name, shown to agents and in listings
     * @param string $description What the ability does and when to use it. An agent reads it to choose the ability
     * @param string $capability The capability the current user must have to run the ability
     * @param bool $public Show the ability to clients such as the REST API and the MCP adapter (`meta.public`)
     * @param string $category The slug of a registered ability category. `site` and `user` are core categories
     * @param bool|null $readonly The ability does not change its environment (`meta.annotations.readonly`). The REST run route then takes GET. Null does not set it
     * @param bool|null $destructive The ability can delete or overwrite data (`meta.annotations.destructive`). False: it only adds data. Null does not set it
     * @param bool|null $idempotent A second run with the same input has no more effect (`meta.annotations.idempotent`). Null does not set it
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $description,
        public string $capability = 'edit_posts',
        public bool $public = false,
        public string $category = 'site',
        public ?bool $readonly = null,
        public ?bool $destructive = null,
        public ?bool $idempotent = null,
    ) {}
}
