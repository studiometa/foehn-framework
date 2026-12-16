<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Wpml;

/**
 * The result of {@see WpmlConfig::generate()}.
 */
final readonly class Generated
{
    /**
     * @param string $xml The content of `wpml-config.xml`.
     * @param list<string> $warnings What a person should know, such as a field declared twice.
     * @param list<Declaration> $undeclared The fields with no mode, in the order of the file.
     */
    public function __construct(
        public string $xml,
        public array $warnings = [],
        public array $undeclared = [],
    ) {}
}
