# Menus

A theme shows menus that editors build in **Appearance → Menus**: a header, a footer, a mobile menu. WordPress needs each location registered with `register_nav_menus()`, and each template needs the menu in its context. With Føhn, one class with `#[AsMenu]` declares a location, and discovery registers it and adds the menu to the Timber context of every page.

## Basic Menu

```php
<?php
// app/Menus/PrimaryMenu.php

namespace App\Menus;

use Studiometa\Foehn\Attributes\AsMenu;

#[AsMenu(
    location: 'primary',
    description: 'Primary Navigation',
)]
final class PrimaryMenu {}
```

This registers the `primary` location. Every template then reads the menu assigned to it as `menus.primary`. The parameters of the attribute are in the [`#[AsMenu]` reference](/api/as-menu).

## Generate a Menu

```bash
wp foehn make:menu HeaderMenu --location=header
```

The command writes the class in `app/Menus/`. See [Scaffolding Commands](/guide/cli-scaffolding). The starter creates the menus of its sample content in a seeder: see [Seeders](/guide/seeders).

## Multiple Menus

Create separate classes for each menu location:

```php
<?php
// app/Menus/PrimaryMenu.php

namespace App\Menus;

use Studiometa\Foehn\Attributes\AsMenu;

#[AsMenu(location: 'primary', description: 'Primary Navigation')]
final class PrimaryMenu {}
```

```php
<?php
// app/Menus/FooterMenu.php

namespace App\Menus;

use Studiometa\Foehn\Attributes\AsMenu;

#[AsMenu(location: 'footer', description: 'Footer Navigation')]
final class FooterMenu {}
```

```php
<?php
// app/Menus/MobileMenu.php

namespace App\Menus;

use Studiometa\Foehn\Attributes\AsMenu;

#[AsMenu(location: 'mobile', description: 'Mobile Navigation')]
final class MobileMenu {}
```

## Using in Templates

Menus are automatically available in Timber context under `menus.<location>`:

```twig
{# templates/components/header.twig #}
<header>
    <nav class="primary-nav">
        {% if menus.primary %}
            <ul>
                {% for item in menus.primary.items %}
                    <li class="{{ item.classes|join(' ') }}">
                        <a
                            href="{{ item.link }}"
                            {% if item.current %}aria-current="page"{% endif %}
                        >
                            {{ item.title }}
                        </a>

                        {# Nested menu items #}
                        {% if item.children %}
                            <ul class="submenu">
                                {% for child in item.children %}
                                    <li>
                                        <a href="{{ child.link }}">{{ child.title }}</a>
                                    </li>
                                {% endfor %}
                            </ul>
                        {% endif %}
                    </li>
                {% endfor %}
            </ul>
        {% endif %}
    </nav>
</header>
```

```twig
{# templates/components/footer.twig #}
<footer>
    {% if menus.footer %}
        <nav class="footer-nav">
            <ul>
                {% for item in menus.footer.items %}
                    <li>
                        <a href="{{ item.link }}">{{ item.title }}</a>
                    </li>
                {% endfor %}
            </ul>
        </nav>
    {% endif %}
</footer>
```

## Menu Item Properties

Timber's `MenuItem` class provides these useful properties:

| Property                | Type         | Description                  |
| ----------------------- | ------------ | ---------------------------- |
| `title`                 | `string`     | Menu item title              |
| `link`                  | `string`     | URL                          |
| `current`               | `bool`       | Is current page              |
| `current_item_parent`   | `bool`       | Is parent of current page    |
| `current_item_ancestor` | `bool`       | Is ancestor of current page  |
| `children`              | `MenuItem[]` | Child menu items             |
| `classes`               | `string[]`   | CSS classes                  |
| `target`                | `string`     | Link target (`_blank`, etc.) |
| `description`           | `string`     | Menu item description        |

## Checking Menu Assignment

Menus only appear in context when a menu is assigned to the location, in WordPress admin (Appearance → Menus) or in code.

Create and assign the menus of a site in a [seeder](./seeders), not by hand, so `wp foehn seed` builds them again on an empty database. The starter declares the `header`, `footer` and `legal` locations, and its `MenusSeeder` creates and assigns one menu for each:

```bash
wp foehn seed
```

Check the assignment in Twig:

```twig
{% if menus.primary %}
    {# Menu is assigned, render it #}
{% else %}
    {# Fallback or nothing #}
{% endif %}
```

## File Structure

Organize menus in a dedicated directory:

```
app/
├── Menus/
│   ├── PrimaryMenu.php
│   ├── FooterMenu.php
│   └── MobileMenu.php
├── Models/
│   └── ...
└── Hooks/
    └── ...
```

## See Also

- [API Reference: #[AsMenu]](/api/as-menu)
- [Timber Menu Documentation](https://timber.github.io/docs/v2/guides/menus/)
