<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Contracts\MultilingualWriter;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Format;
use WP_Error;
use WP_Term;

/**
 * Translates the navigation menu of a theme location into one language, with the structure of the source menu.
 *
 * Føhn does what WPML does with "the same structure as the default language": it makes a new menu, copies each
 * item, and gives the menu to the location in the target language. An item that points to a post or a term gets
 * the translation of that post or term. An item whose target has no published translation is left out, and so are
 * its children. A custom link keeps its URL, unless it points to a page of the site that has a translation, to
 * the home page or to the archive of a post type: it then points to the page of the target language. The title,
 * the "title attribute" and the description of an item are translated when the item has them. An item with no
 * title of its own shows the title of its target, which is already translated.
 *
 * Føhn never changes a menu that a person made or changed. It stores two digests on the menu term. The source
 * digest is the one of the source menu, with the target of each item in the target language. The digest is the
 * one of the translated menu as Føhn wrote it. A menu with no digest is the work of a person. A menu with a
 * different digest was changed by a person. The menu is rebuilt only when it is as Føhn wrote it and the source
 * changed: an item, its order, its text, or the translation or the publication of a target.
 *
 * Block themes keep their menus in `wp_navigation` posts. Føhn does not translate them.
 */
final readonly class MenuTranslator
{
    private MenuMapper $mapper;

    public function __construct(
        Multilingual $multilingual,
        private MultilingualWriter $writer,
        private string $source,
    ) {
        $this->mapper = new MenuMapper($multilingual, $writer, $source);
    }

    /**
     * Whether a location has a menu in the source language.
     */
    public function hasSource(string $location): bool
    {
        return $this->menu($this->writer->menu($location, $this->source)) !== null;
    }

    /**
     * The name of the menu of a location in the source language, or an empty string.
     */
    public function name(string $location): string
    {
        return $this->menu($this->writer->menu($location, $this->source))->name ?? '';
    }

    /**
     * The id of the menu of a location in a language, or 0.
     */
    public function menuId(string $location, string $code): int
    {
        return $this->menu($this->writer->menu($location, $code))->term_id ?? 0;
    }

    /**
     * The state of the translation of the menu of a location in a language.
     */
    public function status(string $location, string $code): Status
    {
        $target = $this->menu($this->writer->menu($location, $code));

        if ($target === null) {
            return Status::Untranslated;
        }

        $written = (string) get_term_meta($target->term_id, ContentMeta::DIGEST, true);

        // No digest: Føhn never made the menu. A different digest: a person changed it.
        if ($written === '') {
            return Status::Unmanaged;
        }

        if ($written !== $this->ownDigest($target)) {
            return Status::Edited;
        }

        $source = $this->menu($this->writer->menu($location, $this->source));
        $sourceDigest = (string) get_term_meta($target->term_id, ContentMeta::SOURCE_DIGEST, true);

        return $source === null || $sourceDigest === self::digestOf($this->mapper->plan($source, $code))
            ? Status::Translated
            : Status::Outdated;
    }

    /**
     * The menu that Føhn wrote and a person changed, when the source menu changed since. Null for any other menu.
     *
     * A run never rebuilds it, so a person must check it.
     */
    public function editedOutdated(string $location, string $code): ?WP_Term
    {
        $target = $this->menu($this->writer->menu($location, $code));
        $source = $this->menu($this->writer->menu($location, $this->source));

        if ($target === null || $source === null) {
            return null;
        }

        $written = (string) get_term_meta($target->term_id, ContentMeta::DIGEST, true);

        if ($written === '' || $written === $this->ownDigest($target)) {
            return null;
        }

        $sourceDigest = (string) get_term_meta($target->term_id, ContentMeta::SOURCE_DIGEST, true);

        return $sourceDigest === self::digestOf($this->mapper->plan($source, $code)) ? null : $target;
    }

    /**
     * Create or rebuild the menu of a location in a language.
     *
     * @throws \Studiometa\Foehn\Translate\Exceptions\IncompleteException When the time budget ends or the memory lacks a text and there is no translator.
     * @throws TranslatorException When the translator or WordPress fails.
     */
    public function translate(string $location, TargetLanguage $language, SegmentTranslator $segments): Outcome
    {
        $source = $this->menu($this->writer->menu($location, $this->source));
        $status = $this->status($location, $language->code);

        if ($source === null || $status === Status::Translated) {
            return Outcome::UpToDate;
        }

        if ($status->isHuman()) {
            if ($status->learnsFrom()) {
                $this->learn($source, $location, $language->code, $segments->harvest);
            }

            return Outcome::leftAlone($status);
        }

        $plan = $this->mapper->plan($source, $language->code);

        // Every item of the source menu is left out: a menu with no item would be empty, and the menu of the source
        // language stays the one that visitors see.
        if ($plan === [] && $this->mapper->leftOut($source, $language->code) !== []) {
            return Outcome::Skipped;
        }

        $digest = self::digestOf($plan);
        // The texts come first: nothing is written when the budget ends here.
        $plan = $this->translated($plan, $segments);
        $existing = $this->menu($this->writer->menu($location, $language->code));

        // The menu has these items already (a digest that does not match is the only reason for a rebuild): keep
        // the digests, and write nothing.
        if ($existing !== null && self::digestOf($plan, $existing->name) === $this->ownDigest($existing)) {
            update_term_meta($existing->term_id, ContentMeta::SOURCE_DIGEST, $digest);
            update_term_meta($existing->term_id, ContentMeta::DIGEST, $this->ownDigest($existing));

            return Outcome::UpToDate;
        }

        $id = $existing->term_id ?? $this->create($source, $location, $language->code);
        $old = $existing !== null ? array_map(static fn(MenuItem $item): int => $item->id, MenuItem::inMenu($id)) : [];
        $ids = [];

        try {
            foreach (array_keys($plan) as $index) {
                $this->item($id, $plan, $index, $ids);
            }

            if ($existing === null) {
                $this->assign($location, $language->code, $id);
            }
        } catch (TranslatorException $exception) {
            // The menu stays as it was: the new items go, and so does a menu that was new.
            $this->delete($ids);

            if ($existing === null) {
                wp_delete_nav_menu($id);
            }

            throw $exception;
        }

        // The old items go once the new ones are saved.
        $this->delete($old);

        $saved = $this->menu($id) ?? throw new TranslatorException(sprintf('The menu %d is not readable.', $id));

        update_term_meta($id, ContentMeta::SOURCE_DIGEST, $digest);
        update_term_meta($id, ContentMeta::DIGEST, $this->ownDigest($saved));
        update_term_meta($id, ContentMeta::AI_TRANSLATED, '1');

        return $existing === null ? Outcome::Created : Outcome::Updated;
    }

    /**
     * The items of the source menu that a translated menu leaves out, because their target has no published
     * translation in the language.
     *
     * @return list<MenuItem>
     */
    public function leftOut(string $location, string $code): array
    {
        $source = $this->menu($this->writer->menu($location, $this->source));

        return $source === null ? [] : $this->mapper->leftOut($source, $code);
    }

    /**
     * Teach the memory what a person wrote in a menu that Føhn translated: the texts of its items, paired with the
     * texts of the items of the source menu. The menus are paired only when the source menu did not change since,
     * and the items are the same.
     */
    private function learn(WP_Term $source, string $location, string $code, Harvest $harvest): int
    {
        $target = $this->menu($this->writer->menu($location, $code));

        if ($target === null || (string) get_term_meta($target->term_id, ContentMeta::AI_TRANSLATED, true) === '') {
            return 0;
        }

        $plan = $this->mapper->plan($source, $code);

        // The items are paired by position, so the source menu must not have changed since.
        if ((string) get_term_meta($target->term_id, ContentMeta::SOURCE_DIGEST, true) !== self::digestOf($plan)) {
            $harvest->unaligned[] = sprintf('menu %s', $location);

            return 0;
        }

        return $harvest->learn(
            sprintf('menu %s', $location),
            $this->textsOf($plan),
            $this->textsOf(MenuItem::inMenu($target->term_id)),
        );
    }

    /**
     * The segments of the title, the title attribute and the description of the items of a menu.
     *
     * @param list<MenuItem> $items
     *
     * @return list<array{Format, string}>
     */
    private function textsOf(array $items): array
    {
        $segments = [];

        foreach ($items as $item) {
            if ($item->isSwitcher()) {
                continue;
            }

            foreach ([$item->title, $item->attrTitle, $item->description] as $text) {
                $segments = [...$segments, ...PostFields::segmentsOf($text)];
            }
        }

        return $segments;
    }

    /**
     * Create the menu of a location in a language, named as the source menu, with the code of the language.
     *
     * @throws TranslatorException When WordPress does not create the menu.
     */
    private function create(WP_Term $source, string $location, string $code): int
    {
        $created = wp_create_nav_menu(sprintf('%s (%s)', $source->name, $code));

        if ($created instanceof WP_Error) {
            throw new TranslatorException(sprintf(
                'WordPress did not create the menu of location "%s" for "%s": %s',
                $location,
                $code,
                $created->get_error_message(),
            ));
        }

        return $created;
    }

    /**
     * @throws TranslatorException When the plugin does not store the menu.
     */
    private function assign(string $location, string $code, int $menu): void
    {
        if (!$this->writer->setMenu($location, $code, $menu)) {
            throw new TranslatorException(sprintf(
                'The multilingual plugin did not store the menu of location "%s" for "%s".',
                $location,
                $code,
            ));
        }
    }

    /**
     * The plan with its texts translated: the title, the title attribute and the description of each item.
     *
     * @param list<MenuItem> $plan
     *
     * @return list<MenuItem>
     */
    private function translated(array $plan, SegmentTranslator $segments): array
    {
        /** @var list<array{Format, string}> $collected */
        $collected = [];
        $collect = static function (string $text, Format $format) use (&$collected): string {
            $collected[] = [$format, $text];

            return $text;
        };

        foreach ($plan as $item) {
            if ($item->isSwitcher()) {
                continue;
            }

            PostFields::leaf($item->title, $collect);
            PostFields::leaf($item->attrTitle, $collect);
            PostFields::leaf($item->description, $collect);
        }

        $found = $collected === [] ? [] : $segments->translate($collected);
        $lookup = static fn(string $text, Format $format): string => $found[$format->value][$text] ?? $text;

        return array_map(static fn(MenuItem $item): MenuItem => $item->isSwitcher()
            ? $item
            : $item->withTexts(
                PostFields::leaf($item->title, $lookup),
                PostFields::leaf($item->attrTitle, $lookup),
                PostFields::leaf($item->description, $lookup),
            ), $plan);
    }

    /**
     * Add an item to a menu, after its parent.
     *
     * @param list<MenuItem> $plan
     * @param array<int, int> $ids The id of each item that is added, by position in the plan.
     *
     * @throws TranslatorException When WordPress does not save the item.
     */
    private function item(int $menu, array $plan, int $index, array &$ids): int
    {
        if (array_key_exists($index, $ids)) {
            return $ids[$index];
        }

        $item = $plan[$index];
        $parent = $item->parent >= 0 ? $this->item($menu, $plan, $item->parent, $ids) : 0;

        // WordPress reads these arguments as it reads the form of the menu screen: slashed.
        $id = wp_update_nav_menu_item($menu, 0, [
            'menu-item-type' => $item->type,
            'menu-item-object' => $item->object,
            'menu-item-object-id' => $item->objectId,
            'menu-item-parent-id' => $parent,
            'menu-item-position' => $index + 1,
            'menu-item-title' => wp_slash($item->title),
            'menu-item-attr-title' => wp_slash($item->attrTitle),
            'menu-item-description' => wp_slash($item->description),
            'menu-item-url' => $item->url,
            'menu-item-target' => $item->target,
            'menu-item-classes' => $item->classes,
            'menu-item-xfn' => $item->xfn,
            'menu-item-status' => 'publish',
        ]);

        if ($id instanceof WP_Error) {
            throw new TranslatorException(sprintf('WordPress did not save a menu item: %s', $id->get_error_message()));
        }

        $item->saveMeta($id);

        return $ids[$index] = $id;
    }

    /**
     * @param array<int, int> $ids
     */
    private function delete(array $ids): void
    {
        foreach ($ids as $id) {
            wp_delete_post($id, true);
        }
    }

    /**
     * The digest of a menu as it is: its name and its items, with the parent of an item as a position.
     */
    private function ownDigest(WP_Term $menu): string
    {
        $items = MenuItem::inMenu($menu->term_id);
        $index = array_flip(array_map(static fn(MenuItem $item): int => $item->id, $items));

        return self::digestOf(array_map(static fn(MenuItem $item): MenuItem => $item->withParent(
            $index[$item->parent] ?? -1,
        ), $items), $menu->name);
    }

    /**
     * @param list<MenuItem> $items
     */
    private static function digestOf(array $items, string $name = ''): string
    {
        return sha1($name . "\0" . serialize(array_map(static fn(MenuItem $item): array => $item->fields(), $items)));
    }

    private function menu(int $id): ?WP_Term
    {
        $menu = $id > 0 ? wp_get_nav_menu_object($id) : false;

        return $menu instanceof WP_Term ? $menu : null;
    }
}
