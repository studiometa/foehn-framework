# ImageConfig

Configuration of the image transformer that `image_url()` uses. Write it in `app/image.config.php`.

## Signature

```php
<?php

namespace Studiometa\Foehn\Config;

final readonly class ImageConfig
{
    public function __construct(
        /** @var class-string|null */
        public ?string $transformer = null,
    );
}
```

## Constructor parameters

| Parameter     | Type                 | Default | Description                                                                                                                                   |
| ------------- | -------------------- | ------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| `transformer` | `class-string\|null` | `null`  | A class that implements [`ImageTransformer`](./image-transformer), for example `GlideTransformer::class`. `null` gives back the URL unchanged |

## Usage

```php
<?php
// app/image.config.php

use Studiometa\Foehn\Config\ImageConfig;
use Studiometa\Foehn\Images\GlideTransformer;

return new ImageConfig(transformer: GlideTransformer::class);
```

`null`, the default, binds `NullTransformer`: `image_url()` gives back the URL it was given, so a template written for a transformer renders on a project that has none. The options of the Glide driver are in [`GlideConfig`](./glide-config).

## Related

- [Guide: Images](/guide/images)
- [GlideConfig](./glide-config)
- [ImageTransformer](./image-transformer)
