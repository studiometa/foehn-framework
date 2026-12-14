<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Benchmarks;

use Generator;
use PhpBench\Attributes as Bench;
use ReflectionProperty;
use RuntimeException;
use Studiometa\Foehn\Config\TimberConfig;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Kernel;
use Timber\Loader;
use Timber\Timber;

// WordPress with the starter theme, in the global scope (see load-wordpress.php).
$foehnBenchProject = 'starter';
require_once __DIR__ . '/../load-wordpress.php';

/**
 * N renders of the starter's post card, as one request renders a list of cards or
 * blocks: one Twig environment for the request (TimberConfig::$shareTwigEnvironment,
 * the `timber/twig/environment/shared` filter of Timber 2.6) against a new
 * environment for each render (the default, and the only behaviour before).
 *
 * Each render goes through Føhn's view engine, as a template controller does:
 * Timber::context_global(), the context providers, Timber::compile() of
 * `components/card-post.twig` with a real Timber post (link, title, dates, excerpt)
 * of the seeded site. The compiled Twig cache is on in both cases
 * (WP_ENVIRONMENT_TYPE=production, TimberConfig::$twigCache default).
 *
 * One revolution is one request: it drops the shared environment first, so the
 * shared case pays for one environment per revolution, and the other for N.
 */
final class TwigBench
{
    private ViewEngineInterface $view;

    /** @var list<\Timber\Post> */
    private array $posts = [];

    private ReflectionProperty $sharedTwig;

    /**
     * @param array{environment: string, renders: int} $params
     */
    public function setUp(array $params): void
    {
        // PHPBench turns the garbage collector off. A request has it on, and each
        // Twig environment that is dropped is a cycle: without the collector, the
        // `new per render` case would keep every one of them in memory.
        gc_enable();

        $options = apply_filters('timber/twig/environment/options', ['cache' => false]);

        if (!Kernel::get(TimberConfig::class)->cachesTwig() || ($options['cache'] ?? false) === false) {
            throw new RuntimeException('The compiled Twig cache is off. Set WP_ENVIRONMENT_TYPE=production.');
        }

        // What Kernel::initializeTimber() adds for `shareTwigEnvironment: true`.
        if ($params['environment'] === 'shared') {
            add_filter('timber/twig/environment/shared', static fn(): bool => true);
        }

        $this->view = Kernel::get(ViewEngineInterface::class);
        $this->sharedTwig = new ReflectionProperty(Loader::class, 'shared_twig');

        $posts = Timber::get_posts([
            'post_type' => 'post',
            'posts_per_page' => 50,
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
        ]);

        foreach ($posts as $post) {
            $this->posts[] = $post;
        }

        if (count($this->posts) < 50) {
            throw new RuntimeException('The site has fewer than 50 posts. Run the seed.');
        }

        // Compile the template to the Twig cache, if no process did it before, and
        // check that the card is the real one.
        $html = $this->view->render('components/card-post', ['post' => $this->posts[0]]);

        if (!str_contains($html, 'card-post__title') || !str_contains($html, (string) $this->posts[0]->title())) {
            throw new RuntimeException('The card does not show the post.');
        }
    }

    /**
     * @param array{environment: string, renders: int} $params
     */
    #[Bench\BeforeMethods('setUp')]
    #[Bench\ParamProviders(['provideEnvironment', 'provideRenders'])]
    #[Bench\Warmup(5)]
    #[Bench\Revs(100)]
    #[Bench\Iterations(20)]
    public function benchCardRenders(array $params): void
    {
        // A new request: no environment yet.
        $this->sharedTwig->setValue(null, null);

        for ($i = 0; $i < $params['renders']; $i++) {
            $this->view->render('components/card-post', ['post' => $this->posts[$i]]);
        }
    }

    public function provideEnvironment(): Generator
    {
        yield 'new per render' => ['environment' => 'new'];
        yield 'shared' => ['environment' => 'shared'];
    }

    public function provideRenders(): Generator
    {
        yield '1 render' => ['renders' => 1];
        yield '10 renders' => ['renders' => 10];
        yield '50 renders' => ['renders' => 50];
    }
}
