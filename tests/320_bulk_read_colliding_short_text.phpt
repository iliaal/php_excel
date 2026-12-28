--TEST--
Bulk sheet reads retain two recently used colliding short texts without changing results
--EXTENSIONS--
excel
--FILE--
<?php
function check(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}

// READY, ROADY, REAXY, READY2 share the same bucket. Test both
// candidate lengths and byte comparisons, including an exact prefix
// of a cached longer string, on both the most and second recent slots.
$cases = [
    ['READY', 'ROADY', 'READY', 'REAXY', 'READY', 'ROADY', 'REAXY', 'ROADY'],
    ['READY2', 'READY', 'READY2', 'ROADY', 'READY', 'REAXY', 'READY'],
    ['READY', 'ROADY', 'REAXY', 'READY2', 'READY'],
    ['READY2', 'ROADY', 'READY', 'ROADY', 'READY2'],
    ['TX9', 'TX', 'OK', 'TX9', 'TX', 'OK'],
    ['', 'Y', 'READY', 'ROADY', 'READY', 'é', 'é', str_repeat('a', 31),
        str_repeat('b', 32), 'ROADY', 'READY', 'SEA', 'ATL'],
    ['1+2+3', '1-2+3', '1+2+3', '1*2+3', '1+2+3', '1-2+3'],
];
foreach ([false, true] as $xlsx) {
    foreach ($cases as $index => $values) {
        $formula = $index === count($cases) - 1;
        $dtype = $formula ? ExcelFormat::AS_FORMULA : ExcelFormat::AS_TEXT;
        $book = new ExcelBook(null, null, $xlsx);
        $sheet = $book->addSheet('Dispatch');
        $n = count($values);
        foreach ($values as $i => $value) {
            check($sheet->write(1, $i + 1, $value, null, $dtype), 'write row');
            if ($i > 0) check($sheet->write($i + 1, 1, $value, null, $dtype), 'write col');
        }
        $expected = [];
        for ($i = 1; $i <= $n; $i++) $expected[] = $sheet->read(1, $i, read_formula: true);
        foreach (['readRow', 'readCol', 'readSparseRow', 'readSparseCol'] as $method) {
            $actual = $sheet->$method(1, 1, $n, true);
            // Sparse methods omit genuinely empty cells; explicit text
            // cells (including empty-string text) follow single read values.
            if (str_contains($method, 'Sparse')) {
                foreach ($actual as $key => $value) check($value === $expected[$key - 1], $method);
                foreach ($expected as $i => $value) {
                    if ($value !== '') check(array_key_exists($i + 1, $actual), 'missing sparse cell');
                }
            } else {
                check($actual === $expected, $method);
            }
        }
        $range = $sheet->readRange(1, 1, 1, $n, true);
        check($range === [$expected], 'range');
        if ($index === 0) {
            $range[0][2][0] = 'X';
            check($range[0][0] === 'READY' && $sheet->read(1, 3) === 'READY', 'independent edits');
        }
        if ($formula) {
            $cached = [];
            for ($i = 1; $i <= $n; ++$i) $cached[] = $sheet->read(1, $i, read_formula: false);
            check($sheet->readRow(1, 1, $n, false) === $cached, 'cached formula values');
        }
    }
}
echo "All bulk readers OK\n";

function peak(array $values, bool $xlsx, bool $formula = false): int {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Shipments');
    $expected = [];
    for ($i = 0; $i < 220; ++$i) $expected[] = $values[$i % count($values)];
    check($sheet->writeCol(1, $expected, 1, null, $formula ? ExcelFormat::AS_FORMULA : ExcelFormat::AS_TEXT), 'write col');
    if ($formula) {
        // Use another trial workbook to obtain exact LibXL formula spelling.
        $copy = new ExcelBook(null, null, $xlsx);
        check($copy->load($book->save()), 'load copy');
        $other = $copy->getSheet(0);
        for ($i = 1; $i <= 220; ++$i) $expected[$i - 1] = $other->read($i, 1);
        unset($copy, $other);
    }
    if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
    $start = memory_get_usage();
    $actual = $sheet->readCol(1, 1, 220, $formula);
    $peak = memory_get_peak_usage() - $start;
    check($actual === $expected, 'column values');
    return $peak;
}

foreach ([false, true] as $xlsx) {
    // These are actual differently sized shipment status names sharing buckets.
    $statuses = explode(' ', 'out_for_delivery delivery_failed delivery_attempted warehouse processing awaiting_pickup in_transit delivered return_to_sender return_received label_created pending lost exception cancelled on_hold ready_for_pickup customs_hold customs_cleared dispatched received shipped');
    $pair = peak(['delivery_failed', 'in_transit'], $xlsx);
    $hot = peak(['out_for_delivery', 'awaiting_pickup', 'out_for_delivery', 'cancelled'], $xlsx);
    $triple = peak(['out_for_delivery', 'awaiting_pickup', 'cancelled'], $xlsx);
    $many = peak($statuses, $xlsx);
    $unique = peak(array_map(static fn($i) => sprintf('ORDER-%08d', $i), range(1, 220)), $xlsx);
    $formula = peak(['1+2+3', '1-2+3'], $xlsx, true);
    $uniqueFormula = peak(array_map(static fn($i) => '1+' . $i, range(1, 220)), $xlsx, true);
    if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
        && getenv('USE_ZEND_ALLOC') !== '0') {
        check($pair * 4 < $unique * 3, 'second slot did not reuse colliding pair');
        check($hot * 5 < $triple * 4, 'second hit did not promote the hot status');
        check($many * 4 < $unique * 3, 'mixed recurring status reuse');
        check($formula * 4 < $uniqueFormula * 3, 'formula source reuse');
    }
}
echo "Colliding statuses and formula sources OK\n";
?>
--EXPECT--
All bulk readers OK
Colliding statuses and formula sources OK
