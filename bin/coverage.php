<?php

/*
 * The coverage of the runs on a single site and on a network, together:
 *
 *   php bin/coverage.php single.cov network.cov
 *
 * Some code runs only on a network, some only on a single site; each run alone leaves the other's lines out.
 */

declare(strict_types=1);

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\Text;
use SebastianBergmann\CodeCoverage\Report\Thresholds;

require dirname(__DIR__) . '/vendor/autoload.php';

$coverage = null;

foreach (array_slice($argv, 1) as $file) {
    $run = include $file;

    if (!$run instanceof CodeCoverage) {
        fwrite(STDERR, "{$file} is not a coverage of phpunit --coverage-php.\n");

        exit(1);
    }

    $coverage === null ? $coverage = $run : $coverage->merge($run);
}

if ($coverage === null) {
    fwrite(STDERR, "Usage: php bin/coverage.php <coverage.php>...\n");

    exit(1);
}

echo (new Text(Thresholds::default(), true, false))->process($coverage);
