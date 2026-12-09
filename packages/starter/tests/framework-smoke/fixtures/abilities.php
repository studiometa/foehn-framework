<?php

declare(strict_types=1);

/**
 * Three #[AsAbility] classes, from discovery to a run through the REST API.
 *
 * The fixture classes go through `AbilityDiscovery` as theme classes do, so the
 * `wp_abilities_api_init` hook, `wp_register_ability()`, the schema check of the
 * input and the permission check are the ones of WordPress. The REST routes of the
 * Abilities API need a logged-in user: the requests run as the first administrator,
 * with rest_do_request().
 *
 * Run by `AbilitiesTest` through `wp eval-file`. One line of JSON, because
 * `Site::wp()` hands back the last line of a command.
 */

use Studiometa\Foehn\Attributes\AsAbility;
use Studiometa\Foehn\Discovery\AbilityDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

enum SmokeAbilityTone: string
{
    case Plain = 'plain';
    case Loud = 'loud';
}

final readonly class SmokeAbilityInput
{
    /**
     * @param string $name The name to greet
     * @param list<string> $titles The titles to put before the name
     */
    public function __construct(
        public string $name,
        public array $titles = [],
        public SmokeAbilityTone $tone = SmokeAbilityTone::Plain,
    ) {}
}

final readonly class SmokeAbilityOutput
{
    public function __construct(
        public string $greeting,
        public SmokeAbilityTone $tone,
    ) {}
}

#[AsAbility(
    name: 'smoke/greet',
    label: 'Greet',
    description: 'Greets a person by name.',
    capability: 'read',
    public: true,
)]
final readonly class SmokeGreetAbility
{
    public function __invoke(SmokeAbilityInput $input): SmokeAbilityOutput
    {
        $greeting = 'Hello ' . implode(' ', [...$input->titles, $input->name]);

        return new SmokeAbilityOutput(
            $input->tone === SmokeAbilityTone::Loud ? strtoupper($greeting) : $greeting,
            $input->tone,
        );
    }
}

final readonly class SmokeInitialsInput
{
    /**
     * @param string $name The name to shorten
     */
    public function __construct(
        public string $name,
    ) {}
}

#[AsAbility(
    name: 'smoke/initials',
    label: 'Initials',
    description: 'Gives the initials of a name.',
    capability: 'read',
    public: true,
    readonly: true,
)]
final readonly class SmokeInitialsAbility
{
    public function __invoke(SmokeInitialsInput $input): string
    {
        $words = preg_split('/\s+/', trim($input->name)) ?: [];

        return implode('', array_map(static fn(string $word): string => strtoupper($word[0] ?? ''), $words));
    }
}

#[AsAbility(name: 'smoke/private', label: 'Private', description: 'Not shown to the REST API.')]
final readonly class SmokePrivateAbility
{
    public function __invoke(): string
    {
        return 'private';
    }
}

// The registry fires wp_abilities_api_init once, when something first reads it. A
// registry built before this line would never see the abilities below.
$initialized = did_action('wp_abilities_api_init');

$problems = new DiscoveryProblems();
$discovery = new AbilityDiscovery($problems);
$location = new DiscoveryLocation('Smoke\\', __DIR__);
$discovery->discover($location, new ClassReflector(SmokeGreetAbility::class));
$discovery->discover($location, new ClassReflector(SmokePrivateAbility::class));
$discovery->discover($location, new ClassReflector(SmokeInitialsAbility::class));
$discovery->apply();

wp_set_current_user((int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID'])[0] ?? 0));

$list = new WP_REST_Request('GET', '/wp-abilities/v1/abilities');
$list->set_param('per_page', 100);
$listed = rest_do_request($list);
$names = array_column((array) $listed->get_data(), 'name');
$greet =
    array_values(array_filter(
        (array) $listed->get_data(),
        static fn(mixed $ability): bool => is_array($ability) && ($ability['name'] ?? null) === 'smoke/greet',
    ))[0] ?? null;

$run = static function (array $input): array {
    $request = new WP_REST_Request('POST', '/wp-abilities/v1/abilities/smoke/greet/run');
    $request->set_header('Content-Type', 'application/json');
    $request->set_body((string) wp_json_encode(['input' => $input]));
    $response = rest_do_request($request);

    return ['status' => $response->get_status(), 'data' => $response->get_data()];
};

// `readonly: true`: the run route takes GET, with the input in the query string.
$initials = static function (string $method): array {
    $request = new WP_REST_Request($method, '/wp-abilities/v1/abilities/smoke/initials/run');
    $input = ['name' => 'Ada Lovelace'];

    if ($method === 'GET') {
        $request->set_query_params(['input' => $input]);
    } else {
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode(['input' => $input]));
    }

    $response = rest_do_request($request);

    return ['status' => $response->get_status(), 'data' => $response->get_data()];
};
$initialsAbility = wp_get_ability('smoke/initials');

$ran = $run(['name' => 'Ada', 'titles' => ['Countess'], 'tone' => 'loud']);
$readonlyGet = $initials('GET');
$readonlyPost = $initials('POST');
$invalid = $run(['titles' => ['Countess']]);

// A user with no `read` capability: logged out.
wp_set_current_user(0);
$anonymous = $run(['name' => 'Ada']);

echo wp_json_encode([
    'initializedBefore' => $initialized,
    'problems' => $problems->all(),
    'listed' => $listed->get_status(),
    'greet' => in_array('smoke/greet', $names, true),
    'private' => in_array('smoke/private', $names, true),
    'inputSchema' => is_array($greet) ? $greet['input_schema'] ?? null : null,
    'ran' => $ran,
    'annotations' => $initialsAbility?->get_meta_item('annotations'),
    'readonlyGet' => $readonlyGet,
    'readonlyPost' => $readonlyPost['status'],
    'invalid' => $invalid['status'],
    'anonymous' => $anonymous['status'],
]);
