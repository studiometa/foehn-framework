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

    public function isTranslatedTaxonomy(string $taxonomy): bool
    {
        return false;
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
    }

    public function linkTranslations(array $codeToId, string $type): void
    {
        foreach ($codeToId as $id) {
            $this->groups[$id] = $codeToId;
        }
    }
}
