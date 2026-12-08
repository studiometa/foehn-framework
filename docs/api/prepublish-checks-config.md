# PrepublishChecksConfig

Configuration of the pre-publish accessibility checks of the block editor. Write it in `app/prepublish-checks.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class PrepublishChecksConfig
{
    public function __construct(
        public bool $blockPublication = false,
    );
}
```

## Properties

| Property           | Type   | Default | Description                                                                                        |
| ------------------ | ------ | ------- | -------------------------------------------------------------------------------------------------- |
| `blockPublication` | `bool` | `false` | Refuse to publish a post while the checks find an issue. `false` shows the issues as warnings only |

## Usage

```php
<?php
// app/prepublish-checks.config.php

use Studiometa\Foehn\Config\PrepublishChecksConfig;

return new PrepublishChecksConfig(blockPublication: true);
```

With `blockPublication: true`, the editor refuses a save that publishes or schedules the post while the content has an image with no alternative text, more than one level 1 heading or a jump in heading levels. Drafts, autosaves and previews still save. `false`, the default, shows the issues as warnings in the pre-publish panel.

## Related

- [Guide: Accessibility checks before publication](/guide/block-editor#accessibility-checks-before-publication)
