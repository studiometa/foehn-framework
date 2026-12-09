# Scaffolding Commands

A new post type, block, hook or ability needs a class, an attribute and often a template. The `make:*` commands write them for you, with the names, the folder and the parent class that the project already uses. They never ask a question, so a script or a coding agent can run them. See [CLI Commands](/guide/cli-commands) for the global options and the production rules.

```bash
wp foehn make:post-type event --rewrite-slug=events --meta=start_date,venue,capacity:integer
wp foehn make:block counter --interactive
wp foehn make:hooks seo --dry-run
```

Each command takes the [global options](/guide/cli-commands#global-options): `--dry-run`, `--force` and `--format=json`. Each command is guarded in production. The tables below give the other options.

## Content

### make:post-type {#post-types}

Writes a model that registers a post type and its meta fields. See [Post Types](/guide/post-types).

```bash
wp foehn make:post-type event --rewrite-slug=events --meta=start_date,venue,capacity:integer
```

| Option                  | Default               | Effect                                                                                                                                                                                                                                                                                                                            |
| ----------------------- | --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `<name>`                | Required              | The post type slug, such as `event` or `team-member`                                                                                                                                                                                                                                                                              |
| `--class=<class>`       | The PascalCase name   | The class name: `event` gives `Event`                                                                                                                                                                                                                                                                                             |
| `--singular=<label>`    | The humanized name    | The singular label                                                                                                                                                                                                                                                                                                                |
| `--plural=<label>`      | The singular with `s` | The plural label                                                                                                                                                                                                                                                                                                                  |
| `--rewrite-slug=<slug>` | The name              | The URL slug of the single pages and the archive, as `rewriteSlug` of `#[AsPostType]`                                                                                                                                                                                                                                             |
| `--meta=<fields>`       | None                  | Meta fields, comma-separated, each `key` or `key:type`. The type is `string` (default), `integer`, `number` or `boolean`. Each field gets a `#[AsPostMeta]` and an accessor that reads it: `start_date` gives `startDate(): ?string`. The post type then supports `custom-fields`, so the block editor reads and saves the fields |

The class extends `Studiometa\Foehn\Models\Post`, which adds the query methods to `Timber\Post`, unless the project's post types share another parent (see [Where a generated class goes](#where-a-generated-class-goes)).

- Store a date as a string in `Y-m-d`, or `Y-m-d H:i:s`, so a `meta_query` can compare it with the type `DATE` or `DATETIME`.
- An `array` or `object` field needs a REST schema. Declare it with `#[AsPostMeta]` by hand.
- No accessor is written when its name is a method of the parent class: a field `date` would replace `Timber\Post::date()`, which Timber and the templates call. The field is declared, and a note says to read it with `post.meta('date')` or to give the accessor another name.

The notes name the Twig files to create. For each of `single-<name>` and `archive-<name>`, they give the template controller that claims it, and a file next to the views of the same kind in the theme: the views of the other post types (`pages/single-project.twig`), or else the generic one (`pages/single.twig`). The controller picks the view at runtime, so read its `render()` or `renderFirst()` call to confirm. The notes also say where editors edit the meta fields (the Custom Fields panel, or blocks bound with `core/post-meta`), and that the rewrite rules need `wp foehn rewrite:flush`.

### make:model

Writes a Timber model class. With `--post-type`, the model also registers its post type, as `make:post-type` does, but without meta fields or a rewrite slug.

```bash
wp foehn make:model Product
wp foehn make:model Product --post-type --slug=product
```

| Option               | Default               | Effect                                      |
| -------------------- | --------------------- | ------------------------------------------- |
| `<name>`             | Required              | The class name, such as `Product`           |
| `--post-type`        | Off                   | Add `#[AsPostType]` to register a post type |
| `--slug=<slug>`      | The kebab-case name   | The post type slug, with `--post-type`      |
| `--singular=<label>` | The humanized name    | The singular label, with `--post-type`      |
| `--plural=<label>`   | The singular with `s` | The plural label, with `--post-type`        |

### make:taxonomy

Writes a term class that registers a taxonomy. See [Taxonomies](/guide/taxonomies).

```bash
wp foehn make:taxonomy product_category --post-types=product --hierarchical
```

| Option                 | Default                      | Effect                                          |
| ---------------------- | ---------------------------- | ----------------------------------------------- |
| `<name>`               | Required                     | The taxonomy slug, such as `genre`              |
| `--class=<class>`      | The PascalCase name + `Term` | The class name: `genre` gives `GenreTerm`       |
| `--singular=<label>`   | The humanized name           | The singular label                              |
| `--plural=<label>`     | The singular with `s`        | The plural label                                |
| `--post-types=<types>` | `post`                       | The post types of the taxonomy, comma-separated |
| `--hierarchical`       | Off                          | Make the taxonomy hierarchical, like categories |

### make:menu

Writes a class that registers a menu location. See [Menus](/guide/menus).

```bash
wp foehn make:menu HeaderMenu --location=header
```

| Option                 | Default                                      | Effect                               |
| ---------------------- | -------------------------------------------- | ------------------------------------ |
| `<name>`               | Required                                     | The class name, such as `HeaderMenu` |
| `--location=<slug>`    | The kebab-case name without `Menu`: `header` | The menu location                    |
| `--description=<text>` | The humanized name                           | The description shown in the admin   |

### make:image-size

Writes a class that registers an image size. See [#[AsImageSize]](/api/as-image-size).

```bash
wp foehn make:image-size CardImage --width=400 --height=300 --crop
```

| Option               | Default                                               | Effect                                |
| -------------------- | ----------------------------------------------------- | ------------------------------------- |
| `<name>`             | Required                                              | The class name, such as `CardImage`   |
| `--width=<px>`       | `800`                                                 | The width. `0` keeps the proportions  |
| `--height=<px>`      | `0`                                                   | The height. `0` keeps the proportions |
| `--crop`             | Off                                                   | Crop to the exact size                |
| `--size-name=<name>` | The kebab-case name without `Image` or `Size`: `card` | The name of the size in WordPress     |

### make:seeder

Writes a seeder. See [Seeders](/guide/seeders).

```bash
wp foehn make:seeder events --description="Sample events" --order=20
```

| Option                 | Default                        | Effect                                               |
| ---------------------- | ------------------------------ | ---------------------------------------------------- |
| `<name>`               | Required                       | The seeder name, such as `events`. `Seeder` is added |
| `--class=<class>`      | The PascalCase name + `Seeder` | The class name                                       |
| `--order=<n>`          | `10`                           | The run order. A lower number runs first             |
| `--description=<text>` | The humanized name             | What the seeder writes. `wp foehn inspect` shows it  |

### make:migration

Writes a migration, with the date of today in its name. See [Migrations](/guide/migrations).

```bash
wp foehn make:migration rename-event-date
```

| Option   | Default  | Effect                                                                                                                  |
| -------- | -------- | ----------------------------------------------------------------------------------------------------------------------- |
| `<name>` | Required | What the migration does. `rename-event-date` gives the class `RenameEventDate` and the name `<today>_rename_event_date` |

## Hooks, views and routes

### make:hooks

Writes a class for `#[AsAction]` and `#[AsFilter]` methods. See [Hooks](/guide/hooks).

```bash
wp foehn make:hooks seo
```

| Option            | Default                       | Effect                                 |
| ----------------- | ----------------------------- | -------------------------------------- |
| `<name>`          | Required                      | The name, such as `seo` or `admin`     |
| `--class=<class>` | The PascalCase name + `Hooks` | The class name: `seo` gives `SeoHooks` |

### make:controller

Writes a template controller and names the Twig template to create. See [Template Controllers](/guide/template-controllers).

```bash
wp foehn make:controller single-product
wp foehn make:controller posts --templates=single-post,archive-post
```

| Option               | Default                            | Effect                                                                            |
| -------------------- | ---------------------------------- | --------------------------------------------------------------------------------- |
| `<name>`             | Required                           | The controller name, such as `single` or `page-contact`                           |
| `--class=<class>`    | The PascalCase name + `Controller` | The class name                                                                    |
| `--templates=<list>` | The name                           | The templates the controller handles, comma-separated. Wildcards work: `single-*` |

### make:context-provider and make:context

Both commands write a context provider with the same stub. See [Context Providers](/guide/context-providers). They differ in their defaults:

| Command                 | Class name                                            | Templates without `--templates`                                                                                              | Folder              |
| ----------------------- | ----------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ------------------- |
| `make:context-provider` | The PascalCase name + `ContextProvider`, or `--class` | The name and the name with `-*`: `header` gives `header`, `header-*`                                                         | `ContextProviders/` |
| `make:context`          | The PascalCase name, with no suffix and no `--class`  | A guess from the name without `Context`, `Composer` or `Provider`: `SingleContext` gives `single`, `GlobalContext` gives `*` | `Context/`          |

`make:context` also takes `--global`, the same as `--templates=*`. The folder is the default when the project has no context provider: see [Where a generated class goes](#where-a-generated-class-goes).

```bash
wp foehn make:context-provider header
wp foehn make:context GlobalContext --global
wp foehn make:context ProductContext --templates=single-product,archive-product
```

| Option               | Commands                | Default   | Effect                                                                          |
| -------------------- | ----------------------- | --------- | ------------------------------------------------------------------------------- |
| `<name>`             | Both                    | Required  | The provider name                                                               |
| `--class=<class>`    | `make:context-provider` | See above | The class name                                                                  |
| `--templates=<list>` | Both                    | See above | The templates the provider adds data to, comma-separated. `*` is every template |
| `--global`           | `make:context`          | Off       | The same as `--templates=*`                                                     |

### make:shortcode

Writes a shortcode class. The tag is the name as you give it, so write it in lowercase. See [Shortcodes](/guide/shortcodes).

```bash
wp foehn make:shortcode button
```

| Option            | Default                          | Effect                                           |
| ----------------- | -------------------------------- | ------------------------------------------------ |
| `<tag>`           | Required                         | The shortcode tag, such as `button`              |
| `--class=<class>` | The PascalCase tag + `Shortcode` | The class name: `button` gives `ButtonShortcode` |

### make:ability

Writes an ability and its input DTO, in two files. See [Abilities](/guide/abilities).

```bash
wp foehn make:ability find-events --description="Finds the published events of a month."
wp foehn make:ability shop/update-stock --capability=edit_others_posts --public
```

| Option                 | Default             | Effect                                                                                        |
| ---------------------- | ------------------- | --------------------------------------------------------------------------------------------- |
| `<name>`               | Required            | The ability name, with or without its namespace, such as `find-events` or `shop/update-stock` |
| `--class=<class>`      | The PascalCase name | The class name: `find-events` gives `FindEvents`. The input DTO is the class name + `Input`   |
| `--label=<label>`      | The humanized name  | The label                                                                                     |
| `--description=<text>` | The label           | What the ability does and when to use it. An agent reads it to choose the ability             |
| `--capability=<cap>`   | `edit_posts`        | The capability that the user must have to run the ability                                     |
| `--namespace=<name>`   | `theme`             | The namespace of the ability name, when `<name>` has none: the ability is `theme/find-events` |
| `--public`             | Off                 | Show the ability to the REST API and the MCP adapter (`meta.public`)                          |

The ability has `readonly: true`, because most abilities only read data: the REST API then runs it with `GET`. Remove it when the ability changes data. See [Annotations](/api/as-ability#annotations).

When one of the two files exists, the command writes neither, unless `--force` is given.

## Blocks

### make:block

Writes a native block and names its Twig template. The class injects `ViewEngineInterface`, and its `render()` renders `blocks/<name>` with the data of `compose()`. Create `templates/blocks/<name>.twig` and the block renders it. See [Native Blocks](/guide/native-blocks).

```bash
wp foehn make:block hero
wp foehn make:block counter --interactive
```

| Option               | Default                       | Effect                                                                                           |
| -------------------- | ----------------------------- | ------------------------------------------------------------------------------------------------ |
| `<name>`             | Required                      | The block name without namespace, such as `hero`                                                 |
| `--class=<class>`    | The PascalCase name + `Block` | The class name                                                                                   |
| `--title=<title>`    | The humanized name            | The block title                                                                                  |
| `--category=<slug>`  | `theme`                       | The block category                                                                               |
| `--namespace=<name>` | `theme`                       | The block namespace: the block is `theme/hero`                                                   |
| `--interactive`      | Off                           | Write an interactive block, with the Interactivity API. The notes name the view script to create |

### make:pattern

Writes a block pattern. See [Block Patterns](/guide/block-patterns).

```bash
wp foehn make:pattern hero-with-cta --categories=featured,banner
```

| Option                 | Default                         | Effect                                  |
| ---------------------- | ------------------------------- | --------------------------------------- |
| `<name>`               | Required                        | The pattern name without namespace      |
| `--class=<class>`      | The PascalCase name + `Pattern` | The class name                          |
| `--title=<title>`      | The humanized name              | The pattern title                       |
| `--description=<text>` | `A custom block pattern.`       | The pattern description                 |
| `--categories=<list>`  | `featured`                      | The pattern categories, comma-separated |
| `--namespace=<name>`   | `theme`                         | The pattern namespace                   |

## ACF commands

With [`studiometa/foehn-acf`](/guide/acf-blocks), the ACF commands go under `wp foehn-acf`.

### make:acf-block

Writes an ACF block and names its Twig template. The class injects `ViewEngineInterface`, and its `render()` renders `blocks/<name>` with the composed context. Create `templates/blocks/<name>.twig` and the block renders it. See [ACF Blocks](/guide/acf-blocks).

```bash
wp foehn-acf make:acf-block hero --fields=text,wysiwyg,image,cta
```

| Option              | Default                       | Effect                                                                                                      |
| ------------------- | ----------------------------- | ----------------------------------------------------------------------------------------------------------- |
| `<name>`            | Required                      | The block name, such as `hero`                                                                              |
| `--class=<class>`   | The PascalCase name + `Block` | The class name                                                                                              |
| `--title=<title>`   | The humanized name            | The block title                                                                                             |
| `--category=<slug>` | `widgets`                     | The block category                                                                                          |
| `--mode=<mode>`     | `preview`                     | The display mode: `preview`, `edit` or `auto`                                                               |
| `--fields=<list>`   | None                          | Fields to write, comma-separated: `text`, `wysiwyg`, `image`, `gallery`, `url`, `cta`, `select`, `repeater` |

### make:field-group

```bash
wp foehn-acf make:field-group ProductFields --post-type=product
wp foehn-acf make:field-group PageFields --page-template=front-page
wp foehn-acf make:field-group CategoryFields --taxonomy=category
```

| Option                       | Default            | Effect                                                     |
| ---------------------------- | ------------------ | ---------------------------------------------------------- |
| `<name>`                     | Required           | The class name, such as `ProductFields`                    |
| `--post-type=<type>`         | `post`             | Show the group on this post type                           |
| `--page-template=<template>` | None               | Show the group on this page template. Wins over the others |
| `--taxonomy=<taxonomy>`      | None               | Show the group on the terms of this taxonomy               |
| `--title=<title>`            | The humanized name | The title of the group in the admin                        |

With no location option, the group shows on `post`.

### make:options-page

```bash
wp foehn-acf make:options-page ThemeSettings
wp foehn-acf make:options-page FooterSettings --parent=theme-settings
```

| Option                | Default                   | Effect                                    |
| --------------------- | ------------------------- | ----------------------------------------- |
| `<name>`              | Required                  | The class name, such as `ThemeSettings`   |
| `--title=<title>`     | The humanized name        | The page title                            |
| `--menu-title=<text>` | The title                 | The menu title                            |
| `--parent=<slug>`     | None                      | The slug of a parent menu, for a sub-page |
| `--icon=<dashicon>`   | `dashicons-admin-generic` | The icon of a top-level menu              |

## Where a generated class goes

A scaffolding command puts its class next to the classes of the same kind the project already declares. It reads them from discovery: a post type goes where the project's `#[AsPostType]` classes are, a block where its `#[AsBlock]` classes are, and so on.

- The directory is the one that holds most of them. When each one has a directory of its own (`Blocks/Hero/HeroBlock.php`, `Blocks/Quote/QuoteBlock.php`), it is the directory that holds them all (`Blocks/`).
- The namespace is theirs.
- The parent class is the one most of them extend, when the stub extends a class. A post type of a project whose post types extend `App\Models\BaseContent` extends it too.

Only the classes under the app directory count, not the classes of the framework or of a package. When the project declares nothing of the kind, the command uses its default directory (`Models/` for a post type, `Blocks/` for a block…) and the stub's parent class. Run `wp foehn discovery:clear` first if the discovery cache is older than the classes you just added.

## Scripts and coding agents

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
