<?php

declare(strict_types=1);

namespace Demo\Controllers;

use Demo\Data\PrintRequest;
use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Views\TemplateContext;

#[AsTemplateController(['single', 'single-*'])]
final readonly class SingleController implements TemplateControllerInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public function handle(TemplateContext $context): string
    {
        $post = $context->post;

        if ($post && post_password_required($post->ID)) {
            return $this->view->render('pages/password', $context);
        }

        // A project page has a print request form, which posts to its own section.
        // The controller reads `$_POST` on both paths, the full page and the section.
        if ($post?->post_type === 'project') {
            $context = $context->with('print_request', PrintRequest::fromRequest(
                (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
                $_POST,
            ));
        }

        $templates = [
            "pages/single-{$post?->post_type}-{$post?->slug}",
            "pages/single-{$post?->post_type}",
            'pages/single',
        ];

        return $this->view->renderFirst($templates, $context);
    }
}
