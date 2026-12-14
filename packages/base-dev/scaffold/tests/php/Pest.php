<?php

declare(strict_types=1);

use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Timber\Post;

/*
 |--------------------------------------------------------------------------
 | Pest configuration of a Foehn project
 |--------------------------------------------------------------------------
 |
 | Written by studiometa/foehn-base-dev on each `composer install` and
 | `composer update`. Do not change this file: the next Composer run writes it
 | again. Add your own helpers and `uses()` calls in
 | config/scaffold/tests/php/Pest.php.append, without the `<?php` tag.
 */

/**
 * Create a fake ViewEngineInterface for testing.
 *
 * The engine records the templates of the last call in `$templates`: the template
 * of render(), or the list that renderFirst() received.
 */
function createFakeViewEngine(?Closure $renderCallback = null): ViewEngineInterface
{
    return new class($renderCallback) implements ViewEngineInterface {
        /** @var string[]|null */
        public ?array $templates = null;

        private array $shared = [];

        public function __construct(
            private readonly ?Closure $renderCallback = null,
        ) {}

        public function render(string $template, array|object $context = []): string
        {
            $this->templates = [$template];

            if ($this->renderCallback) {
                return ($this->renderCallback)($template, $context);
            }

            return '';
        }

        public function renderFirst(array $templates, array|object $context = []): string
        {
            $html = $this->render($templates[0] ?? '', $context);
            $this->templates = $templates;

            return $html;
        }

        public function exists(string $template): bool
        {
            return true;
        }

        public function share(string $key, mixed $value): void
        {
            $this->shared[$key] = $value;
        }

        public function getShared(): array
        {
            return $this->shared;
        }
    };
}

/**
 * Create a Timber post without WordPress behind it.
 *
 * Timber's constructor is protected and its factory queries the database, so the
 * subclass only sets the ID a controller passes to WordPress functions.
 */
function createFakePost(int $id = 1): Post
{
    return new class($id) extends Post {
        public function __construct(int $id)
        {
            $this->ID = $id;
            $this->id = $id;
        }
    };
}
