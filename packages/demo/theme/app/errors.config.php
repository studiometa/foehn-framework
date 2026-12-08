<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ErrorsConfig;

// The pages send their JavaScript errors to the site, in production too: the demo is the
// example of `wp foehn errors --browser` on built assets. Open any page with
// `?foehn-browser-error` to throw one from the theme's bundle (assets/js/app.js).
return new ErrorsConfig(recordBrowserErrors: true);
