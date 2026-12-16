<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

/**
 * The engine ran and failed: a non-zero exit, a timeout or an output that does not match the input.
 */
final class TranslationException extends BergamotException {}
