--TEST--
Bulk text reads share identical long cells without changing values or aliasing PHP writes
--EXTENSIONS--
excel
--FILE--
<?php
$a = str_repeat('Café crème, garder au sec. ', 6) . 'A';
$b = substr($a, 0, -1) . 'B'; // Same byte length and prefix, different last byte.
$short = str_repeat('s', 31);
$threshold = str_repeat('é', 16); // Exactly 32 bytes.
$c = 'Z' . substr($a, 1); // Same length and last byte, different prefix.
$values = [$a, $a, $short, $a, $b, $a, $b, $c, $b, $a, $threshold, $threshold];
$end = count($values);

foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Inventory');
    foreach ($values as $i => $value) {
        if (!$sheet->write(1, $i + 1, $value, null, ExcelFormat::AS_TEXT)
            || ($i > 0 && !$sheet->write($i + 1, 1, $value, null, ExcelFormat::AS_TEXT))) {
            throw new RuntimeException("write failed at $i");
        }
    }

    $range = $sheet->readRange(1, $end, 1, $end);
    $results = [
        $sheet->readRow(1, 1, $end),
        $sheet->readCol(1, 1, $end),
        $sheet->readSparseRow(1, 1, $end),
        $sheet->readSparseCol(1, 1, $end),
        $range[0],
        array_column($range, 0),
    ];
    foreach ($results as $index => $result) {
        if (array_values($result) !== $values
            || (($index === 2 || $index === 3) && array_keys($result) !== range(1, $end))) {
            throw new RuntimeException("incorrect text in bulk reader $index");
        }
    }

    // Copy-on-write must keep another result cell, and other rows, unchanged.
    $range[0][0][0] = 'X';
    if ($range[0][1] !== $a || $range[1][0] !== $a) {
        throw new RuntimeException('result cells share a PHP reference');
    }
    $sheet->write(1, 1, $b, null, ExcelFormat::AS_TEXT);
    $expected = $values;
    $expected[0] = $b;
    if ($sheet->readRow(1, 1, $end) !== $expected || $sheet->read(1, 1) !== $b) {
        throw new RuntimeException('book edit is not visible on the next read');
    }
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}

function readInventory(bool $unique): int {
    $book = new ExcelBook(null, null, true);
    $sheet = $book->addSheet('Inventory');
    $notes = [
        str_repeat('Café crème, garder au sec. ', 11) . 'A',
        str_repeat('Café crème, garder au sec. ', 11) . 'B',
    ];
    $expected = [];
    for ($row = 1; $row <= 48; $row++) {
        $first = $notes[0] . ($unique ? sprintf('%02d', $row) : '00');
        $second = $notes[1] . ($unique ? sprintf('%02d', $row) : '00');
        if (!$sheet->write($row, 1, $row)
            || !$sheet->write($row, 2, $first, null, ExcelFormat::AS_TEXT)
            || !$sheet->write($row, 3, 23)
            || !$sheet->write($row, 4, $second, null, ExcelFormat::AS_TEXT)) {
            throw new RuntimeException("write failed at row $row");
        }
        $expected[] = [(float) $row, $first, 23.0, $second];
    }

    if (function_exists('memory_reset_peak_usage')) {
        memory_reset_peak_usage();
    }
    $start = memory_get_usage();
    $actual = $sheet->readRange(1, 48, 1, 4, false);
    $peak = memory_get_peak_usage() - $start;
    if ($actual !== $expected) {
        throw new RuntimeException('mixed inventory range is incorrect');
    }

    return $peak;
}

$unique = readInventory(true);
$interleaved = readInventory(false);
if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
    && getenv('USE_ZEND_ALLOC') !== '0' && $interleaved * 2 >= $unique) {
    throw new RuntimeException('alternating long text did not use less than half the peak memory of unique text');
}
echo "interleaved inventory OK\n";
?>
--EXPECT--
XLS OK
XLSX OK
interleaved inventory OK
