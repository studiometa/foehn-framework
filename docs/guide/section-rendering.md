# Section Rendering

Føhn can render declared parts of a normal page as HTML. Add `?foehn_sections=name` to a page URL to run the same WordPress query, template controller, page Twig template, and section context as a full-page request.

There is no REST endpoint and no section configuration. A page declares the sections it owns in Twig.

## Migrate from the Render API

The Render API, `RenderApiConfig`, `RenderApiHook`, and `/wp-json/foehn/v1/render` route were removed. Section rendering replaces browser-facing partial rendering, but it deliberately does not expose arbitrary Twig paths or client-supplied template context.

| Render API                                                  | Section rendering                                                                                            |
| ----------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Allow template paths in `render-api.config.php`             | Declare fixed names with `foehn_section()` in the page that owns them                                        |
| Send `template` or a keyed `templates` object to a REST URL | Add one name or up to five comma-separated names to the normal page URL                                      |
| Send scalar context values in the query string              | Build context in the page controller, context providers, and explicit server-side section context            |
| Parse JSON and read `html` or keyed values                  | Read the HTML response directly; each section has a stable wrapper ID                                        |
| Set `cacheMaxAge` on the endpoint                           | Section responses are cached by the Føhn page cache under the same rules as pages, with nothing to configure |
| Enable debug details in the response                        | Read exception details from the server log; public error HTML does not expose them                           |

Move each public partial to `templates/sections/{name}.twig`, declare it in its normal page template, and update any context-provider target from the old template path, such as `partials/results`, to the conventional section path, `sections/results`. Replace REST requests such as `/wp-json/foehn/v1/render?template=partials/results` with the page URL, such as `/products/?foehn_sections=results`. A former multi-template request becomes one ordered selection such as `?foehn_sections=filters,results`.

Do not copy old request parameters directly into Twig context. Make each supported value part of the normal page URL, validate it in the controller, and pass only the normalized value to the page template:

```php
$sort = match (filter_input(INPUT_GET, 'sort', FILTER_UNSAFE_RAW)) {
    'price' => 'price',
    'title' => 'title',
    default => 'recent',
};

return $this->view->render('pages/products', $context->with('sort', $sort));
```

```twig
{{ foehn_section('results', { posts, sort }) }}
```

Both `/products/?sort=price` and `/products/?sort=price&foehn_sections=results` then run the same controller validation and rebuild the same server-owned context.

## Declare a section

Use `foehn_section()` in a page template:

```twig
{# templates/pages/archive.twig #}
{% extends 'layouts/base.twig' %}

{% block content %}
  {{ foehn_section('archive-results', { posts }) }}
{% endblock %}
```

The helper renders `templates/sections/archive-results.twig`:

```twig
{# templates/sections/archive-results.twig #}
<div class="grid">
  {% for post in posts %}
    {% include 'components/card.twig' with { post } only %}
  {% endfor %}
</div>
```

A normal page request returns this boundary:

```html
<div id="foehn-section-archive-results" data-foehn-section="archive-results">
  <!-- section template HTML -->
</div>
```

Names use lowercase letters, numbers, and single hyphens. A name must start and end with a letter or number and can contain at most 64 characters. Each name should be declared once on a page. A normal page logs and skips a duplicate; a selected request rejects it because the context would be ambiguous. Sections cannot be nested because only declarations in the page shell can be selected directly.

## Context

`foehn_section()` receives the active Twig context. Its explicit context is merged on top, so explicit values replace values with the same key:

```twig
{{ foehn_section('card-grid', { posts: filtered_posts, heading: 'Results' }) }}
```

The section template also uses normal [context providers](/guide/context-providers). A provider registered for `sections/card-grid` runs when that section template renders.

The active Twig context is captured when `foehn_section()` runs. This capture is shallow. Pass loop-sensitive values such as `post`, `posts`, pagination, and loop indexes in the section context. Section templates and their context providers must not depend on mutable WordPress loop globals such as `get_the_ID()` because a selected section renders after the page shell finishes.

On a selected request, Føhn first validates the request syntax, then runs the normal controller and page template to rebuild page-local state. Calls to `foehn_section()` declare matching sections but do not render their templates or context providers during this collection pass. Føhn checks that every requested declaration exists before it renders any selected section template. If one declaration or render fails, it returns one error and no partial section HTML.

## Request sections

Request one section with the normal page URL:

```text
GET /projects/?type=web&foehn_sections=archive-results
```

Request up to five sections with one comma-separated parameter:

```text
GET /projects/?type=web&foehn_sections=filters,archive-results
```

The response is `text/html; charset=UTF-8`. Sections are concatenated in request order. Føhn supports `GET`, `HEAD` and `POST`; a `HEAD` response has no body. See [Forms that post to their section](#forms-that-post-to-their-section) for `POST`.

The base `Fetch` component of `@studiometa/ui` 2 keeps a link or form destination as the no-JavaScript fallback. Its `params` option adds the section selection to the request only. `foehn_section_params()` writes this option:

```twig
<a
  href="/projects/page/2/"
  data-component="Fetch"
  data-option-history
  data-option-params="{{ foehn_section_params('archive-results') }}">
  Next page
</a>
```

The request is `/projects/page/2/?foehn_sections=archive-results`. The address bar and the history get `/projects/page/2/`. On back and forward, `Fetch` adds `params` again to the URL that the browser restores.

For a `GET` form, `Fetch` adds the current form fields to the `action` URL, then adds `params`:

```twig
<form
  action="/projects/"
  method="get"
  data-component="Fetch"
  data-option-history
  data-option-params="{{ foehn_section_params('filters,archive-results') }}">
  <!-- filters -->
</form>
```

Do not put a URL of the destination page in `src` on a link or a form with `history`. `src` is a fixed endpoint: `Fetch` replays it as it is on back and forward, so it loads that page again instead of the page that the browser restores. `@studiometa/ui` 2 warns about it with `fetch.src-copy-of-page`.

::: warning Several sections and the page cache
`Fetch` writes `params` with `URLSearchParams`, which encodes a comma as `%2C`: `foehn_sections=filters,archive-results` is sent as `foehn_sections=filters%2Carchive-results`, and a comma in the query string of the link is encoded too. Føhn reads the request correctly, but the page cache does not key a `%`, so that response is not cached. Ask for one section, on links with no comma, for a fragment that comes from the cache.
:::

Use `foehn_section_url()` for an element that has no destination of its own, such as a button, or for a request that does not write history. It gives the URL of the section request on the current page and keeps its query state. Ask for several sections by separating their names with commas, exactly as the parameter carries them — up to the five a request accepts:

```twig
<button
  data-component="Action Fetch"
  data-option-src="{{ foehn_section_url('archive-results,archive-count') }}"
  data-on:click="Fetch.fetch()">
  Refresh results
</button>
```

Pass a normal target URL as the second argument to request the sections of another page. Føhn keeps the target path and query state, forces the URL onto the current origin, and adds the section selection:

```twig
{{ foehn_section_url('archive-results', page.link) }}
```

For pagination links, numbered or "Load more", see [Pagination](/guide/pagination#with-section-rendering).

Register the base `Fetch` component from `@studiometa/ui` with the action component used above:

```js
import { registerComponent } from "@studiometa/js-toolkit";
import { Action, Fetch } from "@studiometa/ui";

registerComponent(Action);
registerComponent(Fetch);
```

`Fetch` reads the returned HTML and replaces the element whose `id` matches the response wrapper. No JSON parsing and no Datastar integration are required.

Leave `selector` at its default of `[id]` for a section request. The response holds only the wrappers of the sections that were asked for, so nothing else on the page can match — while a fetch of the whole page also matches the layout's own `id`s and replaces the form the visitor is using with the server's copy of it. With `history`, `Fetch` pushes the element's own `action` or `href`, so `?foehn_sections=…` stays out of the address bar.

## Forms that post to their section

A form that changes data can update its own section. `POST /contact/?foehn_sections=contact-form` runs the same controller, validation and page template as `POST /contact/`, and returns only the selected sections. Keep the page URL in `action`: it is the fallback without JavaScript.

```twig
{# templates/sections/contact-form.twig #}
<form
  action="{{ post.link }}"
  method="post"
  data-component="Fetch"
  data-option-src="{{ foehn_section_url('contact-form') }}">
  {% if sent %}
    <p>{{ __('Thank you. We will answer soon.', 'theme') }}</p>
  {% else %}
    <input type="email" name="email" value="{{ values.email }}" required />
    {% if errors.email %}<p>{{ errors.email }}</p>{% endif %}
    <button type="submit">{{ __('Send', 'theme') }}</button>
  {% endif %}
</form>
```

The controller reads `$_POST`, as it does for the full page, and gives the result to the page template:

```php
public function handle(TemplateContext $context): string
{
    $form = ContactForm::fromRequest($_SERVER['REQUEST_METHOD'] ?? 'GET', $_POST);

    if ($form->isValid()) {
        $this->messages->send($form);
    }

    return $this->view->render('pages/contact', $context->with('form', $form));
}
```

```twig
{# templates/pages/contact.twig #}
{{ foehn_section('contact-form', { sent: form.isValid, values: form.values, errors: form.errors }) }}
```

### Rules

- **Methods.** A section request accepts `GET`, `HEAD` and `POST`. Other methods get `405`, with `Allow: GET, HEAD, POST`.
- **Selection from the URL only.** Føhn reads `foehn_sections` from the query string only. A body field with this name selects nothing, and the controller gets it in `$_POST` like any other field.
- **Same-origin check.** Before the controller runs, Føhn checks each section `POST`:
  - When the `Sec-Fetch-Site` header is present, it must be `same-origin` or `none`.
  - Else, when the `Origin` header is present, its host and port must be the `Host` of the request. `Origin: null` fails.
  - When both headers are missing, the request is allowed. The client is not a browser, so it cannot send the cookies of a visitor.

  A request that fails gets `403` with the HTML error page, and the controller does not run. Føhn writes the reason to the PSR-3 logger, at the `warning` level.

  The check compares with the `Host` of the request, not with `home_url()`, so a site with one domain for each language ([Polylang or WPML](/guide/multilingual)) works. This is the model of Go's `http.CrossOriginProtection`. It replaces a CSRF token, so the page and the form stay in the page cache with no nonce.

- **Status.** A status of `400` or more that the controller sets gives the error page, as for `GET`. Answer a validation error with `200` and the form again, with its errors, so that `Fetch` replaces the form.
- **Page cache.** The cache never stores a `POST`, and the response is sent with `Cache-Control: private, no-store`. See [the page cache guide](/guide/page-cache#caching-section-responses).

### Limits

- **No redirects.** `fetch()` follows a redirect, and JavaScript cannot read its `Location`. On a section `POST`, render the result in the section and do not redirect. To redirect only on the full-page path, inject `SectionRequest` and call `isSelected()`:

  ```php
  if ($form->isValid() && !$this->sections->isSelected()) {
      wp_safe_redirect(add_query_arg('sent', '1', get_permalink()));
      exit;
  }
  ```

- **The full-page `POST` is not checked.** Payment providers and plugins post to page URLs from other sites, so Føhn checks only the section `POST`. A controller that changes data for logged-in users must check a WordPress nonce itself. Pages for logged-in users are never cached, so the nonce is always fresh.

## Lazy sections

Pass `lazy: true` to defer a section on a normal page request:

```twig
{{ foehn_section('related-projects', { post }, lazy: true) }}
```

Føhn does not render the section template or its context providers during the full-page render. The page controller still runs and Twig still evaluates the context passed to `foehn_section()`; lazy mode defers section rendering, not data loading or context creation. It emits a neutral placeholder that mounts the `Defer` component of `@studiometa/ui` 2.0, with `data-option-src`, a loading ref, and a hidden error ref. The placeholder does not use the final section ID, so the fetched wrapper cannot create nested duplicate IDs.

`import "@studiometa/ui/autoload"` registers `Defer`. Without the autoload, register it in the existing application entry:

```js
import { registerComponent } from "@studiometa/js-toolkit";
import { Defer } from "@studiometa/ui";

registerComponent(Defer);
```

`@studiometa/ui` 1.x has no `Defer`. A project that stays on 1.x must register a component named `Defer` itself, for example a subclass of `LazyInclude` with `name: "Defer"` in its `config`.

On a selected request, `lazy` is ignored and Føhn returns the real wrapped section. The placeholder uses inline `display: none` for its error ref because `Defer` shows that ref with an inline display value. `Defer` does not hide its loading ref after a rejected network request. Add this rule to hide the loading state when the error appears:

```css
[data-foehn-lazy-section] > [data-ref="error"][style*="display: block"] + [data-ref="loading"] {
  display: none;
}
```

The placeholder texts, "Loading…" and "Unable to load this section.", use the `foehn` text domain. The framework ships their French translation, and loads it in the locale of the request. See [Package translations](/guide/multilingual#package-translations).

`Defer` also treats a non-success HTTP response body as content. Applications that need custom 404 or 500 feedback must handle the status at the request layer until `Defer` rejects non-success responses.

### Live data in a cached page

A lazy section lets the [page cache](/guide/page-cache) store a page that contains per-visitor data, such as a form with a nonce. The cached page holds only the placeholder, and the section request returns fresh HTML on each visit.

Declare the part with the nonce as a lazy section:

```twig
{# templates/pages/contact.twig #}
{{ foehn_section('contact-form', {}, lazy: true) }}
```

```twig
{# templates/sections/contact-form.twig #}
<form method="post" action="{{ site.link }}/wp-admin/admin-post.php">
  {{ function('wp_nonce_field', 'contact_form') }}
  <!-- fields -->
</form>
```

Then exclude every response that contains a nonce from the cache:

```php
return new PageCacheConfig(
    enabled: true,
    excludeWhenBodyContains: ['name="_wpnonce"'],
);
```

The body rule applies to section responses as it applies to pages:

- The page shell does not contain the nonce, so the cache stores it.
- The `?foehn_sections=contact-form` response contains the nonce, so the cache never stores it, and it is sent with `Cache-Control: private, no-store`.

Each visitor gets the cached page, then `Defer` fetches a form with a valid nonce.

Keep these limits in mind:

- The section must be `lazy`. A normal declaration renders the nonce into the page, and the body rule then excludes the whole page.
- Without the body rule, the cache stores the section response, and its nonce expires like a nonce in a cached page.
- A CDN in front of the site must respect `Cache-Control: private, no-store`, or exclude section responses itself.
- The form appears only after JavaScript runs. Without JavaScript, the visitor sees the loading text.

## Query helpers and page cache

`foehn_sections` is a control parameter. During a valid section request, Føhn temporarily removes it from `$_GET` and `$_SERVER['REQUEST_URI']` while the controller, page template, section templates, and context providers run. Native WordPress pagination and URL helpers therefore create normal page URLs. Føhn restores the original request state before it returns the response.

`query_get()`, `query_has()`, `query_all()`, and `query_hidden_inputs()` also hide the parameter. Query URL helpers remove it when they create normal page URLs. When the page cache is active, section URLs omit its ignored query arguments so cached HTML cannot carry one visitor's tracking parameters into later section requests. Configure an equivalent ignored-argument policy at any CDN that caches the same pages.

Section responses are cached, under exactly the rules a page is. `foehn_sections` is a cache-key query argument on every configuration, with nothing to enable: `/products/?foehn_sections=listing` stores as `index__foehn_sections=listing&.html` beside the page's own `index.html`, and the second request for the same selection is served from that file. nginx serves it directly; Apache cannot key a query argument, so it falls through to the `advanced-cache.php` reader a few milliseconds later.

A request the cache would not store — a logged-in visitor, a `HEAD` or a `POST`, an error status, an environment the cache is off in — still returns `Cache-Control: private, no-store`. That decision is the page cache's own eligibility check rather than a second rule, so the two cannot disagree.

A project cannot add `foehn_sections` to ignored query arguments, and cannot give it a pattern of its own. An ignored one would key a section request onto the whole page's file, so one visitor would ask for a fragment and be handed a page; a project pattern would key values the parser refuses. See [the page cache guide](/guide/page-cache#caching-section-responses).

Every section response carries `X-Robots-Tag: noindex, nofollow`, cached or not.

## Limits and errors

| Status | Cause                                                               |
| ------ | ------------------------------------------------------------------- |
| `400`  | Empty, unsafe, repeated, duplicate, or more than five section names |
| `403`  | A `POST` from another origin                                        |
| `404`  | Missing controller, `null` controller result, or undeclared section |
| `405`  | A method other than `GET`, `HEAD` or `POST`                         |
| `500`  | The page or a selected section could not render                     |

All errors are HTML. Error responses do not include exception details.

When the page or a section throws an exception during a section request, Føhn gives the exception to `report()` with the context `sections` (the names of the request, such as `list,count`), and writes one line to the PSR-3 logger. So the [reporters](/guide/error-reporting) receive it, and a site without a reporter still shows why the section answered `500`.
