import { defineConfig } from "vitepress";
import llmstxt from "vitepress-plugin-llms";

export default defineConfig({
  vite: {
    plugins: [llmstxt()],
  },

  markdown: {
    toc: { level: [2, 3] },
  },

  title: "Foehn",
  titleTemplate: ":title — Foehn, modern WordPress development",
  description:
    "A modern WordPress framework powered by Tempest, featuring attribute-based auto-discovery",

  base: "/",

  sitemap: { hostname: "https://foehn.studiometa.dev" },

  head: [["link", { rel: "icon", type: "image/svg+xml", href: "/favicon.svg" }]],

  themeConfig: {
    logo: "/logo.svg",
    siteTitle: "Føhn",
    nav: [
      { text: "Guide", link: "/guide/getting-started" },
      { text: "API Reference", link: "/api/" },
      { text: "Demo", link: "/guide/demo" },
      {
        text: "GitHub",
        link: "https://github.com/studiometa/foehn-framework",
      },
    ],

    sidebar: {
      "/guide/": [
        {
          text: "Getting Started",
          items: [
            { text: "Introduction", link: "/guide/getting-started" },
            { text: "Starter Theme", link: "/guide/starter-theme" },
            { text: "Manual Installation", link: "/guide/installation" },
            { text: "Configuration", link: "/guide/configuration" },
            { text: "Directory Structure", link: "/guide/theme-conventions" },
            { text: "Demo", link: "/guide/demo" },
            { text: "AI Agents", link: "/guide/ai-agents" },
          ],
        },
        {
          text: "Architecture",
          items: [
            { text: "Discovery", link: "/guide/discovery" },
            { text: "Discovery Cache", link: "/guide/discovery-cache" },
            { text: "Custom Discovery", link: "/guide/custom-discovery" },
          ],
        },
        {
          text: "The Basics",
          items: [
            { text: "Hooks", link: "/guide/hooks" },
            { text: "Post Types", link: "/guide/post-types" },
            { text: "Taxonomies", link: "/guide/taxonomies" },
            { text: "Querying Posts", link: "/guide/querying-posts" },
            { text: "Query Filters", link: "/guide/query-filters" },
            { text: "Pagination", link: "/guide/pagination" },
            { text: "Menus", link: "/guide/menus" },
            { text: "Assets", link: "/guide/assets" },
            { text: "Images", link: "/guide/images" },
            { text: "SVG Icons", link: "/guide/svg-icons" },
          ],
        },
        {
          text: "Views",
          items: [
            { text: "Context Providers", link: "/guide/context-providers" },
            { text: "Template Controllers", link: "/guide/template-controllers" },
            { text: "Section Rendering", link: "/guide/section-rendering" },
            { text: "Twig Extensions", link: "/guide/twig-extensions" },
            { text: "JSON-LD", link: "/guide/json-ld" },
            { text: "Arrayable DTOs", link: "/guide/arrayable-dtos" },
          ],
        },
        {
          text: "Blocks",
          items: [
            { text: "Native Blocks", link: "/guide/native-blocks" },
            { text: "Block Editor", link: "/guide/block-editor" },
            { text: "Scheduled Blocks", link: "/guide/scheduled-blocks" },
            { text: "Block Patterns", link: "/guide/block-patterns" },
            { text: "Block Bindings", link: "/guide/block-bindings" },
          ],
        },
        {
          text: "Digging Deeper",
          items: [
            { text: "REST API", link: "/guide/rest-api" },
            { text: "Abilities", link: "/guide/abilities" },
            { text: "Rewrite Rules", link: "/guide/rewrite-rules" },
            { text: "Settings Pages", link: "/guide/settings-pages" },
            { text: "Shortcodes", link: "/guide/shortcodes" },
            { text: "Cron", link: "/guide/cron" },
            { text: "Jobs", link: "/guide/jobs" },
            { text: "Caching", link: "/guide/caching" },
            { text: "Page Cache", link: "/guide/page-cache" },
            { text: "Admin Cache Controls", link: "/guide/admin-cache-controls" },
            { text: "Uploads", link: "/guide/uploads" },
            { text: "Public Files", link: "/guide/public-files" },
            { text: "Seeders", link: "/guide/seeders" },
            { text: "Migrations", link: "/guide/migrations" },
            {
              text: "CLI Commands",
              link: "/guide/cli-commands",
              collapsed: true,
              items: [
                { text: "Scaffolding", link: "/guide/cli-scaffolding" },
                { text: "Diagnostics", link: "/guide/cli-diagnostics" },
                { text: "Deploy", link: "/guide/cli-deploy" },
                { text: "Custom Commands", link: "/guide/custom-cli-commands" },
              ],
            },
          ],
        },
        {
          text: "Observability",
          items: [
            { text: "Problems", link: "/guide/troubleshooting" },
            { text: "Error Reporting", link: "/guide/error-reporting" },
            { text: "Collect the Error Log", link: "/guide/error-log-collection" },
            { text: "Browser Errors", link: "/guide/browser-errors" },
            { text: "Request Trace", link: "/guide/request-trace" },
          ],
        },
        {
          text: "Packages",
          items: [
            { text: "ACF Blocks", link: "/guide/acf-blocks" },
            { text: "ACF Flexible Content", link: "/guide/acf-flexible-content" },
            { text: "ACF Options Pages", link: "/guide/acf-options-pages" },
            { text: "ACF Field Fragments", link: "/guide/field-fragments" },
            { text: "Places", link: "/guide/places" },
            { text: "Search", link: "/guide/search" },
            { text: "Bergamot", link: "/guide/bergamot" },
            { text: "Translate", link: "/guide/translate" },
            { text: "Vite Plugin", link: "/guide/vite-plugin" },
            { text: "Installer", link: "/guide/installer" },
            { text: "Scaffold", link: "/guide/scaffold" },
            { text: "Agency Layer", link: "/guide/agency-layer" },
          ],
        },
        {
          text: "Plugins",
          items: [
            { text: "Rank Math", link: "/guide/rank-math" },
            { text: "Multilingual", link: "/guide/multilingual" },
          ],
        },
        {
          text: "Deployment",
          items: [
            { text: "Docker Image", link: "/guide/docker-image" },
            { text: "Verification", link: "/guide/verification" },
            { text: "Database Export", link: "/guide/database-export" },
            { text: "Security", link: "/guide/security" },
          ],
        },
        {
          text: "Upgrading",
          items: [
            { text: "Upgrading", link: "/guide/upgrading" },
          ],
        },
      ],
      "/api/": [
        {
          text: "Overview",
          items: [
            { text: "Overview", link: "/api/" },
          ],
        },
        {
          text: "Attributes",
          items: [
            { text: "#[AsAction]", link: "/api/as-action" },
            { text: "#[AsFilter]", link: "/api/as-filter" },
            { text: "#[AsPostType]", link: "/api/as-post-type" },
            { text: "#[AsPostMeta]", link: "/api/as-post-meta" },
            { text: "#[AsAdminColumn]", link: "/api/as-admin-column" },
            { text: "#[AsAdminFilter]", link: "/api/as-admin-filter" },
            { text: "#[AsTaxonomy]", link: "/api/as-taxonomy" },
            { text: "#[AsMenu]", link: "/api/as-menu" },
            { text: "#[AsTimberModel]", link: "/api/as-timber-model" },
            { text: "#[AsImageSize]", link: "/api/as-image-size" },
            { text: "#[AsContextProvider]", link: "/api/as-context-provider" },
            { text: "#[AsTemplateController]", link: "/api/as-template-controller" },
            { text: "#[AsTwigExtension]", link: "/api/as-twig-extension" },
            { text: "#[AsJsonLd]", link: "/api/as-json-ld" },
            { text: "#[AsBlock]", link: "/api/as-block" },
            { text: "#[AsBlockPattern]", link: "/api/as-block-pattern" },
            { text: "#[AsBlockCategory]", link: "/api/as-block-category" },
            { text: "#[AsBlockBinding]", link: "/api/as-block-binding" },
            { text: "#[AsBlockStyle]", link: "/api/as-block-style" },
            { text: "#[AsBlockVariation]", link: "/api/as-block-variation" },
            { text: "#[AsRestRoute]", link: "/api/as-rest-route" },
            { text: "#[AsRewriteRule]", link: "/api/as-rewrite-rule" },
            { text: "#[AsSettingsPage]", link: "/api/as-settings-page" },
            { text: "#[AsCustomizerSection]", link: "/api/as-customizer-section" },
            { text: "#[AsShortcode]", link: "/api/as-shortcode" },
            { text: "#[AsCron]", link: "/api/as-cron" },
            { text: "#[AsJob]", link: "/api/as-job" },
            { text: "#[AsSeeder]", link: "/api/as-seeder" },
            { text: "#[AsCliCommand]", link: "/api/as-cli-command" },
            { text: "#[AsAbility]", link: "/api/as-ability" },
            { text: "#[AsDiscovery]", link: "/api/as-discovery" },
          ],
        },
        {
          text: "Contracts",
          items: [
            { text: "BlockInterface", link: "/api/block-interface" },
            { text: "InteractiveBlockInterface", link: "/api/interactive-block-interface" },
            { text: "BlockPatternInterface", link: "/api/block-pattern-interface" },
            { text: "ContextProviderInterface", link: "/api/context-provider-interface" },
            { text: "TemplateControllerInterface", link: "/api/template-controller-interface" },
            { text: "JsonLdProviderInterface", link: "/api/json-ld-provider-interface" },
            { text: "ConfiguresPostType", link: "/api/configures-post-type" },
            { text: "ConfiguresTaxonomy", link: "/api/configures-taxonomy" },
            { text: "Arrayable", link: "/api/arrayable" },
            { text: "CacheInterface", link: "/api/cache-interface" },
            { text: "ViewEngineInterface", link: "/api/view-engine-interface" },
            { text: "ImageTransformer", link: "/api/image-transformer" },
            { text: "Multilingual", link: "/api/multilingual" },
            { text: "MigratesUp", link: "/api/migrates-up" },
            { text: "JobDispatcher", link: "/api/job-dispatcher" },
            { text: "ExceptionReporter", link: "/api/exception-reporter" },
            { text: "ProvidesContext", link: "/api/provides-context" },
            { text: "TracesJobs", link: "/api/traces-jobs" },
          ],
        },
        {
          text: "DTOs & Traits",
          items: [
            { text: "HasToArray", link: "/api/has-to-array" },
            { text: "Data DTOs", link: "/api/data-dtos" },
            { text: "QueriesPostType", link: "/api/queries-post-type" },
            { text: "PostQueryBuilder", link: "/api/post-query-builder" },
          ],
        },
        {
          text: "Core",
          items: [
            { text: "Kernel", link: "/api/kernel" },
            { text: "DiscoveryRunner", link: "/api/discovery-runner" },
            { text: "Helpers", link: "/api/helpers" },
            { text: "ViteManifest", link: "/api/vite-manifest" },
            { text: "WebpackManifest", link: "/api/webpack-manifest" },
          ],
        },
        {
          text: "Configuration",
          items: [
            { text: "FoehnConfig", link: "/api/foehn-config" },
            { text: "DiscoveryConfig", link: "/api/discovery-config" },
            { text: "TimberConfig", link: "/api/timber-config" },
            { text: "RestConfig", link: "/api/rest-config" },
            { text: "ImageConfig", link: "/api/image-config" },
            { text: "GlideConfig", link: "/api/glide-config" },
            { text: "ProxyCacheConfig", link: "/api/proxy-cache-config" },
            { text: "PageCacheConfig", link: "/api/page-cache-config" },
            { text: "QueryFiltersConfig", link: "/api/query-filters-config" },
            { text: "PrepublishChecksConfig", link: "/api/prepublish-checks-config" },
            { text: "AllowedBlocksConfig", link: "/api/allowed-blocks-config" },
            { text: "DatabaseExportConfig", link: "/api/database-export-config" },
            { text: "LoggerConfig", link: "/api/logger-config" },
            { text: "ErrorsConfig", link: "/api/errors-config" },
            { text: "TraceConfig", link: "/api/trace-config" },
          ],
        },
        {
          text: "ACF package",
          items: [
            { text: "#[AsAcfBlock]", link: "/api/as-acf-block" },
            { text: "#[AsAcfFieldGroup]", link: "/api/as-acf-field-group" },
            { text: "#[AsAcfLayout]", link: "/api/as-acf-layout" },
            { text: "#[AsAcfOptionsPage]", link: "/api/as-acf-options-page" },
            { text: "AcfBlockInterface", link: "/api/acf-block-interface" },
            { text: "AcfFieldGroupInterface", link: "/api/acf-field-group-interface" },
            { text: "AcfLayoutInterface", link: "/api/acf-layout-interface" },
            { text: "AcfOptionsPageInterface", link: "/api/acf-options-page-interface" },
            { text: "AcfConfig", link: "/api/acf-config" },
          ],
        },
        {
          text: "Places package",
          items: [
            { text: "PlacesConfig", link: "/api/places-config" },
          ],
        },
        {
          text: "Search package",
          items: [
            { text: "#[AsSearchDocument]", link: "/api/as-search-document" },
            { text: "SearchDocumentInterface", link: "/api/search-document-interface" },
            { text: "SearchConfig", link: "/api/search-config" },
          ],
        },
      ],
    },

    socialLinks: [{ icon: "github", link: "https://github.com/studiometa/foehn-framework" }],

    footer: {
      message:
        "Føhn is released under the GPL-3.0-or-later license. The starter, the installer and the Vite plugin are MIT.",
      copyright: "Copyright © 2024-present Studio Meta",
    },

    search: {
      provider: "local",
    },

    editLink: {
      pattern: "https://github.com/studiometa/foehn-framework/edit/main/docs/:path",
      text: "Edit this page on GitHub",
    },

    outline: {
      level: [2, 3],
    },
  },
});
