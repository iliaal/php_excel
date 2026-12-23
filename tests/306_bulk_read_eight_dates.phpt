--TEST--
Bulk reads preserve dates with eight interleaved serials, eviction and timezone changes
--EXTENSIONS--
excel
--FILE--
<?php
$dates = [
    '2026-01-15 12:00:00', '2026-02-15 08:15:00', '2026-03-15 12:00:00',
    '2026-04-15 12:00:00', '2026-05-15 15:30:00', '2026-06-15 12:00:00',
    '2026-07-15 12:00:00', '2026-08-15 12:00:00', '2026-09-15 12:00:00',
];
// Eight distinct serials, oldest hit, then ninth miss and another hit on
// an original serial; include a non-date cell and a different time of day.
$entries = [...array_slice($dates, 0, 8), $dates[0], $dates[8], 'SKU',
    $dates[0], $dates[1], $dates[8], '2026-08-15 00:00:01', $dates[7]];
$expected = static fn() => array_map(
    static fn($s) => $s === 'SKU' ? $s : strtotime($s),
    $entries
);
foreach ([false, true] as $xlsx) {
    // Each reader gets a fresh workbook to stay within the trial read limit.
    foreach (['readRow', 'readCol', 'readSparseRow', 'readSparseCol', 'readRange'] as $method) {
        date_default_timezone_set('UTC');
        $book = new ExcelBook(null, null, $xlsx);
        $book->setDate1904($xlsx);
        $sheet = $book->addSheet('Dispatch schedule');
        foreach ($expected() as $i => $value) {
            $type = is_int($value) ? ExcelFormat::AS_DATE : ExcelFormat::AS_TEXT;
            $index = $i + 1;
            if (!$sheet->write(1, $index, $value, null, $type) ||
                ($index > 1 && !$sheet->write($index, 1, $value, null, $type))) {
                throw new RuntimeException("write failed: $index");
            }
        }
        foreach (['UTC', 'America/Toronto'] as $zone) {
            date_default_timezone_set($zone);
            $values = $expected();
            $end = count($values);
            if ($method === 'readRange') {
                if ($sheet->readRange(1, 1, 1, $end) !== [$values] ||
                    $sheet->readRange(1, $end, 1, 1) !== array_map(static fn($v) => [$v], $values)) {
                    throw new RuntimeException("wrong range values in $zone");
                }
            } else {
                $actual = $sheet->$method(1, 1, $end);
                if (array_values($actual) !== $values ||
                    (str_contains($method, 'Sparse') && array_keys($actual) !== range(1, $end))) {
                    throw new RuntimeException("wrong $method values in $zone");
                }
            }
            // Scalar calls also bypass the per-read cache.
            if ($sheet->read(1, 1) !== $values[0] || $sheet->read(1, 10) !== $values[9]) {
                throw new RuntimeException("wrong scalar values in $zone");
            }
        }
        $replacement = strtotime('2026-10-01 11:30:00');
        if (!$sheet->write(1, 1, $replacement, null, ExcelFormat::AS_DATE) ||
            $sheet->readRow(1, 1, 1) !== [$replacement]) {
            throw new RuntimeException('stale conversion after write');
        }
        unset($sheet, $book);
    }
    // Midnight serial zero is a valid conversion, not an uninitialized slot.
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Clock times');
    $format = $book->addFormat();
    $format->numberFormat(21); // Built-in h:mm:ss.
    foreach ([0.5, 0.0, 0.25, 0.0, 0.5] as $i => $serial) {
        if (!$sheet->write(1, $i + 1, $serial, $format)) {
            throw new RuntimeException('time-only write failed');
        }
    }
    if ($sheet->readRow(1, 1, 5) !== [43200, 0, 21600, 0, 43200]) {
        throw new RuntimeException('wrong time-only values');
    }
    unset($sheet, $book);
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}
?>
--EXPECT--
XLS OK
XLSX OK
