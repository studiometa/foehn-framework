<?php

declare(strict_types=1);

/**
 * The demo/find-projects ability, through the REST API of the Abilities API.
 *
 *     ddev exec 'cd /var/www/html && wp eval-file tests/smoke/abilities.php'
 *     listed public year,limit
 *     ran 1 <the title of the first project>
 *
 * The REST routes of the Abilities API need a logged-in user, so the requests run in
 * WordPress as the first administrator, with rest_do_request(). A missing ability or
 * a failed run exits with status 1.
 */

$administrators = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
wp_set_current_user((int) ($administrators[0] ?? 0));

$listed = rest_do_request(new WP_REST_Request('GET', '/wp-abilities/v1/abilities/demo/find-projects'));

if ($listed->is_error() || $listed->get_status() !== 200) {
    fwrite(STDERR, 'not listed: ' . wp_json_encode($listed->get_data()) . "\n");
    exit(1);
}

/** @var array{meta?: array{public?: bool}, input_schema?: array{properties?: array<string, mixed>}} $ability */
$ability = $listed->get_data();
$public = ($ability['meta']['public'] ?? false) === true ? 'public' : 'private';
printf("listed %s %s\n", $public, implode(',', array_keys($ability['input_schema']['properties'] ?? [])));

// `readonly: true`: the run route takes GET, with the input in the query string.
$request = new WP_REST_Request('GET', '/wp-abilities/v1/abilities/demo/find-projects/run');
$request->set_query_params(['input' => ['limit' => 1]]);
$ran = rest_do_request($request);

if ($ran->is_error() || $ran->get_status() !== 200) {
    fwrite(STDERR, 'did not run: ' . wp_json_encode($ran->get_data()) . "\n");
    exit(1);
}

/** @var list<array{title: string}> $projects */
$projects = $ran->get_data();
printf("ran %d %s\n", count($projects), $projects[0]['title'] ?? '');
