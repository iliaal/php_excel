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
$values = [$a, $a, $short, $a, $b, $a, $a, $threshold, $threshold];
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
?>
--EXPECT--
XLS OK
XLSX OK
