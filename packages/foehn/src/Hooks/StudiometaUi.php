<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Hooks;

use Studiometa\Foehn\Attributes\AsFilter;
use Studiometa\Ui\Extension;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\Loader\LoaderInterface;

/**
 * Register studiometa/ui's Twig namespaces when the package is installed.
 *
 * `studiometa/ui` ships its components as Twig templates and reaches them through
 * namespaces — `@ui/Button/Button.twig`, `@svg/…` — which its extension adds to a
 * Twig loader. That is why it cannot be registered through `#[AsTwigExtension]` like
 * the others: the container has no loader to autowire.
 *
 * The namespaces go on the `timber/loader/loader` filter, which Timber applies to each
 * loader it builds. With the shared Twig environment of Timber 2.6
 * (`TimberConfig::$shareTwigEnvironment`), Timber builds a new loader for each
 * `Timber::compile()` and `Timber::render()` call, and a path added to the loader of
 * the environment in `timber/twig` is not used for these renders. The extension itself,
 * for its functions and globals, goes on `timber/twig`, with no loader.
 *
 * Nothing happens when the package is absent, so the framework gains no dependency
 * — `composer require studiometa/ui` in a project is the whole installation.
 *
 * The package's own extension subclasses the same `studiometa/twig-toolkit`
 * extension the framework already registers. Twig keys functions by name and lets
 * the later registration win, so the two coexist rather than collide.
 *
 * Opt in from the theme, like every other hook class the framework ships:
 *
 * ```php
 * // app/foehn.config.php
 * return new FoehnConfig(hooks: [StudiometaUi::class]);
 * ```
 *
 * Framework hook classes are opt-in by design — registering one because it happens
 * to sit in a scanned package would let a `composer update` change what a site
 * does. Adding a Twig namespace is harmless, but the rule is worth more than the
 * exception.
 *
 * A project that wants to override a component ships its own file and adds a path
 * ahead of the package's, on the same loader filter at a later priority:
 *
 * ```php
 * #[AsFilter('timber/loader/loader', priority: 20)]
 * public function overrideUi(LoaderInterface $loader): LoaderInterface
 * {
 *     if ($loader instanceof FilesystemLoader) {
 *         $loader->prependPath(get_template_directory() . '/templates/ui', 'ui');
 *     }
 *
 *     return $loader;
 * }
 * ```
 */
final class StudiometaUi
{
    /**
     * Add the functions and globals of studiometa/ui to the Twig environment.
     */
    #[AsFilter('timber/twig')]
    public function register(Environment $twig): Environment
    {
        if (!class_exists(Extension::class)) {
            return $twig;
        }

        // No loader: the namespaces are added by registerNamespaces(), on each loader
        // Timber builds.
        $twig->addExtension(new Extension());

        return $twig;
    }

    /**
     * Add the `@ui` and `@svg` namespaces (and `@ui-pkg`, `@svg-pkg`) to a loader that
     * Timber builds.
     */
    #[AsFilter('timber/loader/loader')]
    public function registerNamespaces(LoaderInterface $loader): LoaderInterface
    {
        // The namespaces are registered on the loader itself, so a project using a
        // loader chain rather than the filesystem gets nothing to break.
        if (!class_exists(Extension::class) || !$loader instanceof FilesystemLoader) {
            return $loader;
        }

        // The constructor of the extension adds the paths to the loader. The extension
        // object is not used: register() adds another one to the environment.
        new Extension($loader);

        return $loader;
    }
}
