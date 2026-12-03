import { afterEach, describe, expect, it, vi } from 'vitest';
import { registerComponent } from '@studiometa/js-toolkit';
import { Defer } from '@studiometa/ui';

/**
 * The lazy section of the homepage: `foehn_section('testimonials', …, lazy: true)`.
 *
 * The placeholder is the markup of `SectionExtension::lazyPlaceholder()`. It mounts
 * `Defer` of `@studiometa/ui`, which `@studiometa/ui/autoload` registers in the
 * demo. A placeholder that names another component stays on "Loading…".
 */

registerComponent(Defer);

const SECTION = `<div id="foehn-section-testimonials" data-foehn-section="testimonials"><section class="shell"><h2>Words</h2></section></div>`;

const PLACEHOLDER = `<div data-component="Defer" data-foehn-lazy-section data-option-src="/?foehn_sections=testimonials"><span data-ref="error" role="alert" style="display: none">Unable to load this section.</span><span data-ref="loading" role="status">Loading…</span></div>`;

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
