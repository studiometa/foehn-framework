<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\PrepublishChecksConfig;

// The pre-publish checks refuse to publish a post with an image that has no alternative
// text, a second level 1 heading or a jump in heading levels. Drafts still save. The
// demo blocks give their images and heading levels to the checks through the `image`,
// `gallery` and `headingLevel` controls.
return new PrepublishChecksConfig(blockPublication: true);
