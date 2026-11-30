<?php

declare(strict_types=1);

namespace Demo\ContextProviders;

use Studiometa\Foehn\Attributes\AsContextProvider;
use Studiometa\Foehn\Contracts\ContextProviderInterface;
use Studiometa\Foehn\Helpers\Env;
use Studiometa\Foehn\Settings\Settings;
use Studiometa\Foehn\Views\TemplateContext;

use function Studiometa\Foehn\multilingual;

/**
 * Global context provider.
 *
 * Adds shared data to all templates. Note that:
 * - `site`, `user`, `post`, `posts` are provided by TemplateContext
 * - `menus` are auto-injected by MenuDiscovery
 */
#[AsContextProvider('*')]
final class GlobalContextProvider implements ContextProviderInterface
{
    public function provide(TemplateContext $context): TemplateContext
    {
        // Settings::get() answers with the declared default before the option has
        // ever been saved, which get_option() does not, and with the declared type
        // — so the layout can test `show_banner` as a boolean rather than against
        // the empty string WordPress stores for an unchecked box.
        return $context
            ->with('current_year', date('Y'))
            // wp_get_environment_type(), which also picks the config files Føhn reads:
            // foehn.local.config.php in ddev, foehn.config.php alone in production.
            ->with('environment', Env::get())
            ->with('is_home', is_front_page())
            // The home page of the language of the page: /fr/ on a French page. The
            // logo, the search form and the 404 page link it.
            ->with('home_url', self::homeUrl())
            ->with('contact_email', Settings::get('demo_contact_email'))
            ->with('show_banner', Settings::get('demo_show_banner'))
            ->with('banner_text', Settings::get('demo_banner_text'))
            ->with('posts_per_archive', Settings::get('demo_posts_per_archive'))
            // From the Customizer: Demo\Settings\StudioSettings and IdentitySettings.
            ->with('studio', [
                'address' => Settings::get('demo_studio_address'),
                'phone' => Settings::get('demo_studio_phone'),
                // A `tel:` link keeps the digits and the `+` of the country code.
                'phone_link' => preg_replace('/[^\d+]/', '', (string) Settings::get('demo_studio_phone')),
                'instagram' => Settings::get('demo_instagram'),
                'show_credits' => Settings::get('demo_show_credits'),
                'signature' => Settings::get('demo_signature'),
            ]);
    }

    private static function homeUrl(): string
    {
        $multilingual = multilingual();

        return $multilingual?->url($multilingual->currentLanguage()) ?? home_url('/');
    }
}
