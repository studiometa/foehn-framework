<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Psr\Log\LoggerInterface;
use Studiometa\Foehn\Attributes\AsDiscovery;
use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Studiometa\Foehn\Trace\RequestTrace;
use Studiometa\Foehn\Views\Sections\SameOriginCheck;
use Studiometa\Foehn\Views\Sections\SectionCollector;
use Studiometa\Foehn\Views\Sections\SectionNotFoundException;
use Studiometa\Foehn\Views\Sections\SectionRenderer;
use Studiometa\Foehn\Views\Sections\SectionRequest;
use Studiometa\Foehn\Views\Sections\SectionResponse;
use Studiometa\Foehn\Views\TemplateContext;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;
use Timber\Timber;

use function Studiometa\Foehn\report;
use function Tempest\Container\get;

/**
 * Discovers classes marked with #[AsTemplateController] attribute
 * and registers them to intercept WordPress template rendering.
 */
#[AsDiscovery(phase: DiscoveryPhase::Late)]
final class TemplateControllerDiscovery implements Discovery
{
    use IsWpDiscovery;

    /** The template file WordPress includes for a request a controller handles. */
    public const string TEMPLATE = __DIR__ . '/../../resources/templates/template-controller.php';

    /**
     * The controller of the current request and the template file WordPress chose, kept
     * from `template_include` until WordPress includes {@see self::TEMPLATE}.
     *
     * Static, because that file is included from the global scope and has no other way
     * to reach this instance. There is one main request per PHP request.
     *
     * @var array{controller: TemplateControllerInterface, template: string}|null
     */
    private static ?array $pending = null;

    private TemplateControllerMap $controllers;

    public function __construct(
        private readonly SectionRequest $sectionRequest,
        private readonly SectionCollector $sectionCollector,
        private readonly SectionResponse $sectionResponse,
        private readonly DiscoveryProblems $problems,
        private readonly RequestTrace $requestTrace,
        private readonly SameOriginCheck $sameOriginCheck = new SameOriginCheck(),
    ) {
        $this->controllers = TemplateControllerMap::fromItems([]);
    }

    /**
     * Discover template controller attributes on classes.
     *
     * @param DiscoveryLocation $location
     * @param ClassReflector $class
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class)) {
            return;
        }

        $attribute = $class->getAttribute(AsTemplateController::class);

        if ($attribute === null) {
            return;
        }

        if (!$class->implements(TemplateControllerInterface::class)) {
            $this->problems->report(
                $location,
                $class->getName(),
                '#[AsTemplateController]',
                sprintf(
                    '%s has #[AsTemplateController] but does not implement %s, so it handles no template.',
                    $class->getName(),
                    TemplateControllerInterface::class,
                ),
                sprintf('Declare %s with `implements \\%s`.', $class->getName(), TemplateControllerInterface::class),
            );

            return;
        }

        $this->addItem($location, [
            'attribute' => $attribute,
            'className' => $class->getName(),
        ]);
    }

    /**
     * Apply discovered template controllers by registering them.
     */
    public function apply(): void
    {
        $this->controllers = TemplateControllerMap::fromItems($this->getItems());

        // Hook into WordPress template_include filter
        add_filter('template_include', [$this, 'handleTemplateInclude'], 5);
    }

    /**
     * Handle the template_include filter.
     *
     * @param string $template WordPress template path
     * @return string Modified template path
     */
    public function handleTemplateInclude(string $template): string
    {
        if ($this->sectionRequest->isSelected() && !$this->sectionRequest->isValid()) {
            return $this->sectionResponse->error($this->sectionRequest->errorStatus());
        }

        // A section `POST` can change data, and no nonce protects it: the page and its
        // form stay in the page cache. So the request must come from a page of this site,
        // and the check runs before the controller does.
        if ($this->sectionRequest->isSelected() && $this->sectionRequest->isPost()) {
            $refusal = $this->sameOriginCheck->refusal($_SERVER);

            if ($refusal !== null) {
                $logger = get(LoggerInterface::class);
                $logger->warning('section request: cross-origin POST refused, ' . $refusal);

                return $this->sectionResponse->error(403);
            }
        }

        // An oEmbed request (`/my-post/embed/`) is also a single post or a page. WordPress
        // answers it with its embed template, which other sites show in an iframe: the
        // full page of the theme has nothing to do there.
        if (is_embed()) {
            return $template;
        }

        $templateType = $this->getTemplateType();
        $controller = $this->controllers->find($templateType);

        // The supported way to leave one request to the template file WordPress chose:
        // a plugin's own page, a request a project renders with PHP templates.
        if ($controller !== null && $this->skips($templateType, $controller['className'])) {
            $controller = null;
        }

        // What an error entry and the request trace say this request rendered.
        $this->requestTrace->matchTemplate($templateType, $controller['className'] ?? null);

        if ($controller === null) {
            return $this->sectionRequest->isSelected() ? $this->sectionResponse->error(404) : $template;
        }

        /** @var TemplateControllerInterface $instance */
        $instance = get($controller['className']);

        if ($this->sectionRequest->isSelected()) {
            // Only the rendering runs with the control parameter hidden. Sending the
            // response must not, because deciding whether it may be cached means asking
            // `Bypass`, and `Bypass` recognises a section by the request URI — the very
            // thing this hides. Inside the callback it saw a page, applied the page's
            // body rule and answered `no-store` for responses the recorder then stored.
            $rendered = $this->sectionRequest->withoutControlParameter(
                fn(): string|int => $this->renderSelectedSections($instance),
            );

            return is_int($rendered)
                ? $this->sectionResponse->error($rendered)
                : $this->sectionResponse->send($rendered);
        }

        // Rendered by the template file below, not here: WordPress fires
        // `wp_before_include_template`, and starts its template enhancement output
        // buffer, only for a template file `template_include` returns. A page rendered
        // here would be printed before that buffer, which moves the styles of the blocks
        // printed late into the head.
        self::$pending = ['controller' => $instance, 'template' => $template];

        return self::TEMPLATE;
    }

    /**
     * Run the controller `handleTemplateInclude()` kept for this request, and print the
     * page it renders.
     *
     * Called by the template file WordPress includes ({@see self::TEMPLATE}).
     *
     * @return string|null The template file WordPress chose, to include when the
     *                     controller returns null; null when the page was printed.
     */
    public static function renderPending(): ?string
    {
        $pending = self::$pending;
        self::$pending = null;

        if ($pending === null) {
            return null;
        }

        $result = $pending['controller']->handle(TemplateContext::fromTimberContext(Timber::context()));

        if ($result === null) {
            return $pending['template'] !== '' ? $pending['template'] : null;
        }

        echo $result;

        return null;
    }

    /**
     * Whether the `foehn/template_controller/skip` filter skips the controller of this
     * request.
     *
     * @param class-string $controller
     */
    private function skips(string $template, string $controller): bool
    {
        return (bool) apply_filters('foehn/template_controller/skip', false, $template, $controller);
    }

    /**
     * Run the normal controller and page template and return the selected sections.
     *
     * An `int` is a status to answer with instead — the response itself is built by the
     * caller, outside the window where the control parameter is hidden.
     *
     * A controller, or a `template_redirect` hook before it, can set an error status
     * (`status_header(400)` for a search it refuses). The full page keeps that status, so
     * its sections answer it too: a section request that said `200` for the same URL
     * would disagree with the page and be stored by the page cache.
     */
    private function renderSelectedSections(TemplateControllerInterface $controller): string|int
    {
        $bufferLevel = ob_get_level();
        ob_start();

        try {
            $context = TemplateContext::fromTimberContext(Timber::context());
            $page = $controller->handle($context);

            if ($page === null) {
                $this->discardBuffersSince($bufferLevel);

                return 404;
            }

            $renderer = get(SectionRenderer::class);
            $html = $renderer->renderSelected($this->sectionRequest->names(), $this->sectionCollector);
        } catch (SectionNotFoundException) {
            $this->discardBuffersSince($bufferLevel);

            return 404;
        } catch (\Throwable $throwable) {
            $this->discardBuffersSince($bufferLevel);
            // The reporters get the exception. The log gets one line, so a site with
            // no reporter still shows why a section answered 500.
            report($throwable, ['sections' => implode(',', $this->sectionRequest->names())]);

            $logger = get(LoggerInterface::class);
            $logger->error('section rendering: ' . $throwable->getMessage());

            return 500;
        }

        $this->discardBuffersSince($bufferLevel);

        $status = http_response_code();

        if (is_int($status) && $status >= 400) {
            return $status;
        }

        return $html;
    }

    private function discardBuffersSince(int $level): void
    {
        while (ob_get_level() > $level) {
            if (!ob_end_clean()) {
                break;
            }
        }
    }

    /**
     * Get the current WordPress template type.
     *
     * Maps WordPress conditionals to template names.
     *
     * @return string Template type
     */
    private function getTemplateType(): string
    {
        // Specific templates first (most specific to least specific)
        if (is_404()) {
            return '404';
        }

        if (is_search()) {
            return 'search';
        }

        if (is_front_page()) {
            return 'front-page';
        }

        if (is_home()) {
            return 'home';
        }

        if (is_singular()) {
            $post = get_queried_object();
            $post = $post instanceof \WP_Post ? $post : null;

            $pageTemplate = $post !== null ? get_page_template_slug($post) : null;
            $pageTemplate = is_string($pageTemplate) ? $pageTemplate : null;

            if (is_single()) {
                return $this->controllers->resolve(TemplateNames::single(
                    (string) get_post_type(),
                    $post?->post_name,
                    $pageTemplate,
                ));
            }

            if (is_page()) {
                return $this->controllers->resolve(TemplateNames::page($post?->post_name, $post?->ID, $pageTemplate));
            }

            if (is_attachment()) {
                return 'attachment';
            }

            return 'singular';
        }

        if (is_archive()) {
            if (is_post_type_archive()) {
                $postType = get_query_var('post_type');

                if (is_array($postType)) {
                    $postType = reset($postType);
                }

                return "archive-{$postType}";
            }

            $term = get_queried_object();
            $term = $term instanceof \WP_Term ? $term : null;

            if (is_category()) {
                return $this->controllers->resolve(TemplateNames::category($term?->slug));
            }

            if (is_tag()) {
                return $this->controllers->resolve(TemplateNames::tag($term?->slug));
            }

            if (is_tax()) {
                return $this->controllers->resolve(TemplateNames::taxonomy($term?->taxonomy, $term?->slug));
            }

            if (is_author()) {
                return 'author';
            }

            if (is_date()) {
                return 'date';
            }

            return 'archive';
        }

        return 'index';
    }
}
