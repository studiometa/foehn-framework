<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;
use Studiometa\Foehn\Hooks\Cleanup\DisableEmoji;
use Studiometa\Foehn\Hooks\Cleanup\DisableGlobalStyles;
use Studiometa\Foehn\Hooks\Cleanup\DisableOembed;
use Studiometa\Foehn\Hooks\Security\DisableFileEditor;
use Studiometa\Foehn\Hooks\Security\DisableVersionDisclosure;
use Studiometa\Foehn\Hooks\Security\DisableXmlRpc;
use Studiometa\Foehn\Hooks\Security\GenericLoginErrors;
use Studiometa\Foehn\Hooks\StudiometaUi;
use Studiometa\Foehn\Hooks\YouTubeNoCookieHooks;

// A class name gives the default options of a hook. An instance sets them, for
// example `new CleanHeadTags(tags: CleanHeadTags::EXTENDED)` or
// `new GenericLoginErrors(message: '...')`.
// See https://studiometa.github.io/foehn-framework/guide/hooks#hook-options
return new FoehnConfig(hooks: [
    CleanHeadTags::class,
    DisableEmoji::class,
    // No theme or plugin file editor in the admin.
    DisableFileEditor::class,
    // WordPress prints the styles it derives from `theme.json` inline, and
    // *after* the theme stylesheet. This starter ships no `theme.json`, so those
    // are core's defaults, and they win on load order — `body { padding: 0 }`
    // flattens a gutter the theme sets, with nothing in the theme's own CSS to
    // explain it. Remove this line if you adopt `theme.json` presets.
    DisableGlobalStyles::class,
    DisableOembed::class,
    DisableVersionDisclosure::class,
    DisableXmlRpc::class,
    GenericLoginErrors::class,
    // Registers the @ui and @svg Twig namespaces studiometa/ui ships its
    // components under. Inert when the package is not installed.
    StudiometaUi::class,
    YouTubeNoCookieHooks::class,
    // Opt-in, per project: SecurityHeaders (set the same headers in the page
    // cache `responseHeaders`, or a cache hit served by nginx does not send them),
    // RestApiAuth (removes the `/wp/v2/users` REST endpoints for anonymous
    // requests, which some front-end code reads) and DisableAuthorSitemap
    // (removes the author sitemaps of core and Rank Math, which list user slugs).
    // See https://studiometa.github.io/foehn-framework/guide/hooks#security-hooks
]);
