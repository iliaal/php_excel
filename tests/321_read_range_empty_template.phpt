--TEST--
Dense range reuses empty templates with independently materialized nonempty rows
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    date_default_timezone_set('UTC');
    $book = new ExcelBook(null, null, $xlsx);
    $book->setDate1904($xlsx);
    $sheet = $book->addSheet('Dispatch');
    $fmt = $book->addFormat();
    $fmt->numberFormat(ExcelFormat::NUMFORMAT_TEXT);
    // Rows 2 and 5 are empty. The first non-empty cell of subsequent rows
    // can be the first, middle or last column; EMPTY is not BLANK.
    $sheet->write(3, 4, false);
    $sheet->write(3, 8, 'ready');
    $sheet->write(4, 9, 0);
    $sheet->write(6, 6, null, $fmt);
    $sheet->write(7, 4, '0', null, ExcelFormat::AS_TEXT);
    $sheet->write(8, 7, '1+1', null, ExcelFormat::AS_FORMULA);
    $sheet->writeError(9, 9, ExcelSheet::ERRORTYPE_DIV_0);
    $sheet->write(10, 8, 1771000000, null, ExcelFormat::AS_DATE);
    $sheet->write(11, 4, 'ready');
    $sheet->write(11, 9, -0.0);
    $sheet->write(13, 9, 'end');
    foreach ([false, true] as $formula) {
        foreach ([[2, 13, 4, 9], [2, 13, 6, 9], [2, 13, 9, 9], [3, 13, 4, 9]] as [$r1, $r2, $c1, $c2]) {
            $expect = [];
            for ($r = $r1; $r <= $r2; $r++) $expect[] = $sheet->readRow($r, $c1, $c2, $formula);
            $result = $sheet->readRange($r1, $r2, $c1, $c2, $formula);
            if (serialize($result) !== serialize($expect)) throw new RuntimeException('Template values differ');
            $result[0][0] = 'changed';
            $result[1][] = 'extra';
            if (serialize(array_slice($result, 2)) !== serialize(array_slice($expect, 2))) {
                throw new RuntimeException('Template row aliased another row');
            }
        }
    }
    $sheet->write(2, 4, 'new');
    if ($sheet->readRange(2, 2, 4, 5) !== [['new', '']]) throw new RuntimeException('Stale template');
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}
?>
--EXPECT--
XLS OK
XLSX OK
