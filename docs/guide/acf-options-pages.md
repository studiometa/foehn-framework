# ACF Options Pages

A site has values that belong to no post: the footer text, the social links, the logo. Editors must change them in the admin, and templates must read them. An ACF options page is an admin page that stores such values.

`#[AsAcfOptionsPage]` declares the page on a class. When the class implements `AcfOptionsPageInterface`, its `fields()` method gives the fields with `stoutlogic/acf-builder`, and discovery attaches them to the page. Discovery registers the page and its fields on `acf/init`. The templates then read the values through `AcfOptionsService` or `get_field()`.

## Requirements

ACF is an optional package. Custom fields do not need it: [`#[AsPostMeta]`](/api/as-post-meta) registers a meta key with a REST schema, which makes it bindable, and puts it in the block editor when the post type supports `custom-fields`. ACF is the better answer when the editing UI matters — repeaters, flexible content, conditional logic, media pickers.

```bash
composer require studiometa/foehn-acf
```

- [ACF Pro](https://www.advancedcustomfields.com/pro/) installed and active. Options pages need ACF Pro.
- `studiometa/foehn-acf`, which brings `stoutlogic/acf-builder` with it. It requires the exact version of `studiometa/foehn` you have: upgrade the two packages together

Nothing registers when ACF is absent: each discovery guards on the function it needs. The classes keep their `Studiometa\Foehn\` namespaces, so a project upgrading from 0.4 changes one Composer requirement and no imports.

## Generate an options page

The `foehn-acf` package adds a generator for the class:

```bash
wp foehn-acf make:options-page ThemeSettings --dry-run
```

Remove `--dry-run` to write the file. See [ACF commands](/guide/cli-scaffolding#acf-commands).

## Basic Options Page

```php
<?php
// app/Options/ThemeSettings.php

namespace App\Options;

use Studiometa\Foehn\Attributes\AsAcfOptionsPage;
use Studiometa\Foehn\Contracts\AcfOptionsPageInterface;
use StoutLogic\AcfBuilder\FieldsBuilder;

#[AsAcfOptionsPage(
    pageTitle: 'Theme Settings',
    menuTitle: 'Theme',
    menuSlug: 'theme-settings',
    capability: 'manage_options',
    iconUrl: 'dashicons-admin-generic',
)]
final class ThemeSettings implements AcfOptionsPageInterface
{
    public static function fields(): FieldsBuilder
    {
        return (new FieldsBuilder('theme_settings'))
            ->addText('site_name', ['label' => 'Site Name'])
            ->addTextarea('footer_text', ['label' => 'Footer Text'])
            ->addImage('logo', ['label' => 'Site Logo']);
    }
}
```

## Read the values

ACF stores the values of an options page under a post ID. With `#[AsAcfOptionsPage]`, this post ID is `postId` when you give it, and otherwise the menu slug (`menuSlug`, or the sanitized page title). It is not `'options'`, the post ID of ACF's own options pages. So give the post ID of the page each time you read a value:

| Page declaration                                                      | Post ID to read with |
| --------------------------------------------------------------------- | -------------------- |
| `#[AsAcfOptionsPage(pageTitle: 'Theme Settings')]`                    | `'theme-settings'`   |
| `#[AsAcfOptionsPage(pageTitle: 'Theme', menuSlug: 'theme-settings')]` | `'theme-settings'`   |
| `#[AsAcfOptionsPage(pageTitle: 'Theme', postId: 'theme_options')]`    | `'theme_options'`    |

The methods of `AcfOptionsService` take the post ID as their second argument. Its default is `'options'`, which reads the values of a page with `postId: 'options'` only.

### Using AcfOptionsService

```php
<?php

namespace App\ContextProviders;

use Studiometa\Foehn\Attributes\AsContextProvider;
use Studiometa\Foehn\Contracts\ContextProviderInterface;
use Studiometa\Foehn\Services\AcfOptionsService;
use Studiometa\Foehn\Views\TemplateContext;

#[AsContextProvider(templates: ['*'])]
final readonly class GlobalContextProvider implements ContextProviderInterface
{
    public function __construct(
        private AcfOptionsService $options,
    ) {}

    public function provide(TemplateContext $context): TemplateContext
    {
        return $context
            ->with('site_name', $this->options->get('site_name', 'theme-settings'))
            ->with('footer_text', $this->options->get('footer_text', 'theme-settings'))
            ->with('logo', $this->options->get('logo', 'theme-settings'));
    }
}
```

### Using ACF Functions Directly

```php
// Get a single field
$siteName = get_field('site_name', 'theme-settings');

// Get all fields
$settings = get_fields('theme-settings');
```

## Sub-Pages

Create child pages under a parent options page:

```php
<?php
// app/Options/SocialSettings.php

namespace App\Options;

use Studiometa\Foehn\Attributes\AsAcfOptionsPage;
use Studiometa\Foehn\Contracts\AcfOptionsPageInterface;
use StoutLogic\AcfBuilder\FieldsBuilder;

#[AsAcfOptionsPage(
    pageTitle: 'Social Media',
    parentSlug: 'theme-settings',
    capability: 'manage_options',
)]
final class SocialSettings implements AcfOptionsPageInterface
{
    public static function fields(): FieldsBuilder
    {
        return (new FieldsBuilder('social_settings'))
            ->addUrl('facebook', ['label' => 'Facebook URL'])
            ->addUrl('twitter', ['label' => 'Twitter URL'])
            ->addUrl('instagram', ['label' => 'Instagram URL'])
            ->addUrl('linkedin', ['label' => 'LinkedIn URL']);
    }
}
```

## Full Configuration

```php
#[AsAcfOptionsPage(
    pageTitle: 'Advanced Settings',
    menuTitle: 'Advanced',
    menuSlug: 'advanced-settings',
    capability: 'manage_options',
    position: 59,
    iconUrl: 'dashicons-admin-settings',
    redirect: false,
    postId: 'advanced_options',
    autoload: true,
    updateButton: 'Save Settings',
    updatedMessage: 'Settings saved successfully!',
)]
```

## Options Without Fields

You can create options pages without implementing `AcfOptionsPageInterface`. This is useful when fields are defined elsewhere or via the ACF UI:

```php
<?php

namespace App\Options;

use Studiometa\Foehn\Attributes\AsAcfOptionsPage;

#[AsAcfOptionsPage(
    pageTitle: 'External Settings',
    menuSlug: 'external-settings',
)]
final class ExternalSettings
{
    // Fields defined in ACF UI or imported JSON
}
```

## AcfOptionsService API

`AcfOptionsService` wraps the ACF functions. Each method returns an empty value when ACF is not active.

| Method                                                                              | Returns                                            |
| ----------------------------------------------------------------------------------- | -------------------------------------------------- |
| `get(string $selector, string $postId = 'options', bool $formatValue = true)`       | The value of one field, as `get_field()` gives it. |
| `all(string $postId = 'options', bool $formatValue = true)`                         | All the values of the page, or `[]`.               |
| `has(string $selector, string $postId = 'options')`                                 | `false` when the value is `null`, `''` or `false`. |
| `getObject(string $selector, string $postId = 'options', bool $formatValue = true)` | The field object with its settings, or `null`.     |

`$formatValue` goes to ACF. With `true` (the default), ACF formats the value as its field settings say: an image field gives what its `return_format` gives. With `false`, ACF gives the raw value, such as an attachment ID.

```php
use Studiometa\Foehn\Services\AcfOptionsService;

$options = new AcfOptionsService();

// Get a single field value
$value = $options->get('field_name', 'options-page-slug');

// Get all fields from an options page
$allFields = $options->all('options-page-slug');

// Check if a field has a value
if ($options->has('field_name', 'options-page-slug')) {
    // Field has a non-empty value
}

// Get field object with metadata
$fieldObject = $options->getObject('field_name', 'options-page-slug');
```

## Using in Twig Templates

```twig
{# Get options in a context provider and pass to template #}
<footer class="footer">
    <p>{{ footer_text }}</p>

    {% if logo %}
        <img src="{{ logo.url }}" alt="{{ site_name }}">
    {% endif %}
</footer>
```

An ACF image field gives an array by default, so use `logo.url`. To get a Timber image, convert the value in the provider with `Timber::get_image()`.

## Related

- [API: #[AsAcfOptionsPage]](/api/as-acf-options-page)
- [API: AcfOptionsPageInterface](/api/acf-options-page-interface)
- [Guide: ACF Blocks](/guide/acf-blocks)
- [Guide: Context Providers](/guide/context-providers)
