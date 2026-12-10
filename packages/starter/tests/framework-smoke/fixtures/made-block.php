<?php

declare(strict_types=1);

/**
 * Render the block that `wp foehn make:block smoke-made` wrote, from saved block markup.
 *
 * The block goes through its discovered registration: `register_block_type()` on `init`,
 * then `BlockRenderer` and the `render()` of the generated class.
 *
 * Run by `MadeBlocksTest` through `wp eval-file`. One line of output, because
 * `Site::wp()` hands back the last line of a command.
 */

echo str_replace("\n", '', do_blocks('<!-- wp:theme/smoke-made {"title":"Made by make:block"} /-->'));
