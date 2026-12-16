<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

/**
 * The review state of a post or a term that Føhn translated. A person reads it in the admin.
 *
 * The state is not the same as {@see Status}: it tells a person what to do. A translation that a person
 * wrote has no review state.
 */
enum Review: string
{
    /** The text is as the machine wrote it, and nobody approved it. */
    case Machine = 'machine';

    /** A person approved the text of the machine, with no change. */
    case Reviewed = 'reviewed';

    /** A person changed the text. */
    case Edited = 'edited';

    /** The source changed since. The next run translates the text again. */
    case Outdated = 'outdated';

    /** A person changed the text, and the source changed since. A run never overwrites it: a person must check it. */
    case EditedOutdated = 'edited_outdated';

    /**
     * The state from what is known of a translation.
     */
    public static function of(bool $edited, bool $outdated, bool $reviewed): self
    {
        return match (true) {
            $edited && $outdated => self::EditedOutdated,
            $edited => self::Edited,
            $outdated => self::Outdated,
            $reviewed => self::Reviewed,
            default => self::Machine,
        };
    }

    /**
     * The states of a value of the filter of the list tables: `machine`, `reviewed`, `edited` or `outdated`.
     *
     * `edited` and `outdated` include the translations that are both.
     *
     * @return list<self>
     */
    public static function filter(string $value): array
    {
        return match ($value) {
            'machine' => [self::Machine],
            'reviewed' => [self::Reviewed],
            'edited' => [self::Edited, self::EditedOutdated],
            'outdated' => [self::Outdated, self::EditedOutdated],
            default => [],
        };
    }

    /**
     * Whether a person must look at the translation: nobody approved it, or the source changed under a change.
     */
    public function needsPerson(): bool
    {
        return $this === self::Machine || $this === self::EditedOutdated;
    }

    /**
     * Whether a person changed the text.
     */
    public function hasEdit(): bool
    {
        return $this === self::Edited || $this === self::EditedOutdated;
    }

    /**
     * Whether the text is still the text of the machine, so that a theme can say so.
     */
    public function isMachine(): bool
    {
        return $this === self::Machine || $this === self::Outdated;
    }

    /**
     * The state in a few plain words, for a line of the command line.
     */
    public function plain(): string
    {
        return match ($this) {
            self::Machine => 'machine translation, not approved',
            self::Reviewed => 'reviewed',
            self::Edited => 'edited',
            self::Outdated => 'outdated',
            self::EditedOutdated => 'edited and outdated',
        };
    }

    /**
     * The name of the state for a person.
     */
    public function label(): string
    {
        return match ($this) {
            self::Machine => __('Machine', 'foehn'),
            self::Reviewed => __('Reviewed', 'foehn'),
            self::Edited => __('Edited', 'foehn'),
            self::Outdated => __('Outdated', 'foehn'),
            self::EditedOutdated => __('Edited, outdated', 'foehn'),
        };
    }
}
