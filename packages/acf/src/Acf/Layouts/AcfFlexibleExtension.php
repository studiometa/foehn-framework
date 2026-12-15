<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Acf\Layouts;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsTwigExtension;
use Timber\Post;
use Timber\Term;
use Timber\User;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The `flexible()` Twig function: render a flexible content field, layout by layout.
 *
 * ```twig
 * {# Read the field of a post, with the transforms of block fields #}
 * {{ flexible(post, 'sections') }}
 *
 * {# Render rows already read: a flexible content field inside a layout #}
 * {{ flexible(items) }}
 * ```
 */
#[AsTwigExtension]
final class AcfFlexibleExtension extends AbstractExtension
{
    public function __construct(
        private readonly AcfFlexibleRenderer $renderer,
    ) {}

    public function getName(): string
    {
        return 'foehn_acf_flexible';
    }

    /** @return list<TwigFunction> */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('flexible', $this->flexible(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * Render a flexible content field.
     *
     * With a field name, `$source` is what the field belongs to: a Timber post, term or
     * user, a post ID, or `'option'`. Without one, `$source` is the rows of the field.
     *
     * @throws InvalidArgumentException When a field name comes with a source ACF cannot read
     */
    public function flexible(mixed $source, ?string $name = null): string
    {
        if ($name === null) {
            return is_iterable($source) ? $this->renderer->render($source) : '';
        }

        return $this->renderer->renderField($name, $this->objectId($source));
    }

    /**
     * The ID ACF reads a field of an object with.
     */
    private function objectId(mixed $source): int|string
    {
        if ($source instanceof Post) {
            return $source->ID;
        }

        $id = $source instanceof Term || $source instanceof User ? $source->ID : null;

        if (is_int($id) || is_string($id)) {
            return ($source instanceof Term ? 'term_' : 'user_') . $id;
        }

        if (is_int($source) || is_string($source) && $source !== '') {
            return $source;
        }

        throw new InvalidArgumentException(sprintf(
            'flexible() reads a field of a Timber post, term or user, a post ID or "option", not %s.',
            get_debug_type($source),
        ));
    }
}
