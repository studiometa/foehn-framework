<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ImageConfig;
use Studiometa\Foehn\Images\GlideTransformer;

// Glide sizes the images from the original. See ContentImageHooks and ImageCacheHooks
// in foehn.config.php.
return new ImageConfig(transformer: GlideTransformer::class);
