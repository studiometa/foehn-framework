<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Exceptions;

/**
 * A translator cannot run at all: the engine or its models are not installed. The commands report the
 * language as "skipped: <reason>".
 */
final class UnavailableException extends TranslatorException {}
