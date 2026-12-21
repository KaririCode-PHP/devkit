<?php

declare(strict_types=1);

use KaririCode\Configurator\Configuration;

// Local, unsigned observation. The probe must not be loaded from the candidate checkout.
$root = $argv[1] ?? '';
$autoload = realpath($root . '/vendor/autoload.php');
if ('' === $root || false === $autoload) {
    fwrite(STDERR, "Usage: php sealed-snapshot.php <installed-configurator-checkout>\n");
    exit(2);
}
require $autoload;

$record = static fn(): stdClass => (object) ['name' => 'original', 'child' => (object) ['name' => 'original']];
$seal = static fn(array $section): Configuration => new Configuration()->merge(['section' => $section])->seal();
$year = static fn(Configuration $config): ?string => $config->get('section.date')?->format('Y');

// Input aliases: the caller edits what it passed after the seal.
$scalar = 'original';
$list = ['name' => 'original'];
$handle = $record();
$date = new DateTimeImmutable('2001-01-01');
$config = $seal(['scalar' => &$scalar, 'list' => &$list, 'record' => $handle, 'date' => $date]);
$scalar = 'input-edited';
$list['name'] = 'input-edited';
$handle->name = 'input-edited';
$handle->child->name = 'input-edited';
// Calling the constructor again rewrites a DateTimeImmutable in place.
$date->__construct('2002-02-02');
$checks = [
    'input.scalar-reference-detached' => 'original' === $config->getString('section.scalar'),
    'input.array-reference-detached' => 'original' === $config->getString('section.list.name'),
    'input.object-detached' => 'original' === $config->get('section.record')?->name,
    'input.nested-object-detached' => 'original' === $config->get('section.record')?->child?->name,
    'input.date-detached' => '2001' === $year($config),
];

// Returned values: the caller edits what a getter gave it.
$getters = [
    'get' => static fn(Configuration $config): mixed => $config->get('section.record'),
    'get-section' => static fn(Configuration $config): mixed => $config->get('section')['record'] ?? null,
    'getArray' => static fn(Configuration $config): mixed => $config->getArray('section')['record'] ?? null,
    'all' => static fn(Configuration $config): mixed => $config->all()['section']['record'] ?? null,
];
foreach ($getters as $name => $getter) {
    // Fresh input prevents failure in one getter from contaminating another case.
    $config = $seal(['record' => $record()]);
    $output = $getter($config);
    if ($output instanceof stdClass) {
        $output->name = 'output-edited';
        $output->child->name = 'output-edited';
    }
    $kept = $config->get('section.record');
    $checks["output.$name.detached"] = $output instanceof stdClass
        && 'original' === $kept?->name && 'original' === $kept->child?->name;
}

$config = $seal(['date' => new DateTimeImmutable('2001-01-01')]);
$output = $config->get('section.date');
if ($output instanceof DateTimeImmutable) {
    $output->__construct('2002-02-02');
}
$checks['output.date.detached'] = $output instanceof DateTimeImmutable && '2001' === $year($config);

$passed = ! in_array(false, $checks, true);
echo json_encode(['componentRequirement' => 'KC-CFG-SEALED-ALIASES-01', 'checks' => $checks, 'passed' => $passed], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
exit($passed ? 0 : 1);
