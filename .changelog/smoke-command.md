### Added

- `wp foehn smoke [--url=<base>] [--output=<path>] [--fail-on=<level>] [--dry-run]` requests the pages that Føhn finds, with a signed `X-Foehn-Smoke` header, and reads the PHP errors that each request recorded, shown on the page or not, in any environment. It requests the home page, the archive and the newest post of each public post type, one term of each public taxonomy, a URL of each template a controller claims, and each rewrite rule and GET REST route with no parameter. It skips a route with a parameter, with a message. It prints one line per URL and exits with `1` on a status of 500 or more, or on a recorded error at or above `--fail-on` (`warning` by default). `--output` writes a JSON report for CI. Use it after a deploy, or in CI after a dependency update, before an automerge. See [Diagnostic Commands](https://studiometa.github.io/foehn-framework/guide/cli-diagnostics#smoke).
- `smoke-known-errors.json` at the root of a project lists the errors that `wp foehn smoke` reports without a failure, each with its fingerprint and a reason. The command reports each entry that matched no error.

### Changed

- The smoke tests of the starter run `wp foehn smoke` in place of the request of the home page. Add a test to `tests/smoke/` only for a page that the command does not find.
