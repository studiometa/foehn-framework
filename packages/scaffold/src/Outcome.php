<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * What a run does, or would do, to one file of the project.
 */
enum Outcome: string
{
    /** The file does not exist, and the run writes it. */
    case Created = 'created';

    /** The `managed` file differs from what the packages ask for, and the run writes it again. */
    case Updated = 'updated';

    /** The run merges the change of the package into the `merge` file of the project. */
    case Merged = 'merged';

    /** The change of the package and the change of the project touch the same lines. */
    case Conflict = 'conflict';

    /** The file is already in the state that the packages ask for. */
    case Unchanged = 'unchanged';

    /** The project owns the file, and the run does not change it. */
    case Kept = 'kept';

    /** The project opts the file out. */
    case Excluded = 'excluded';

    /**
     * Whether the run writes the file.
     */
    public function writes(): bool
    {
        return match ($this) {
            self::Created, self::Updated, self::Merged, self::Conflict => true,
            default => false,
        };
    }
}
