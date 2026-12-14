<?php

/**
 * Turn the XML dump of `phpbench run --dump-file` into results.json and results.md.
 *
 *   php export.php <phpbench.xml> <output folder>
 *
 * Times are per revolution, in milliseconds. `rstdev` is the relative standard
 * deviation of the iterations, in percent.
 */

declare(strict_types=1);

[$script, $input, $output] = $argv + [null, null, null];

if (!is_string($input) || !is_string($output) || !is_file($input)) {
    fwrite(STDERR, "Usage: php export.php <phpbench.xml> <output folder>\n");
    exit(1);
}

$xml = simplexml_load_file($input);

if ($xml === false) {
    fwrite(STDERR, "Cannot read {$input}.\n");
    exit(1);
}

$env = [];

foreach ($xml->suite->env->children() as $group) {
    foreach ($group->value as $value) {
        $env[$group->getName()][(string) $value['name']] = (string) $value;
    }
}

$rows = [];

foreach ($xml->suite->benchmark as $benchmark) {
    $class = ltrim((string) $benchmark['class'], '\\');
    $short = substr($class, strrpos($class, '\\') + 1);

    foreach ($benchmark->subject as $subject) {
        foreach ($subject->variant as $variant) {
            $stats = $variant->stats;
            $parameters = [];

            foreach ($variant->{'parameter-set'}->parameter ?? [] as $parameter) {
                $parameters[(string) $parameter['name']] = (string) $parameter['value'];
            }

            $memPeak = 0;
            $iterations = 0;

            foreach ($variant->iteration as $iteration) {
                $memPeak = max($memPeak, (int) $iteration['mem-peak']);
                $iterations++;
            }

            $rows[] = [
                'benchmark' => $short,
                'subject' => (string) $subject['name'],
                'set' => (string) ($variant->{'parameter-set'}['name'] ?? ''),
                'parameters' => $parameters,
                'revs' => (int) $variant['revs'],
                'iterations' => $iterations,
                'warmup' => (int) $variant['warmup'],
                // PHPBench stores microseconds per revolution.
                'mode_ms' => round((float) $stats['mode'] / 1000, 4),
                'mean_ms' => round((float) $stats['mean'] / 1000, 4),
                'min_ms' => round((float) $stats['min'] / 1000, 4),
                'max_ms' => round((float) $stats['max'] / 1000, 4),
                'rstdev_pct' => round((float) $stats['rstdev'], 2),
                'mem_peak_mb' => round($memPeak / 1048576, 2),
            ];
        }
    }
}

$summary = [
    'date' => (string) $xml->suite['date'],
    'phpbench' => (string) $xml['version'],
    'php' => $env['php']['version'] ?? null,
    'xdebug' => ($env['php']['xdebug'] ?? '') === '1',
    'opcache' => ($env['opcache']['enabled'] ?? '') === '1',
    'kernel' => $env['uname']['release'] ?? null,
    'load_1m' => isset($env['unix-sysload']['l1']) ? round((float) $env['unix-sysload']['l1'], 2) : null,
    'cpus' => getenv('PHPBENCH_CPUS') ?: null,
];

file_put_contents(
    $output . '/results.json',
    json_encode(['environment' => $summary, 'results' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
);

$md = [];
$md[] = '# PHPBench results';
$md[] = '';
$md[] = sprintf(
    '%s. PHP %s, OPcache %s, Xdebug %s, PHPBench %s, CPUs %s, load %s. Times per revolution, in ms.',
    $summary['date'],
    $summary['php'],
    $summary['opcache'] ? 'on' : 'off',
    $summary['xdebug'] ? 'on' : 'off',
    $summary['phpbench'],
    $summary['cpus'] ?? '?',
    $summary['load_1m'] ?? '?',
);
$md[] = '';
$md[] = '| Benchmark | Subject | Set | Revs | Its | Mode | Mean | Min | Max | Rstdev | Mem peak |';
$md[] = '| --- | --- | --- | --: | --: | --: | --: | --: | --: | --: | --: |';

foreach ($rows as $row) {
    $md[] = sprintf(
        '| %s | %s | %s | %d | %d | %.3f | %.3f | %.3f | %.3f | ±%.2f%% | %.1f MB |',
        $row['benchmark'],
        $row['subject'],
        $row['set'],
        $row['revs'],
        $row['iterations'],
        $row['mode_ms'],
        $row['mean_ms'],
        $row['min_ms'],
        $row['max_ms'],
        $row['rstdev_pct'],
        $row['mem_peak_mb'],
    );
}

$find = static function (string $benchmark, string $subject, string $set = '') use ($rows): ?array {
    foreach ($rows as $row) {
        if ($row['benchmark'] === $benchmark && $row['subject'] === $subject && $row['set'] === $set) {
            return $row;
        }
    }

    return null;
};

$comparisons = [];

foreach (['DiscoveryStarterBench' => 'starter', 'DiscoveryDemoBench' => 'demo'] as $benchmark => $project) {
    $scan = $find($benchmark, 'benchScan');
    $restore = $find($benchmark, 'benchRestore');

    if ($scan !== null && $restore !== null && $restore['mode_ms'] > 0) {
        $comparisons[] = sprintf(
            '- Discovery, %s: scan %.2f ms, restore %.2f ms (%.1f× faster, %.2f ms saved per request).',
            $project,
            $scan['mode_ms'],
            $restore['mode_ms'],
            $scan['mode_ms'] / $restore['mode_ms'],
            $scan['mode_ms'] - $restore['mode_ms'],
        );
    }
}

foreach ($rows as $row) {
    if ($row['benchmark'] !== 'TwigBench' || ($row['parameters']['environment'] ?? '') !== 'shared') {
        continue;
    }

    $renders = (int) ($row['parameters']['renders'] ?? 0);
    $new = $find('TwigBench', $row['subject'], str_replace('shared', 'new per render', $row['set']));

    if ($new !== null && $renders > 0) {
        $comparisons[] = sprintf(
            '- Twig, %d render%s: new environment per render %.2f ms, shared %.2f ms (%.2f ms saved, %.3f ms per render).',
            $renders,
            $renders === 1 ? '' : 's',
            $new['mode_ms'],
            $row['mode_ms'],
            $new['mode_ms'] - $row['mode_ms'],
            ($new['mode_ms'] - $row['mode_ms']) / $renders,
        );
    }
}

if ($comparisons !== []) {
    $md[] = '';
    $md[] = 'From the modes:';
    $md[] = '';
    $md = [...$md, ...$comparisons];
}

file_put_contents($output . '/results.md', implode("\n", $md) . "\n");

echo implode("\n", $md) . "\n";
