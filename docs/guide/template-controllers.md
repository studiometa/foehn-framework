# Template Controllers

WordPress picks a PHP file for each request, such as `single.php` or `archive-product.php`, and that file prepares the data and prints the page. In a Timber theme, each of these files repeats the same steps: read the context, add data, render a Twig view.

A template controller replaces the PHP file. It is a class with `#[AsTemplateController]`, which names the WordPress templates it handles. When WordPress chooses one of these templates, the controller receives the context of the request as a `TemplateContext`, adds data, and returns the HTML. When it returns `null`, WordPress includes its own template file.

`wp foehn make:controller single-product` creates a controller. See [Scaffolding Commands](/guide/cli-scaffolding).

## Basic Template Controller

```php
<?php
// app/Controllers/SingleController.php

namespace App\Controllers;

use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Views\TemplateContext;

#[AsTemplateController('single')]
final class SingleController implements TemplateControllerInterface
{
    public function __construct(
        private readonly ViewEngineInterface $view,
    ) {}

    public function handle(TemplateContext $context): ?string
    {
        $post = $context->post;

        $context = $context->with('related', $this->getRelatedPosts($post));

        return $this->view->render('single', $context);
    }

    private function getRelatedPosts($post): ?\Timber\PostCollectionInterface
    {
        return \Timber\Timber::get_posts([
            'post_type' => $post->post_type,
            'posts_per_page' => 3,
            'post__not_in' => [$post->ID],
        ]);
    }
}
```

## TemplateContext

`handle()` receives a `TemplateContext`: the Timber context of the request, with typed properties (`post`, `posts`, `site`, `user`). It is immutable: `with()`, `merge()` and `withDto()` return a new context. `post()` casts the post to your model class, and gives `null` when the post is of another class.

```php
use App\Models\Product;

public function handle(TemplateContext $context): ?string
{
    $product = $context->post(Product::class);

    if ($product === null) {
        return null; // WordPress includes its own template
    }

    $context = $context
        ->with('price', $product->formattedPrice())
        ->merge(['related' => $product->related(4)]);

    return $this->view->render('pages/single-product', $context);
}
```

`withDto()` adds the properties of a DTO to the context, with the snake_case keys of [`HasToArray`](/api/has-to-array): a property `averageRating` is <code v-pre>{{ average_rating }}</code> in Twig. `dto()` gives the DTO back, typed.

See [`TemplateContext` API](/api/template-controller-interface#templatecontext-api) for all the methods.

## Template Matching

### WordPress Template Hierarchy

Template names follow the [WordPress template hierarchy](https://developer.wordpress.org/themes/basics/template-hierarchy/):

```php
// Home page
#[AsTemplateController('home')]
final class HomeController implements TemplateControllerInterface {}

// Front page
#[AsTemplateController('front-page')]
final class FrontPageController implements TemplateControllerInterface {}

// Single post
#[AsTemplateController('single')]
final class SingleController implements TemplateControllerInterface {}

// Single product
#[AsTemplateController('single-product')]
final class SingleProductController implements TemplateControllerInterface {}

// Archive
#[AsTemplateController('archive')]
final class ArchiveController implements TemplateControllerInterface {}

// Category archive
#[AsTemplateController('category')]
final class CategoryController implements TemplateControllerInterface {}

// 404 page
#[AsTemplateController('404')]
final class NotFoundController implements TemplateControllerInterface {}
```

A request has a list of names, most specific first. It renders the first name that a controller claims, or the last name when no controller claims one:

| Request                      | Names, most specific first                       |
| ---------------------------- | ------------------------------------------------ |
| Post `hello` of type `post`  | `single-post-hello`, `single-post`, `single`     |
| Post `red` of type `product` | `single-product-red`, `single-product`, `single` |
| Page `contact` (ID 5)        | `page-contact`, `page-5`, `page`                 |
| Category `news`              | `category-news`, `category`                      |

A post of type `post` gets `single-post`, as in the WordPress hierarchy. A project with no controller for `single-post` renders `single`.

A wildcard matches each name of the list. When a controller claims `single-*`, it gets `single-post-hello` before a `single-post` controller gets `single-post`.

### Page Templates

When a page selects a page template (the `_wp_page_template` meta, set in the **Template** panel of the editor), the template name is the file of that template without `.php`. It comes first, before the names of the slug and the ID, as in the WordPress hierarchy:

| Request                                           | Names, most specific first                               |
| ------------------------------------------------- | -------------------------------------------------------- |
| Page `contact` (ID 5), template `page-wide.php`   | `page-wide`, `page-contact`, `page-5`, `page`            |
| Post `red` of type `product`, template `wide.php` | `wide`, `single-product-red`, `single-product`, `single` |
| Page `contact`, template `templates/landing.php`  | `templates/landing`, `page-contact`, `page-5`, `page`    |

A request renders the first name that a controller claims:

```php
#[AsTemplateController('page-wide')]
final class WidePageController implements TemplateControllerInterface {}
```

A wildcard such as `page-*` also matches the name of a page template that starts with `page-`.

### Wildcard Patterns

```php
// All single templates
#[AsTemplateController('single-*')]
final class AllSinglesController implements TemplateControllerInterface {}

// All archive templates
#[AsTemplateController('archive-*')]
final class AllArchivesController implements TemplateControllerInterface {}
```

### Multiple Templates

```php
#[AsTemplateController(['home', 'front-page'])]
final class HomeController implements TemplateControllerInterface {}
```

### Requests That Controllers Do Not Handle

An oEmbed request, such as `/my-post/embed/`, goes to the embed template of WordPress. Other sites show this template in an iframe when they embed a link to your post, so the full page of the theme is not rendered there. `is_embed()` is true for these requests.

### How a Controller Takes Over the Request

Føhn finds the controller on the `template_include` filter, at priority 5, and returns the path of its own template file, `vendor/studiometa/foehn/resources/templates/template-controller.php`. WordPress fires `wp_before_include_template` and includes that file, which runs the controller and prints the page. So the template enhancement output buffer of WordPress 6.9 and later is open while the page renders: the styles of the blocks that the page prints late are moved into the head. When `handle()` returns `null`, the file includes the template that WordPress chose.

A `template_include` callback with a priority higher than 5 that returns another file replaces the template file of Føhn: the controller then does not run.

### Skipping the Controllers for One Request

Return `true` from the `foehn/template_controller/skip` filter to leave a request to the template file that WordPress chose, for example a page that a plugin renders with its own PHP template:

```php
add_filter(
    'foehn/template_controller/skip',
    static fn(bool $skip, string $template, string $controller): bool => $skip || is_singular('event'),
    10,
    3,
);
```

The filter runs only when a controller claims the request. It receives `false`, the template name that matched (`single-event`) and the class name of the controller. Do not remove the `template_include` callback of Føhn: the filter is the supported way.

## Returning Null

Return `null` to let WordPress handle the template normally:

```php
#[AsTemplateController('single')]
final class SingleController implements TemplateControllerInterface
{
    public function handle(TemplateContext $context): ?string
    {
        $post = $context->post;

        // Only handle published posts
        if ($post?->post_status !== 'publish') {
            return null; // Let WordPress handle it
        }

        return $this->view->render('single', $context);
    }
}
```

## Real-World Examples

### Home Page Controller

```php
<?php

namespace App\Controllers;

use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Views\TemplateContext;

#[AsTemplateController('front-page')]
final class HomeController implements TemplateControllerInterface
{
    public function __construct(
        private readonly ViewEngineInterface $view,
    ) {}

    public function handle(TemplateContext $context): ?string
    {
        $context = $context
            ->with('hero', $this->getHeroData())
            ->with('featured_products', $this->getFeaturedProducts())
            ->with('testimonials', $this->getTestimonials())
            ->with('latest_posts', $this->getLatestPosts());

        return $this->view->render('pages/home', $context);
    }

    private function getHeroData(): array
    {
        return [
            'title' => get_field('hero_title', 'option'),
            'subtitle' => get_field('hero_subtitle', 'option'),
            'cta' => get_field('hero_cta', 'option'),
        ];
    }

    private function getFeaturedProducts(): ?\Timber\PostCollectionInterface
    {
        return \Timber\Timber::get_posts([
            'post_type' => 'product',
            'posts_per_page' => 4,
            'meta_key' => 'featured',
            'meta_value' => '1',
        ]);
    }

    private function getTestimonials(): ?\Timber\PostCollectionInterface
    {
        return \Timber\Timber::get_posts([
            'post_type' => 'testimonial',
            'posts_per_page' => 6,
            'orderby' => 'rand',
        ]);
    }

    private function getLatestPosts(): ?\Timber\PostCollectionInterface
    {
        return \Timber\Timber::get_posts([
            'post_type' => 'post',
            'posts_per_page' => 3,
        ]);
    }
}
```

### Archive Controller with Pagination

```php
<?php

namespace App\Controllers;

use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Views\TemplateContext;

#[AsTemplateController(['archive', 'archive-*', 'category', 'tag'])]
final class ArchiveController implements TemplateControllerInterface
{
    public function __construct(
        private readonly ViewEngineInterface $view,
    ) {}

    public function handle(TemplateContext $context): ?string
    {
        if ($context->posts) {
            $context = $context->with('pagination', $context->posts->pagination([
                'mid_size' => 2,
                'end_size' => 1,
            ]));
        }

        $context = $context
            ->with('archive_title', get_the_archive_title())
            ->with('archive_description', get_the_archive_description());

        return $this->view->render('pages/archive', $context);
    }
}
```

### Search Controller

```php
<?php

namespace App\Controllers;

use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Helpers\WP;
use Studiometa\Foehn\Views\TemplateContext;

#[AsTemplateController('search')]
final class SearchController implements TemplateControllerInterface
{
    public function __construct(
        private readonly ViewEngineInterface $view,
    ) {}

    public function handle(TemplateContext $context): ?string
    {
        $context = $context
            ->with('search_query', get_search_query())
            ->with('found_posts', WP::query()->found_posts);

        if ($context->posts) {
            $context = $context->with('pagination', $context->posts->pagination());
        }

        return $this->view->render('pages/search', $context);
    }
}
```

### Password-Protected Posts

A controller that takes over `single` or `page` also takes over password-protected posts. WordPress does not swap in its password form for you, and neither does Timber: `post.content` returns the full content of a protected post unless the `timber/post/content/show_password_form_for_protected` filter returns `true`. Test `post_password_required()` first and render a template that prints the form instead of the content:

```php
public function handle(TemplateContext $context): string
{
    $post = $context->post;

    if ($post && post_password_required($post->ID)) {
        return $this->view->render('pages/password', $context);
    }

    return $this->view->renderFirst(["pages/page-{$post?->slug}", 'pages/page'], $context);
}
```

```twig
{# templates/pages/password.twig #}
{% extends 'layouts/base.twig' %}

{% block content %}
  <h1>{{ post.title }}</h1>
  {{ function('get_the_password_form', post.ID) }}
{% endblock %}
```

The form posts to `wp-login.php?action=postpass`, which sets the password cookie and sends the visitor back to the post. On the next request `post_password_required()` is `false` and the controller renders the normal template. The starter and the demo ship `pages/password.twig`, and their `SingleController` and `PageController` both render it.

`render()` throws a `RuntimeException` when the template does not exist, so a controller that names `pages/password` needs the file in the theme. Do not use `renderFirst(['pages/password', 'pages/page'])` as a fallback: `pages/page` prints `post.content`, which is the protected content.

Listings need the same care. Timber builds `post.excerpt` from the full content and does not check the password, so an archive or a search result that prints excerpts shows the start of a protected post. Test `post.password_required` before you print the excerpt, as the starter's `components/card-post.twig` does:

```twig
{% if not post.password_required and post.excerpt %}
  <p>{{ post.excerpt }}</p>
{% endif %}
```

## Context Providers vs Template Controllers

| Feature      | Context Provider             | Template Controller            |
| ------------ | ---------------------------- | ------------------------------ |
| **Purpose**  | Add data to existing context | Full control over rendering    |
| **Returns**  | Modified context array       | Rendered HTML string or null   |
| **Matches**  | View names (`pages/single`)  | WordPress templates (`single`) |
| **Multiple** | Can stack multiple providers | One controller per template    |
| **Use case** | Shared data (menus, etc.)    | Complex page logic             |

When two controllers claim the same template, the lowest `priority` wins, and on a tie the one discovered last. `wp foehn inspect templates` shows which controller renders each template, and a URL that renders it (see [Test URLs](/guide/cli-diagnostics#test-urls)).

Use **Context Providers** for:

- Adding shared data to multiple templates
- Injecting navigation, footer data
- Simple context enrichment

Use **Template Controllers** for:

- Complex business logic
- Custom template resolution
- Full rendering control

## Organizing Controllers

```
app/Controllers/
├── HomeController.php
├── SingleController.php
├── ArchiveController.php
├── ProductController.php
├── SearchController.php
└── NotFoundController.php
```

## See Also

- [Context Providers](./context-providers)
- [API Reference: #[AsTemplateController]](/api/as-template-controller)
- [API Reference: TemplateControllerInterface](/api/template-controller-interface)
