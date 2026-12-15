<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\AllowedBlocksConfig;

// The blocks the editor offers for each post type of the demo. Pages and journal posts
// keep all the blocks. `theme/*` matches each block of the demo, so a new demo block
// is in the project editor with no change here.
return new AllowedBlocksConfig(postTypes: [
    // A testimonial is a quote: text only.
    'testimonial' => ['core/paragraph'],
    // A project is a series of photographs with its text: the core text and image
    // blocks, the group of the field note variation, and the demo blocks.
    'project' => [
        'core/paragraph',
        'core/heading',
        'core/list',
        'core/list-item',
        'core/quote',
        'core/image',
        'core/gallery',
        'core/group',
        'theme/*',
    ],
]);
