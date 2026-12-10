<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Hooks\Cleanup;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Hooks\HookOptions;

/**
 * Remove obsolete and unnecessary tags from wp_head.
 *
 * By default, removes:
 * - wlwmanifest link (Windows Live Writer — discontinued)
 * - RSD link (Really Simple Discovery — legacy XML-RPC protocol)
 * - Shortlink (`?p=123` — redundant with pretty permalinks)
 * - REST API discovery link (the `<link rel="https://api.w.org/">` tag,
 *   not the REST API itself which continues to work)
 *
 * `tags` sets the list. Each tag is the name of the core function that prints it
 * on `wp_head`. EXTENDED also removes the tags that older projects remove:
 *
 * ```php
 * new CleanHeadTags(tags: CleanHeadTags::EXTENDED)
 * ```
 */
final readonly class CleanHeadTags
{
    /**
     * Each tag that this hook can remove, with the priority core gives it on
     * `wp_head`. remove_action() removes a callback only at its own priority.
     */
    public const array PRIORITIES = [
        'wlwmanifest_link' => 10,
        'rsd_link' => 10,
        'wp_shortlink_wp_head' => 10,
        'rest_output_link_wp_head' => 10,
        'wp_generator' => 10,
        'feed_links' => 2,
        'feed_links_extra' => 3,
        'print_emoji_detection_script' => 7,
        'wp_oembed_add_discovery_links' => 10,
        'wp_resource_hints' => 2,
    ];

    /**
     * The tags that the class name removes.
     */
    public const array DEFAULT = ['wlwmanifest_link', 'rsd_link', 'wp_shortlink_wp_head', 'rest_output_link_wp_head'];

    /**
     * DEFAULT, and the generator tag, the feed links, the emoji script, the oEmbed
     * discovery links and the resource hints. Older projects remove these tags.
     *
     * The emoji script goes, but not the emoji styles and filters: DisableEmoji
     * removes all of them. The feed links go, but not the feeds: DisableFeeds
     * removes them.
     */
    public const array EXTENDED = [
        ...self::DEFAULT,
        'wp_generator',
        'feed_links',
        'feed_links_extra',
        'print_emoji_detection_script',
        'wp_oembed_add_discovery_links',
        'wp_resource_hints',
    ];

    /** @var list<string> */
    public array $tags;

    /**
     * @param list<string> $tags The tags to remove: keys of PRIORITIES.
     */
    public function __construct(array $tags = self::DEFAULT)
    {
        $tags = HookOptions::stringList($tags, self::class, 'tags');
        $unknown = array_diff($tags, array_keys(self::PRIORITIES));

        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(
                'CleanHeadTags cannot remove %s. Use one of: %s.',
                implode(', ', $unknown),
                implode(', ', array_keys(self::PRIORITIES)),
            ));
        }

        $this->tags = array_values(array_unique($tags));
    }

    #[AsAction('init')]
    public function cleanup(): void
    {
        foreach ($this->tags as $tag) {
            remove_action('wp_head', $tag, self::PRIORITIES[$tag]);
        }
    }
}
