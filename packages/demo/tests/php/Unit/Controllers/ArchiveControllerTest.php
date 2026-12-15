<?php

declare(strict_types=1);

use Demo\Controllers\ArchiveController;
use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Query\Paginator;

describe('ArchiveController', function () {
    it('implements TemplateControllerInterface', function () {
        expect(is_subclass_of(ArchiveController::class, TemplateControllerInterface::class))->toBeTrue();
    });

    it('has AsTemplateController attribute for archive templates', function () {
        $ref = new ReflectionClass(ArchiveController::class);
        $attrs = $ref->getAttributes(AsTemplateController::class);

        expect($attrs)->toHaveCount(1);

        $templates = $attrs[0]->newInstance()->templates;

        expect($templates)->toContain('home');
        expect($templates)->toContain('archive');
        expect($templates)->toContain('archive-*');
        expect($templates)->toContain('category');
        expect($templates)->toContain('tag');
        expect($templates)->toContain('taxonomy');
        expect($templates)->toContain('taxonomy-*');
    });

    it('requires the view engine and the paginator via constructor', function () {
        $ref = new ReflectionClass(ArchiveController::class);
        $params = $ref->getConstructor()->getParameters();

        expect(array_map(static fn(ReflectionParameter $param): string => $param
            ->getType()
            ->getName(), $params))->toBe([ViewEngineInterface::class, Paginator::class]);
    });
});
