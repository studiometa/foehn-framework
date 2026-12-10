<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * What a run does to one file of the project, before it writes anything.
 */
final readonly class Change
{
    /**
     * @param ScaffoldFile $file       The file that wins for the destination.
     * @param Mode         $mode       The mode of the file, after the override of the project.
     * @param Outcome      $outcome    What the run does to the file.
     * @param string|null  $contents   The contents to write, when the run writes the file.
     * @param bool         $executable Whether the source in the package is executable.
     */
    public function __construct(
        public ScaffoldFile $file,
        public Mode $mode,
        public Outcome $outcome,
        public ?string $contents = null,
        public bool $executable = false,
    ) {}

    /**
     * Whether `--check` reports the file as not in the state that the packages ask for.
     *
     * A `seed` file belongs to the project after its first write, so the check
     * ignores it, even when it is missing.
     */
    public function failsCheck(): bool
    {
        return $this->mode !== Mode::Seed && $this->outcome->writes();
    }
}
