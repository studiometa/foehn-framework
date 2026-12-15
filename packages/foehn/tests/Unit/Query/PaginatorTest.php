<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Query\Paginator;
use Studiometa\Foehn\Query\PostQueryBuilder;
use Studiometa\Foehn\Views\Sections\SectionRequest;
use Studiometa\Foehn\Views\Twig\PaginationExtension;
use Studiometa\Foehn\Views\Twig\SectionExtension;
use Timber\PostQuery;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * A query that found `$found` posts, `$perPage` to a page, on page `$paged`.
 */
function paginatorQuery(int $found, int $perPage, int $paged, array $vars = []): WP_Query
{
    $query = new WP_Query();
    $query->query_vars = ['paged' => $paged, 'posts_per_page' => $perPage, ...$vars];
    $query->found_posts = $found;
    $query->max_num_pages = (int) ceil($found / $perPage);

    return $query;
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_options']['permalink_structure'] = '/%postname%/';
    $GLOBALS['wp_stub_home_url'] = 'https://example.com';
    $this->requestUri = $_SERVER['REQUEST_URI'] ?? null;
    $this->get = $_GET;
    $this->wpQuery = $GLOBALS['wp_query'] ?? null;
    unset($GLOBALS['wp_rewrite']);
});

afterEach(function () {
    $_SERVER['REQUEST_URI'] = $this->requestUri;
    $_GET = $this->get;
    $GLOBALS['wp_query'] = $this->wpQuery;
});

describe('Paginator', function () {
    it('paginates the main query from the request URI', function () {
        $_SERVER['REQUEST_URI'] = '/blog/page/2/?genre=rock,jazz';
        $GLOBALS['wp_query'] = paginatorQuery(35, 10, 2);

        $pagination = new Paginator(new PageCacheConfig())->paginate();

        expect($pagination->current)->toBe(2);
        expect($pagination->total)->toBe(4);
        expect($pagination->totalItems)->toBe(35);
        expect($pagination->prev?->link)->toBe('https://example.com/blog/?genre=rock,jazz');
        expect($pagination->next?->link)->toBe('https://example.com/blog/page/3/?genre=rock,jazz');
    });

    it('starts on page 1 when the query has no page', function () {
        $_SERVER['REQUEST_URI'] = '/blog/';

        $pagination = new Paginator(new PageCacheConfig())->paginate(paginatorQuery(25, 10, 0));

        expect($pagination->current)->toBe(1);
        expect($pagination->prev)->toBeNull();
        expect($pagination->next?->link)->toBe('https://example.com/blog/page/2/');
    });

    it('paginates a Timber PostQuery', function () {
        $_SERVER['REQUEST_URI'] = '/projects/';

        $pagination = new Paginator(new PageCacheConfig())->paginate(new PostQuery(paginatorQuery(30, 10, 3)));

        expect($pagination->current)->toBe(3);
        expect($pagination->next)->toBeNull();
    });

    it('refuses a list it cannot count', function () {
        new Paginator(new PageCacheConfig())->paginate([1, 2, 3]);
    })->throws(InvalidArgumentException::class, 'PostQueryBuilder::paginate()');

    it('does not know the number of posts of a query that did not count them', function () {
        $_SERVER['REQUEST_URI'] = '/';

        $pagination = new Paginator(new PageCacheConfig())->paginate(paginatorQuery(0, 10, 1, [
            'no_found_rows' => true,
        ]));

        expect($pagination->totalItems)->toBeNull();
        expect($pagination->hasPages())->toBeFalse();
    });

    it('uses ?paged= without pretty permalinks', function () {
        $GLOBALS['wp_stub_options']['permalink_structure'] = '';
        $_SERVER['REQUEST_URI'] = '/?cat=3&paged=2';

        $pagination = new Paginator(new PageCacheConfig())->paginate(paginatorQuery(30, 10, 2));

        expect($pagination->next?->link)->toBe('https://example.com/?cat=3&paged=3');
        expect($pagination->prev?->link)->toBe('https://example.com/?cat=3');
    });

    it('uses the pagination base of the rewrite rules', function () {
        $GLOBALS['wp_rewrite'] = new WP_Rewrite();
        $GLOBALS['wp_rewrite']->pagination_base = 'seite';
        $_SERVER['REQUEST_URI'] = '/blog/';

        $pagination = new Paginator(new PageCacheConfig())->paginate(paginatorQuery(30, 10, 1));

        expect($pagination->next?->link)->toBe('https://example.com/blog/seite/2/');
    });

    it('builds the links from another page when asked', function () {
        $_SERVER['REQUEST_URI'] = '/';

        $pagination = new Paginator(new PageCacheConfig())->paginate(paginatorQuery(30, 10, 1), baseUrl: '/news/');

        expect($pagination->next?->link)->toBe('https://example.com/news/page/2/');
    });

    it('drops the query arguments the page cache ignores, when the cache is on', function () {
        $_SERVER['REQUEST_URI'] = '/blog/?utm_source=newsletter&genre=rock';
        $query = paginatorQuery(30, 10, 1);

        $on = new Paginator(new PageCacheConfig(enabled: true, environments: ['production']))->paginate($query);
        $off = new Paginator(new PageCacheConfig())->paginate($query);

        expect($on->next?->link)->toBe('https://example.com/blog/page/2/?genre=rock');
        expect($off->next?->link)->toBe('https://example.com/blog/page/2/?utm_source=newsletter&genre=rock');
    });

    it('builds page URLs without the section parameter during a section request', function () {
        $_SERVER['REQUEST_URI'] = '/blog/page/2/?genre=rock&foehn_sections=posts';
        $_GET = ['genre' => 'rock', 'foehn_sections' => 'posts'];
        $request = new SectionRequest('GET', $_SERVER['REQUEST_URI']);
        $query = paginatorQuery(30, 10, 2);

        $pagination = $request->withoutControlParameter(
            static fn() => new Paginator(new PageCacheConfig())->paginate($query),
        );

        $links = array_filter([
            $pagination->prev?->link,
            $pagination->next?->link,
            ...array_map(static fn($page) => $page->link, $pagination->pages),
        ]);

        expect($links)->not->toBeEmpty();

        foreach ($links as $link) {
            expect($link)->not->toContain('foehn_sections');
        }

        expect($pagination->next?->link)->toBe('https://example.com/blog/page/3/?genre=rock');
    });
});

describe('foehn_pagination()', function () {
    it('renders a pagination in Twig', function () {
        $_SERVER['REQUEST_URI'] = '/blog/';
        $GLOBALS['wp_query'] = paginatorQuery(50, 10, 1);

        $twig = new Environment(new ArrayLoader([
            'pagination' => <<<'TWIG'
                {%- set pagination = foehn_pagination(mid_size: 1) -%}
                {%- for page in pagination.pages -%}
                {{ page.isEllipsis ? '…' : page.title }}{{ page.current ? '*' }} {% endfor -%}
                | {{ pagination.next.link }}
                TWIG,
        ]));
        $twig->addExtension(new PaginationExtension(new Paginator(new PageCacheConfig())));

        expect($twig->render('pagination'))->toBe('1* 2 … 5 | https://example.com/blog/page/2/');
    });
});

describe('PostQueryBuilder::paginate()', function () {
    it('queries one page and keeps the query for its pagination', function () {
        $GLOBALS['wp_stub_query_vars'] = ['paged' => 3];

        $posts = new PostQueryBuilder('project')->paginate(12);

        expect($posts)->toBeInstanceOf(PostQuery::class);
        expect($posts->query()?->query_vars)->toMatchArray([
            'post_type' => 'project',
            'posts_per_page' => 12,
            'paged' => 3,
            'no_found_rows' => false,
        ]);
    });

    it('reads the page of a static front page', function () {
        $GLOBALS['wp_stub_query_vars'] = ['page' => 2];

        expect(new PostQueryBuilder('post')->paginate(5)->query()?->query_vars['paged'])->toBe(2);
    });

    it('takes the page it is given', function () {
        $GLOBALS['wp_stub_query_vars'] = ['paged' => 3];

        expect(new PostQueryBuilder('post')->paginate(5, page: 7)->query()?->query_vars['paged'])->toBe(7);
    });
});

describe('foehn_section_params()', function () {
    it('gives the params option of a Fetch element, escaped for its attribute', function () {
        $extension = new ReflectionClass(SectionExtension::class)->newInstanceWithoutConstructor();

        expect($extension->params('posts'))->toBe('{&quot;foehn_sections&quot;:&quot;posts&quot;}');
        expect($extension->params('count,posts'))->toBe('{&quot;foehn_sections&quot;:&quot;count,posts&quot;}');
    });

    it('refuses a selection the request would refuse', function (string $selection) {
        $extension = new ReflectionClass(SectionExtension::class)->newInstanceWithoutConstructor();

        $extension->params($selection);
    })->with(['', 'Posts', 'a,a', 'a,b,c,d,e,f', 'a"b'])->throws(InvalidArgumentException::class);
});
