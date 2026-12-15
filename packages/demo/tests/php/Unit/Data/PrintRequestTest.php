<?php

declare(strict_types=1);

use Demo\Data\PrintRequest;

describe('PrintRequest', function () {
    it('is an empty form for a GET, whatever the fields', function () {
        $request = PrintRequest::fromRequest('GET', ['name' => 'Ada', 'email' => 'ada@example.com']);

        expect($request->name)->toBe('')->and($request->errors)->toBe([])->and($request->sent)->toBeFalse();
    });

    it('is sent when a POST has a name and a valid email', function () {
        $request = PrintRequest::fromRequest('POST', ['name' => ' Ada ', 'email' => 'ada@example.com']);

        expect($request->name)->toBe('Ada');
        expect($request->email)->toBe('ada@example.com');
        expect($request->errors)->toBe([])->and($request->sent)->toBeTrue();
    });

    it('keeps the values and gives a message for each field that is not valid', function () {
        $request = PrintRequest::fromRequest('POST', ['name' => '', 'email' => 'not an email']);

        expect($request->sent)->toBeFalse();
        expect($request->email)->toBe('not an email');
        expect(array_keys($request->errors))->toBe(['name', 'email']);
    });

    it('reads only strings, without tags, and no longer than the limit', function () {
        $request = PrintRequest::fromRequest('POST', [
            'name' => '<b>' . str_repeat('a', 300) . '</b>',
            'email' => ['ada@example.com'],
        ]);

        expect($request->name)->toBe(str_repeat('a', PrintRequest::MAX_LENGTH));
        expect($request->email)->toBe('');
        expect($request->errors)->toHaveKey('email');
    });
});
