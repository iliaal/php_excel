--TEST--
Excel bulk numeric text preflight and commit preserve parsed scientific notation
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    foreach (['writeRow' => 'readRow', 'writeCol' => 'readCol'] as $write => $read) {
        $book = new ExcelBook(null, null, $xlsx);
        $sheet = $book->addSheet('Calibration');
        $dtype = ExcelFormat::AS_NUMERIC_STRING;

        // Independent string objects, including same-length distinct values.
        $values = $expected = [];
        for ($i = 0; $i < 12; $i++) {
            $values[] = sprintf('%d.25e-2', 100 + $i % 2);
            $expected[] = $i % 2 ? 1.0125 : 1.0025;
        }
        array_push($values, '100.25e-2x', '100.25e-2', '100.25e-2x',
            "'100.25e-2", '123', '1.25E2', '100.25e-2');
        array_push($expected, '100.25e-2x', 1.0025, '100.25e-2x',
            '100.25e-2', 123.0, 125.0, 1.0025);

        if (!$sheet->$write(1, $values, 1, null, $dtype)
            || $sheet->$read(1, 1, count($values), false) !== $expected) {
            throw new RuntimeException('Unexpected numeric text values');
        }
        // A second call with new values must not reuse the prior call's parses.
        $next = ['101.25e-2', '100.25e-2', '101.25e-2', '100.25e-2'];
        if (!$sheet->$write(1, $next, 1, null, $dtype)
            || $sheet->$read(1, 1, 4, false) !== [1.0125, 1.0025, 1.0125, 1.0025]) {
            throw new RuntimeException('Unexpected second write');
        }
        // The ordinary scalar and explicit text paths remain unchanged.
        if (!$sheet->write(3, 3, '100.25e-2', null, $dtype)
            || $sheet->read(3, 3) !== 1.0025
            || !$sheet->$write(2, $next, 1, null, ExcelFormat::AS_TEXT)
            || $sheet->$read(2, 1, 4, false) !== $next) {
            throw new RuntimeException('Unexpected scalar/text values');
        }
        echo $write, $xlsx ? ' XLSX' : ' XLS', "\n";
    }
}
?>
--EXPECT--
writeRow XLS
writeCol XLS
writeRow XLSX
writeCol XLSX
