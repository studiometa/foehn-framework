# #[AsRestRoute]

Register a method as a WordPress REST API endpoint.

## Signature

```php
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class AsRestRoute
{
    public function __construct(
        public string $namespace,
        public string $route,
        public string $method = 'GET',
        public ?string $permission = null,
        public array $args = [],
        public ?string $when = null,
    ) {}

    public function getMethodConstant(): string {}
}
```

## Parameters

| Parameter    | Type      | Default | Description                                                       |
| ------------ | --------- | ------- | ----------------------------------------------------------------- |
| `namespace`  | `string`  | —       | REST namespace, e.g. `theme/v1` (required)                        |
| `route`      | `string`  | —       | Route pattern (required)                                          |
| `method`     | `string`  | `'GET'` | HTTP method                                                       |
| `permission` | `?string` | `null`  | Permission callback, `'public'`, or `null` for default capability |
| `args`       | `array`   | `[]`    | Request arguments schema                                          |
| `when`       | `?string` | `null`  | Method of the class that says whether to register the route       |

## Default Permission

When `permission` is `null` (the default), the route requires the `edit_posts` capability.
This ensures routes are not accidentally exposed to subscribers or other low-privilege users.

Change the default with [`RestConfig`](./rest-config) in `app/rest.config.php`:

```php
<?php
// app/rest.config.php

use Studiometa\Foehn\Config\RestConfig;

return new RestConfig(
    defaultCapability: 'manage_options', // Require admin
    // or null: only require authentication
);
```

## HTTP Methods

- `GET` — Read operations
- `POST` — Create operations
- `PUT` — Full update operations
- `PATCH` — Partial update operations
- `DELETE` — Delete operations

## Usage

### Basic Endpoint

```php
<?php

namespace App\Rest;

use Studiometa\Foehn\Attributes\AsRestRoute;
use WP_REST_Request;
use WP_REST_Response;

final class ProductsApi
{
    #[AsRestRoute(
        namespace: 'theme/v1',
        route: '/products',
        method: 'GET',
    )]
    public function list(WP_REST_Request $request): WP_REST_Response
    {
        $products = get_posts(['post_type' => 'product']);
        return new WP_REST_Response($products);
    }
}
```

**Endpoint:** `GET /wp-json/theme/v1/products`

### Route Parameters

```php
#[AsRestRoute(
    namespace: 'theme/v1',
    route: '/products/(?P<id>\d+)',
    method: 'GET',
)]
public function show(WP_REST_Request $request): WP_REST_Response
{
    $id = (int) $request->get_param('id');
    $product = get_post($id);

    if (!$product) {
        return new WP_REST_Response(['error' => 'Not found'], 404);
    }

    return new WP_REST_Response($product);
}
```

### Public Endpoint

```php
#[AsRestRoute(
    namespace: 'theme/v1',
    route: '/products',
    method: 'GET',
    permission: 'public',
)]
public function list(WP_REST_Request $request): WP_REST_Response
{
    // No authentication required
}
```

### Protected Endpoint

```php
#[AsRestRoute(
    namespace: 'theme/v1',
    route: '/orders',
    method: 'GET',
    permission: 'canViewOrders',
)]
public function listOrders(WP_REST_Request $request): WP_REST_Response
{
    // Only authenticated users with permission
}

public function canViewOrders(WP_REST_Request $request): bool
{
    return current_user_can('read');
}
```

### With Arguments Schema

```php
#[AsRestRoute(
    namespace: 'theme/v1',
    route: '/products',
    method: 'GET',
    args: [
        'per_page' => [
            'type' => 'integer',
            'default' => 10,
            'minimum' => 1,
            'maximum' => 100,
        ],
        'category' => [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ],
    ],
)]
public function list(WP_REST_Request $request): WP_REST_Response
{
    $perPage = $request->get_param('per_page');
    $category = $request->get_param('category');
    // ...
}
```

### Conditional Route

`when` names a public method of the class. Discovery calls it on `rest_api_init`, and registers the route only when it returns `true`. A route that is off is not registered at all, so it answers `404 rest_no_route`. It is a method name and not a closure, because the discovery cache cannot store a closure.

```php
final class PreviewApi
{
    #[AsRestRoute(namespace: 'theme/v1', route: '/preview', permission: 'public', when: 'isEnabled')]
    public function preview(WP_REST_Request $request): WP_REST_Response
    {
        // ...
    }

    public function isEnabled(): bool
    {
        return !Env::isProduction();
    }
}
```

### Multiple Methods

```php
#[AsRestRoute(namespace: 'theme/v1', route: '/items', method: 'GET')]
public function index(WP_REST_Request $request): WP_REST_Response {}

#[AsRestRoute(namespace: 'theme/v1', route: '/items', method: 'POST')]
public function store(WP_REST_Request $request): WP_REST_Response {}

#[AsRestRoute(namespace: 'theme/v1', route: '/items/(?P<id>\d+)', method: 'PUT')]
public function update(WP_REST_Request $request): WP_REST_Response {}

#[AsRestRoute(namespace: 'theme/v1', route: '/items/(?P<id>\d+)', method: 'DELETE')]
public function destroy(WP_REST_Request $request): WP_REST_Response {}
```

## Related

- [Guide: REST API](/guide/rest-api)
