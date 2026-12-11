<?php
declare(strict_types=1);
require 'phar://'.realpath($argv[1]).'/vendor/autoload.php';

use Composer\Semver\Semver;

$target = '13.46.0';
$package = 'laravel/framework';
$expected = [
    'PKSA-4hy6-m98j-dz9f' => '>=12.45.0,<12.68.0|>=13.0.0,<13.27.0',
    'PKSA-8qx3-n5y5-vvnd' => '<10.48.29|>=11.0.0,<11.44.1|>=12.0.0,<12.1.1',
];
function ensure(bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
}
$manifest = json_decode(file_get_contents('composer.json'), true, 512, JSON_THROW_ON_ERROR);
ensure(($manifest['require'][$package] ?? null) === $target, 'Expected exact Laravel pin');
$records = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR)['advisories'][$package] ?? null;
ensure(is_array($records) && count($records) > 2, 'Incomplete advisory response');
$found = [];
foreach ($records as $record) {
    $id = $record['advisoryId'] ?? null;
    $range = $record['affectedVersions'] ?? null;
    ensure(is_string($id) && is_string($range) && $range !== '', 'Invalid advisory record');
    ensure(($record['packageName'] ?? null) === $package, 'Unexpected package');
    ensure(! Semver::satisfies($target, $range), 'Target affected by '.$id.' '.$range);
    if (isset($expected[$id])) {
        ensure($range === $expected[$id], 'Advisory range changed: '.$id);
        $found[$id] = true;
        echo $id.' RANGE_VERIFIED_NOT_AFFECTED='.$range.PHP_EOL;
    }
}
ensure(count($found) === 2, 'Required advisory records missing');
ensure(! isset($manifest['config']['policy']) && ! isset($manifest['config']['audit']), 'Existing policy needs review');
echo 'OFFICIAL_FRAMEWORK_ADVISORIES_CHECKED='.count($records).PHP_EOL;
foreach ($expected as $id => $range) {
    $manifest['config']['policy']['advisories']['ignore-id'][$id] = [
        'on-block' => false,
        'reason' => 'Verified nonmatching affected range for exact 13.46.0: '.$range,
    ];
}
file_put_contents('composer.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
echo "TEMPORARY_RESOLVER_EXCEPTIONS=2\n";
