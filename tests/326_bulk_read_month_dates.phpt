--TEST--
Bulk date reads keep a month of date serials and preserve evictions
--EXTENSIONS--
excel
--FILE--
<?php
date_default_timezone_set('UTC');
$start = new DateTimeImmutable('2026-03-01 08:15:00');
$dates = [];
for ($i = 0; $i < 33; ++$i) {
    $dates[] = $start->modify("+$i days")->modify("+$i seconds")->format('Y-m-d H:i:s');
}
$entries = [...array_slice($dates, 0, 32), $dates[0], 'SKU', $dates[16], null,
    $dates[31], $dates[32], $dates[0], $dates[1], $dates[31], $dates[32], $dates[2]];
foreach ([false, true] as $xlsx) {
    foreach ([false, true] as $date1904) {
        foreach (['readRow', 'readCol', 'readSparseRow', 'readSparseCol', 'readRange'] as $method) {
            date_default_timezone_set('UTC');
            $book = new ExcelBook(null, null, $xlsx);
            $book->setDate1904($date1904);
            $sheet = $book->addSheet('March dispatch appointments');
            $format = $book->addFormat();
            $vertical = str_ends_with($method, 'Col');
            foreach ($entries as $i => $entry) {
                $date = is_string($entry) && $entry !== 'SKU';
                $row = $vertical ? $i + 1 : 1;
                $col = $vertical ? 1 : $i + 1;
                if (!$sheet->write($row, $col, $date ? strtotime($entry) : $entry,
                    $entry === null ? $format : null, $date ? ExcelFormat::AS_DATE : -1)) {
                    throw new RuntimeException("write $method $i failed");
                }
            }
            foreach (['UTC', 'America/Toronto'] as $zone) {
                date_default_timezone_set($zone);
                $expected = array_map(static fn($value) => $value === null || $value === 'SKU'
                    ? $value : strtotime($value), $entries);
                $last = count($expected);
                $actual = $method === 'readRange'
                    ? $sheet->readRange(1, 1, 1, $last)[0]
                    : $sheet->$method(1, 1, $last);
                if (array_values($actual) !== $expected ||
                    (str_contains($method, 'Sparse') && array_keys($actual) !== range(1, $last))) {
                    throw new RuntimeException("wrong $method in $zone");
                }
            }
            unset($sheet, $book);
        }
        echo ($xlsx ? 'XLSX' : 'XLS'), ' ', ($date1904 ? '1904' : '1900'), " OK\n";
    }
}
?>
--EXPECT--
XLS 1900 OK
XLS 1904 OK
XLSX 1900 OK
XLSX 1904 OK
