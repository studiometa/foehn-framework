### Removed

- **Breaking:** The `template` argument of `#[AsBlock]` and `#[AsAcfBlock]`. No code read it: `render()` gives the markup of a block. Remove the argument, and render the template in `render()`, for example `$this->view->render('blocks/hero', $context)`. `rector/upgrade.php` applies this change: it removes the argument.

### Fixed

- A block that `wp foehn make:block` or `wp foehn-acf make:acf-block` makes renders its template, `templates/blocks/<name>.twig`. Before, its `render()` returned an empty string, so the block showed nothing. The class injects `ViewEngineInterface` and renders the template with the data of `compose()`.
