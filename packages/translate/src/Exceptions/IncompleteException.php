<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Exceptions;

/**
 * A post cannot be translated in this run: the time budget ended, or no translator is there for the
 * segments that the memory does not have. What was translated stays in the memory.
 */
final class IncompleteException extends TranslatorException {}
