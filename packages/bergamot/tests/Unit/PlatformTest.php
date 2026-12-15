<?php

declare(strict_types=1);

use Studiometa\Foehn\Bergamot\Platform;

it('detects the platform of a Linux machine', function (string $machine, ?string $expected) {
    expect(Platform::detect('Linux', $machine))->toBe($expected);
})->with([
    ['x86_64', 'linux-x86_64'],
    ['amd64', 'linux-x86_64'],
    ['aarch64', 'linux-arm64'],
    ['arm64', 'linux-arm64'],
    ['armv7l', null],
    ['i686', null],
]);

it('has no binary outside Linux', function (string $family) {
    expect(Platform::detect($family, 'x86_64'))->toBeNull();
})->with(['Darwin', 'Windows', 'BSD']);

it('detects the platform of this machine without arguments', function () {
    expect(Platform::detect())->toBeIn([null, 'linux-x86_64', 'linux-arm64']);
});

