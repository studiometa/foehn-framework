<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

/**
 * Configuration of the pre-publish accessibility checks of the block editor.
 *
 * ```php
 * // app/prepublish-checks.config.php
 * use Studiometa\Foehn\Config\PrepublishChecksConfig;
 *
 * return new PrepublishChecksConfig(blockPublication: true);
 * ```
 */
final readonly class PrepublishChecksConfig
{
    public function __construct(
        /**
         * Refuse to publish a post while the pre-publish accessibility checks find
         * an issue: an image with no alternative text, a second level 1 heading or
         * a jump in heading levels. False shows the issues as warnings only.
         */
        public bool $blockPublication = false,
    ) {}
}
