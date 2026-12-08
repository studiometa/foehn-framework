# Custom CLI Commands

Create custom WP-CLI commands with `#[AsCliCommand]`. The commands of your project go under `wp app`, the commands of Føhn stay under `wp foehn`, and the commands of each other package go under a namespace of their own:

```bash
wp app import:products products.csv   # A command of your project
wp foehn inspect                      # A command of Føhn
wp foehn-acf make:acf-block hero      # A command of studiometa/foehn-acf
```

A command of your project then cannot collide with a command that a later release of Føhn or of a package adds, and `wp app` lists only the commands of your site. `wp foehn inspect cli-commands` gives the line that runs each command.

## Command Namespace

The namespace is the first word after `wp`. Each source of commands has its own:

| Source                    | Namespace                                                                                        | Example                       |
| ------------------------- | ------------------------------------------------------------------------------------------------ | ----------------------------- |
| Your project              | `cliNamespace` of `FoehnConfig`. Default: `app`                                                  | `wp app import:products`      |
| Føhn (`studiometa/foehn`) | `foehn`                                                                                          | `wp foehn inspect`            |
| Another package           | `extra.foehn.cli-namespace` of its `composer.json`. Default: the package name without its vendor | `wp foehn-acf make:acf-block` |

A class belongs to a package when it is in a PSR-4 directory of a package in `vendor/composer/installed.json`. This includes a package that Composer installs from a path repository with a symlink. The classes of the `app` directory of your theme belong to your project, also when your `composer.json` requires the theme as a package. Every other class belongs to your project.

### The namespace of your project

To use another name than `app`, set `cliNamespace` in `app/foehn.config.php`:

```php
<?php
// app/foehn.config.php

use Studiometa\Foehn\Config\FoehnConfig;

return new FoehnConfig(
    cliNamespace: 'site',
);
```

The name is one word of lowercase letters, digits, `-` and `_`. It cannot be `foehn`, because that namespace is for the commands of Føhn. The command of the example below is then `wp site import:products`. Change the cron jobs, deploy scripts and runbooks that call a command when you change the name.

### The namespace of a package

The commands of a package go under its package name without the vendor: `acme/shop-tools` gives `wp shop-tools <name>`. To use another name, declare it in the `composer.json` of the package:

```json
{
  "name": "acme/shop-tools",
  "extra": {
    "foehn": {
      "cli-namespace": "shop"
    }
  }
}
```

The commands of the package are then `wp shop <name>`. The rule is the same as for `cliNamespace`: one word of lowercase letters, digits, `-` and `_`, and not `foehn`. When the namespace of a package does not follow it, Føhn does not register the commands of the package and reports a problem in `wp foehn inspect problems`. This applies also to a package name that does not give a valid word, such as `acme/foehn`: declare a namespace for it.

### Two classes for one command

When two classes declare the same command, for example a package and your project that both use the namespace `shop` and the name `sync`, Føhn registers neither of them. Each `wp` run prints a warning that names the two classes. Give one of them another name, or change the namespace of your project.

## A Command Class

```php
<?php
// app/Console/ImportProductsCommand.php

namespace App\Console;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use WP_CLI;

#[AsCliCommand(
    name: 'import:products',
    description: 'Import products from CSV file',
    longDescription: <<<'DOC'
        ## OPTIONS

        <file>
        : Path to the CSV file

        [--dry-run]
        : Preview without importing

        ## EXAMPLES

            wp app import:products products.csv
            wp app import:products products.csv --dry-run
        DOC,
)]
final class ImportProductsCommand implements CliCommandInterface
{
    /**
     * @param array<int, string> $args Positional arguments
     * @param array<string, string> $assocArgs Named arguments
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $file = $args[0];
        $dryRun = isset($assocArgs['dry-run']);

        if (!file_exists($file)) {
            WP_CLI::error("File not found: {$file}");
        }

        $handle = fopen($file, 'r');
        $headers = fgetcsv($handle);
        $count = 0;

        while (($row = fgetcsv($handle)) !== false) {
            $data = array_combine($headers, $row);

            if ($dryRun) {
                WP_CLI::log("Would import: {$data['name']}");
            } else {
                $this->importProduct($data);
                WP_CLI::log("Imported: {$data['name']}");
            }

            $count++;
        }

        fclose($handle);

        WP_CLI::success("Processed {$count} products");
    }

    private function importProduct(array $data): int
    {
        $id = wp_insert_post([
            'post_type' => 'product',
            'post_title' => $data['name'],
            'post_content' => $data['description'] ?? '',
            'post_status' => 'publish',
        ]);

        if (isset($data['price'])) {
            update_post_meta($id, 'price', $data['price']);
        }

        return $id;
    }
}
```

**Usage:**

```bash
wp app import:products /path/to/products.csv
wp app import:products /path/to/products.csv --dry-run
```

## Command that Writes

Give `writes: true` to a command that changes content or files. In production, it then runs only with `--force` or `--dry-run`, like the commands of Føhn (see [Production Environment](/guide/cli-commands#production-environment)). The command itself does not check the environment.

WP-CLI refuses an option the long description does not declare, so declare `[--force]` in `longDescription`. The refusal names `--dry-run` only when the long description declares `[--dry-run]`.

```php
#[AsCliCommand(
    name: 'import:products',
    description: 'Import products from a CSV file',
    longDescription: <<<'DOC'
        ## OPTIONS

        <file>
        : Path to the CSV file

        [--dry-run]
        : Import nothing. List the products that would be imported

        [--force]
        : Run in the production environment
        DOC,
    writes: true,
)]
final class ImportProductsCommand implements CliCommandInterface
{
    // ...
}
```

## Command with Progress Bar

```php
<?php

namespace App\Console;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use WP_CLI;

#[AsCliCommand(
    name: 'images:optimize',
    description: 'Optimize all media library images',
)]
final class OptimizeImagesCommand implements CliCommandInterface
{
    public function __invoke(array $args, array $assocArgs): void
    {
        $attachments = get_posts([
            'post_type' => 'attachment',
            'post_mime_type' => 'image',
            'posts_per_page' => -1,
            'fields' => 'ids',
        ]);

        $total = count($attachments);

        if ($total === 0) {
            WP_CLI::warning('No images found');
            return;
        }

        $progress = \WP_CLI\Utils\make_progress_bar('Optimizing images', $total);

        foreach ($attachments as $id) {
            $this->optimizeImage($id);
            $progress->tick();
        }

        $progress->finish();
        WP_CLI::success("Optimized {$total} images");
    }

    private function optimizeImage(int $id): void
    {
        // Optimization logic
        wp_update_attachment_metadata($id, wp_generate_attachment_metadata(
            $id,
            get_attached_file($id)
        ));
    }
}
```

## Command with Subcommands

A command class has one entry point, `__invoke()`. Føhn does not register other public methods as subcommands. For a command with more than one action, read the action from the first positional argument, and declare it in `longDescription`:

```php
<?php

namespace App\Console;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use WP_CLI;

#[AsCliCommand(
    name: 'object-cache',
    description: 'Manage the object cache',
    longDescription: <<<'DOC'
        ## OPTIONS

        <action>
        : What to do.
        ---
        options:
          - clear
          - stats
        ---

        ## EXAMPLES

            wp app object-cache clear
            wp app object-cache stats
        DOC,
)]
final class ObjectCacheCommand implements CliCommandInterface
{
    public function __invoke(array $args, array $assocArgs): void
    {
        match ($args[0]) {
            'clear' => $this->clear(),
            'stats' => $this->stats(),
        };
    }

    private function clear(): void
    {
        wp_cache_flush();
        WP_CLI::success('Cache cleared');
    }

    private function stats(): void
    {
        global $wp_object_cache;

        WP_CLI::log('Hits: ' . ($wp_object_cache->cache_hits ?? 'N/A'));
        WP_CLI::log('Misses: ' . ($wp_object_cache->cache_misses ?? 'N/A'));
    }
}
```

WP-CLI refuses an action that is not in the `options` list, so `match` gets only `clear` or `stats`. To give each action its own options, write one class for each action instead, for example `object-cache:clear` and `object-cache:stats`.

**Usage:**

```bash
wp app object-cache clear
wp app object-cache stats
```

## Command with Tables

```php
#[AsCliCommand(
    name: 'products:list',
    description: 'List all products',
)]
final class ListProductsCommand implements CliCommandInterface
{
    public function __invoke(array $args, array $assocArgs): void
    {
        $products = get_posts([
            'post_type' => 'product',
            'posts_per_page' => -1,
        ]);

        if (empty($products)) {
            WP_CLI::warning('No products found');
            return;
        }

        $items = array_map(fn($p) => [
            'ID' => $p->ID,
            'Title' => $p->post_title,
            'Status' => $p->post_status,
            'Price' => get_post_meta($p->ID, 'price', true) ?: 'N/A',
        ], $products);

        WP_CLI\Utils\format_items(
            $assocArgs['format'] ?? 'table',
            $items,
            ['ID', 'Title', 'Status', 'Price']
        );
    }
}
```

## Dependency Injection

Commands support constructor injection:

```php
<?php

namespace App\Console;

use App\Services\ExportService;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use WP_CLI;

#[AsCliCommand(
    name: 'export:orders',
    description: 'Export orders to CSV',
)]
final class ExportOrdersCommand implements CliCommandInterface
{
    public function __construct(
        private readonly ExportService $export,
    ) {}

    public function __invoke(array $args, array $assocArgs): void
    {
        $file = $this->export->ordersToCSV();
        WP_CLI::success("Exported to: {$file}");
    }
}
```

## Long Description

Provide detailed help with `longDescription`:

```php
#[AsCliCommand(
    name: 'sync:inventory',
    description: 'Sync inventory from external API',
    longDescription: <<<'DOC'
## DESCRIPTION

Synchronizes product inventory levels from the external inventory
management system.

## OPTIONS

[--force]
: Force sync even if recently updated

[--products=<ids>]
: Comma-separated product IDs to sync

## EXAMPLES

    # Sync all products
    wp app sync:inventory

    # Force sync specific products
    wp app sync:inventory --products=123,456 --force

## NOTES

This command requires API credentials in wp-config.php:
- INVENTORY_API_KEY
- INVENTORY_API_SECRET
DOC,
)]
final class SyncInventoryCommand implements CliCommandInterface
{
    public function __invoke(array $args, array $assocArgs): void
    {
        // ...
    }
}
```

## Attribute Parameters

| Parameter         | Type      | Default    | Description                                                                                     |
| ----------------- | --------- | ---------- | ----------------------------------------------------------------------------------------------- |
| `name`            | `string`  | _required_ | Command name                                                                                    |
| `description`     | `string`  | _required_ | Short description                                                                               |
| `longDescription` | `?string` | `null`     | Detailed help (docblock)                                                                        |
| `writes`          | `bool`    | `false`    | The command changes content or files: in production, it runs only with `--force` or `--dry-run` |

## See Also

- [API Reference: #[AsCliCommand]](/api/as-cli-command)
- [WP-CLI Commands Cookbook](https://make.wordpress.org/cli/handbook/guides/commands-cookbook/)
