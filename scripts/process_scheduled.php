<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script must be run from the command line.');
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

try {
    $results = processDueTransfers();
    foreach ($results as $result) echo $result['reference'] . ': ' . $result['status'] . PHP_EOL;
    echo 'Processed ' . count($results) . ' due scheduled transfer(s).' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Scheduled processing failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
