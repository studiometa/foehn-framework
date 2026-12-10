<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use RuntimeException;

/**
 * A scaffold that cannot be applied: a bad declaration, two packages that ship the
 * same file, or a merge conflict. Nothing is written when it is thrown.
 */
final class ScaffoldException extends RuntimeException {}
