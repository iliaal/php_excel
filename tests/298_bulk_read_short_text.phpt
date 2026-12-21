--TEST--
Bulk readers share repeated short text without confusing cache collisions
--EXTENSIONS--
excel
--FILE--
<?php
$short = 'READY';
$collision = 'ROADY'; // Same first, middle and last bytes and length as READY.
$long = str_repeat('Shipment prepared. ', 3);
$formula = '1+2';
// TX and OK collide in the short-code cache.
$values = [$short, $short, $collision, $short, 'Y', 'N', 'Y', 'TX', 'OK', 'TX', 'SEA', 'SEA', $long,
    str_repeat('a', 31), str_repeat('b', 32), $formula, $formula];
$n = count($values);
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Shipments');
    foreach ($values as $i => $value) {
        $type = $value === $formula ? ExcelFormat::AS_FORMULA : ExcelFormat::AS_TEXT;
        if (!$sheet->write(1, $i + 1, $value, null, $type)
            || ($i > 0 && !$sheet->write($i + 1, 1, $value, null, $type))) {
            throw new RuntimeException("write failed at $i");
        }
    }

    $range = $sheet->readRange(1, $n, 1, $n);
    foreach ([
        $sheet->readRow(1, 1, $n), $sheet->readCol(1, 1, $n),
        $sheet->readSparseRow(1, 1, $n), $sheet->readSparseCol(1, 1, $n),
        $range[0], array_column($range, 0),
    ] as $i => $actual) {
        if (array_values($actual) !== $values
            || (($i === 2 || $i === 3) && array_keys($actual) !== range(1, $n))) {
            throw new RuntimeException("wrong text or indices in bulk reader $i");
        }
    }
    $range[0][0][0] = 'X';
    if ($range[0][1] !== $short || $range[1][0] !== $short) {
        throw new RuntimeException('editing one returned string changed another cell');
    }
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}

function shipmentPeak(?array $statuses): int {
    $book = new ExcelBook(null, null, true);
    $sheet = $book->addSheet('Shipments');
    $expected = [];
    for ($r = 1; $r <= 240; ++$r) {
        $value = $statuses === null
            ? sprintf('ORDER-%08d', $r)
            : $statuses[($r - 1) % count($statuses)];
        if (!$sheet->write($r, 1, $value, null, ExcelFormat::AS_TEXT)) {
            throw new RuntimeException("write failed at row $r");
        }
        $expected[] = $value;
    }
    if (function_exists('memory_reset_peak_usage')) {
        memory_reset_peak_usage();
    }
    $start = memory_get_usage();
    $actual = $sheet->readCol(1, 1, 240, false);
    $peak = memory_get_peak_usage() - $start;
    if ($actual !== $expected) {
        throw new RuntimeException('wrong shipment statuses');
    }
    return $peak;
}

$unique = shipmentPeak(null);
$repeated = shipmentPeak(['READY', 'ONHOLD']);
$many = shipmentPeak(['PENDING', 'ALLOCATED', 'PICKING', 'PACKED', 'DISPATCHED',
    'IN TRANSIT', 'DELIVERED', 'ON HOLD', 'CANCELLED', 'RETURNED']);
// Distinct original buckets must not merge when the cache grows.
$eventPair = shipmentPeak(['ATTEMPTED_DELIVERY', 'LABEL_PRINTED']);
$flags = shipmentPeak(['Y', 'N', 'H']);
$distinctCodes = [];
for ($i = 0; $i < 240; ++$i) {
    $distinctCodes[] = str_pad(base_convert((string) $i, 10, 36), 2, '0', STR_PAD_LEFT);
}
$uniqueCodes = shipmentPeak($distinctCodes);
$stateCodes = shipmentPeak(['CA', 'NY', 'TX', 'WA']);
$airportCodes = shipmentPeak(['SEA', 'ATL', 'LAX', 'DFW']);
if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
    && getenv('USE_ZEND_ALLOC') !== '0') {
    if ($repeated * 4 >= $unique * 3) {
        throw new RuntimeException('alternating short text did not save at least 25% peak memory');
    }
    if ($eventPair * 4 >= $unique * 3) {
        throw new RuntimeException('alternating delivery events did not retain their memory savings');
    }
    if ($flags * 4 >= $uniqueCodes * 3) {
        throw new RuntimeException('single-byte flags did not save at least 25% peak memory');
    }
    if ($stateCodes * 4 >= $uniqueCodes * 3 || $airportCodes * 4 >= $uniqueCodes * 3) {
        throw new RuntimeException('repeated two- and three-byte codes did not save peak memory');
    }
    if ($many * 10 >= $unique * 7) {
        throw new RuntimeException('ten recurring statuses did not save at least 30% peak memory');
    }
}
echo "shipment statuses OK\n";
?>
--EXPECT--
XLS OK
XLSX OK
shipment statuses OK
