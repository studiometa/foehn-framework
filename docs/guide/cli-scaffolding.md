# Scaffolding Commands

A new post type, block or hook needs a class, an attribute and often a template. The `make:*` commands write them for you, with the names, the folder and the parent class that the project already uses. They never ask a question, so a script or a coding agent can run them. See [CLI Commands](/guide/cli-commands) for the global options and the production rules.

## Føhn commands

```bash
# Generate a Timber model (with optional post type)
wp foehn make:model Product
wp foehn make:model Product --post-type

# Generate a post type, with meta fields and a URL slug
wp foehn make:post-type product
wp foehn make:post-type event --rewrite-slug=events --meta=start_date,venue,capacity:integer

# Generate a taxonomy
wp foehn make:taxonomy ProductCategory --post-types=product

# Generate a native block
wp foehn make:block Counter --interactive

# Generate a template controller
wp foehn make:controller single-product

# Generate a hooks class
wp foehn make:hooks Seo

# Generate a context provider
wp foehn make:context-provider Header

# Generate a context provider
wp foehn make:context GlobalContext --global
wp foehn make:context ProductContext --templates=single-product,archive-product

# Generate a block pattern
wp foehn make:pattern HeroWithCta

# Generate a shortcode
wp foehn make:shortcode Button

# Generate a navigation menu
wp foehn make:menu HeaderMenu --location=header
wp foehn make:menu FooterMenu --description="Footer Navigation"

# Generate an image size
wp foehn make:image-size CardImage --width=400 --height=300 --crop
wp foehn make:image-size HeroImage --width=1920 --height=0

# Generate a seeder
wp foehn make:seeder events --description="Sample events" --order=20

# Generate a migration, named with the date of today
wp foehn make:migration rename-event-date
```

## ACF commands

With [`studiometa/foehn-acf`](/guide/acf-blocks), the ACF commands go under `wp foehn-acf`:

```bash
# Generate an ACF block
wp foehn-acf make:acf-block Hero

# Generate an ACF field group
wp foehn-acf make:field-group ProductFields --post-type=product
wp foehn-acf make:field-group PageFields --page-template=front-page
wp foehn-acf make:field-group CategoryFields --taxonomy=category

# Generate an ACF options page
wp foehn-acf make:options-page ThemeSettings
wp foehn-acf make:options-page FooterSettings --parent=theme-settings
```

## Where a Generated Class Goes

A scaffolding command puts its class next to the classes of the same kind the project already declares. It reads them from discovery: a post type goes where the project's `#[AsPostType]` classes are, a block where its `#[AsBlock]` classes are, and so on.

- The directory is the one that holds most of them. When each one has a directory of its own (`Blocks/Hero/HeroBlock.php`, `Blocks/Quote/QuoteBlock.php`), it is the directory that holds them all (`Blocks/`).
- The namespace is theirs.
- The parent class is the one most of them extend, when the stub extends a class. A post type of a project whose post types extend `App\Models\BaseContent` extends it too.

Only the classes under the app directory count, not the classes of the framework or of a package. When the project declares nothing of the kind, the command uses its default directory (`Models/` for a post type, `Blocks/` for a block…) and the stub's parent class. Run `wp foehn discovery:clear` first if the discovery cache is older than the classes you just added.

## Post Types

`make:post-type` writes a model that registers the post type and its meta fields:

```bash
wp foehn make:post-type event --rewrite-slug=events --meta=start_date,venue,capacity:integer
```

| Option                   | Effect                                                                                                                                                                                                                                                                                                                             |
| ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `--class=<class>`        | The class name. Default: the PascalCase name (`event` gives `Event`).                                                                                                                                                                                                                                                              |
| `--singular`, `--plural` | The labels. Default: the humanized name, and the singular with `s`.                                                                                                                                                                                                                                                                |
| `--rewrite-slug=<slug>`  | The URL slug of the single pages and the archive, as `rewriteSlug` of `#[AsPostType]`. Default: the name.                                                                                                                                                                                                                          |
| `--meta=<fields>`        | Meta fields, comma-separated, each `key` or `key:type`. The type is `string` (default), `integer`, `number` or `boolean`. Each field gets a `#[AsPostMeta]` and an accessor that reads it: `start_date` gives `startDate(): ?string`. The post type then supports `custom-fields`, so the block editor reads and saves the fields. |

The class extends `Studiometa\Foehn\Models\Post`, which adds the query methods to `Timber\Post`, unless the project's post types share another parent (see above).

- Store a date as a string in `Y-m-d`, or `Y-m-d H:i:s`, so a `meta_query` can compare it with the type `DATE` or `DATETIME`.
- An `array` or `object` field needs a REST schema. Declare it with `#[AsPostMeta]` by hand.
- No accessor is written when its name is a method of the parent class: a field `date` would replace `Timber\Post::date()`, which Timber and the templates call. The field is declared, and a note says to read it with `post.meta('date')` or to give the accessor another name.

The notes name the Twig files to create. For each of `single-<name>` and `archive-<name>`, they give the template controller that claims it, and a file next to the views of the same kind in the theme: the views of the other post types (`pages/single-project.twig`), or else the generic one (`pages/single.twig`). The controller picks the view at runtime, so read its `render()` or `renderFirst()` call to confirm. The notes also say where editors edit the meta fields (the Custom Fields panel, or blocks bound with `core/post-meta`), and that the rewrite rules need `wp foehn rewrite:flush`.

## Scripts and Coding Agents

A scaffolding command never asks a question. Every value has a default or comes from an option, so a script or a coding agent can run it without a terminal:

- A missing name is an error. The command writes nothing and exits with status `1`.
- A file that already exists is an error, unless you give `--force`. The command leaves the file as it is and exits with status `1`. A `--dry-run` reports the same error, because the real run would refuse.
- An unknown `--format` is an error, before anything is generated.

With `--format=json`, the command prints one JSON object on standard output. Errors go to standard error.

```bash
wp foehn make:block hero --format=json
```

```json
{
  "dryRun": false,
  "files": [{ "path": "/var/www/html/theme/app/Blocks/HeroBlock.php", "status": "created" }],
  "notes": ["Create the Twig template: templates/blocks/hero.twig"]
}
```

| Key                | Value                                                                                                                  |
| ------------------ | ---------------------------------------------------------------------------------------------------------------------- |
| `dryRun`           | `true` when `--dry-run` was given.                                                                                     |
| `files[].path`     | The absolute path of the file.                                                                                         |
| `files[].status`   | `created`, `overwritten` or `exists` (left as it is). With `--dry-run`: `would-create`, `would-overwrite` or `exists`. |
| `files[].contents` | With `--dry-run` only: the contents the command would write.                                                           |
| `notes`            | The next steps, for example the Twig file to create. Can be empty.                                                     |

When the status is `exists`, the JSON is printed and the command then fails with status `1`.
