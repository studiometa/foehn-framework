<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\EntryText;

describe('EntryText::stack', function () {
    it('splits exception.stacktrace in lines', function () {
        expect(EntryText::stack([
            'exception.stacktrace' => "theme/app/Acme.php:12 Acme->run()\n+3 other frames",
        ]))->toBe(['theme/app/Acme.php:12 Acme->run()', '+3 other frames']);
        expect(EntryText::stack(['exception.stacktrace' => '']))->toBe([]);
    });

    it('reads the stack list of an entry written before, and of a browser entry', function () {
        expect(EntryText::stack(['stack' => ['theme/app/Acme.php:12 Acme->run()', 42]]))->toBe([
            'theme/app/Acme.php:12 Acme->run()',
        ]);
        expect(EntryText::stack([]))->toBe([]);
    });
});
