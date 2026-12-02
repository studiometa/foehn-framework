import { afterEach, describe, expect, it } from 'vitest';
import { page } from 'vitest/browser';
import '@studiometa/ui/autoload';
import '../../../theme/assets/css/app.css';

/**
 * The images of the demo, as `components/photograph.twig` and
 * `components/card-project.twig` render them: the Figure of studiometa/ui with the
 * attributes of `figure_glide_attr()`.
 *
 * `@studiometa/ui/autoload`, which `theme/assets/js/app.js` imports, mounts FigureGlide
 * on `data-component="FigureGlide"`. The component sets `w` and `h` of the template
 * URL to the rendered size of the image, multiplied by the device pixel ratio, on the
 * grid of GlideConfig. The URL here is a file of the repository that the test server
 * answers with any query, so the image loads and the component swaps it in.
 */

const SRC = '/tests/smoke/fixtures/uploads-probe.jpg?w=1200&h=1600&fit=crop&fm=webp';
const PLACEHOLDER = 'data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%2F%3E';

/**
 * @param {string} box The element that gives the size: a plate or the frame of a card.
 * @param {number} width
 * @param {number} height
 * @returns {string}
 */
function figure(box, width, height) {
  return `
    <div class="shell" style="max-width: 40rem">
      <div class="${box}">
        <figure class="figure w-full figure-fill" data-component="FigureGlide" data-option-step="100" data-option-max-size="2600" data-option-fit="crop" data-option-fm="webp" data-option-lazy style="height: 100%">
          <div class="figure__inner absolute inset-0">
            <img class="figure__img" src="${PLACEHOLDER}" data-src="${SRC}" alt="" width="${width}" height="${height}" data-ref="img" />
          </div>
        </figure>
      </div>
    </div>`;
}

/** @returns {HTMLImageElement} */
const image = () => document.querySelector('.figure__img');

/** The size that FigureGlide asks for: the rendered size × the pixel ratio, rounded up to 100. */
const onGrid = (size) => Math.ceil((size * window.devicePixelRatio) / 100) * 100;

describe('FigureGlide', () => {
  afterEach(() => {
    document.body.innerHTML = '';
  });

  it.each([375, 1280])('loads a 3:4 plate at its rendered size on the grid, at %i px', async (width) => {
    await page.viewport(width, 900);
    document.body.innerHTML = figure('plate plate--portrait', 1200, 1600);
    const img = image();

    // The plate has its ratio before the file loads: the page does not move.
    expect(img.offsetHeight / img.offsetWidth).toBeCloseTo(4 / 3, 1);

    await expect.poll(() => img.src, { timeout: 5000 }).toContain('uploads-probe.jpg?');
    const url = new URL(img.src);

    expect(url.searchParams.get('w')).toBe(String(onGrid(img.offsetWidth)));
    expect(url.searchParams.get('h')).toBe(String(onGrid(img.offsetHeight)));
    expect(url.searchParams.get('fit')).toBe('crop');
    expect(url.searchParams.get('fm')).toBe('webp');
  });

  it('loads the 4:3 cover of a card at its rendered size on the grid', async () => {
    await page.viewport(1280, 900);
    document.body.innerHTML = figure('card__frame', 800, 600);
    const img = image();

    expect(img.offsetWidth / img.offsetHeight).toBeCloseTo(4 / 3, 1);

    await expect.poll(() => img.src, { timeout: 5000 }).toContain('uploads-probe.jpg?');
    const url = new URL(img.src);

    expect(Number(url.searchParams.get('w')) % 100).toBe(0);
    expect(Number(url.searchParams.get('h')) % 100).toBe(0);
    expect(url.searchParams.get('w')).toBe(String(onGrid(img.offsetWidth)));
  });
});
