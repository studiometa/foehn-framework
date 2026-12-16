<?php

declare(strict_types=1);

use Composer\Composer;
use Composer\Config;
use Composer\IO\BufferIO;
use Composer\Package\RootPackage;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Composer\Util\HttpDownloader;
use Composer\Util\Loop;
use Studiometa\Foehn\Bergamot\Plugin;

/**
 * A Composer with a root package that has the given extra.
 *
 * @param array<string, mixed> $extra
 */
function bergamotComposer(array $extra, bool $failingLoop = false): Composer
{
    $package = new RootPackage('test/project', '1.0.0.0', '1.0.0');
    $package->setExtra($extra);

    $composer = new Composer();
    $composer->setPackage($package);
    $config = new Config(false);
    $config->merge(['config' => ['home' => sys_get_temp_dir() . '/foehn-bergamot-tests', 'cache-dir' => '/dev/null']]);
    $composer->setConfig($config);

    if (!$failingLoop) {
        $composer->setLoop(new Loop(new HttpDownloader(new BufferIO(), new Config(false))));
    }

    return $composer;
}

function bergamotEvent(Composer $composer, BufferIO $io, string $name): Event
{
    return new Event($name, $composer, $io);
}

it('subscribes to the install and update commands', function () {
    expect(Plugin::getSubscribedEvents())->toBe([
        ScriptEvents::POST_INSTALL_CMD => 'onPostInstall',
        ScriptEvents::POST_UPDATE_CMD => 'onPostUpdate',
    ]);
});

it('does nothing when it is deactivated or uninstalled', function () {
    $io = new BufferIO();
    $composer = bergamotComposer([]);
    $plugin = new Plugin();

    $plugin->activate($composer, $io);
    $plugin->deactivate($composer, $io);
    $plugin->uninstall($composer, $io);

    expect($io->getOutput())->toBe('');
});

it('does nothing without languages on install and update', function () {
    $io = new BufferIO();
    $composer = bergamotComposer([]);
    $plugin = new Plugin();
    $plugin->activate($composer, $io);

    $plugin->onPostInstall(bergamotEvent($composer, $io, ScriptEvents::POST_INSTALL_CMD));
    $plugin->onPostUpdate(bergamotEvent($composer, $io, ScriptEvents::POST_UPDATE_CMD));

    expect($io->getOutput())->toBe('');
});

it('runs the installer for the languages of the root package without failing', function () {
    $io = new BufferIO();
    $composer = bergamotComposer(['foehn-bergamot' => ['languages' => ['en-fr']]]);
    $directory = sys_get_temp_dir() . '/foehn-bergamot-plugin-' . uniqid();
    mkdir($directory);
    file_put_contents($directory . '/engine.lock.json', json_encode(bergamotLockData('binary', tag: null)));
    $plugin = new Plugin($directory);
    $plugin->activate($composer, $io);

    try {
        $plugin->onPostInstall(bergamotEvent($composer, $io, ScriptEvents::POST_INSTALL_CMD));

        expect($io->getOutput())->toContain('foehn-bergamot:');
    } finally {
        bergamotRemoveDirectory($directory);
    }
});

it('writes a warning instead of failing when the installer breaks', function () {
    $io = new BufferIO();
    $composer = bergamotComposer(['foehn-bergamot' => ['languages' => ['en-fr']]], true);
    $plugin = new Plugin();
    $plugin->activate($composer, $io);

    $plugin->onPostUpdate(bergamotEvent($composer, $io, ScriptEvents::POST_UPDATE_CMD));

    expect($io->getOutput())->toContain('foehn-bergamot:');
});
