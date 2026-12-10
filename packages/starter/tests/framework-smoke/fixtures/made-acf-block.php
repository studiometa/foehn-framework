<?php

declare(strict_types=1);

/**
 * Render the block that `wp foehn-acf make:acf-block smoke-acf-made` wrote.
 *
 * ACF blocks need ACF Pro, which CI cannot install, so ACF does not call the render
 * callback here. The fixture calls `AcfBlockRenderer` as that callback does, with the
 * class from the container: `compose()`, then the `render()` of the generated class.
 *
 * Run by `MadeBlocksTest` through `wp eval-file`. One line of output, because
 * `Site::wp()` hands back the last line of a command.
 */

use Studiometa\Foehn\Blocks\AcfBlockRenderer;

use function Tempest\Container\get;

/** @var Studiometa\Foehn\Contracts\AcfBlockInterface $block */
$block = get('App\\Blocks\\SmokeAcfMadeBlock');
$html = get(AcfBlockRenderer::class)->render($block, ['name' => 'acf/smoke-acf-made']);

echo str_replace("\n", '', $html);
