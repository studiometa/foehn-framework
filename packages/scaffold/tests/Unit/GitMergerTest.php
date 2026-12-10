<?php

declare(strict_types=1);

use Studiometa\FoehnScaffold\GitMerger;
use Studiometa\FoehnScaffold\ScaffoldException;

describe('GitMerger', function () {
    it('merges two changes on different lines', function () {
        $result = new GitMerger()->merge("a project\nb\nc\nd\n", "a\nb\nc\nd\n", "a\nb\nc\nd package\n", 'acme/base');

        expect($result->conflict)->toBeFalse();
        expect($result->contents)->toBe("a project\nb\nc\nd package\n");
    });

    it('reports a conflict with the labels of the project and the package', function () {
        $result = new GitMerger()->merge("a project\n", "a\n", "a package\n", 'acme/base');

        expect($result->conflict)->toBeTrue();
        expect($result->contents)->toContain('<<<<<<< project')->toContain('>>>>>>> acme/base');
    });

    it('fails when git cannot start', function () {
        new GitMerger('/nonexistent/git')->merge("a project\n", "a\n", "a package\n", 'acme/base');
    })->throws(ScaffoldException::class, 'git merge-file failed');
});
