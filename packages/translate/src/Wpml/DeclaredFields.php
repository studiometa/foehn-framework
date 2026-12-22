<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Wpml;

use Studiometa\Foehn\Attributes\AsPostMeta;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Discovery\PostMetaDiscovery;
use Studiometa\Foehn\Inspect\DiscoveredItems;
use Studiometa\Foehn\Translations\TranslationMode;

/**
 * The translation modes that the project declares on its fields, read from the discovery data.
 *
 * A post meta has its mode in `#[AsPostMeta(translation: ...)]`. An ACF field has it in its `translation`
 * setting, or in the `translation` of its `#[AsAcfFieldGroup]`: the field groups are read from the classes that
 * discovery found, so the ACF plugin does not have to be active. When ACF is active, its registry is read too, so
 * that a field that no class declares (an ACF field group saved in the admin, or registered by a plugin) is
 * known, and shows in the list of the fields that have no mode.
 */
final class DeclaredFields
{
    /**
     * The filter that gives the declarations of a package: a list of `['key' => ..., 'mode' => TranslationMode, 'type' => ...,
     * 'objectType' => 'post'|'term', 'subtype' => ...]`. Only the key and the mode are required.
     */
    public const string FILTER = 'foehn/translation/fields';

    private const string ACF_DISCOVERY = 'Studiometa\\Foehn\\Discovery\\AcfFieldGroupDiscovery';

    /** @var list<Declaration>|null */
    private ?array $all = null;

    /** @var list<string> */
    private array $warnings = [];

    public function __construct(
        private readonly ?DiscoveryRunner $runner = null,
    ) {}

    /**
     * Every declaration of the project: the post meta, then the ACF fields.
     *
     * @return list<Declaration>
     */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $declarations = [...$this->postMeta(), ...$this->acf()];
        $known = [];

        foreach ($declarations as $declaration) {
            $known[$declaration->objectType . ':' . $declaration->key] = true;
        }

        // The fields that no class declares: the ACF registry knows them too.
        foreach ($this->registry() as $declaration) {
            if (isset($known[$declaration->objectType . ':' . $declaration->key])) {
                continue;
            }

            $declarations[] = $declaration;
        }

        return $this->all = $declarations;
    }

    /**
     * What went wrong while the declarations were read.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        $this->all();

        return $this->warnings;
    }

    /**
     * The declared post meta of a post type, or of a taxonomy, by key.
     *
     * @param 'post'|'term' $objectType
     *
     * @return array<string, Declaration>
     */
    public function meta(string $objectType, string $subtype): array
    {
        $found = [];

        foreach ($this->postMeta() as $declaration) {
            $applies =
                $declaration->objectType === $objectType
                && ($declaration->subtype === '' || $declaration->subtype === $subtype);

            if ($applies && $declaration->mode !== null) {
                $found[$declaration->key] = $declaration;
            }
        }

        return $found;
    }

    /**
     * @return list<Declaration>
     */
    private function postMeta(): array
    {
        $declarations = [];

        foreach ($this->items(PostMetaDiscovery::class) as $item) {
            $attribute = $item['attribute'] ?? null;

            if (!$attribute instanceof AsPostMeta || !in_array($attribute->objectType, ['post', 'term'], true)) {
                continue;
            }

            $declarations[] = new Declaration(
                key: $attribute->key,
                objectType: $attribute->objectType === 'term' ? 'term' : 'post',
                mode: $attribute->translation,
                type: $attribute->control ?? $attribute->type,
                source: sprintf(
                    '#[AsPostMeta(key: \'%s\')] on %s',
                    $attribute->key,
                    (string) ($item['className'] ?? ''),
                ),
                subtype: (string) ($item['objectSubtype'] ?? ''),
            );
        }

        return [...$declarations, ...$this->filtered()];
    }

    /**
     * The fields that code declares at run time, for the meta that an attribute cannot declare: a package that
     * registers a key only when its configuration says so.
     *
     * @return list<Declaration>
     */
    private function filtered(): array
    {
        $declarations = [];
        $fields = apply_filters(self::FILTER, []);

        foreach (is_array($fields) ? $fields : [] as $field) {
            $mode = is_array($field) ? $field['mode'] ?? null : null;

            if (!(is_array($field) && is_string($field['key'] ?? null) && $mode instanceof TranslationMode)) {
                continue;
            }

            $declarations[] = new Declaration(
                key: $field['key'],
                objectType: ($field['objectType'] ?? 'post') === 'term' ? 'term' : 'post',
                mode: $mode,
                type: (string) ($field['type'] ?? ''),
                source: sprintf("the filter %s, key '%s'", self::FILTER, $field['key']),
                subtype: (string) ($field['subtype'] ?? ''),
            );
        }

        return $declarations;
    }

    /**
     * @return list<Declaration>
     */
    private function acf(): array
    {
        $acf = new AcfDeclarations();
        $declarations = $acf->read($this->items(self::ACF_DISCOVERY));
        $this->warnings = [...$this->warnings, ...$acf->warnings()];

        return $declarations;
    }

    /**
     * The fields of the ACF registry: the groups and the fields that ACF has, whoever declared them.
     *
     * @return list<Declaration>
     */
    private function registry(): array
    {
        if (!function_exists('acf_get_field_groups') || !function_exists('acf_get_fields')) {
            return [];
        }

        /** @var list<array<string, mixed>> $groups */
        $groups = array_values(acf_get_field_groups());
        $fields = static fn(array $group): array => acf_get_fields($group) ?: [];

        return new AcfDeclarations()->readRegistry($groups, $fields);
    }

    /**
     * @param class-string<\Tempest\Discovery\Discovery>|string $discovery
     *
     * @return list<array<string, mixed>>
     */
    private function items(string $discovery): array
    {
        if ($this->runner === null) {
            return [];
        }

        /** @var class-string<\Tempest\Discovery\Discovery> $discovery */
        return new DiscoveredItems($this->runner)->of($discovery);
    }
}
