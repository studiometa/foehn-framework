### Fixed

- `studiometa/foehn-bergamot` writes the model files of a language pair as relative names in its `config.yml`, so the engine still finds them when PHP runs at another path than Composer: in a container, or after a build copies the project to a server. Run `composer install` again to write the new file.
