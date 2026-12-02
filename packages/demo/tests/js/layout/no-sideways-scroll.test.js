import { afterEach, describe, expect, it } from 'vitest';
import { page } from 'vitest/browser';
import '../../../theme/assets/css/app.css';

/**
 * The page layouts at the widths of a phone, a tablet and a desktop, with the theme CSS.
 *
 * A grid with many columns and a wide gap can need more width than a small screen has:
 * the page then scrolls sideways. The markup has the classes of
 * `pages/single-project.twig` and `components/photograph.twig`: the masthead grid
 * and the gallery of a project.
 */

const WIDTHS = [320, 375, 768, 1280];

/**
 * A 3:2 or 3:4 plate, as `components/photograph.twig` renders it.
 *
 * @param {'landscape'|'portrait'} orientation
 * @returns {string}
 */
function photograph(orientation) {
  const height = orientation === 'portrait' ? 800 : 400;
  const src = `data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" width="600" height="${height}"/>`;

  return `
    <figure>
      <div class="plate plate--${orientation}">
        <figure class="figure w-full figure-fill" style="height: 100%">
          <div class="figure__inner absolute inset-0">
            <img class="figure__img" src='${src}' width="600" height="${height}" alt="" />
          </div>
        </figure>
      </div>
      <figcaption class="credit"><span>Photo : <a href="#">A photographer</a> / Unsplash</span></figcaption>
    </figure>`;
}

const PROJECT = `
  <article>
    <header class="shell masthead">
      <p class="label label--ink"><a href="#">Projects</a> / <a href="#">Series</a></p>
      <h1 class="title">Corridors</h1>
      <div class="grid">
        <div class="lead col-6">Long corridors of public buildings, lit by their own windows.</div>
        <div class="facts at-7-5">
          <div class="facts__row"><span class="label">Year</span><span>2024</span></div>
          <div class="facts__row"><span class="label">Place</span><span>Lyon</span></div>
        </div>
      </div>
    </header>
    <div class="shell gallery">
      ${['landscape', 'portrait', 'landscape', 'landscape', 'portrait', 'landscape'].map(photograph).join('')}
    </div>
  </article>`;

/**
 * The elements that go out of the viewport on the right or on the left.
 *
 * @returns {string[]}
 */
function overflowing() {
  const width = document.documentElement.clientWidth;

  return [...document.body.querySelectorAll('*')]
    .filter((el) => {
      const { left, right } = el.getBoundingClientRect();
      return right > width + 0.5 || left < -0.5;
    })
    .map((el) => `${el.tagName.toLowerCase()}.${[...el.classList].join('.')}`);
}

describe('No sideways scroll', () => {
  afterEach(() => {
    document.body.innerHTML = '';
  });

  it.each(WIDTHS)('keeps a project page inside a %i px viewport', async (width) => {
    await page.viewport(width, 800);
    document.body.innerHTML = PROJECT;

    expect(document.documentElement.clientWidth).toBe(width);
    expect(overflowing()).toEqual([]);
    expect(document.documentElement.scrollWidth).toBe(document.documentElement.clientWidth);
  });

  it('starts the offset gallery layout at 48rem', async () => {
    await page.viewport(1280, 800);
    document.body.innerHTML = PROJECT;
    const [first, second] = document.querySelectorAll('.gallery > figure');

    expect(second.getBoundingClientRect().width).toBeLessThan(first.getBoundingClientRect().width);
  });
});
