<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Verification\Production;

use Studiometa\Foehn\Verification\VerificationResult;

/**
 * If the Twig cache is on, Twig can write the compiled templates.
 *
 * When Twig cannot write a compiled template, it stops the render with an exception,
 * so each page that has a template not compiled yet fails. The usual cause is the
 * owner of the files: WP-CLI that runs as root makes root-owned directories under
 * `wp-content/cache/`, and PHP cannot write in them.
 *
 * **The cache off is a pass.** A project can turn it off with
 * `TimberConfig(twigCache: false)`. Timber then compiles each template on each request.
 *
 * **No path goes into the report**, as for the page cache check.
 */
final readonly class TwigCacheCheck implements Check
{
    public const NAME = 'twig-cache';

    public function __construct(
        private bool $enabled,
        private bool $writable,
    ) {}

    public function run(): array
    {
        if (!$this->enabled) {
            return [VerificationResult::pass(
                self::NAME,
                'The Twig cache is off. Timber compiles each template on each request.',
                ['enabled' => false],
            )];
        }

        $details = ['enabled' => true, 'writable' => $this->writable];

        if (!$this->writable) {
            return [VerificationResult::fail(
                self::NAME,
                'The Twig cache is on but its directory is not writable, so a page fails when its '
                . 'template is not compiled yet. Check for root-owned files under wp-content/cache/.',
                $details,
            )];
        }

        return [VerificationResult::pass(self::NAME, 'The Twig cache is on and its directory is writable.', $details)];
    }
}
