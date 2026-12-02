### Changed

- The placeholder of a lazy section (`foehn_section(…, lazy: true)`) now mounts the `Defer` component of `@studiometa/ui` 2.0 in place of `LazyInclude`, which `@studiometa/ui` 2.0 does not have. With `@studiometa/ui` 2.0, `import "@studiometa/ui/autoload"` registers `Defer`. A project that registered `LazyInclude` for lazy sections must register `Defer` instead, and must change `LazyInclude` to `Defer` in its CSS selectors.
