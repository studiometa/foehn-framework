import { describe, expect, it, vi } from 'vitest';
import '@studiometa/ui/autoload';

/**
 * The FAQ of the about page, mounted the way the page mounts it: by the manifest
 * that `@studiometa/ui/autoload` registers, from the component names in the markup.
 *
 * The markup is what `@ui/Disclosure/Disclosure.twig` of `studiometa/ui` 2.0 renders
 * in theme/templates/blocks/faq.twig. The 1.x Accordion markup failed here without an
 * error: the 2.0 manifest has no Accordion, so nothing mounted and the answers stayed
 * hidden.
 */
const MARKUP = `
  <div id="faq" data-component="DisclosureGroup" class="faq">
    <section data-component="Disclosure" class="faq__item">
      <h3>
        <button id="faq-item-1-trigger" type="button" data-ref="trigger" aria-controls="faq-item-1-panel" aria-expanded="false" class="block w-full">
          <span class="faq__question">What does a commission cost?</span>
        </button>
      </h3>
      <div id="faq-item-1-panel" data-ref="panel" aria-labelledby="faq-item-1-trigger" hidden>
        <div class="faq__answer prose">A day rate.</div>
      </div>
    </section>
  </div>
`;

describe('FAQ', () => {
  it('opens an answer when its question is clicked', async () => {
    document.body.innerHTML = MARKUP;
    const trigger = document.querySelector('#faq-item-1-trigger');
    const panel = document.querySelector('#faq-item-1-panel');

    // The manifest loads the components lazily, so the click must wait for a mount.
    await vi.waitFor(
      () => {
        trigger.click();
        expect(trigger.getAttribute('aria-expanded')).toBe('true');
      },
      { timeout: 3000, interval: 100 },
    );

    await vi.waitFor(() => expect(panel.hidden).toBe(false));
  });
});
