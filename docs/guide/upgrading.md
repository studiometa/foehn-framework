# Upgrading

Update Føhn in a project with one procedure: read the changelog entries of each version you cross, run the Rector sets, then let the checks find what is left. A coding agent runs the same procedure: the `foehn` skill gives it in its [`upgrading` reference](https://github.com/studiometa/foehn-framework/blob/main/packages/foehn/skills/foehn/references/upgrading.md), and the Føhn block of `AGENTS.md` tells the agent to read it. See [AI Agents](./ai-agents.md#project-instructions).

## Before you start

Update all the Føhn packages to the same version. The starter requires an exact version of each one, and each one requires the exact version of the others. Name every Føhn package the project has, such as `studiometa/foehn-acf`:

```bash
composer require studiometa/foehn:0.14.0 studiometa/foehn-installer:0.14.0 --with-all-dependencies
npm install --save-exact @studiometa/foehn-vite-plugin@0.14.0
```

Do not commit `composer.lock` yet: `wp foehn upgrade` reads the old versions from the `composer.lock` of the last commit. Run `wp` the way the project runs WP-CLI, for example `ddev wp` in DDEV.

## Procedure

### 1. Read the changelog entries

```bash
wp foehn upgrade                                          # every entry since the last commit
wp foehn upgrade --from=0.13.0 --breaking --format=json   # the breaking entries, for an agent
```

The command prints the entries of each version after the old one, up to the installed one, oldest version first. An entry that starts with `**Breaking:**` says what the project must change, and whether the Rector set of its version applies it. See [CLI Commands](./cli-commands.md#upgrade) for the options.

When WordPress does not boot after the update, read `vendor/studiometa/foehn/CHANGELOG.md`. Every Føhn package carries the same file.

### 2. Run the Rector sets

When a version renames a class, a method or an argument, Føhn ships a [Rector](https://getrector.com) set for it in `vendor/studiometa/foehn/rector/<version>.php`. Install Rector in the project once, then run the set of each version you crossed, oldest version first:

```bash
composer require --dev rector/rector
vendor/bin/rector process --config=vendor/studiometa/foehn/rector/0.14.0.php theme/
```

Add `--dry-run` to see the changes first. The set uses only the built-in rules of Rector, and changes only the code it is sure of. It does not change Twig, JavaScript or a behavior.

### 3. Run the static analysis

```bash
composer analyse
composer lint
```

A removed class, a changed signature or an argument that is no longer accepted shows here, with its file and line. See [Static Analysis](./starter-theme.md#static-analysis). `composer fix` formats the code that Rector wrote.

### 4. Check what discovery skipped

```bash
wp foehn discovery:clear
wp foehn inspect problems --format=json
```

A class that no longer meets the contract of its attribute is skipped, not fatal. It shows only in `problems`, with its reason and its fix. The list must be empty. See [Reading the problems](./troubleshooting.md#reading-the-problems).

### 5. Run the tests

```bash
composer test
composer test:smoke   # needs the started site: ddev start
```

### 6. Refresh `AGENTS.md`

```bash
wp foehn agents-md
```

The Føhn block then lists the skill references of the new versions. See [Refresh the block](./ai-agents.md#refresh-the-block).

### 7. Fix what is left

Make the other breaking changes by hand, one entry at a time, as the entries say. Each entry gives, at its end, the number of the pull request that made the change, such as `(#442)`. That pull request changed the starter and the demo in the same way a project must change, so their diff is a worked example:

```bash
gh pr diff 442 --repo studiometa/foehn-framework
```

Read the files under `packages/starter/` and `packages/demo/`. Then run steps 3 to 5 again, until they pass, and commit `composer.lock`, the changed code and `AGENTS.md` together.
