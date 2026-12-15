<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Attributes\AsFilter;

/**
 * The meta keys of a machine translation of a post.
 *
 * The source digest is the digest of the source post when it was translated. The digest is the digest
 * of the translation as Føhn wrote it: a translation whose current digest differs was edited by a person.
 * Polylang copies and synchronizes some meta of a post to its translations, so the keys are taken out
 * of its list: a copy would give a translation the digests of its source.
 */
final class ContentMeta
{
    public const string SOURCE_DIGEST = '_foehn_translate_source_digest';

    public const string DIGEST = '_foehn_translate_digest';

    public const string AI_TRANSLATED = '_foehn_translate_ai_translated';

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return [self::SOURCE_DIGEST, self::DIGEST, self::AI_TRANSLATED];
    }

    /**
     * The digest of the text of a post.
     */
    public static function digest(string $title, string $content, string $excerpt): string
    {
        return sha1($title . "\0" . $content . "\0" . $excerpt);
    }

    /**
     * Keep the keys out of the meta that Polylang copies or synchronizes.
     *
     * @param array<array-key, string> $keys
     *
     * @return list<string>
     */
    #[AsFilter('pll_copy_post_metas')]
    public function excludeFromPolylang(array $keys): array
    {
        return array_values(array_diff($keys, self::keys()));
    }
}
