--TEST--
Bulk reads reuse only matching dates within the current read and timezone
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    date_default_timezone_set('UTC');
    $book = new ExcelBook(null, null, $xlsx);
    $book->setDate1904($xlsx);
    $sheet = $book->addSheet('Dated entries');
    $a = strtotime('2026-01-15 12:00:00');
    $b = strtotime('2026-07-15 12:00:00');

    // Exercise grouped and alternating dates, with a third serial to evict one.
    $c = strtotime('2026-08-21 15:00:00');
    foreach ([1 => $a, 2 => 'SKU', 3 => $a, 4 => $b, 5 => $a, 6 => $b, 7 => $c, 8 => $a] as $i => $value) {
        $type = is_int($value) ? ExcelFormat::AS_DATE : -1;
        $sheet->write(1, $i, $value, null, $type);
        if ($i > 1) {
            $sheet->write($i, 1, $value, null, $type);
        }
    }

    $check = static function (ExcelSheet $sheet, array $expected): void {
        $results = [
            $sheet->readRow(1, 1, 8),
            $sheet->readCol(1, 1, 8),
            $sheet->readSparseRow(1, 1, 8),
            $sheet->readSparseCol(1, 1, 8),
            $sheet->readRange(1, 8, 1, 8)[0],
        ];
        foreach ($results as $i => $values) {
            if (array_values($values) !== $expected) {
                throw new RuntimeException("Wrong cell values in reader $i");
            }
            if (in_array($i, [2, 3], true) && array_keys($values) !== range(1, 8)) {
                throw new RuntimeException("Wrong sparse keys in reader $i");
            }
        }
    };

    $check($sheet, [$a, 'SKU', $a, $b, $a, $b, $c, $a]);
    date_default_timezone_set('America/Toronto');
    $a = strtotime('2026-01-15 12:00:00');
    $b = strtotime('2026-07-15 12:00:00');
    $c = strtotime('2026-08-21 15:00:00');
    $check($sheet, [$a, 'SKU', $a, $b, $a, $b, $c, $a]);
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}
?>
--EXPECT--
XLS OK
XLSX OK
