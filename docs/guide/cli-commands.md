# CLI Commands

A WordPress project has tasks that a browser cannot do well: create a class with the right attribute, read what the site recorded, rebuild a cache on deploy. Føhn adds WP-CLI commands for these tasks. Each command runs on the site that `wp` boots, so it reads the same configuration and the same discovery as the site.

The commands of Føhn run as `wp foehn <name>`. The commands of a package run under the name of that package, such as `wp foehn-acf <name>`. The commands of your project run as `wp app <name>`. See [Command Namespace](/guide/custom-cli-commands#command-namespace).

## All commands

"Guarded" commands do not run in production without `--force` or `--dry-run`. See [Production Environment](#production-environment).

| Command                                                     | Namespace         | Purpose                                                   | Guarded | Page                                                             |
| ----------------------------------------------------------- | ----------------- | --------------------------------------------------------- | ------- | ---------------------------------------------------------------- |
| `make:model`, `make:post-type`, `make:taxonomy`, …          | `foehn`           | Create a class with its attribute.                        | Yes     | [Scaffolding](/guide/cli-scaffolding)                            |
| `make:acf-block`, `make:field-group`, `make:options-page`   | `foehn-acf`       | Create an ACF class.                                      | Yes     | [Scaffolding](/guide/cli-scaffolding#acf-commands)               |
| `inspect`                                                   | `foehn`           | Report what the project declares.                         | No      | [Diagnostics](/guide/cli-diagnostics#project-inspection)         |
| `verify`                                                    | `foehn`           | Check the site after an update or before a deploy.        | No      | [Diagnostics](/guide/cli-diagnostics#verification)               |
| `errors`                                                    | `foehn`           | Print the last errors, with the request that raised them. | No      | [Diagnostics](/guide/cli-diagnostics#errors)                     |
| `log`                                                       | `foehn`           | Print the WordPress debug log, in groups.                 | No      | [Diagnostics](/guide/cli-diagnostics#debug-log)                  |
| `trace`                                                     | `foehn`           | Show what ran for a front-end request.                    | No      | [Diagnostics](/guide/cli-diagnostics#request-trace)              |
| `deploy`                                                    | `foehn`           | Run the Føhn steps of a deploy, in order.                 | No      | [Deploy](/guide/cli-deploy#the-deploy-command)                   |
| `migrate`                                                   | `foehn`           | Run the pending migrations.                               | Yes     | [Deploy](/guide/cli-deploy#migrations)                           |
| `migrate:status`                                            | `foehn`           | List the migrations, run or pending.                      | No      | [Deploy](/guide/cli-deploy#migrations)                           |
| `discovery:list`, `discovery:status`                        | `foehn`           | Show what discovery found, and the state of its cache.    | No      | [Deploy](/guide/cli-deploy#discovery-commands)                   |
| `discovery:generate`, `discovery:clear`                     | `foehn`           | Write or clear the discovery cache.                       | No      | [Deploy](/guide/cli-deploy#discovery-commands)                   |
| `rewrite:flush`                                             | `foehn`           | Rebuild the rewrite rules.                                | No      | [Deploy](/guide/cli-deploy#rewrite-rules)                        |
| `cache:config`, `cache:clear`, `cache:status`, `cache:warm` | `foehn`           | Configure, clear, show and fill the page cache.           | No      | [Deploy](/guide/cli-deploy#page-cache)                           |
| `db:export`                                                 | `foehn`           | Write a light, anonymized dump of the database.           | No      | [Deploy](/guide/cli-deploy#database-export)                      |
| `salts:generate`                                            | `foehn`           | Write the missing security keys.                          | No      | [Deploy](/guide/cli-deploy#security-keys)                        |
| `reindex`                                                   | `foehn-search`    | Rebuild the search indexes.                               | No      | [Search](/guide/search#index-updates)                            |
| `strings`                                                   | `foehn-translate` | Translate the strings of the theme.                       | No      | [Translate](/guide/translate#translate-the-strings-of-the-theme) |
| `content`                                                   | `foehn-translate` | Translate the posts into drafts.                          | No      | [Translate](/guide/translate#translate-the-content)              |
| `status`                                                    | `foehn-translate` | Show the translation status of the posts.                 | No      | [Translate](/guide/translate#status-of-the-translations)         |
| `run`                                                       | `foehn-translate` | Translate the strings and the content in a time budget.   | No      | [Translate](/guide/translate#run-the-translation)                |
| `seed`                                                      | `foehn`           | Write the sample content of the site.                     | Yes     | [Seeders](/guide/seeders#run-the-seeders)                        |
| `skill`                                                     | `foehn`           | Print the Agent Skills of the installed packages.         | No      | [AI Agents](/guide/ai-agents#the-skill-command)                  |
| `agents-md`                                                 | `foehn`           | Write the Føhn block in `AGENTS.md`.                      | Yes     | [AI Agents](/guide/ai-agents#the-agents-md-command)              |
| `upgrade`                                                   | `foehn`           | Print the changelog entries of a Føhn update.             | No      | [Upgrading](/guide/upgrading#the-upgrade-command)                |

`wp help foehn <name>` prints the options of a command. `wp foehn inspect cli-commands` lists every command that discovery registered, those of your project included.

## Global options

The scaffolding commands, the `foehn-acf` ones included, take these options:

| Option          | Default | Effect                                                                                                       |
| --------------- | ------- | ------------------------------------------------------------------------------------------------------------ |
| `--dry-run`     | off     | Write nothing. Show the file that the command would write.                                                   |
| `--force`       | off     | Overwrite a file that exists, and run in production.                                                         |
| `--format=json` | `text`  | Print the result as JSON. See [Scripts and coding agents](/guide/cli-scaffolding#scripts-and-coding-agents). |

## Production environment

A command that changes content or files does not run when `wp_get_environment_type()` is `production`. It writes nothing, says why and how to continue, and exits with status `1`:

```
Error: `wp foehn seed` changes content or files, and wp_get_environment_type() is 'production', so it did not run. Run it on a local or staging copy, add --dry-run to see what it would do, or add --force to run it here.
```

These commands are guarded: `seed`, `migrate`, every `make:` command (the `foehn-acf` ones included) and `agents-md`. Each one also takes `--dry-run`, which writes nothing and runs in production without `--force`.

`--force` lets the command run. On a `make:` command it also overwrites a file that exists. So run it with `--dry-run` first, to see what it would write.

The other commands are not guarded. `salts:generate` writes only the [security keys](/guide/cli-deploy#security-keys) that are missing, so a deploy runs it in production. It replaces keys that are set only with `--force`, after a confirmation. `db:export`, `inspect`, `errors`, `log`, `trace`, `verify`, `skill`, `upgrade`, `migrate:status` and the `discovery:list`, `discovery:status` and `cache:status` commands only read. `deploy`, `cache:clear`, `cache:config --write`, `cache:warm`, `discovery:clear`, `discovery:generate`, `rewrite:flush`, `foehn-search reindex` and `foehn-translate strings --from-memory` are deploy steps: they rebuild what WordPress or Føhn derives from the code and the content, and a deploy script runs them in production. A custom command with `writes: true` is guarded too. See [Command that Writes](/guide/custom-cli-commands#command-that-writes).

Check the environment before you run a command on a server: `wp eval 'echo wp_get_environment_type();'`.

## Next steps

- [Scaffolding Commands](/guide/cli-scaffolding): create classes.
- [Diagnostic Commands](/guide/cli-diagnostics): read what the site declares and records.
- [Deploy Commands](/guide/cli-deploy): the steps of a deploy.
- [Custom CLI Commands](/guide/custom-cli-commands): add the commands of your project.
