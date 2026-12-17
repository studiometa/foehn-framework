### Security

- The root project, the starter and the demo require `nette/php-generator` 4.2.5, which fixes an advisory that blocked `composer install` (untrusted input printed as code). It is still aliased as 4.2.1 for `tempest/generation`.
