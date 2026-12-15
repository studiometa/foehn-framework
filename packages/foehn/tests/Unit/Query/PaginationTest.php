<?php

declare(strict_types=1);

use Studiometa\Foehn\Query\PageLink;
use Studiometa\Foehn\Query\PageUrls;
use Studiometa\Foehn\Query\Pagination;

/**
 * The titles of the entries, with `…` for an ellipsis and `[n]` for the current page.
 *
 * @return list<string>
 */
function paginationShape(Pagination $pagination): array
{
    return array_map(static fn(PageLink $page): string => $page->current
        ? '[' . $page->title . ']'
        : $page->title, $pagination->pages);
}

describe('PageUrls', function () {
    it('puts the page number in the path with pretty permalinks', function () {
        $urls = PageUrls::fromUri('/blog/', 'https://example.com');

        expect($urls->url(1))->toBe('https://example.com/blog/');
        expect($urls->url(2))->toBe('https://example.com/blog/page/2/');
    });

    it('removes the page number of the current page from the path', function () {
        $urls = PageUrls::fromUri('/blog/page/3/?genre=rock');

        expect($urls->url(1))->toBe('/blog/?genre=rock');
        expect($urls->url(4))->toBe('/blog/page/4/?genre=rock');
    });

    it('paginates the home page', function () {
        $urls = PageUrls::fromUri('/page/2/?s=hello');

        expect($urls->url(1))->toBe('/?s=hello');
        expect($urls->url(3))->toBe('/page/3/?s=hello');
    });

    it('follows a permalink structure with no trailing slash', function () {
        $urls = PageUrls::fromUri('/blog/page/2', trailingSlash: false);

        expect($urls->url(1))->toBe('/blog');
        expect($urls->url(3))->toBe('/blog/page/3');
    });

    it('uses a custom pagination base', function () {
        $urls = PageUrls::fromUri('/blog/seite/2/', paginationBase: 'seite');

        expect($urls->url(3))->toBe('/blog/seite/3/');
    });

    it('keeps the commas of a filter as they were written', function () {
        $urls = PageUrls::fromUri('/blog/?genre=rock,jazz&tag[]=a&tag[]=b');

        expect($urls->url(2))->toBe('/blog/page/2/?genre=rock,jazz&tag[]=a&tag[]=b');
    });

    it('uses ?paged= without pretty permalinks', function () {
        $urls = PageUrls::fromUri('/?cat=3&paged=2', pretty: false);

        expect($urls->url(1))->toBe('/?cat=3');
        expect($urls->url(5))->toBe('/?cat=3&paged=5');
    });

    it('uses a page parameter of the list own, and leaves the path alone', function () {
        $urls = PageUrls::fromUri('/blog/page/2/?news-page=3&genre=rock', pageParameter: 'news-page');

        expect($urls->url(1))->toBe('/blog/page/2/?genre=rock');
        expect($urls->url(4))->toBe('/blog/page/2/?genre=rock&news-page=4');
    });

    it('never keeps the section parameter', function () {
        $urls = PageUrls::fromUri('/blog/?foehn_sections=posts&genre=rock');

        expect($urls->url(2))->toBe('/blog/page/2/?genre=rock');
    });

    it('drops the arguments it is told to drop, and the fragment', function () {
        $urls = PageUrls::fromUri('/blog/?utm_source=news&genre=rock#list', dropped: ['utm_source']);

        expect($urls->url(2))->toBe('/blog/page/2/?genre=rock');
    });

    it('takes the origin of an absolute URL', function () {
        $urls = PageUrls::fromUri('https://example.org:8080/news/', 'https://example.com');

        expect($urls->url(2))->toBe('https://example.org:8080/news/page/2/');
    });

    it('encodes the characters that would end an HTML attribute', function () {
        $urls = PageUrls::fromUri('/blog/"><script>/?q=\'a\'&b=`c`');

        expect($urls->url(2))->toBe('/blog/%22%3E%3Cscript%3E/page/2/?q=%27a%27&b=%60c%60');
    });

    it('removes control characters and backslashes from the path', function () {
        $urls = PageUrls::fromUri("/blog\\x/\x00");

        expect($urls->url(1))->toBe('/blog/x/');
    });
});

describe('Pagination::build()', function () {
    it('lists every page when there are few', function () {
        $pagination = Pagination::build(2, 4, 40, PageUrls::fromUri('/blog/'));

        expect(paginationShape($pagination))->toBe(['1', '[2]', '3', '4']);
        expect($pagination->current)->toBe(2);
        expect($pagination->total)->toBe(4);
        expect($pagination->totalItems)->toBe(40);
        expect($pagination->hasPages())->toBeTrue();
    });

    it('puts an ellipsis in each gap', function () {
        $pagination = Pagination::build(10, 20, null, PageUrls::fromUri('/blog/'));

        expect(paginationShape($pagination))->toBe(['1', '…', '8', '9', '[10]', '11', '12', '…', '20']);
    });

    it('shows the page rather than an ellipsis for a gap of one page', function () {
        $pagination = Pagination::build(5, 10, null, PageUrls::fromUri('/blog/'));

        expect(paginationShape($pagination))->toBe(['1', '2', '3', '4', '[5]', '6', '7', '…', '10']);
    });

    it('follows the mid and end sizes', function () {
        $pagination = Pagination::build(10, 20, null, PageUrls::fromUri('/blog/'), midSize: 1, endSize: 2);

        expect(paginationShape($pagination))->toBe(['1', '2', '…', '9', '[10]', '11', '…', '19', '20']);
    });

    it('gives an ellipsis no link and no number', function () {
        $ellipsis = Pagination::build(10, 20, null, PageUrls::fromUri('/blog/'))->pages[1];

        expect($ellipsis->isEllipsis())->toBeTrue();
        expect($ellipsis->link)->toBeNull();
        expect($ellipsis->number)->toBeNull();
    });

    it('links the previous and the next pages', function () {
        $pagination = Pagination::build(2, 3, null, PageUrls::fromUri('/blog/page/2/'));

        expect($pagination->prev?->link)->toBe('/blog/');
        expect($pagination->prev?->number)->toBe(1);
        expect($pagination->next?->link)->toBe('/blog/page/3/');
        expect($pagination->pages[0]->link)->toBe('/blog/');
    });

    it('has no previous page on the first page and no next page on the last', function () {
        expect(Pagination::build(1, 3, null, PageUrls::fromUri('/'))->prev)->toBeNull();
        expect(Pagination::build(3, 3, null, PageUrls::fromUri('/'))->next)->toBeNull();
    });

    it('has no pages to list when there is one page', function () {
        $pagination = Pagination::build(1, 0, 0, PageUrls::fromUri('/'));

        expect($pagination->total)->toBe(1);
        expect($pagination->pages)->toBe([]);
        expect($pagination->hasPages())->toBeFalse();
        expect($pagination->next)->toBeNull();
    });

    it('links back to the last page from a page past the end', function () {
        $pagination = Pagination::build(9, 3, null, PageUrls::fromUri('/blog/page/9/'));

        expect($pagination->prev?->link)->toBe('/blog/page/3/');
        expect($pagination->next)->toBeNull();
    });
});
