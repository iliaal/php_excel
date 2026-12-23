--TEST--
Bulk date writes preserve seven, eight and nine distinct timestamp cycles
--EXTENSIONS--
excel
--INI--
date.timezone=America/Toronto
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    foreach ([false, true] as $date1904) {
        $dates = [0];
        for ($i = 1; $i <= 8; ++$i) {
            $dates[] = 1706966048 + $i * 86461;
        }
        foreach ([7, 8, 9] as $distinct) {
            // Stay under the trial limit for each workbook.
            $book = new ExcelBook(null, null, $xlsx);
            $book->setDate1904($date1904);
            $sheet = $book->addSheet('Shift assignments');
            $format = $book->addFormat();
            $values = [];
            for ($i = 0; $i < 27; ++$i) {
                $date = $dates[$i % $distinct];
                $values[] = $i % 2 ? $date + 0.75 : $date;
            }
            $values[] = null;
            $values[] = $dates[0];
            $expected = array_map(static fn($v) => $v === null ? null : $book->packDate((int)$v), $values);
            $row = $sheet->writeRow(2, $values, 2, $format, ExcelFormat::AS_DATE);
            $col = $sheet->writeCol(1, $values, 2, $format, ExcelFormat::AS_DATE);
            if (!$row || !$col
                || $sheet->readRow(2, 2, 30, false) !== $expected
                || $sheet->readCol(1, 2, 30, false) !== $expected) {
                throw new RuntimeException("timestamp mismatch: $distinct");
            }
        }
        $rowBefore = $colBefore = $expected;
        $bad = [...$dates, -3000000000.0]; // Before either Excel epoch, including 32-bit PHP.
        set_error_handler(static fn() => true);
        $rowOk = $sheet->writeRow(2, $bad, 2, $format, ExcelFormat::AS_DATE);
        $colOk = $sheet->writeCol(1, $bad, 2, $format, ExcelFormat::AS_DATE);
        restore_error_handler();
        var_dump($rowOk === false && $colOk === false
            && $rowBefore === $sheet->readRow(2, 2, 30, false)
            && $colBefore === $sheet->readCol(1, 2, 30, false));
        echo ($xlsx ? 'XLSX' : 'XLS'), ' ', ($date1904 ? '1904' : '1900'), " OK\n";
    }
}
?>
--EXPECT--
bool(true)
XLS 1900 OK
bool(true)
XLS 1904 OK
bool(true)
XLSX 1900 OK
bool(true)
XLSX 1904 OK
