<?php

declare(strict_types=1);

/**
 * The Polylang classes that the translation of the strings uses, in memory.
 *
 * `PLL_Admin_Strings::$registered` is the list of the screen of Polylang. `$GLOBALS['pll_stub_mo']` holds the
 * translations of each language, by source text, as `PLL_MO` stores them in the language term.
 * `PLL()->model->get_language()` (the `PLL()` of the Polylang stubs gives `$GLOBALS['polylang']`) answers with
 * `$GLOBALS['pll_stub_languages_objects']`.
 */

/**
 * Empty the strings, their translations and the languages of a test, with the language "fr" (term 900).
 */
function stringStubsReset(): void
{
    PLL_Admin_Strings::$registered = [];
    $GLOBALS['pll_stub_mo'] = [];
    $GLOBALS['pll_stub_languages_objects'] = ['fr' => new PLL_Language('fr', 900)];
    $GLOBALS['polylang'] = (object) ['model' => new class {
        public function get_language(string $code): object|false
        {
            return $GLOBALS['pll_stub_languages_objects'][$code] ?? false;
        }
    }];
}

/**
 * Register a string, as `pll_register_string()` does.
 */
function stringStub(string $name, string $text, string $context = 'WordPress', bool $multiline = false): void
{
    PLL_Admin_Strings::$registered[md5($text)] = compact('name', 'context', 'multiline') + ['string' => $text];
}

if (!class_exists('PLL_Language')) {
    class PLL_Language
    {
        public function __construct(
            public string $slug = '',
            public int $term_id = 0,
        ) {}
    }
}

if (!class_exists('PLL_Admin_Strings')) {
    class PLL_Admin_Strings
    {
        /** @var array<string, array<string, mixed>> */
        public static array $registered = [];

        /**
         * @return array<string, array<string, mixed>>
         */
        public static function &get_strings(): array
        {
            return self::$registered;
        }
    }
}

if (!class_exists('PLL_MO')) {
    class PLL_MO
    {
        /** @var array<string, string> */
        public array $entries = [];

        public function import_from_db(PLL_Language $language): void
        {
            $this->entries = $GLOBALS['pll_stub_mo'][$language->slug] ?? [];
        }

        public function export_to_db(PLL_Language $language): void
        {
            $GLOBALS['pll_stub_mo'][$language->slug] = $this->entries;
        }

        public function make_entry(string $source, string $translation): object
        {
            return (object) ['singular' => $source, 'translation' => $translation];
        }

        public function add_entry(object $entry): void
        {
            $this->entries[$entry->singular] = $entry->translation;
        }

        public function delete_entry(string $source): void
        {
            unset($this->entries[$source]);
        }

        public function translate_if_any(string $source): string
        {
            return $this->entries[$source] ?? '';
        }
    }
}
