<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * Who owns a scaffold file, and so what an update does to it.
 */
enum Mode: string
{
    /** The package owns the file. Each run writes it again, with the project's `.prepend` and `.append`. */
    case Managed = 'managed';

    /** The project owns the file. It is written once, when it does not exist. */
    case Seed = 'seed';

    /** Both own the file. An update merges the change of the package into the file of the project. */
    case Merge = 'merge';
}
