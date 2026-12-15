### Added

- New package `studiometa/foehn-bergamot`: a Composer plugin that downloads a static Bergamot translation engine and its models into `vendor/`, and a `Bergamot` class that translates texts and HTML with it. List the pairs in `extra.foehn-bergamot.languages` and allow the plugin in `allow-plugins`. The engine release is not published yet: until then the plugin writes a warning and downloads nothing.
