<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Review;

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * Tells a theme whether a post is a machine translation, so that it can show a notice.
 *
 * ```twig
 * {% if post is machine_translation %}
 *   <p>{{ __('This page was translated by a machine.', 'theme') }}</p>
 * {% endif %}
 * ```
 *
 * `is_machine_translation(post)` is the same as the test. `translation_review(post)` gives the state
 * (`machine`, `reviewed`, `edited`, `outdated` or `edited_outdated`), or null when Føhn did not translate the post.
 * With no argument, they read the current post.
 */
#[AsTwigExtension]
final class ReviewExtension extends AbstractExtension
{
    public function __construct(
        private readonly Reviews $reviews,
    ) {}

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('is_machine_translation', $this->reviews->isMachineTranslation(...)),
            new TwigFunction('translation_review', $this->state(...)),
        ];
    }

    /**
     * @return list<TwigTest>
     */
    public function getTests(): array
    {
        return [new TwigTest('machine_translation', $this->reviews->isMachineTranslation(...))];
    }

    public function state(object|int|null $post = null): ?string
    {
        return $this->reviews->review($post)?->value;
    }
}
