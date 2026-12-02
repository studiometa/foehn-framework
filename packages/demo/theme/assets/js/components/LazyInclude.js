import { Defer } from '@studiometa/ui';

/**
 * The component that the lazy section placeholder of Føhn mounts.
 *
 * `foehn_section(…, lazy: true)` writes `data-component="LazyInclude"`, the name of
 * the component in `@studiometa/ui` 1.x. The demo uses `@studiometa/ui` 2.0, where
 * `Defer` does the same work (the `src` option, the `loading` and `error` refs)
 * under another name. This file gives `Defer` the name that the placeholder uses.
 */
export class LazyInclude extends Defer {
  static config = {
    ...Defer.config,
    name: 'LazyInclude',
  };
}
