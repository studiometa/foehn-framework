<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsFilter;
use Studiometa\Foehn\Hooks\Security\GenericLoginErrors;

describe('GenericLoginErrors', function () {
    it('returns the default message without options', function () {
        expect(new GenericLoginErrors()->genericLoginError())->toBe('The credentials you entered are incorrect.');
    });

    it('returns the configured message', function () {
        expect(new GenericLoginErrors(message: 'The login failed.')->genericLoginError())->toBe('The login failed.');
    });

    it('refuses an empty message', function () {
        expect(fn() => new GenericLoginErrors(message: ' '))
            ->toThrow(InvalidArgumentException::class, '`message` must not be empty');
    });

    it('filters login_errors', function () {
        $attributes = new ReflectionMethod(GenericLoginErrors::class, 'genericLoginError')->getAttributes(
            AsFilter::class,
        );

        expect($attributes)->toHaveCount(1);
        expect($attributes[0]->newInstance()->hook)->toBe('login_errors');
    });
});
