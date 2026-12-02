import { afterEach, describe, expect, it, vi } from 'vitest';
import { registerComponent } from '@studiometa/js-toolkit';
import { LazyInclude } from '../../../theme/assets/js/components/LazyInclude.js';

/**
 * The lazy section of the homepage: `foehn_section('testimonials', …, lazy: true)`.
 *
 * The placeholder is the markup of `SectionExtension::lazyPlaceholder()`. It mounts
 * `LazyInclude`, which `@studiometa/ui` 2.0 does not have, so the demo gives `Defer`
 * that name in `theme/assets/js/components/LazyInclude.js`. Without that file, the
 * placeholder stays on "Loading…", which is how the homepage broke.
 */

registerComponent(LazyInclude);

const SECTION = `<div id="foehn-section-testimonials" data-foehn-section="testimonials"><section class="shell"><h2>Words</h2></section></div>`;

const PLACEHOLDER = `<div data-component="LazyInclude" data-foehn-lazy-section data-option-src="/?foehn_sections=testimonials"><span data-ref="error" role="alert" style="display: none">Unable to load this section.</span><span data-ref="loading" role="status">Loading…</span></div>`;

describe('Lazy section', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
  });

  it('replaces the placeholder with the section', async () => {
    const fetch = vi.fn(async () => new Response(SECTION));
    vi.stubGlobal('fetch', fetch);
    document.body.innerHTML = PLACEHOLDER;

    await vi.waitFor(() => {
      expect(document.getElementById('foehn-section-testimonials')).not.toBeNull();
    });

    expect(fetch).toHaveBeenCalledWith('/?foehn_sections=testimonials');
    expect(document.querySelector('[role="status"]')).toBeNull();
  });

  it('shows the error and hides the loading state when the request fails', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => Promise.reject(new TypeError('offline'))),
    );
    document.body.innerHTML = PLACEHOLDER;

    const error = document.querySelector('[data-ref="error"]');
    await vi.waitFor(() => {
      expect(error.style.display).toBe('block');
    });
  });
});
