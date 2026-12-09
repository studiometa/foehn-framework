import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { SearchSuggestions } from '../../../theme/assets/js/components/SearchSuggestions.js';
import page from './fixtures/list-suggestions.html?raw';

/**
 * The suggestions of the venue locator, on the demo venue page as the PHP suite renders
 * it when studiometa/foehn-search indexes `place` (see the "Browser fixtures" test of
 * packages/places/tests/Unit/TemplatesTest.php). The component is the one of the header
 * search field; only the endpoint is a stand-in.
 */

/**
 * Type in the text field of the locator, as a visitor does.
 *
 * @param {string} value
 */
function type(value) {
  const input = document.querySelector('#place-search-q');
  input.value = value;
  input.dispatchEvent(new Event('input', { bubbles: true }));
}

describe('Venue suggestions', () => {
  let component;

  beforeEach(async () => {
    window.history.replaceState(null, '', '/venues/');
    document.body.innerHTML = page;
    const root = document.querySelector('[data-component="SearchSuggestions"]');
    root.dataset.optionDelay = '0';
    component = new SearchSuggestions(root);
    await component.$mount();
  });

  afterEach(() => {
    component.$unmount();
    vi.restoreAllMocks();
  });

  it('asks the suggestions of the places only, in the language of the page', async () => {
    const fetch = vi.spyOn(window, 'fetch').mockResolvedValue(new Response('[]'));

    type('galery');
    await vi.waitFor(() => expect(fetch).toHaveBeenCalledOnce());

    const url = new URL(String(fetch.mock.calls[0][0]));
    expect(url.pathname).toBe('/wp-json/foehn-search/v1/suggestions');
    expect(Object.fromEntries(url.searchParams)).toEqual({
      post_type: 'place',
      lang: 'en',
      q: 'galery',
    });
  });

  it('lists each suggestion as a link that opens the place page', async () => {
    vi.spyOn(window, 'fetch').mockResolvedValue(
      new Response(
        JSON.stringify([
          {
            id: 4,
            title: 'Galerie du Jour',
            type: 'place',
            url: 'https://foehn.test/venues/galerie-du-jour/',
          },
        ]),
      ),
    );

    type('galery');
    const list = document.querySelector('#place-search-suggestions');
    await vi.waitFor(() => expect(list.hidden).toBe(false));

    expect([...list.querySelectorAll('a')].map((link) => link.getAttribute('href'))).toEqual([
      'https://foehn.test/venues/galerie-du-jour/',
    ]);
    // The field stays the `q` of the locator form, and the form keeps its plain submit.
    expect(document.querySelector('#place-search-q').form.id).toBe('place-search');
  });
});
