<?php

declare(strict_types=1);

use Psr\Log\LoggerInterface;
use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Views\Sections\SectionCollector;
use Studiometa\Foehn\Views\Sections\SectionRenderer;
use Studiometa\Foehn\Views\Sections\SectionRequest;
use Studiometa\Foehn\Views\Twig\SectionExtension;
use Tests\Fixtures\Logging\RecordingLogger;

#[\Studiometa\Foehn\Attributes\AsTemplateController('index')]
final class SectionTestController implements \Studiometa\Foehn\Contracts\TemplateControllerInterface
{
    public ?Closure $onHandle = null;

    public function __construct(
        private readonly SectionExtension $sections,
    ) {}

    public function handle(\Studiometa\Foehn\Views\TemplateContext $context): ?string
    {
        ($this->onHandle ?? static fn() => null)();
        $this->sections->section(['from_page' => true], 'results', ['explicit' => true]);
        $this->sections->section(['from_page' => true], 'filters');

        return '<html><body>Full page</body></html>';
    }
}

/**
 * Build the extension with the same explicit dependencies as the application container.
 */
function sectionExtension(
    SectionRequest $request,
    SectionCollector $collector,
    SectionRenderer $renderer,
    ?PageCacheConfig $pageCacheConfig = null,
    ?LoggerInterface $logger = null,
): SectionExtension {
    return new SectionExtension(
        $request,
        $collector,
        $renderer,
        $pageCacheConfig ?? new PageCacheConfig(),
        $logger ?? new RecordingLogger(),
    );
}

final class SectionTestViewEngine implements ViewEngineInterface
{
    /** @var list<array{template: string, context: array<string, mixed>|object}> */
    public array $renders = [];

    /** @var array<string, string|Throwable> */
    public array $results = [];

    public ?Closure $onRender = null;

    public function render(string $template, array|object $context = []): string
    {
        $this->renders[] = compact('template', 'context');
        ($this->onRender ?? static fn(string $_template) => null)($template);
        $result = $this->results[$template] ?? '<p>' . $template . '</p>';

        if ($result instanceof Throwable) {
            throw $result;
        }

        return $result;
    }

    public function renderFirst(array $templates, array|object $context = []): string
    {
        return $this->render($templates[0], $context);
    }

    public function exists(string $template): bool
    {
        return true;
    }

    public function share(string $key, mixed $value): void {}

    public function getShared(): array
    {
        return [];
    }
}

describe('SectionRequest', function () {
    it('does not select sections when the control parameter is absent', function () {
        $request = new SectionRequest('GET', '/archive?type=news&sections=features');

        expect($request->isSelected())->toBeFalse()->and($request->names())->toBe([]);
    });

    it('accepts one or many safe names in requested order', function () {
        expect(new SectionRequest('GET', '/archive?foehn_sections=results')->names())->toBe(['results']);
        expect(new SectionRequest('GET', '/archive?foehn_sections=filters,results')->names())->toBe([
            'filters',
            'results',
        ]);
    });

    it('accepts GET, HEAD and POST', function (string $method) {
        $request = new SectionRequest($method, '/?foehn_sections=results');

        expect($request->isValid())->toBeTrue()->and($request->names())->toBe(['results']);
        expect($request->isPost())->toBe(strtoupper($method) === 'POST');
    })->with([['GET'], ['HEAD'], ['POST'], ['post']]);

    it('answers 405 to any other method', function (string $method) {
        $request = new SectionRequest($method, '/?foehn_sections=results');

        expect($request->isValid())->toBeFalse()->and($request->errorStatus())->toBe(405);
    })->with([['PUT'], ['PATCH'], ['DELETE'], ['OPTIONS']]);

    it('reads the selection from the query string only, never from a POST body', function () {
        $previousPost = $_POST;
        $_POST = [SectionRequest::PARAMETER => 'results'];

        try {
            $request = new SectionRequest('POST', '/contact/');
        } finally {
            $_POST = $previousPost;
        }

        expect($request->isSelected())->toBeFalse();
    });

    it('hides its control parameter from page code and restores the exact request state', function () {
        $previousGet = $_GET;
        $previousRequestUri = $_SERVER['REQUEST_URI'] ?? null;
        $_GET = ['type' => 'project', SectionRequest::PARAMETER => 'results'];
        $_SERVER['REQUEST_URI'] = '/archive?type=project&foehn_sections=results&foehn_sections=filters#list';
        $request = new SectionRequest('GET', '/archive?foehn_sections=results');

        try {
            $inside = $request->withoutControlParameter(static fn(): array => [
                $_GET,
                $_SERVER['REQUEST_URI'],
                add_query_arg('paged', 2),
            ]);

            expect($inside)->toBe([
                ['type' => 'project'],
                '/archive?type=project#list',
                '/archive?type=project&paged=2',
            ]);
            expect($_GET)->toBe(['type' => 'project', SectionRequest::PARAMETER => 'results']);
            expect($_SERVER['REQUEST_URI'])
                ->toBe('/archive?type=project&foehn_sections=results&foehn_sections=filters#list');
        } finally {
            $_GET = $previousGet;

            if ($previousRequestUri === null) {
                unset($_SERVER['REQUEST_URI']);
            } else {
                $_SERVER['REQUEST_URI'] = $previousRequestUri;
            }
        }
    });

    it('restores absent request state when page code fails', function () {
        $previousGet = $_GET;
        $previousRequestUri = $_SERVER['REQUEST_URI'] ?? null;
        $_GET = [];
        unset($_SERVER['REQUEST_URI']);
        $request = new SectionRequest('GET', '/?foehn_sections=results');

        try {
            expect(fn() => $request->withoutControlParameter(static function (): never {
                $_GET[SectionRequest::PARAMETER] = 'changed';
                $_SERVER['REQUEST_URI'] = '/changed';

                throw new RuntimeException('failed');
            }))
                ->toThrow(RuntimeException::class, 'failed');
            expect($_GET)->toBe([]);
            expect(array_key_exists('REQUEST_URI', $_SERVER))->toBeFalse();
        } finally {
            $_GET = $previousGet;

            if ($previousRequestUri !== null) {
                $_SERVER['REQUEST_URI'] = $previousRequestUri;
            }
        }
    });

    it('rejects unsafe, empty, duplicate, repeated, and excessive selections', function (string $uri) {
        $request = new SectionRequest('GET', $uri);

        expect($request->isSelected())
            ->toBeTrue()
            ->and($request->isValid())
            ->toBeFalse()
            ->and($request->errorStatus())
            ->toBe(400);
    })->with([
        ['/?foehn_sections='],
        ['/?foehn_sections=../secret'],
        ['/?foehn_sections=Hero'],
        ['/?foehn_sections=one,one'],
        ['/?foehn_sections=one&foehn_sections=two'],
        ['/?foehn_sections=one,two,three,four,five,six'],
    ]);
});

describe('SectionRenderer', function () {
    beforeEach(function () {
        $this->view = new SectionTestViewEngine();
        $this->renderer = new SectionRenderer($this->view);
    });

    it('renders the conventional template inside the stable wrapper', function () {
        $this->view->results['sections/results'] = '<p>Results</p>';

        expect($this->renderer->render('results', ['page' => 2]))
            ->toBe('<div id="foehn-section-results" data-foehn-section="results"><p>Results</p></div>');
        expect($this->view->renders[0])->toBe([
            'template' => 'sections/results',
            'context' => ['page' => 2],
        ]);
    });

    it('renders selected declarations in request order', function () {
        $collector = new SectionCollector();
        $collector->declare('results', ['name' => 'results']);
        $collector->declare('filters', ['name' => 'filters']);

        $html = $this->renderer->renderSelected(['filters', 'results'], $collector);

        expect($html)->toStartWith('<div id="foehn-section-filters"')->toEndWith('</div>');
        expect(array_column($this->view->renders, 'template'))->toBe(['sections/filters', 'sections/results']);
    });

    it('fails the complete selection when one declaration is missing', function () {
        $collector = new SectionCollector();
        $collector->declare('results', []);

        expect(fn() => $this->renderer->renderSelected(['results', 'missing'], $collector))
            ->toThrow(\Studiometa\Foehn\Views\Sections\SectionNotFoundException::class);
        expect($this->view->renders)->toBe([]);
    });

    it('reports duplicate page declarations without replacing their first context', function () {
        $collector = new SectionCollector();

        expect($collector->declare('results', ['page' => 1]))->toBeTrue();
        expect($collector->declare('results', ['page' => 2]))->toBeFalse();
        expect($collector->context('results'))->toBe(['page' => 1]);
    });
});

describe('SectionExtension', function () {
    beforeEach(function () {
        $_SERVER['REQUEST_URI'] = '/archive?type=project&foehn_sections=old&utm_source=test';
        $this->view = new SectionTestViewEngine();
        $this->collector = new SectionCollector();
    });

    afterEach(function () {
        $_SERVER['REQUEST_URI'] = '/';
    });

    it('registers context-aware safe HTML helpers', function () {
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
        );
        $functions = $extension->getFunctions();

        expect(array_map(static fn($function): string => $function->getName(), $functions))->toBe([
            'foehn_section',
            'foehn_section_url',
            'foehn_section_params',
        ]);
        expect($functions[0]->needsContext())->toBeTrue();
        expect($functions[0]->getSafe(new \Twig\Node\Nodes()))->toBe(['html']);
        expect($functions[2]->getSafe(new \Twig\Node\Nodes()))->toBe(['html']);
    });

    it('lets explicit context override active Twig context on eager requests', function () {
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        $extension->section(['page' => 1, 'title' => 'Archive'], 'results', ['page' => 2]);

        expect($this->view->renders[0]['context'])->toBe(['page' => 2, 'title' => 'Archive']);
        expect($this->collector->context('results'))->toBe(['page' => 2, 'title' => 'Archive']);
    });

    it('collects selected declarations without rendering them', function () {
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive?foehn_sections=results'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        expect($extension->section(['page' => 1], 'results', ['page' => 2], true))->toBe('');
        expect($extension->section(['page' => 1], 'filters'))->toBe('');
        expect($this->collector->context('results'))->toBe(['page' => 2]);
        expect($this->collector->has('filters'))->toBeFalse();
        expect($this->view->renders)->toBe([]);
    });

    it('emits a neutral Defer placeholder without rendering providers', function () {
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        $html = $extension->section([], 'results', lazy: true);

        expect($html)
            ->toContain('data-component="Defer"')
            ->toContain('data-foehn-lazy-section')
            ->toContain('data-option-src="/archive?type=project&amp;utm_source=test&amp;foehn_sections=results"')
            ->toContain('data-ref="error" role="alert" style="display: none"')
            ->toContain('data-ref="loading" role="status"')
            ->not->toContain(' hidden')
            ->not->toContain('foehn-section-results');
        expect(strpos($html, 'data-ref="error"'))->toBeLessThan(strpos($html, 'data-ref="loading"'));
        expect($this->view->renders)->toBe([]);
    });

    it('builds a section URL from normal query state and replaces old selection', function () {
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        expect($extension->url('results'))->toBe('/archive?type=project&utm_source=test&foehn_sections=results');
    });

    it('builds same-origin section URLs for pagination targets', function () {
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        expect($extension->url('results', 'https://example.com/archive/page/2/?type=project#list'))
            ->toBe('/archive/page/2/?type=project&foehn_sections=results#list');
        expect($extension->url('results', '//evil.example/archive/page/3/?foehn_sections=old'))
            ->toBe('/archive/page/3/?foehn_sections=results')
            ->not->toStartWith('//');
    });

    it('builds a URL for several sections at once, and one the parser accepts back', function () {
        // A form that updates a listing and the count beside it asks for both regions in
        // one request. The round-trip is the assertion: the helper writes the parameter
        // this class parses, and a comma it encoded would be a URL nobody could answer.
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        $url = $extension->url('results,count');

        expect($url)->toBe('/archive?type=project&utm_source=test&foehn_sections=results,count');

        $request = new SectionRequest('GET', $url);

        expect($request->isSelected())->toBeTrue();
        expect($request->isValid())->toBeTrue();
        expect($request->names())->toBe(['results', 'count']);
    });

    it('refuses a selection the request would answer 400 to', function () {
        // Every rule here belongs to SectionRequest, and this asserts the helper asks it
        // rather than keeping a looser copy: a URL that is built and then refused is a
        // page that breaks on the fetch and nowhere else.
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        expect(fn() => $extension->url('results,results'))->toThrow(InvalidArgumentException::class);
        expect(fn() => $extension->url('results,Count'))->toThrow(InvalidArgumentException::class);
        expect(fn() => $extension->url('a,b,c,d,e,f'))->toThrow(InvalidArgumentException::class);
        expect(fn() => $extension->url('results,'))->toThrow(InvalidArgumentException::class);
        expect(fn() => $extension->url(''))->toThrow(InvalidArgumentException::class);
    });

    it('does not freeze ignored query arguments into URLs emitted by cached pages', function () {
        $pageCacheConfig = new PageCacheConfig(
            enabled: true,
            environments: [PageCacheConfig::environment()],
            ignoredQueryArgs: ['utm_source'],
        );
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
            $pageCacheConfig,
        );

        expect($extension->url('results'))->toBe('/archive?type=project&foehn_sections=results');
    });

    it('keeps generated URLs on the current origin for protocol-relative request targets', function () {
        $_SERVER['REQUEST_URI'] = '//evil.example/projects/?type=web';
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        expect($extension->url('results'))
            ->toBe('/evil.example/projects/?type=web&foehn_sections=results')
            ->not->toStartWith('//');
    });

    it('skips duplicate declarations on normal pages instead of failing the page', function () {
        $logger = new RecordingLogger();
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
            logger: $logger,
        );

        expect($extension->section([], 'results'))->toContain('foehn-section-results');
        expect($extension->section([], 'results'))->toBe('');
        expect($this->view->renders)->toHaveCount(1);
        expect($logger->records)->toBe([[
            'level' => 'warning',
            'message' => "section 'results' is declared more than once; skipping the duplicate.",
            'context' => ['section' => 'results'],
        ]]);
    });

    it('rejects duplicate declarations during a selected request', function () {
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive?foehn_sections=results'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        expect($extension->section([], 'results'))->toBe('');
        expect(fn() => $extension->section([], 'results'))
            ->toThrow(LogicException::class, "Section 'results' is declared more than once on this page.");
    });

    it('rejects names that cannot map safely to a section template', function () {
        $extension = sectionExtension(
            new SectionRequest('GET', '/archive'),
            $this->collector,
            new SectionRenderer($this->view),
        );

        expect(fn() => $extension->section([], '../secret'))->toThrow(InvalidArgumentException::class);
        expect(fn() => $extension->url('Hero'))->toThrow(InvalidArgumentException::class);
    });

    it('rejects nested declarations that could not be selected from the page shell', function () {
        $renderer = new SectionRenderer($this->view);
        $extension = sectionExtension(new SectionRequest('GET', '/archive'), $this->collector, $renderer);
        $this->view->onRender = static function (string $template) use ($extension): void {
            if ($template === 'sections/results') {
                $extension->section([], 'nested');
            }
        };

        expect(fn() => $extension->section([], 'results'))
            ->toThrow(LogicException::class, 'Sections cannot be nested.');
    });
});

describe('TemplateControllerDiscovery section responses', function () {
    it('runs the matching page controller and emits selected declarations atomically', function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_template'] = 'index';
        $container = bootTestContainer();
        $request = new SectionRequest('GET', '/?foehn_sections=results');
        $collector = new SectionCollector();
        $view = new SectionTestViewEngine();
        $renderer = new SectionRenderer($view);
        $extension = sectionExtension($request, $collector, $renderer);
        $controller = new SectionTestController($extension);
        $observedRequestUris = [];
        $controller->onHandle = static function () use (&$observedRequestUris): void {
            $observedRequestUris[] = $_SERVER['REQUEST_URI'] ?? '';
        };
        $view->onRender = static function () use (&$observedRequestUris): void {
            $observedRequestUris[] = $_SERVER['REQUEST_URI'] ?? '';
        };
        $_GET = ['type' => 'project', SectionRequest::PARAMETER => 'results'];
        $_SERVER['REQUEST_URI'] = '/?type=project&foehn_sections=results';
        $container->singleton(SectionRenderer::class, static fn() => $renderer);
        $container->singleton(SectionTestController::class, static fn() => $controller);
        $discovery = testTemplateControllerDiscovery($request, $collector);
        $discovery->discover(
            testDiscoveryLocation(),
            new \Tempest\Reflection\ClassReflector(SectionTestController::class),
        );
        $discovery->apply();

        try {
            ob_start();
            $template = $discovery->handleTemplateInclude('/index.php');
            $body = (string) ob_get_clean();
        } finally {
            tearDownTestContainer();
        }

        expect($template)->toBe('');
        expect(http_response_code())->toBe(200);
        expect($GLOBALS['wp_stub_status_headers'])->toContain(['code' => 200, 'description' => '']);
        expect($body)->toContain('id="foehn-section-results"')->not->toContain('Full page');
        expect($view->renders)->toHaveCount(1);
        expect($view->renders[0])->toBe([
            'template' => 'sections/results',
            'context' => ['from_page' => true, 'explicit' => true],
        ]);
        expect($observedRequestUris)->toBe(['/?type=project', '/?type=project']);
        expect($_GET)->toBe(['type' => 'project', SectionRequest::PARAMETER => 'results']);
        expect($_SERVER['REQUEST_URI'])->toBe('/?type=project&foehn_sections=results');
    });

    it('answers the error status the controller set, as the full page does', function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_template'] = 'index';
        $container = bootTestContainer();
        $request = new SectionRequest('GET', '/?foehn_sections=results');
        $collector = new SectionCollector();
        $renderer = new SectionRenderer(new SectionTestViewEngine());
        $controller = new SectionTestController(sectionExtension($request, $collector, $renderer));
        $controller->onHandle = static fn() => status_header(400);
        $_GET = [SectionRequest::PARAMETER => 'results'];
        $_SERVER['REQUEST_URI'] = '/?foehn_sections=results';
        $container->singleton(SectionRenderer::class, static fn() => $renderer);
        $container->singleton(SectionTestController::class, static fn() => $controller);
        $discovery = testTemplateControllerDiscovery($request, $collector);
        $discovery->discover(
            testDiscoveryLocation(),
            new \Tempest\Reflection\ClassReflector(SectionTestController::class),
        );
        $discovery->apply();

        try {
            ob_start();
            $template = $discovery->handleTemplateInclude('/index.php');
            $body = (string) ob_get_clean();
        } finally {
            tearDownTestContainer();
        }

        expect($template)->toBe('');
        expect(http_response_code())->toBe(400);
        expect($body)->toContain('<h1>Invalid section request</h1>')->not->toContain('sections/results');
    });

    it('keeps the error status a controller set on the full page', function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_template'] = 'index';
        $container = bootTestContainer();
        $request = new SectionRequest('GET', '/');
        $collector = new SectionCollector();
        $renderer = new SectionRenderer(new SectionTestViewEngine());
        $controller = new SectionTestController(sectionExtension($request, $collector, $renderer));
        $controller->onHandle = static fn() => status_header(400);
        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/';
        $container->singleton(SectionRenderer::class, static fn() => $renderer);
        $container->singleton(SectionTestController::class, static fn() => $controller);
        $discovery = testTemplateControllerDiscovery($request, $collector);
        $discovery->discover(
            testDiscoveryLocation(),
            new \Tempest\Reflection\ClassReflector(SectionTestController::class),
        );
        $discovery->apply();

        try {
            $discovery->handleTemplateInclude('/index.php');
            ob_start();
            \Studiometa\Foehn\Discovery\TemplateControllerDiscovery::renderPending();
            $body = (string) ob_get_clean();
        } finally {
            tearDownTestContainer();
        }

        expect(http_response_code())->toBe(400);
        expect($body)->toContain('Full page');
    });

    it('emits no partial HTML or exception details when one selected render fails', function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_template'] = 'index';
        $container = bootTestContainer();
        $request = new SectionRequest('GET', '/?foehn_sections=results,filters');
        $collector = new SectionCollector();
        $view = new SectionTestViewEngine();
        $view->results['sections/results'] = '<p>Partial result</p>';
        $view->results['sections/filters'] = new RuntimeException('Secret exception details');
        $renderer = new SectionRenderer($view);
        $extension = sectionExtension($request, $collector, $renderer);
        $logger = new RecordingLogger();
        $container->singleton(LoggerInterface::class, static fn() => $logger);
        $container->singleton(SectionRenderer::class, static fn() => $renderer);
        $container->singleton(SectionTestController::class, static fn() => new SectionTestController($extension));
        $discovery = testTemplateControllerDiscovery($request, $collector);
        $discovery->discover(
            testDiscoveryLocation(),
            new \Tempest\Reflection\ClassReflector(SectionTestController::class),
        );
        $discovery->apply();

        try {
            ob_start();
            $template = $discovery->handleTemplateInclude('/index.php');
            $body = (string) ob_get_clean();
        } finally {
            tearDownTestContainer();
        }

        expect($template)->toBe('');
        expect(http_response_code())->toBe(500);
        expect($logger->records)->toBe([[
            'level' => 'error',
            'message' => 'section rendering: Secret exception details',
            'context' => [],
        ]]);
        expect($body)
            ->toContain('<h1>Unable to render sections</h1>')
            ->not->toContain('Partial result')
            ->not->toContain('Secret exception details');
    });

    it('returns 404 when a matching page did not declare the requested section', function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_template'] = 'index';
        $container = bootTestContainer();
        $request = new SectionRequest('GET', '/?foehn_sections=missing');
        $collector = new SectionCollector();
        $view = new SectionTestViewEngine();
        $renderer = new SectionRenderer($view);
        $extension = sectionExtension($request, $collector, $renderer);
        $container->singleton(SectionRenderer::class, static fn() => $renderer);
        $container->singleton(SectionTestController::class, static fn() => new SectionTestController($extension));
        $discovery = testTemplateControllerDiscovery($request, $collector);
        $discovery->discover(
            testDiscoveryLocation(),
            new \Tempest\Reflection\ClassReflector(SectionTestController::class),
        );
        $discovery->apply();

        try {
            ob_start();
            $template = $discovery->handleTemplateInclude('/index.php');
            $body = (string) ob_get_clean();
        } finally {
            tearDownTestContainer();
        }

        expect($template)->toBe('');
        expect(http_response_code())->toBe(404);
        expect($body)->toContain('<h1>Section not found</h1>');
        expect($view->renders)->toBe([]);
    });

    it('returns an HTML error before controller lookup for an invalid request', function () {
        $discovery = testTemplateControllerDiscovery(
            new SectionRequest('GET', '/?foehn_sections=../secret'),
            new SectionCollector(),
        );

        ob_start();
        $template = $discovery->handleTemplateInclude('/index.php');
        $body = (string) ob_get_clean();

        expect($template)->toBe('');
        expect(http_response_code())->toBe(400);
        expect($body)->toContain('<h1>Invalid section request</h1>')->not->toContain('../secret');
    });

    it('returns 404 when no normal page controller matches', function () {
        $discovery = testTemplateControllerDiscovery(
            new SectionRequest('GET', '/?foehn_sections=results'),
            new SectionCollector(),
        );

        ob_start();
        $template = $discovery->handleTemplateInclude('/index.php');
        $body = (string) ob_get_clean();

        expect($template)->toBe('');
        expect(http_response_code())->toBe(404);
        expect($body)->toContain('<h1>Section not found</h1>');
    });

    it('never emits a body for HEAD errors', function () {
        $discovery = testTemplateControllerDiscovery(
            new SectionRequest('HEAD', '/?foehn_sections=results'),
            new SectionCollector(),
        );

        ob_start();
        $discovery->handleTemplateInclude('/index.php');
        $body = (string) ob_get_clean();

        expect(http_response_code())->toBe(404)->and($body)->toBe('');
    });
});

describe('TemplateControllerDiscovery section POST', function () {
    beforeEach(function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_template'] = 'index';
        $this->server = $_SERVER;
        $this->get = $_GET;
        $this->post = $_POST;
        $this->container = bootTestContainer();
        $this->logger = new RecordingLogger();
        $this->container->singleton(LoggerInterface::class, fn() => $this->logger);

        /**
         * Send a section POST with these headers, and give back what the controller saw.
         *
         * @param array<string, string> $headers
         * @return array{template: string, body: string, handled: list<array<string, mixed>>}
         */
        $this->send = function (array $headers): array {
            $request = new SectionRequest('POST', '/contact/?foehn_sections=results');
            $collector = new SectionCollector();
            $renderer = new SectionRenderer(new SectionTestViewEngine());
            $controller = new SectionTestController(sectionExtension($request, $collector, $renderer));
            $handled = [];
            $controller->onHandle = static function () use (&$handled): void {
                $handled[] = $_POST;
            };
            $_SERVER = [
                ...$_SERVER,
                ...pageCacheServer(['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/contact/?foehn_sections=results']),
                ...$headers,
            ];
            $_GET = [SectionRequest::PARAMETER => 'results'];
            $_POST = ['email' => 'visitor@example.com', SectionRequest::PARAMETER => 'filters'];
            $this->container->singleton(SectionRenderer::class, static fn() => $renderer);
            $this->container->singleton(SectionTestController::class, static fn() => $controller);
            $discovery = testTemplateControllerDiscovery($request, $collector);
            $discovery->discover(
                testDiscoveryLocation(),
                new \Tempest\Reflection\ClassReflector(SectionTestController::class),
            );
            $discovery->apply();

            ob_start();
            $template = $discovery->handleTemplateInclude('/index.php');
            $body = (string) ob_get_clean();

            return ['template' => $template, 'body' => $body, 'handled' => $handled];
        };
    });

    afterEach(function () {
        tearDownTestContainer();
        $_SERVER = $this->server;
        $_GET = $this->get;
        $_POST = $this->post;
    });

    it('runs the controller and answers the selected sections for a same-origin POST', function (array $headers) {
        $result = ($this->send)($headers);

        expect($result['template'])->toBe('');
        expect(http_response_code())->toBe(200);
        expect($result['body'])->toContain('id="foehn-section-results"')->not->toContain('Full page');
        expect($result['handled'])->toHaveCount(1);
        expect($this->logger->records)->toBe([]);
    })->with([
        'Sec-Fetch-Site: same-origin' => [['HTTP_SEC_FETCH_SITE' => 'same-origin']],
        'an Origin on the Host' => [['HTTP_ORIGIN' => 'https://example.com']],
        'neither header' => [[]],
    ]);

    it('gives the controller a body field named foehn_sections, which selects nothing', function () {
        $result = ($this->send)(['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        // The query string asked for `results`; the body field asked for `filters`.
        expect($result['handled'])->toBe([['email' => 'visitor@example.com', SectionRequest::PARAMETER => 'filters']]);
        expect($result['body'])
            ->toContain('data-foehn-section="results"')
            ->not->toContain('data-foehn-section="filters"');
    });

    it('answers 403 to a cross-origin POST, without running the controller', function (array $headers, string $reason) {
        $result = ($this->send)($headers);

        expect($result['template'])->toBe('');
        expect(http_response_code())->toBe(403);
        expect($result['body'])->toContain('<h1>Cross-origin request refused</h1>');
        expect($result['handled'])->toBe([]);
        expect($this->logger->records)->toBe([[
            'level' => 'warning',
            'message' => 'section request: cross-origin POST refused, ' . $reason,
            'context' => [],
        ]]);
    })->with([
        'Sec-Fetch-Site: cross-site' => [['HTTP_SEC_FETCH_SITE' => 'cross-site'], 'Sec-Fetch-Site is "cross-site"'],
        'an Origin on another host' => [
            ['HTTP_ORIGIN' => 'https://attacker.example'],
            'Origin "https://attacker.example" does not match Host "example.com"',
        ],
        'Origin: null' => [['HTTP_ORIGIN' => 'null'], 'Origin "null" has no host'],
    ]);
});

describe('section response headers', function () {
    beforeEach(function () {
        wp_stub_reset();
        $GLOBALS['wp_stub_environment_type'] = 'production';
        $this->server = $_SERVER;
        $this->cookie = $_COOKIE;
        $_SERVER = [...$_SERVER, ...pageCacheServer(['REQUEST_URI' => '/blog/?foehn_sections=results'])];
        $_COOKIE = [];
        $this->body = '<div id="foehn-section-results" data-foehn-section="results">Results</div>';
        $this->headers = fn(?PageCacheConfig $config = null, int $status = 200): array => testSectionResponse(
            new SectionRequest('GET', '/blog/?foehn_sections=results'),
            $config ?? new PageCacheConfig(enabled: true),
        )->headers($this->body, $status);
    });

    afterEach(function () {
        $_SERVER = $this->server;
        $_COOKIE = $this->cookie;
    });

    it('never lets a fragment be indexed, cached or not', function () {
        // A fragment indexed on its own is a search result that leads to half a page, so
        // this one is unconditional — it is the header a cached section has to keep.
        expect(($this->headers)())->toContain('X-Robots-Tag: noindex, nofollow');
        expect(($this->headers)(null, 400))->toContain('X-Robots-Tag: noindex, nofollow');
    });

    it('stops refusing to cache a response the cache would store', function () {
        // The change this whole feature turns on: a section request is stored under the
        // rules a page is, so the header that made that impossible is gone from the
        // responses that qualify.
        expect(($this->headers)())->not->toContain('Cache-Control: private, no-store');
    });

    it('still says no-store for a request the cache would not store', function (callable $arrange, int $status) {
        $config = $arrange();

        expect(($this->headers)($config, $status))->toContain('Cache-Control: private, no-store');
    })->with([
        'the cache is off' => [fn(): PageCacheConfig => new PageCacheConfig(), 200],
        'the wrong environment' => [
            fn(): PageCacheConfig => new PageCacheConfig(enabled: true, environments: ['staging']),
            200,
        ],
        'a logged-in visitor' => [
            function (): null {
                $_COOKIE['wordpress_logged_in_x'] = '1';

                return null;
            },
            200,
        ],
        'a POST' => [
            function (): null {
                $_SERVER['REQUEST_METHOD'] = 'POST';

                return null;
            },
            200,
        ],
        'an error status' => [fn(): null => null, 404],
    ]);

    it('asks Bypass rather than keeping a second copy of the rule', function () {
        // If these two ever disagree, a response says `no-store` and is written to disk
        // anyway, or says nothing and is never written. Both fail silently.
        $config = new PageCacheConfig(enabled: true);
        $headers = ($this->headers)($config);
        $storable = pageCacheBypass($config)->forResponse($this->body, 200, $headers, $_SERVER, $_COOKIE) === null;

        expect(in_array('Cache-Control: private, no-store', $headers, true))->toBe(!$storable);
    });

    it('keeps the Allow header a 405 owes the client', function () {
        expect(($this->headers)(null, 405))
            ->toContain('Allow: GET, HEAD, POST')
            ->toContain('Cache-Control: private, no-store');
    });

    it('says no-store for a section POST, whose fragment the cache never stores', function () {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $config = new PageCacheConfig(enabled: true);
        $headers = testSectionResponse(new SectionRequest('POST', '/blog/?foehn_sections=results'), $config)->headers(
            $this->body,
            200,
        );

        expect($headers)->toContain('Cache-Control: private, no-store');
        expect(pageCacheBypass($config)->forResponse($this->body, 200, $headers, $_SERVER, $_COOKIE))->not->toBeNull();
    });
});
