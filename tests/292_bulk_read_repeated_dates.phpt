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
    $entries = [
        '2026-01-15 12:00:00', 'SKU', '2026-01-15 12:00:00',
        '2026-07-15 12:00:00', '2026-08-21 15:00:00',
        '2026-01-15 12:00:00', '2026-08-21 15:00:00', '2026-09-11 09:30:00',
        '2026-07-15 12:00:00', '2026-01-15 12:00:00', '2026-09-11 09:30:00',
    ];
    // A, B, C, A hits the third slot; D then evicts A, so the next A misses.
    $timestamps = static fn() => array_map(
        static fn(string $entry) => $entry === 'SKU' ? $entry : strtotime($entry),
        $entries
    );
    foreach ($timestamps() as $i => $value) {
        $index = $i + 1;
        $type = is_int($value) ? ExcelFormat::AS_DATE : -1;
        if (!$sheet->write(1, $index, $value, null, $type)
            || ($index > 1 && !$sheet->write($index, 1, $value, null, $type))) {
            throw new RuntimeException("Failed writing fixture cell $index");
        }
    }

    $check = static function (ExcelSheet $sheet, array $expected): void {
        $end = count($expected);
        $results = [
            $sheet->readRow(1, 1, $end),
            $sheet->readCol(1, 1, $end),
            $sheet->readSparseRow(1, 1, $end),
            $sheet->readSparseCol(1, 1, $end),
        ];
        foreach ($results as $i => $values) {
            if (array_values($values) !== $expected) {
                throw new RuntimeException("Wrong cell values in reader $i");
            }
            if (in_array($i, [2, 3], true) && array_keys($values) !== range(1, $end)) {
                throw new RuntimeException("Wrong sparse keys in reader $i");
            }
        }
        $matrix = [$expected];
        foreach (array_slice($expected, 1) as $value) {
            $matrix[] = [$value, ...array_fill(0, $end - 1, '')];
        }
        if ($sheet->readRange(1, $end, 1, $end) !== $matrix) {
            throw new RuntimeException('Wrong cell values in rectangular reader');
        }
    };

    $check($sheet, $timestamps());
    date_default_timezone_set('America/Toronto');
    $check($sheet, $timestamps());
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}
?>
--EXPECT--
XLS OK
XLSX OK
