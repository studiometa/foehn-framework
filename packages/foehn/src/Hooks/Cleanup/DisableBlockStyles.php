<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Hooks\Cleanup;

use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Hooks\HookOptions;

/**
 * Disable WordPress block editor (Gutenberg) styles.
 *
 * WordPress loads several stylesheets for the block editor that may not be
 * needed if your theme doesn't use Gutenberg blocks:
 *
 * - `wp-block-library` (~12KB): Core block styles (paragraphs, images, etc.)
 * - `wp-block-library-theme` (~1KB): Theme-specific block style overrides
 * - `classic-theme-styles` (~2KB): Compatibility styles for classic themes
 *
 * `handles` sets the stylesheets to remove:
 *
 * ```php
 * new DisableBlockStyles(handles: ['wp-block-library-theme', 'classic-theme-styles'])
 * ```
 *
 * ⚠️  Only use this if your theme does NOT use Gutenberg blocks for content.
 * If editors use the block editor to create content, these styles are required
 * for proper rendering on the frontend.
 *
 * Safe to use when:
 * - Using ACF or custom fields exclusively for content
 * - Using a classic editor plugin
 * - Building a headless WordPress setup
 */
final readonly class DisableBlockStyles
{
    /**
     * The stylesheets that the class name removes.
     */
    public const array DEFAULT_HANDLES = ['wp-block-library', 'wp-block-library-theme', 'classic-theme-styles'];

    /** @var list<string> */
    public array $handles;

    /**
     * @param list<string> $handles The style handles to dequeue.
     */
    public function __construct(array $handles = self::DEFAULT_HANDLES)
    {
        $this->handles = HookOptions::stringList($handles, self::class, 'handles');
    }

    #[AsAction('wp_enqueue_scripts', priority: 100)]
    public function disableBlockStyles(): void
    {
        foreach ($this->handles as $handle) {
            wp_dequeue_style($handle);
        }
    }
}
