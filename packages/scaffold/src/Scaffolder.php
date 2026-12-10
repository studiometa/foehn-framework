<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * Plan and write the scaffold files of a project.
 *
 * Planning and writing are separate: `--check` plans and writes nothing, and a
 * conflict in one file stops the run before it writes any file.
 */
final class Scaffolder
{
    /** The folder of the project with the `.prepend` and `.append` files. */
    public const string PROJECT_FILES = 'config/scaffold';

    public function __construct(
        private readonly string $projectRoot,
        private readonly ProjectConfig $config,
        private readonly GitMerger $merger = new GitMerger(),
    ) {}

    /**
     * @param array<string, ScaffoldFile> $files The file that wins, by destination.
     * @param array<string, string>       $paths The directory of each package, by name.
     * @param array<string, string>       $bases The file of the previous package version, by destination.
     *
     * @return list<Change>
     */
    public function plan(array $files, array $paths, array $bases = []): array
    {
        $changes = [];

        foreach ($files as $destination => $file) {
            $changes[] = $this->planFile($file, $paths[$file->package] ?? null, $bases[$destination] ?? null);
        }

        return $changes;
    }

    /**
     * Write the files that the plan changes.
     *
     * @param list<Change> $changes
     * @param bool         $withConflicts Write the conflict markers, to resolve by hand. Otherwise a conflict writes nothing.
     * @param string       $hint          What to do on a conflict, after the error message.
     */
    public function write(array $changes, bool $withConflicts = false, string $hint = ''): void
    {
        $conflicts = array_filter($changes, static fn(Change $change): bool => $change->outcome === Outcome::Conflict);

        if ($conflicts !== [] && !$withConflicts) {
            throw new ScaffoldException(trim(sprintf(
                'The scaffold has a conflict in %s. No file was written. %s',
                implode(', ', array_map(static fn(Change $change): string => $change->file->destination, $conflicts)),
                $hint,
            )));
        }

        foreach ($changes as $change) {
            if (!$change->outcome->writes() || $change->contents === null) {
                continue;
            }

            $path = $this->projectRoot . '/' . $change->file->destination;

            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0o755, true);
            }

            if (file_put_contents($path, $change->contents) === false) {
                throw new ScaffoldException(sprintf('Cannot write %s.', $change->file->destination));
            }

            if ($change->executable) {
                chmod($path, (fileperms($path) & 0o777) | 0o111);
            }
        }
    }

    private function planFile(ScaffoldFile $file, ?string $packagePath, ?string $base): Change
    {
        $mode = $this->config->modeOf($file);

        if ($this->config->isExcluded($file->destination)) {
            return new Change($file, $mode, Outcome::Excluded);
        }

        $source = ($packagePath ?? '') . '/' . $file->source;

        if ($packagePath === null || !is_file($source)) {
            throw new ScaffoldException(sprintf(
                '%s: the source "%s" of "%s" does not exist.',
                $file->package,
                $file->source,
                $file->destination,
            ));
        }

        $new = (string) file_get_contents($source);
        $executable = is_executable($source);
        $target = $this->projectRoot . '/' . $file->destination;
        $current = is_file($target) ? (string) file_get_contents($target) : null;

        if ($current === null) {
            $contents = $mode === Mode::Managed ? $this->withProjectParts($file, $new) : $new;

            return new Change($file, $mode, Outcome::Created, $contents, $executable);
        }

        return match ($mode) {
            Mode::Managed => $this->planManaged($file, $current, $new, $executable),
            Mode::Seed => new Change($file, $mode, Outcome::Kept),
            Mode::Merge => $this->planMerge($file, $current, $base, $new),
        };
    }

    private function planManaged(ScaffoldFile $file, string $current, string $new, bool $executable): Change
    {
        $expected = $this->withProjectParts($file, $new);

        if ($current === $expected) {
            return new Change($file, Mode::Managed, Outcome::Unchanged);
        }

        return new Change($file, Mode::Managed, Outcome::Updated, $expected, $executable);
    }

    private function planMerge(ScaffoldFile $file, string $current, ?string $base, string $new): Change
    {
        if (self::hasConflictMarkers($current)) {
            return new Change($file, Mode::Merge, Outcome::Conflict, $current);
        }

        if ($current === $new) {
            return new Change($file, Mode::Merge, Outcome::Unchanged);
        }

        // With no previous version, nothing tells which lines the package changed:
        // the file of the project stays as it is.
        if ($base === null) {
            return new Change($file, Mode::Merge, Outcome::Kept);
        }

        $result = $this->merger->merge($current, $base, $new, $file->package);

        if ($result->conflict) {
            return new Change($file, Mode::Merge, Outcome::Conflict, $result->contents);
        }

        if ($result->contents === $current) {
            return new Change($file, Mode::Merge, Outcome::Unchanged);
        }

        return new Change($file, Mode::Merge, Outcome::Merged, $result->contents);
    }

    /**
     * The file of the package between the `.prepend` and the `.append` of the project.
     */
    private function withProjectParts(ScaffoldFile $file, string $contents): string
    {
        $base = $this->projectRoot . '/' . self::PROJECT_FILES . '/' . $file->destination;
        $prepend = is_file($base . '.prepend') ? (string) file_get_contents($base . '.prepend') : '';
        $append = is_file($base . '.append') ? (string) file_get_contents($base . '.append') : '';

        return $prepend . $contents . $append;
    }

    /**
     * Whether a file still has the markers of a conflict that nobody resolved.
     */
    public static function hasConflictMarkers(string $contents): bool
    {
        return preg_match('/^<{7} .*^={7}$.*^>{7} /ms', $contents) === 1;
    }
}
