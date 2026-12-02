import { afterEach, describe, expect, it } from 'vitest';
import { page } from 'vitest/browser';
import '../../../theme/assets/css/blocks/hero.css';
import { FigureGlide } from '../../../theme/assets/js/components/FigureGlide.js';

/**
 * The hero of the About page: `blocks/hero.twig` renders the Figure of studiometa/ui
 * with a Glide URL at a default size, and FigureGlide sets `w` and `h` of that URL
 * to the size the image is shown at, on the grid of GlideConfig.
 */

const SRC = 'https://example.test/_image/2026/11/studio.jpg?w=1200&h=800&fit=crop&fm=webp';

const HERO = `
  <section class="hero hero--small" style="min-height: 450px">
    <figure data-component="FigureGlide" class="hero__background">
      <div class="figure__inner">
        <img class="figure__img" src="${SRC}" data-src="${SRC}" width="1600" height="1067" alt="" fetchpriority="high" data-ref="img" />
      </div>
    </figure>
  </section>`;

/** @returns {URL} */
function glideUrl() {
  const figure = new FigureGlide(document.querySelector('[data-component="FigureGlide"]'));
  return new URL(figure.original);
}

describe('FigureGlide', () => {
  afterEach(() => {
    document.body.innerHTML = '';
  });

  it.each([
    [375, 400],
    [1280, 1300],
  ])('asks Glide for the rendered width at %i px', async (width, glideWidth) => {
    await page.viewport(width, 900);
    document.body.innerHTML = HERO;
    const url = glideUrl();

    expect(url.pathname).toBe('/_image/2026/11/studio.jpg');
    expect(url.searchParams.get('w')).toBe(String(glideWidth * window.devicePixelRatio));
    expect(url.searchParams.get('h')).toBe(String(500 * window.devicePixelRatio));
    expect(url.searchParams.get('fit')).toBe('crop');
    expect(url.searchParams.get('fm')).toBe('webp');
  });

  it('stays on the grid and under the largest size of GlideConfig', async () => {
    await page.viewport(1280, 900);
    document.body.innerHTML = HERO;
    document.querySelector('.hero').style.minHeight = '4000px';
    const url = glideUrl();
    const w = Number(url.searchParams.get('w'));
    const h = Number(url.searchParams.get('h'));

    expect(h).toBe(2600);
    expect(w % 100).toBe(0);
    expect(h % 100).toBe(0);
    expect(w).toBeLessThan(h);
  });
});
