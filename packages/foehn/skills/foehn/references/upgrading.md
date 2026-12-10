# Upgrading

The procedure to update Føhn in a project: read the changelog entries, run `rector/upgrade.php` once, then let the checks find what is left.

Docs: [Upgrading](https://studiometa.github.io/foehn-framework/guide/upgrading.md), [CLI commands](https://studiometa.github.io/foehn-framework/guide/cli-commands.md#upgrade).

## Procedure

Update the Føhn packages first: `composer require studiometa/foehn:<version> studiometa/foehn-installer:<version> --with-all-dependencies`, with every other Føhn package the project has (`studiometa/foehn-acf`, …) at the same version, and `npm install --save-exact @studiometa/foehn-vite-plugin@<version>`. Do not commit `composer.lock` before step 1: without `--from`, `wp foehn upgrade` reads the old versions from the `composer.lock` of the last commit. Run `wp` the way the project runs WP-CLI, for example `ddev wp` in DDEV.

1. Read the breaking entries of each version you crossed:

   ```bash
   wp foehn upgrade --from=<old version> --breaking --format=json
   ```

   It prints a list of `{version, section, breaking, text}`, oldest version first. Without `--from`, it compares with the `composer.lock` of the last commit. Run it without `--breaking` to read every entry. When WordPress does not boot after the update, read `vendor/studiometa/foehn/CHANGELOG.md` directly: every Føhn package carries the same file. Each `**Breaking:**` entry says what the project must change, and whether `rector/upgrade.php` applies it.

2. Run `rector/upgrade.php` once, with no version:

   ```bash
   composer require --dev rector/rector   # once
   vendor/bin/rector process --config=vendor/studiometa/foehn/rector/upgrade.php theme/
   ```

   It includes the set of each release (`rector/<version>.php`). A set changes only code from before its release, so the sets of the versions the project already had change nothing, and a second run changes nothing. Add `--dry-run` to see the changes first. The sets import names: the first run also replaces the fully qualified class names with `use` statements. A set holds only the changes that a rule can make with certainty. It does not change Twig, JavaScript or a behavior, and it does not write new files.

3. Run the static analysis, then the lint:

   ```bash
   composer analyse
   composer lint
   ```

   A removed class, a changed signature or an argument that is no longer accepted shows here, with its file and line. `composer fix` formats the code that Rector wrote.

4. Clear the discovery cache, then check that `problems` is empty:

   ```bash
   wp foehn discovery:clear
   wp foehn inspect problems --format=json
   ```

   A class that no longer meets the contract of its attribute (a removed interface, a renamed base class) is skipped, not fatal. It shows only in `problems`, with its `reason` and its `fix`.

5. Run the tests:

   ```bash
   composer test
   composer test:smoke   # needs the started site, for example `ddev start`
   ```

   A project that has no `test` or `test:smoke` script skips the missing one.

6. Refresh the Føhn block of `AGENTS.md`, so that it lists the skill references of the new versions:

   ```bash
   wp foehn agents-md
   ```

7. Fix what is left from the breaking entries of step 1, one entry at a time. An entry gives the number of its pull request at its end, such as `(#442)`. That pull request changed `packages/starter` and `packages/demo` in the same way a project must change. Read those files of its diff as a worked example:

   ```bash
   gh pr diff <number> --repo studiometa/foehn-framework --name-only
   gh pr diff <number> --repo studiometa/foehn-framework
   ```

   Without `gh`, open `https://github.com/studiometa/foehn-framework/pull/<number>/files`. Then run steps 3 to 5 again, until they pass.

Commit `composer.lock`, the changed code and `AGENTS.md` together.

## Project code that a new version replaces

Some entries are not breaking but make project code unnecessary. After step 7, look for this code in the project and remove it. Run steps 3 to 5 again after each change.

- **0.15: a copy of a built-in hook.** Look in `app/Hooks` for a class that does the work of a built-in hook with other values: `remove_action('wp_head', …)` lines, a `login_errors` filter that returns a fixed message, an `intermediate_image_sizes` filter, a dequeue of the block styles, a YouTube `nocookie` replacement. Replace it with a configured instance in `FoehnConfig::hooks`, for example `new CleanHeadTags(tags: CleanHeadTags::EXTENDED)` or `new GenericLoginErrors(message: __('…', 'theme'))`, then delete the class. Keep the project class when it does more than the built-in hook can be configured to do. See [Hook options](https://studiometa.github.io/foehn-framework/guide/hooks.md#hook-options).
- **0.15: a project filter that turns on the Twig cache.** Look for a `timber/twig/environment/options` filter that sets `cache`. `TimberConfig::twigCache` turns the cache on in production by default. Remove the filter, or remove only its `cache` key when it sets other options. Set `twigCache` in `timber.config.php` when the project needs another value.

## Rules

- Do not skip a version: read the entries of each version between the old one and the new one. Run `rector/upgrade.php`, not the set of one version: it includes them all.
- Update all the Føhn packages (`studiometa/foehn`, `studiometa/foehn-acf`, `studiometa/foehn-places`, `studiometa/foehn-search`, `studiometa/foehn-installer`, `@studiometa/foehn-vite-plugin`) to the same version. Each one requires the exact version of the others.
- Read the skills again after the update (`wp foehn skill foehn`): they describe the new versions, not the old ones.
- An entry that is not breaking needs no change. It can still give a new feature that removes project code, for example a framework hook that replaces a project hook.
