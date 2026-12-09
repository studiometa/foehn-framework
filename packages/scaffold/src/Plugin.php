<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use Composer\Composer;
use Composer\DependencyResolver\Operation\UpdateOperation;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\Factory;
use Composer\Installer\PackageEvent;
use Composer\Installer\PackageEvents;
use Composer\IO\IOInterface;
use Composer\Package\PackageInterface;
use Composer\Plugin\Capability\CommandProvider as CommandProviderCapability;
use Composer\Plugin\Capable;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;

/**
 * Composer plugin that writes the scaffold files of the installed packages.
 *
 * It records the previous version of each package that `composer update`
 * changes, and on `post-install-cmd` and `post-update-cmd` writes the files: the
 * previous versions are the bases of the `merge` files.
 */
final class Plugin implements PluginInterface, EventSubscriberInterface, Capable
{
    private Composer $composer;

    private IOInterface $io;

    /** @var array<string, PackageInterface> */
    private array $previous = [];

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

    public function getCapabilities(): array
    {
        return [CommandProviderCapability::class => CommandProvider::class];
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PackageEvents::POST_PACKAGE_UPDATE => 'onPostPackageUpdate',
            ScriptEvents::POST_INSTALL_CMD => 'onPostCommand',
            ScriptEvents::POST_UPDATE_CMD => 'onPostCommand',
        ];
    }

    public function onPostPackageUpdate(PackageEvent $event): void
    {
        $operation = $event->getOperation();

        if ($operation instanceof UpdateOperation) {
            $initial = $operation->getInitialPackage();
            $this->previous[$initial->getName()] = $initial;
        }
    }

    public function onPostCommand(Event $event): void
    {
        $previous = $this->previous;
        $this->previous = [];

        // A ScaffoldException fails the Composer command, after Composer has
        // written composer.lock and vendor/, and before the scaffold writes a file.
        new ComposerScaffold($this->composer, $this->io, self::projectRoot())->run($previous);
    }

    /**
     * The directory of the root `composer.json`.
     */
    public static function projectRoot(): string
    {
        $file = Factory::getComposerFile();

        return dirname(realpath($file) ?: $file);
    }
}
