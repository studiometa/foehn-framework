import { afterEach, describe, expect, it } from 'vitest';
import { page } from 'vitest/browser';
import '../../../theme/assets/css/app.css';
import list from '../places/fixtures/list-page-1.html?raw';
import map from '../places/fixtures/map.html?raw';

/**
 * The venue locator, in its list view and in its map view, with the theme CSS.
 *
 * The markup is the demo venue page that the PHP suite renders from the shipped
 * templates (see tests/js/places/locator.test.js). The components do not mount here,
 * so the map canvas is an empty cell of the grid: only the layout is tested.
 */

const VIEWS = { list, map };

/** @param {string} selector */
function box(selector) {
  return document.querySelector(selector).getBoundingClientRect();
}

describe('Venues sidebar', () => {
  afterEach(() => {
    document.body.innerHTML = '';
  });

  it.each(Object.keys(VIEWS))('keeps the filters in a left sidebar in the %s view', async (view) => {
    await page.viewport(1280, 800);
    document.body.innerHTML = VIEWS[view];

    const filters = box('.places__filters');
    const results = box('.places__results');

    expect(filters.right).toBeLessThanOrEqual(results.left);
    expect(filters.width).toBeLessThan(results.width);
    expect(Math.abs(filters.top - results.top)).toBeLessThan(1);
  });

  it('gives the map canvas the main column beside the venues', async () => {
    await page.viewport(1280, 800);
    document.body.innerHTML = map;

    const results = box('.places__results');
    const canvas = box('.places-map__canvas');
    const items = box('.places-map__items');

    expect(canvas.left).toBeGreaterThanOrEqual(results.left);
    expect(canvas.right).toBeLessThanOrEqual(results.right + 0.5);
    expect(items.right).toBeLessThanOrEqual(canvas.left + 0.5);
    expect(canvas.height).toBeGreaterThan(400);
  });

  it.each(
    Object.keys(VIEWS).flatMap((view) => [320, 375].map((width) => [view, width])),
  )('stacks the %s view at %i px, without sideways scroll', async (view, width) => {
    await page.viewport(width, 800);
    document.body.innerHTML = VIEWS[view];

    expect(box('.places__filters').bottom).toBeLessThanOrEqual(box('.places__results').top);
    expect(document.documentElement.scrollWidth).toBe(document.documentElement.clientWidth);
  });
});
