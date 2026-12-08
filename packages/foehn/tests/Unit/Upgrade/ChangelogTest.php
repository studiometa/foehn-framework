<?php

declare(strict_types=1);

use Studiometa\Foehn\Upgrade\Changelog;
use Studiometa\Foehn\Upgrade\ChangelogEntry;

/**
 * Excerpts of the real CHANGELOG.md, in the order of the file: newest version first.
 * The 0.14.0 block is the fragment of a pull request with a table, as the release
 * folds it in.
 */
const CHANGELOG_EXCERPT = <<<'MD'
    # Changelog

    All notable changes to this project will be documented in this file. Each pull request adds a fragment in `.changelog/`; the Release workflow folds them in here.

    The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
    and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

    ## [Unreleased]

    ### Added

    - Not released yet.

    ## 0.14.0 - 2026-12-10

    ### Changed

    - **Breaking:** `FoehnConfig` keeps `debug`, `hooks` and `cliNamespace` only. Move each value of `app/foehn.config.php` to the new file:

      | Old `FoehnConfig` parameter | New class and parameter           | New file               |
      | --------------------------- | --------------------------------- | ---------------------- |
      | `discoveryCacheStrategy`    | `DiscoveryConfig::$cacheStrategy` | `discovery.config.php` |

      The methods move with them. ([#442])

    ### Removed

    - **Breaking:** `FoehnConfig::fromArray()` and `Kernel::getFoehnConfig()`. ([#442])

    [#442]: https://github.com/studiometa/foehn-framework/pull/442

    ## 0.13.5 - 2026-12-07

    ### Dependencies

    - Update demo devDependencies ([#410])

    [#410]: https://github.com/studiometa/foehn-framework/pull/410

    ## 0.13.0 - 2026-12-03

    ### Changed

    - **Breaking:** the placeholder of `foehn_section(…, lazy: true)` now mounts `data-component="Defer"` instead of `LazyInclude`, which `@studiometa/ui` 2.0 removed. ([#403])
    - The `studiometa/ui` suggestion of `studiometa/foehn` now names 2.0. ([#403])

    ### Fixed

    - The Images guide shows the nginx rule that serves `/_image/` from a bucket and falls back to PHP ([#408])

    [#403]: https://github.com/studiometa/foehn-framework/pull/403
    [#408]: https://github.com/studiometa/foehn-framework/pull/408

    ## [0.5.10] - 2026-08-26

    The first backup of a site's life finishes.

    ### Fixed

    - Enabling backups on a site whose bucket did not exist yet produced a job that never finished ([#162])

      The order was the intuitive one — ask `restic cat config` whether a repository is there, create one if not.

      `init` runs first now.

    ### Changed

    - CI runs a backup end to end, against a real MinIO and a real MariaDB ([#162])

    [#162]: https://github.com/studiometa/foehn-framework/pull/162
    [0.5.10]: https://github.com/studiometa/foehn-framework/releases/tag/0.5.10

    ## [0.4.0] - 2026-02-10

    ### Added

    - Transform repository into a monorepo with three packages ([8919d50], [#83]):
      - `studiometa/foehn` — core framework (moved to `packages/foehn/`)
      - `studiometa/foehn-installer` — Composer plugin ([76b2597])

    ### Changed

    - **BREAKING:** Repository renamed from `studiometa/foehn` to `studiometa/foehn-framework` ([960692a])

    ## [0.3.0] - 2026-02-09

    - **BREAKING:** Require PHP 8.5+ and Tempest Framework v3.0 ([#98])

    [8919d50]: https://github.com/studiometa/foehn-framework/commit/8919d50
    [#83]: https://github.com/studiometa/foehn-framework/pull/83
    [76b2597]: https://github.com/studiometa/foehn-framework/commit/76b2597
    [960692a]: https://github.com/studiometa/foehn-framework/commit/960692a
    [#98]: https://github.com/studiometa/foehn-framework/pull/98
    MD;

/**
 * @param list<ChangelogEntry> $entries
 * @return list<string>
 */
function changelogVersions(array $entries): array
{
    return array_map(static fn(ChangelogEntry $entry): string => $entry->version, $entries);
}

describe('Changelog::parse', function () {
    it('reads each list item of each version as an entry, in the order of the file', function () {
        $entries = Changelog::parse(CHANGELOG_EXCERPT)->entries;

        expect(changelogVersions($entries))->toBe([
            '0.14.0',
            '0.14.0',
            '0.13.5',
            '0.13.0',
            '0.13.0',
            '0.13.0',
            '0.5.10',
            '0.5.10',
            '0.4.0',
            '0.4.0',
            '0.3.0',
        ]);
        expect($entries[2]->toArray())->toBe([
            'version' => '0.13.5',
            'section' => 'Dependencies',
            'breaking' => false,
            'text' => 'Update demo devDependencies (#410)',
        ]);
    });

    it('skips the unreleased block and the summary paragraph of a version', function () {
        $texts = array_map(
            static fn(ChangelogEntry $entry): string => $entry->text,
            Changelog::parse(CHANGELOG_EXCERPT)->entries,
        );

        expect(implode("\n", $texts))
            ->not->toContain('Not released yet')
            ->not->toContain('The first backup of a site')
            ->not->toContain('https://');
    });

    it('marks the breaking entries, in both spellings', function () {
        $breaking = array_values(array_filter(
            Changelog::parse(CHANGELOG_EXCERPT)->entries,
            static fn(ChangelogEntry $entry): bool => $entry->breaking,
        ));

        expect(changelogVersions($breaking))->toBe(['0.14.0', '0.14.0', '0.13.0', '0.4.0', '0.3.0']);
        expect($breaking[1]->section)->toBe('Removed');
    });

    it('keeps the table and the paragraphs of a multi-line entry, without the indent of the item', function () {
        $entry = Changelog::parse(CHANGELOG_EXCERPT)->entries[0];

        expect($entry->text)
            ->toBe(implode("\n", [
                '**Breaking:** `FoehnConfig` keeps `debug`, `hooks` and `cliNamespace` only. Move each value of `app/foehn.config.php` to the new file:',
                '',
                '| Old `FoehnConfig` parameter | New class and parameter           | New file               |',
                '| --------------------------- | --------------------------------- | ---------------------- |',
                '| `discoveryCacheStrategy`    | `DiscoveryConfig::$cacheStrategy` | `discovery.config.php` |',
                '',
                'The methods move with them. (#442)',
            ]));
    });

    it('reads a bracketed version with paragraphs under its item', function () {
        $entry = Changelog::parse(CHANGELOG_EXCERPT)->entries[6];

        expect($entry->version)->toBe('0.5.10');
        expect($entry->section)->toBe('Fixed');
        expect($entry->text)
            ->toBe(implode("\n", [
                'Enabling backups on a site whose bucket did not exist yet produced a job that never finished (#162)',
                '',
                'The order was the intuitive one — ask `restic cat config` whether a repository is there, create one if not.',
                '',
                '`init` runs first now.',
            ]));
    });

    it('keeps a nested list in its entry and removes the brackets of commit references', function () {
        $entry = Changelog::parse(CHANGELOG_EXCERPT)->entries[8];

        expect($entry->text)
            ->toBe(implode("\n", [
                'Transform repository into a monorepo with three packages (8919d50, #83):',
                '- `studiometa/foehn` — core framework (moved to `packages/foehn/`)',
                '- `studiometa/foehn-installer` — Composer plugin (76b2597)',
            ]));
    });

    it('keeps an inline link and a label with no definition', function () {
        $entries = Changelog::parse(<<<'MD'
            ## 1.0.0 - 2026-12-10

            ### Added

            - See [Error Reporting](https://example.com/guide) and [not a reference].
            MD)->entries;

        expect($entries[0]->text)->toBe('See [Error Reporting](https://example.com/guide) and [not a reference].');
    });

    it('gives the section an empty name for an item before the first section heading', function () {
        $entry = Changelog::parse(CHANGELOG_EXCERPT)->entries[10];

        expect($entry->version)->toBe('0.3.0');
        expect($entry->section)->toBe('');
        expect($entry->text)->toBe('**BREAKING:** Require PHP 8.5+ and Tempest Framework v3.0 (#98)');
    });

    it('reads nothing from a file without versions', function () {
        expect(Changelog::parse("# Changelog\n\n- An item outside a version\n")->entries)->toBe([]);
    });
});

describe('Changelog::between', function () {
    it('gives the versions after the first, up to the second, oldest first', function () {
        $entries = Changelog::parse(CHANGELOG_EXCERPT)->between('0.5.10', '0.13.5');

        expect(changelogVersions($entries))->toBe(['0.13.0', '0.13.0', '0.13.0', '0.13.5']);
        expect(array_map(static fn(ChangelogEntry $entry): string => $entry->section, $entries))->toBe([
            'Changed',
            'Changed',
            'Fixed',
            'Dependencies',
        ]);
    });

    it('has no upper bound without a second version', function () {
        expect(changelogVersions(Changelog::parse(CHANGELOG_EXCERPT)->between('0.13.5', null)))->toBe([
            '0.14.0',
            '0.14.0',
        ]);
    });

    it('compares the versions as versions, not as text', function () {
        expect(changelogVersions(Changelog::parse(CHANGELOG_EXCERPT)->between('0.4.0', '0.5.10')))->toBe([
            '0.5.10',
            '0.5.10',
        ]);
    });

    it('gives nothing when the installed version is the old one', function () {
        expect(Changelog::parse(CHANGELOG_EXCERPT)->between('0.13.5', '0.13.5'))->toBe([]);
    });
});

describe('Changelog::version', function () {
    it('accepts a release version, with or without a v prefix', function (string $given, string $expected) {
        expect(Changelog::version($given))->toBe($expected);
    })->with([
        ['0.13.6',      '0.13.6'],
        ['v0.13.6',     '0.13.6'],
        ['0.13',        '0.13'],
        ['0.14.0-rc.1', '0.14.0-rc.1'],
    ]);

    it('refuses what is not a release version', function (string $given) {
        expect(Changelog::version($given))->toBeNull();
    })->with(['dev-main', '1.x-dev', '0.13.6-dev', 'latest', '']);
});
