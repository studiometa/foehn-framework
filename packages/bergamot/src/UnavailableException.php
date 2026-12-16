<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

/**
 * The engine cannot run: no `proc_open`, no binary for this platform, or no model for the pair.
 */
final class UnavailableException extends BergamotException {}
