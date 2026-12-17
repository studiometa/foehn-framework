# #[AsPostMeta]

Registers a meta key with WordPress through `register_meta()`, which is what puts a custom field in the REST API — and therefore in the block editor and in block bindings. The REST response and the block editor include the key only when the post type supports `custom-fields`. A key with a `control` also gets a field in the post type's "Fields" meta box. See [Editing the values](/guide/post-types#editing-the-values).

The attribute is repeatable and goes on the model that owns the field, because that model already declares its post type and already holds the accessors that read the key.

## Signature

```php
<?php

namespace Studiometa\Foehn\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class AsPostMeta
{
    public function __construct(
        public string $key,
        public string $type = 'string',
        public bool $single = true,
        public bool $showInRest = true,
        public string $description = '',
        public string|int|float|bool|array|null $default = null,
        public string $objectType = 'post',
        public ?string $objectSubtype = null,
        public string $capability = 'edit_posts',
        public ?string $sanitize = null,
        public array $schema = [],
        public ?string $control = null,
        public string $label = '',
        public array $options = [],
        public ?TranslationMode $translation = null,
    ) {}
}
```

## Parameters

| Parameter       | Type                | Default        | Description                                                                                                                  |
| --------------- | ------------------- | -------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `key`           | `string`            | required       | The meta key                                                                                                                 |
| `type`          | `string`            | `'string'`     | `string`, `boolean`, `integer`, `number`, `array` or `object`                                                                |
| `single`        | `bool`              | `true`         | `false` registers a repeatable field                                                                                         |
| `showInRest`    | `bool`              | `true`         | On by default: without REST the field is invisible to the editor and to bindings                                             |
| `description`   | `string`            | `''`           | Surfaces in the REST schema, and as the help text under the field                                                            |
| `default`       | scalar/array/`null` | `null`         | Must survive `var_export()`. Omitted entirely when `null`                                                                    |
| `objectType`    | `string`            | `'post'`       | `post`, `term`, `user` or `comment`                                                                                          |
| `objectSubtype` | `?string`           | inferred       | The post type or taxonomy. Inferred from the class's own attributes; `''` means every subtype                                |
| `capability`    | `string`            | `'edit_posts'` | Becomes `auth_callback`                                                                                                      |
| `sanitize`      | `?string`           | `null`         | The name of a **public static** method on the declaring class, not a closure                                                 |
| `schema`        | `array`             | `[]`           | The REST schema. Required for `array` and `object`: WordPress cannot describe their contents                                 |
| `control`       | `?string`           | `null`         | The field in the meta box: `text`, `textarea`, `email`, `url`, `tel`, `number`, `select` or `checkbox`. No field when `null` |
| `label`         | `string`            | `''`           | The field label. The key when it is empty                                                                                    |
| `options`       | `array`             | `[]`           | The values a `select` offers, as value => label                                                                              |
| `translation`   | `?TranslationMode`   | `null`         | How the key is translated. `null` is not declared. See [How the key is translated](#how-the-key-is-translated) |

## Usage

```php
#[AsPostType(name: 'product', singular: 'Product', plural: 'Products')]
#[AsPostMeta(key: 'price', type: 'number', description: 'Price in euros')]
final class Product extends Post {}
```

[Custom Fields](/guide/post-types#custom-fields) has a full model with accessors, a sanitizer and a repeatable field.

## Subtype inference

`register_meta('post', 'price', […])` without an `object_subtype` registers the key for **every** post type. A model declaring a key on itself never means that, so the subtype is read off the class:

| Declared on a class carrying                              | Subtype              |
| --------------------------------------------------------- | -------------------- |
| `#[AsPostType(name: 'product')]`                          | `product`            |
| `#[AsTaxonomy(name: 'genre')]`, with `objectType: 'term'` | `genre`              |
| `#[AsTimberModel('post')]`                                | `post`               |
| none of the above                                         | `''` — every subtype |

Term meta needs `objectType: 'term'`. With the default `objectType: 'post'`, a key declared on a taxonomy class registers for every post type.

`objectType: 'user'` and `objectType: 'comment'` have no subtypes in WordPress and are always registered globally. An explicit `objectSubtype` always wins.

## A field in the meta box

```php
#[AsPostMeta(key: 'subtitle', control: 'text', label: 'Subtitle', description: 'Shown under the title')]
#[AsPostMeta(key: 'featured', type: 'boolean', control: 'checkbox', label: 'Featured')]
```

Each control edits some types only: the text controls a `string`, `number` an `integer` or a `number`, `select` a `string` or an `integer`, `checkbox` a `boolean`. The key must be single post meta with a post type. Føhn reports any other declaration and does not register the key. See [The Fields meta box](/guide/post-types#the-fields-meta-box) for the save rules.

Do not give a `control` to a key that a block edits through a `core/post-meta` binding. The block editor saves the bound value through REST, then posts the meta box form, which still holds the value from page load: the save writes the old value back, and the change made in the block is lost. Edit such a key in one place only.

## How the key is translated

`translation` says how the key is handled when its post or term is translated with Polylang: `TranslationMode::Translate`, `Copy`, `CopyOnce`, `Ignore` or `TranslateOnce`. `null` means "not declared". Only post meta and term meta are translated, so Føhn reports a mode on `user` or `comment` meta. `studiometa/foehn-translate` writes `wpml-config.xml` from these declarations. See [Declare how each field is translated](/guide/translate#declare-how-each-field-is-translated).

```php
use Studiometa\Foehn\Translations\TranslationMode;

#[AsPostMeta(key: 'subtitle', translation: TranslationMode::Translate)]
#[AsPostMeta(key: 'sku', translation: TranslationMode::Copy)]
```

## Sanitisers are method names, never closures

A discovery item reaches the cache through `var_export()`, so an attribute cannot hold a closure — it would work in development and fail only once caching is on, which is to say only in production. `sanitize` therefore names a method, resolved when `apply()` runs.

The method must be **public and static**: the declaring class is usually a Timber model, and `Timber\Post` declares a protected constructor, so there is nothing to call an instance method on.

## Arrays and objects need a schema

WordPress cannot build a REST schema for an array whose items it cannot describe, and says so only under `WP_DEBUG`. Føhn refuses the declaration instead:

```php
#[AsPostMeta(key: 'credits', type: 'array', schema: ['items' => ['type' => 'string']])]
```

Scalars need nothing: WordPress derives their schema from `type`, and wraps it in an array itself when `single` is `false`.

## It does not conflict with ACF

ACF stores its values in ordinary post meta. Declaring `#[AsPostMeta(key: 'price')]` for a key ACF also manages is legitimate and useful: ACF keeps the editing UI, and the declaration gives the key a REST schema and makes it bindable. They are not alternatives at the storage layer.

## Related

- [Guide: Post Types](/guide/post-types)
- [#[AsPostType]](./as-post-type)
- [#[AsTaxonomy]](./as-taxonomy)
