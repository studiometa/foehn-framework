<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console;

/**
 * The part every `make:` command shares: generate, write or plan, and report.
 *
 * A command only reads its own arguments and describes the file in a generation
 * request. The flags that do not depend on what is generated — `--force`, `--dry-run`
 * and `--format` — are read here, once, so every command takes them the same way and
 * a coding agent can drive any of them without reading its output as prose.
 *
 * Where the file goes follows the project when ProjectConventions is given: next to
 * the classes of the same kind, in their namespace, under their parent class.
 *
 * Nothing here asks a question. A value that is missing is the command's to report
 * as an error, and a file that exists is an error unless `--force` is given, so a run
 * without a terminal ends instead of waiting for an answer.
 */
final readonly class Scaffolder
{
    public const array FORMATS = ['text', 'json'];

    private const int PREVIEW_LINES = 50;

    public function __construct(
        private WpCli $cli,
        private ClassFileGenerator $generator,
        private ?ProjectConventions $conventions = null,
    ) {}

    /**
     * Generate the file a request describes, and write it unless `--dry-run` is given.
     *
     * @param array<string, mixed> $assocArgs The command's named arguments
     * @param string $summary What the command made, e.g. 'Block created'
     * @param list<string> $notes What to do next, one line each
     */
    public function scaffold(GenerationRequest $request, array $assocArgs, string $summary, array $notes = []): void
    {
        $this->scaffoldAll([$request], $assocArgs, $summary, $notes);
    }

    /**
     * Generate the files of several requests that belong together, such as a class and
     * its input DTO, and write them unless `--dry-run` is given.
     *
     * The first request is placed by the project conventions, and the others follow it
     * into the same directory and namespace. When one of the files exists and
     * `--force` is not given, no file is written: half of a set is not usable.
     *
     * @param non-empty-list<GenerationRequest> $requests
     * @param array<string, mixed> $assocArgs The command's named arguments
     * @param string $summary What the command made, e.g. 'Ability created'
     * @param list<string> $notes What to do next, one line each
     */
    public function scaffoldAll(array $requests, array $assocArgs, string $summary, array $notes = []): void
    {
        $format = $assocArgs['format'] ?? 'text';

        if (!is_string($format) || !in_array($format, self::FORMATS, true)) {
            $this->cli->error(sprintf(
                "Unknown format '%s'. Use %s.",
                is_string($format) ? $format : get_debug_type($format),
                implode(' or ', self::FORMATS),
            ));

            return;
        }

        $force = ($assocArgs['force'] ?? null) !== null;
        $dryRun = ($assocArgs['dry-run'] ?? null) !== null;

        $files = array_map($this->generator->generate(...), $this->place($requests));
        $statuses = array_map(fn(GeneratedFile $file): GenerationStatus => $this->generator->plan(
            $file,
            $force,
        ), $files);
        $blocked = in_array(GenerationStatus::Exists, $statuses, true);

        if (!$dryRun && !$blocked) {
            $statuses = array_map(fn(GeneratedFile $file): GenerationStatus => $this->generator->write(
                $file,
                $force,
            ), $files);
        }

        if ($format === 'json') {
            $this->cli->line($this->json($files, $statuses, $dryRun, $notes));
        }

        if ($format === 'text' && !$blocked) {
            $this->text($files, $statuses, $dryRun, $summary, $notes);
        }

        if ($blocked) {
            $this->refuse($files, $statuses);
        }
    }

    /**
     * Put the first request where the project keeps classes of its kind, and the
     * others beside it.
     *
     * @param non-empty-list<GenerationRequest> $requests
     * @return non-empty-list<GenerationRequest>
     */
    private function place(array $requests): array
    {
        $first = $this->conventions?->place($requests[0]) ?? $requests[0];
        $placed = [$first];

        foreach (array_slice($requests, 1) as $request) {
            $placed[] = $first->namespace === null
                ? $request
                : $request->placedIn($first->subdirectory, $first->namespace, $request->parent);
        }

        return $placed;
    }

    /**
     * @param list<GeneratedFile> $files
     * @param list<GenerationStatus> $statuses
     */
    private function refuse(array $files, array $statuses): void
    {
        $existing = [];

        foreach ($files as $index => $file) {
            if ($statuses[$index] !== GenerationStatus::Exists) {
                continue;
            }

            $existing[] = "File already exists: {$this->cli->getRelativePath($file->path)}";
        }

        $this->cli->error(implode("\n", $existing) . "\n" . 'Use --force to overwrite.');
    }

    /**
     * @param list<GeneratedFile> $files
     * @param list<GenerationStatus> $statuses
     * @param list<string> $notes
     */
    private function json(array $files, array $statuses, bool $dryRun, array $notes): string
    {
        $entries = [];

        foreach ($files as $index => $file) {
            $entry = ['path' => $file->path, 'status' => $statuses[$index]->value];

            // A dry run reports what it would write; a real run wrote it, and the file is there to read.
            if ($dryRun) {
                $entry['contents'] = $file->contents;
            }

            $entries[] = $entry;
        }

        return (string) json_encode(
            ['dryRun' => $dryRun, 'files' => $entries, 'notes' => $notes],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param list<GeneratedFile> $files
     * @param list<GenerationStatus> $statuses
     * @param list<string> $notes
     */
    private function text(array $files, array $statuses, bool $dryRun, string $summary, array $notes): void
    {
        if ($dryRun) {
            foreach ($files as $index => $file) {
                $this->preview($file, $statuses[$index]);
            }

            return;
        }

        $paths = array_map(fn(GeneratedFile $file): string => $this->cli->getRelativePath($file->path), $files);

        $this->cli->success("{$summary}: " . implode(', ', $paths));

        if ($notes === []) {
            return;
        }

        $this->cli->line('');

        foreach ($notes as $note) {
            $this->cli->log($note);
        }
    }

    /**
     * Show what a generated file would contain, without writing it.
     */
    private function preview(GeneratedFile $file, GenerationStatus $status): void
    {
        $verb = $status === GenerationStatus::WouldOverwrite ? 'Would overwrite:' : 'Would create:';

        $this->cli->line('');
        $this->cli->log($this->cli->colorize("%Y{$verb}%n"));
        $this->cli->log("  → {$this->cli->getRelativePath($file->path)}");
        $this->cli->line('');
        $this->cli->log($this->cli->colorize('%YWith content:%n'));
        $this->cli->line('');

        $lines = explode("\n", $file->contents);

        foreach (array_slice($lines, 0, self::PREVIEW_LINES) as $line) {
            $this->cli->line('  ' . $line);
        }

        if (count($lines) > self::PREVIEW_LINES) {
            $this->cli->line('');
            $this->cli->log($this->cli->colorize(
                '%C  ... (' . (count($lines) - self::PREVIEW_LINES) . ' more lines)%n',
            ));
        }
    }
}
