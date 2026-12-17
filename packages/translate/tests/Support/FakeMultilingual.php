<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support;

use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Contracts\MultilingualWriter;
use WP_Post;
use WP_Term;

/**
 * A multilingual plugin in memory, that reads and writes: the translations of a post are a group by source id.
 */
final class FakeMultilingual implements Multilingual, MultilingualWriter
{
    /**
     * @var array<int, array<string, int>> The group of each post id, as code => id.
     */
    public array $groups = [];

    /**
     * @var array<int, string> The language of each post id.
     */
    public array $languageOf = [];

    public function defaultLanguage(): string
    {
        return 'en';
    }

    public function currentLanguage(): string
    {
        return 'en';
    }

    public function adminLanguage(): ?string
    {
        return null;
    }

    public function languages(): array
    {
        return ['en' => 'English', 'fr' => 'Français'];
    }

    public function isTranslatedPostType(string $postType): bool
    {
        return $postType !== 'attachment';
    }

    /**
     * @var list<string> The taxonomies that the plugin translates.
     */
    public array $translatedTaxonomies = [];

    public function isTranslatedTaxonomy(string $taxonomy): bool
    {
        return in_array($taxonomy, $this->translatedTaxonomies, true);
    }

    public function language(WP_Post|WP_Term $object): ?string
    {
        return $this->languageOf[$object instanceof WP_Post ? $object->ID : $object->term_id] ?? null;
    }

    public function translations(WP_Post|WP_Term $object): array
    {
        return $this->allTranslations($object);
    }

    public function allTranslations(WP_Post|WP_Term $object): array
    {
        $id = $object instanceof WP_Post ? $object->ID : $object->term_id;

        return $this->groups[$id] ?? [($this->languageOf[$id] ?? 'en') => $id];
    }

    public function url(string $language): string
    {
        return '/' . $language . '/';
    }

    public function queryLanguage(?string $language): string
    {
        return $language ?? '';
    }

    public function inLanguage(string $language, callable $callback): mixed
    {
        return $callback();
    }

    public function switcher(): array
    {
        return [];
    }

    public function setLanguage(WP_Post|WP_Term $object, string $code): void
    {
        $this->languageOf[$object instanceof WP_Post ? $object->ID : $object->term_id] = $code;
    }

    /**
     * @var list<array{int, int, string}> The posts that were copied, as [from, to, code].
     */
    public array $copies = [];

    public function copyPost(WP_Post $from, WP_Post $to, string $code): void
    {
        $this->copies[] = [$from->ID, $to->ID, $code];

        if ($this->onCopyPost !== null) {
            ($this->onCopyPost)($from, $to);
        }
    }

    /**
     * What Polylang does when it copies a post, for a test of the meta that it copies: given the source and the translation.
     *
     * @var (\Closure(WP_Post, WP_Post): void)|null
     */
    public ?\Closure $onCopyPost = null;

    /**
     * What Polylang does when it copies a term: given the source and the translation.
     *
     * @var (\Closure(WP_Term, WP_Term): void)|null
     */
    public ?\Closure $onCopyTerm = null;

    /**
     * @var list<array{int, int, string}> The posts that got the terms of their source, as [from, to, code].
     */
    public array $missingTerms = [];

    /**
     * What copyMissingTerms answers.
     */
    public bool $assignsTerms = false;

    public function copyMissingTerms(WP_Post $from, WP_Post $to, string $code): bool
    {
        $this->missingTerms[] = [$from->ID, $to->ID, $code];

        return $this->assignsTerms;
    }

    /**
     * @var list<array{string, string, string, array<string, mixed>}> The terms that were added.
     */
    public array $insertedTerms = [];

    /**
     * The id of the next term that insertTerm adds, or the error it answers.
     */
    public int|\WP_Error $nextTerm = 100;

    public function insertTerm(string $name, string $taxonomy, string $code, array $args = []): int|\WP_Error
    {
        $this->insertedTerms[] = [$name, $taxonomy, $code, $args];

        if ($this->nextTerm instanceof \WP_Error) {
            return $this->nextTerm;
        }

        $id = $this->nextTerm++;
        $this->languageOf[$id] = $code;

        if (($args['translations'] ?? []) !== []) {
            $this->linkTranslations([...$args['translations'], $code => $id], 'term');
        }

        return $id;
    }

    /**
     * @var list<array{int, int, string}> The terms that were copied, as [from, to, code].
     */
    public array $termCopies = [];

    public function copyTerm(WP_Term $from, WP_Term $to, string $code): void
    {
        $this->termCopies[] = [$from->term_id, $to->term_id, $code];

        if ($this->onCopyTerm !== null) {
            ($this->onCopyTerm)($from, $to);
        }
    }

    /**
     * @var array<string, array<string, int>> The menu of each location, by location and language code.
     */
    public array $menus = [];

    /**
     * Whether setMenu stores the menu.
     */
    public bool $storesMenus = true;

    public function menu(string $location, string $code): int
    {
        return $this->menus[$location][$code] ?? 0;
    }

    /**
     * What a test runs when setMenu is called, before it stores the menu.
     */
    public ?\Closure $onSetMenu = null;

    public function setMenu(string $location, string $code, int $menuId): bool
    {
        if ($this->onSetMenu !== null) {
            ($this->onSetMenu)($menuId);
        }

        if ($this->storesMenus) {
            $this->menus[$location][$code] = $menuId;
        }

        return $this->storesMenus;
    }

    /**
     * @var array<string, string> The URL in another language, by source URL. Other URLs stay as they are.
     */
    public array $urlsIn = [];

    public function urlIn(string $url, string $code): string
    {
        return $this->urlsIn[$url] ?? $url;
    }

    public function linkTranslations(array $codeToId, string $type): void
    {
        foreach ($codeToId as $id) {
            $this->groups[$id] = $codeToId;
        }
    }
}
