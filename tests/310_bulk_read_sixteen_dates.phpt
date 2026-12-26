--TEST--
Bulk date reads preserve repeated and evicted serials across a sixteen-entry ring
--EXTENSIONS--
excel
--FILE--
<?php
$days = [];
for ($i = 1; $i <= 17; $i++) {
    $days[] = sprintf('2026-03-%02d 08:15:%02d', $i, $i);
}
$entries = [...array_slice($days, 0, 16), $days[0], 'SKU',
    $days[16], $days[0], $days[1], $days[15], $days[16], null, $days[2]];
foreach ([false, true] as $xlsx) {
    foreach (['readRow', 'readCol', 'readSparseRow', 'readSparseCol', 'readRange'] as $method) {
        date_default_timezone_set('UTC');
        $book = new ExcelBook(null, null, $xlsx);
        $book->setDate1904($xlsx);
        $format = $book->addFormat();
        $sheet = $book->addSheet('Two-week rota');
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
            if ($method === 'readRange') {
                $actual = $sheet->readRange(1, 1, 1, $last)[0];
            } else {
                $actual = $sheet->$method(1, 1, $last);
            }
            if (array_values($actual) !== $expected ||
                (str_contains($method, 'Sparse') && array_keys($actual) !== range(1, $last))) {
                throw new RuntimeException("wrong $method in $zone");
            }
        }
        unset($sheet, $book);
    }
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}
?>
--EXPECT--
XLS OK
XLSX OK
