<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\IOInterface;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Throwable;

/**
 * Composer plugin that downloads the translation engine and its models.
 *
 * On `post-install-cmd` and `post-update-cmd`, it reads `extra.foehn-bergamot.languages` of the root
 * package, a list of pairs like `en-fr`, and installs the binary and the models of these pairs into
 * the package directory (`bin/` and `models/`). It does nothing without the option.
 */
final class Plugin implements PluginInterface, EventSubscriberInterface
{
    private Composer $composer;

    private IOInterface $io;

    /**
     * @param string|null $directory The package directory, with engine.lock.json. Tests set it.
     */
    public function __construct(
        private readonly ?string $directory = null,
    ) {}

    public function activate(Composer $composer, IOInterface $io): void
    {
        $this->composer = $composer;
        $this->io = $io;
    }

    public function deactivate(Composer $composer, IOInterface $io): void
    {
        // Nothing to do
    }

    public function uninstall(Composer $composer, IOInterface $io): void
    {
        // Nothing to do
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ScriptEvents::POST_INSTALL_CMD => 'onPostInstall',
            ScriptEvents::POST_UPDATE_CMD => 'onPostUpdate',
        ];
    }

    public function onPostInstall(Event $event): void
    {
        $this->run();
    }

    public function onPostUpdate(Event $event): void
    {
        $this->run();
    }

    /**
     * The language pairs of the root package.
     *
     * @param array<array-key, mixed> $extra The `extra` of the root package.
     *
     * @return list<string>
     */
    public static function languages(array $extra): array
    {
        $languages = $extra['foehn-bergamot']['languages'] ?? [];

        if (!is_array($languages)) {
            return [];
        }

        $pairs = array_map(static fn(mixed $language): string => is_string($language)
            ? trim($language)
            : '', $languages);

        return array_values(array_unique(array_filter($pairs, static fn(string $pair): bool => $pair !== '')));
    }

    private function run(): void
    {
        $languages = self::languages($this->composer->getPackage()->getExtra());

        if ($languages === []) {
            return;
        }

        $directory = $this->directory ?? PackageDirectory::installing($this->composer);

        try {
            $downloader = $this->composer->getLoop()->getHttpDownloader();
            $installer = new Installer(
                $this->io,
                Lock::fromFile($directory . '/engine.lock.json'),
                $directory,
                self::cacheDirectory((string) $this->composer->getConfig()->get('cache-dir')),
                static function (string $url, string $to) use ($downloader): void {
                    $downloader->copy($url, $to);
                },
                Platform::detect(),
            );

            $installer->install($languages);
        } catch (Throwable $throwable) {
            // A translation feature never fails the install of a project.
            $this->io->writeError('<warning>foehn-bergamot: ' . $throwable->getMessage() . '</warning>');
        }
    }

    /**
     * The download cache, in the cache of Composer. Composer sets its cache to /dev/null when the cache is off.
     */
    private static function cacheDirectory(string $composerCache): string
    {
        $base = $composerCache === '' || $composerCache === '/dev/null' ? sys_get_temp_dir() : $composerCache;

        return rtrim($base, '/') . '/foehn-bergamot';
    }
}
