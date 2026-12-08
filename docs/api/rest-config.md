# RestConfig

Configuration class for REST API endpoints.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class RestConfig
{
    /**
     * @param string|null $defaultCapability Default capability required for REST routes.
     */
    public function __construct(
        public ?string $defaultCapability = 'edit_posts',
    );
}
```

## Constructor parameters

| Parameter           | Type           | Default        | Description                                                                                                 |
| ------------------- | -------------- | -------------- | ----------------------------------------------------------------------------------------------------------- |
| `defaultCapability` | `string\|null` | `'edit_posts'` | The capability a route needs when it has no `permission`. `null` requires a logged-in user, any capability. |

## Usage

Create a config file in your app directory:

```php
<?php
// app/rest.config.php

use Studiometa\Foehn\Config\RestConfig;

return new RestConfig(
    defaultCapability: 'edit_posts',
);
```

### Permission Behavior

The `defaultCapability` controls what happens when a `#[AsRestRoute]` does not specify an explicit `permission`:

| `defaultCapability` | Result                                               |
| ------------------- | ---------------------------------------------------- |
| `'edit_posts'`      | User must have the `edit_posts` capability (default) |
| `'manage_options'`  | User must be an administrator                        |
| `null`              | Any authenticated user (`is_user_logged_in()`)       |

Individual routes can override this with the `permission` parameter:

```php
#[AsRestRoute(namespace: 'theme/v1', route: '/public-data', permission: 'public')]
public function publicEndpoint(): array { /* ... */ }

#[AsRestRoute(namespace: 'theme/v1', route: '/admin-only', permission: 'canManage')]
public function adminEndpoint(): array { /* ... */ }
```

Without a `rest.config.php` file, the default is also `'edit_posts'`.

### Relaxing Default Permissions

For APIs that any logged-in user can call, such as the routes of a member area:

```php
return new RestConfig(
    defaultCapability: null, // Any logged-in user
);
```

`null` does not make a route public: a visitor who is not logged in still gets a `401`. A public route sets `permission: 'public'` on its own attribute.

## Related

- [Guide: REST API](/guide/rest-api)
- [`#[AsRestRoute]`](./as-rest-route)
- [Guide: Configuration](/guide/configuration)
