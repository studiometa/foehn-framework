<?php

declare(strict_types=1);

use Studiometa\FoehnScaffold\Change;
use Studiometa\FoehnScaffold\Mode;
use Studiometa\FoehnScaffold\Outcome;
use Studiometa\FoehnScaffold\ProjectConfig;
use Studiometa\FoehnScaffold\Scaffolder;
use Studiometa\FoehnScaffold\ScaffoldException;
use Studiometa\FoehnScaffold\ScaffoldFile;

beforeEach(function () {
    $this->root = scaffoldDirectory();
    $this->package = scaffoldDirectory('package');

    /**
     * Plan one file of `acme/base`, whose source in the package has `$new`.
     */
    $this->plan = function (
        Mode $mode,
        string $new,
        ?string $base = null,
        ProjectConfig $config = new ProjectConfig(),
    ): Change {
        writeFile($this->package . '/scaffold/file.txt', $new);
        $file = new ScaffoldFile('config/file.txt', 'scaffold/file.txt', $mode, 'acme/base');
        $bases = $base === null ? [] : ['config/file.txt' => $base];

        return new Scaffolder($this->root, $config)->plan(
            ['config/file.txt' => $file],
            ['acme/base' => $this->package],
            $bases,
        )[0];
    };

    $this->project = fn(): string => (string) file_get_contents($this->root . '/config/file.txt');
});

afterEach(function () {
    removeDirectory($this->root);
    removeDirectory($this->package);
});

describe('managed', function () {
    it('creates a missing file', function () {
        $change = ($this->plan)(Mode::Managed, "package\n");

        expect($change->outcome)->toBe(Outcome::Created);
        expect($change->contents)->toBe("package\n");
    });

    it('writes the file again when the project changed it', function () {
        writeFile($this->root . '/config/file.txt', "changed\n");

        $change = ($this->plan)(Mode::Managed, "package\n");

        expect($change->outcome)->toBe(Outcome::Updated);
        expect($change->failsCheck())->toBeTrue();
    });

    it('changes nothing when the file is the same', function () {
        writeFile($this->root . '/config/file.txt', "package\n");

        $change = ($this->plan)(Mode::Managed, "package\n");

        expect($change->outcome)->toBe(Outcome::Unchanged);
        expect($change->failsCheck())->toBeFalse();
    });

    it('puts the .prepend and .append of the project around the file of the package', function () {
        writeFile($this->root . '/config/scaffold/config/file.txt.prepend', "# project, before\n");
        writeFile($this->root . '/config/scaffold/config/file.txt.append', "# project, after\n");

        $change = ($this->plan)(Mode::Managed, "package\n");

        expect($change->contents)->toBe("# project, before\npackage\n# project, after\n");
    });

    it('is unchanged when the file has the .append of the project', function () {
        writeFile($this->root . '/config/scaffold/config/file.txt.append', "after\n");
        writeFile($this->root . '/config/file.txt', "package\nafter\n");

        expect(($this->plan)(Mode::Managed, "package\n")->outcome)->toBe(Outcome::Unchanged);
    });

    it('keeps the executable bit of the source', function () {
        writeFile($this->package . '/scaffold/file.txt', "#!/bin/sh\n");
        chmod($this->package . '/scaffold/file.txt', 0o755);
        $scaffolder = new Scaffolder($this->root, new ProjectConfig());
        $file = new ScaffoldFile('deploy.sh', 'scaffold/file.txt', Mode::Managed, 'acme/base');

        $scaffolder->write($scaffolder->plan(['deploy.sh' => $file], ['acme/base' => $this->package]));

        expect(is_executable($this->root . '/deploy.sh'))->toBeTrue();
    });
});

describe('seed', function () {
    it('creates a missing file, without the .prepend of the project', function () {
        writeFile($this->root . '/config/scaffold/config/file.txt.prepend', "before\n");

        $change = ($this->plan)(Mode::Seed, "package\n");

        expect($change->outcome)->toBe(Outcome::Created);
        expect($change->contents)->toBe("package\n");
    });

    it('keeps the file of the project', function () {
        writeFile($this->root . '/config/file.txt', "project\n");

        expect(($this->plan)(Mode::Seed, "package\n")->outcome)->toBe(Outcome::Kept);
    });

    it('is ignored by the check, even when it is missing', function () {
        expect(($this->plan)(Mode::Seed, "package\n")->failsCheck())->toBeFalse();
    });
});

describe('merge', function () {
    it('creates a missing file', function () {
        expect(($this->plan)(Mode::Merge, "package\n", "old\n")->outcome)->toBe(Outcome::Created);
    });

    it('keeps the file of the project when there is no previous version', function () {
        writeFile($this->root . '/config/file.txt', "project\n");

        expect(($this->plan)(Mode::Merge, "package\n")->outcome)->toBe(Outcome::Kept);
    });

    it('merges the change of the package into the change of the project', function () {
        writeFile($this->root . '/config/file.txt', "one\ntwo\nthree\nfour\nfive project\n");

        $change = ($this->plan)(Mode::Merge, "one package\ntwo\nthree\nfour\nfive\n", "one\ntwo\nthree\nfour\nfive\n");

        expect($change->outcome)->toBe(Outcome::Merged);
        expect($change->contents)->toBe("one package\ntwo\nthree\nfour\nfive project\n");
        expect($change->failsCheck())->toBeTrue();
    });

    it('is unchanged when the project already has the change', function () {
        writeFile($this->root . '/config/file.txt', "one package\ntwo\n");

        expect(($this->plan)(Mode::Merge, "one package\ntwo\n", "one\ntwo\n")->outcome)->toBe(Outcome::Unchanged);
    });

    it('is unchanged when the package changed nothing', function () {
        writeFile($this->root . '/config/file.txt', "one project\ntwo\n");

        expect(($this->plan)(Mode::Merge, "one\ntwo\n", "one\ntwo\n")->outcome)->toBe(Outcome::Unchanged);
    });

    it('finds a conflict when both change the same line', function () {
        writeFile($this->root . '/config/file.txt', "one project\n");

        $change = ($this->plan)(Mode::Merge, "one package\n", "one\n");

        expect($change->outcome)->toBe(Outcome::Conflict);
        // The style of the markers follows merge.conflictStyle of the Git config.
        expect($change->contents)
            ->toStartWith("<<<<<<< project\none project\n")
            ->toContain("=======\none package\n>>>>>>> acme/base\n");
    });

    it('reports a file with conflict markers as a conflict', function () {
        writeFile($this->root . '/config/file.txt', "<<<<<<< project\na\n=======\nb\n>>>>>>> acme/base\n");

        $change = ($this->plan)(Mode::Merge, "b\n");

        expect($change->outcome)->toBe(Outcome::Conflict);
        expect($change->failsCheck())->toBeTrue();
    });
});

describe('project config', function () {
    it('skips a file that the project opts out', function () {
        $change = ($this->plan)(Mode::Managed, "package\n", config: new ProjectConfig(excluded: ['config/file.txt']));

        expect($change->outcome)->toBe(Outcome::Excluded);
        expect($change->failsCheck())->toBeFalse();
    });

    it('uses the mode of the project', function () {
        writeFile($this->root . '/config/file.txt', "project\n");

        $change = ($this->plan)(Mode::Managed, "package\n", config: new ProjectConfig(modes: [
            'config/file.txt' => Mode::Seed,
        ]));

        expect($change->mode)->toBe(Mode::Seed);
        expect($change->outcome)->toBe(Outcome::Kept);
    });
});

describe('write', function () {
    it('writes the changes and their directories', function () {
        $change = ($this->plan)(Mode::Managed, "package\n");

        new Scaffolder($this->root, new ProjectConfig())->write([$change]);

        expect(($this->project)())->toBe("package\n");
    });

    it('writes nothing when a file has a conflict', function () {
        writeFile($this->package . '/scaffold/other.txt', "other\n");
        writeFile($this->package . '/scaffold/file.txt', "one package\n");
        writeFile($this->root . '/config/file.txt', "one project\n");
        $scaffolder = new Scaffolder($this->root, new ProjectConfig());

        $changes = $scaffolder->plan(
            [
                'a-first.txt' => new ScaffoldFile('a-first.txt', 'scaffold/other.txt', Mode::Managed, 'acme/base'),
                'config/file.txt' => new ScaffoldFile('config/file.txt', 'scaffold/file.txt', Mode::Merge, 'acme/base'),
            ],
            ['acme/base' => $this->package],
            ['config/file.txt' => "one\n"],
        );

        expect(fn() => $scaffolder->write($changes))
            ->toThrow(ScaffoldException::class, 'The scaffold has a conflict in config/file.txt. No file was written.');
        expect(file_exists($this->root . '/a-first.txt'))->toBeFalse();
        expect(($this->project)())->toBe("one project\n");
    });

    it('writes the conflict markers on demand', function () {
        writeFile($this->root . '/config/file.txt', "one project\n");
        $change = ($this->plan)(Mode::Merge, "one package\n", "one\n");

        new Scaffolder($this->root, new ProjectConfig())->write([$change], withConflicts: true);

        expect(Scaffolder::hasConflictMarkers(($this->project)()))->toBeTrue();
    });

    it('refuses a source that the package does not have', function () {
        $file = new ScaffoldFile('a.txt', 'missing.txt', Mode::Managed, 'acme/base');

        new Scaffolder($this->root, new ProjectConfig())->plan(['a.txt' => $file], ['acme/base' => $this->package]);
    })->throws(ScaffoldException::class, 'acme/base: the source "missing.txt" of "a.txt" does not exist.');
});
