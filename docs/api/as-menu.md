# #[AsMenu]

Register a WordPress navigation menu location.

## Signature

```php
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsMenu
{
    public function __construct(
        public string $location,
        public string $description,
        public int $order = 0,
    ) {}
}
```

## Parameters

| Parameter     | Type     | Default  | Description                               |
| ------------- | -------- | -------- | ----------------------------------------- |
| `location`    | `string` | required | Menu location slug                        |
| `description` | `string` | required | Human-readable label shown in admin       |
| `order`       | `int`    | `0`      | Registration order. Lower registers first |

## Usage

### Basic Menu

```php
<?php

namespace App\Menus;

use Studiometa\Foehn\Attributes\AsMenu;

#[AsMenu(
    location: 'primary',
    description: 'Primary Navigation',
)]
final class PrimaryMenu {}
```

### Multiple Menus

```php
<?php

namespace App\Menus;

use Studiometa\Foehn\Attributes\AsMenu;

#[AsMenu(location: 'primary', description: 'Primary Navigation')]
final class PrimaryMenu {}

#[AsMenu(location: 'footer', description: 'Footer Navigation')]
final class FooterMenu {}

#[AsMenu(location: 'mobile', description: 'Mobile Navigation')]
final class MobileMenu {}
```

## Registration order

Menu locations register by `order`, lower first. Menu locations with the same `order` register by class name. The "Manage Locations" tab of the menus screen shows them in this order:

```php
#[AsMenu(location: 'header', description: 'Primary menu', order: 1)]
final class HeaderMenu {}

#[AsMenu(location: 'footer', description: 'Footer menu', order: 2)]
final class FooterMenu {}
```

See [Registration order](/guide/discovery#registration-order).

## Timber Context Integration

Menus are automatically added to the Timber context under `menus.<location>` when assigned in WordPress admin:

```twig
{# In any Twig template #}
{% if menus.primary %}
    <nav>
        {% for item in menus.primary.items %}
            <a href="{{ item.link }}" {% if item.current %}aria-current="page"{% endif %}>
                {{ item.title }}
            </a>
        {% endfor %}
    </nav>
{% endif %}
```

## Related

- [Guide: Menus](/guide/menus)
