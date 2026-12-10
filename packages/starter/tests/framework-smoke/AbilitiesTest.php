<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * #[AsAbility] in a real WordPress, through the REST API of the Abilities API.
 *
 * The unit suite proves the schemas and the arguments of `wp_register_ability()`
 * over stubs. Only a real site shows that WordPress accepts the registration, lists
 * the public ability, validates the input against the schema Føhn made, checks the
 * capability and runs the class.
 */

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');
});

it('lists a public ability with its input schema, and runs it', function () {
    $output = (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/abilities.php');
    $result = json_decode($output, true);

    expect($result)->toBeArray($output);
    expect($result['initializedBefore'])->toBe(0, 'The registry of abilities was built before the fixture ran.');
    expect($result['problems'])->toBe([]);
    expect($result['listed'])->toBe(200);
    expect($result['greet'])->toBeTrue();
    // `public: false`: registered, but not shown to the REST API.
    expect($result['private'])->toBeFalse();
    expect($result['inputSchema']['required'])->toBe(['name']);
    expect($result['inputSchema']['properties']['tone'])->toBe([
        'type' => 'string',
        'enum' => ['plain', 'loud'],
        'default' => 'plain',
    ]);
    expect($result['ran'])->toBe([
        'status' => 200,
        'data' => ['greeting' => 'HELLO COUNTESS ADA', 'tone' => 'loud'],
    ]);
});

it('runs a read-only ability with GET, and refuses POST for it', function () {
    $output = (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/abilities.php');
    $result = json_decode($output, true);

    expect($result)->toBeArray($output);
    // `readonly: true` is the one annotation set: WordPress gives the others null.
    expect($result['annotations'])->toBe(['readonly' => true, 'destructive' => null, 'idempotent' => null]);
    expect($result['readonlyGet'])->toBe(['status' => 200, 'data' => 'AL']);
    // The run route asks for GET for a read-only ability, and answers 405 to POST.
    expect($result['readonlyPost'])->toBe(405);
});

it('refuses an input that does not match the schema, and a user without the capability', function () {
    $output = (string) Site::wp('wp eval-file tests/framework-smoke/fixtures/abilities.php');
    $result = json_decode($output, true);

    expect($result)->toBeArray($output);
    // `name` is required: WordPress validates the input before the class runs.
    expect($result['invalid'])->toBe(400);
    // `capability: 'read'`: a visitor who is not logged in cannot run it.
    expect($result['anonymous'])->toBeIn([401, 403]);
});
