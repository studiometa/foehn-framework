<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use Studiometa\Foehn\Translations\TranslationMode;

/**
 * The modes that a field gets from the structure that contains it.
 */
final class OwnedModes
{
    /**
     * The mode of a field in the rows of a structure that the translation owns. The translation owns the text in a
     * row too, even when the field says "translate": a row of the source is not the row of the translation after a
     * person moved it.
     */
    public static function inRow(?TranslationMode $mode, ?TranslationMode $implicit, bool $row): ?TranslationMode
    {
        if (!$row || !$implicit?->isOnce() || $mode === null || $mode === TranslationMode::Ignore) {
            return $mode;
        }

        return $mode->translatesText() ? TranslationMode::TranslateOnce : TranslationMode::CopyOnce;
    }

    /**
     * The mode of the reference of a group: ACF needs it to read the group, and the group has no value to translate.
     */
    public static function group(?TranslationMode $mode, ?TranslationMode $implicit): TranslationMode
    {
        return $mode?->isOnce() || $implicit?->isOnce() ? TranslationMode::CopyOnce : TranslationMode::Copy;
    }
}
