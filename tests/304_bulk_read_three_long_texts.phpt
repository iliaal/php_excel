--TEST--
Bulk reads reuse three interleaved long text or formula source strings
--EXTENSIONS--
excel
--FILE--
<?php
$first = 'Keep refrigerated until carrier collection; confirm seal code A at loading.';
$second = str_replace('code A', 'code B', $first);
$third = str_replace('code A', 'code C', $first);
$fourth = str_replace('code A', 'code D', $first);

foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Dispatch');
    // The fourth equally long string matches the prefix and suffix of the oldest
    // cache entry, but must not match its content. The longer note shares
    // the entire shorter prefix, including its last byte.
    $longer = $first . ' Signed.';
    $texts = [$longer, $second, $third, $first, $second, $third, $fourth, $first, $first, $first];
    $formulas = array_map(static fn($note) => 'IF($A$1>0,"' . $note . '","Hold")',
        [$first, $second, $third, $first, $fourth]);
    $values = $texts;
    foreach ($formulas as $formula) {
        $values[] = $formula;
    }
    $end = count($values);
    foreach ($values as $i => $value) {
        $type = $i < count($texts) ? ExcelFormat::AS_TEXT : ExcelFormat::AS_FORMULA;
        if (!$sheet->write(1, $i + 1, $value, null, $type)
            || ($i > 0 && !$sheet->write($i + 1, 1, $value, null, $type))) {
            throw new RuntimeException("write failed at $i");
        }
    }
    $expected = $texts;
    foreach ($formulas as $i => $formula) {
        $source = $sheet->read(1, count($texts) + $i + 1);
        if (!is_string($source) || strlen($source) < 32 || !str_contains($source, 'code ')) {
            throw new RuntimeException('formula source not available');
        }
        $expected[] = $source;
    }
    // Use separate row/column reads, not a square range that spends trial reads on empty cells.
    foreach (['readRow', 'readCol', 'readSparseRow', 'readSparseCol'] as $method) {
        $actual = $sheet->$method(1, 1, $end);
        if (array_values($actual) !== $expected
            || (str_contains($method, 'Sparse') && array_keys($actual) !== range(1, $end))) {
            throw new RuntimeException("incorrect $method values or indices");
        }
    }
    $range = $sheet->readRange(1, 1, 1, $end);
    if ($range !== [$expected]) {
        throw new RuntimeException('incorrect range');
    }
    $range[0][8][0] = 'X';
    $range[0][4][0] = 'X'; // Hit the oldest cached note.
    if ($range[0][9] !== $first || $range[0][1] !== $second
        || $sheet->read(1, 1) !== $longer || $sheet->read(1, 2) !== $second) {
        throw new RuntimeException('result strings are not independent');
    }
    if (!$sheet->write(1, 1, $fourth, null, ExcelFormat::AS_TEXT)
        || $sheet->readRow(1, 1, 2) !== [$fourth, $second]) {
        throw new RuntimeException('next read returned old text');
    }
    echo $xlsx ? "XLSX values OK\n" : "XLS values OK\n";
}

function dispatchPeak(array $notes, string $mode, bool $xlsx): int {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Dispatch');
    $expected = [];
    for ($row = 1; $row <= 40; ++$row) {
        $suffix = $mode === 'unique' ? sprintf(' %03d', $row) : ' 000';
        $a = $notes[0] . $suffix;
        $b = $notes[1] . $suffix;
        $c = ($mode === 'two' ? $notes[0] : $notes[2]) . $suffix;
        if (!$sheet->writeRow($row, [$row, $a, $b, $c, 23], 1)) {
            throw new RuntimeException("could not write row $row");
        }
        $expected[] = [(float) $row, $a, $b, $c, 23.0];
    }
    if (function_exists('memory_reset_peak_usage')) {
        memory_reset_peak_usage();
    }
    $start = memory_get_usage();
    $actual = $sheet->readRange(1, 40, 1, 5, false);
    $peak = memory_get_peak_usage() - $start;
    if ($actual !== $expected) {
        throw new RuntimeException('wrong dispatch values');
    }
    return $peak;
}

foreach ([false, true] as $xlsx) {
    $notes = [$first, $second, $third];
    $unique = dispatchPeak($notes, 'unique', $xlsx);
    $two = dispatchPeak($notes, 'two', $xlsx);
    $three = dispatchPeak($notes, 'three', $xlsx);
    if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
        && getenv('USE_ZEND_ALLOC') !== '0') {
        if ($three * 4 >= $unique * 3 || $two * 4 >= $unique * 3) {
            throw new RuntimeException('interleaved dispatch notes did not save at least 25% peak memory');
        }
    }
}
echo "Repeated notes OK\n";
?>
--EXPECT--
XLS values OK
XLSX values OK
Repeated notes OK
