--TEST--
Bulk writes preserve interleaved timestamps, date systems and preflight rejection
--EXTENSIONS--
excel
--INI--
date.timezone=UTC
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    foreach ([false, true] as $date1904) {
        $book = new ExcelBook(null, null, $xlsx);
        $book->setDate1904($date1904);
        $sheet = $book->addSheet('Work orders');
        $format = $book->addFormat(); // Compare stored serials, not the date reader.
        $a = gmmktime(9, 14, 8, 2, 3, 2024);
        $b = gmmktime(22, 4, 57, 6, 17, 2024);
        $c = gmmktime(1, 49, 17, 10, 21, 2024);
        $values = [0, $a, $b, $c, null, $a + 0.75, $b, $c, $a, $c, $b];
        $want = array_map(
            static fn($v) => $v === null ? null : $book->packDate((int)$v),
            $values
        );
        $row = fn($v) => $sheet->writeRow(2, $v, 2, $format, ExcelFormat::AS_DATE);
        $col = fn($v) => $sheet->writeCol(14, $v, 2, $format, ExcelFormat::AS_DATE);
        // An empty cache must not confuse the Unix epoch with serial zero.
        if (!$row([0]) || !$col([0])
            || $sheet->read(2, 2) !== $want[0] || $sheet->read(2, 14) !== $want[0]) {
            throw new RuntimeException('Epoch serial changed');
        }
        // An unused third entry must not match zero after one real miss.
        if (!$row([$a, 0]) || !$col([$a, 0])
            || $sheet->read(2, 3) !== $want[0] || $sheet->read(3, 14) !== $want[0]) {
            throw new RuntimeException('Unused date cache entry matched the epoch');
        }
        $rowOut = fn() => $sheet->readRow(2, 2, 12);
        $colOut = fn() => $sheet->readCol(14, 2, 12);
        if (!$row($values) || !$col($values) || $rowOut() !== $want || $colOut() !== $want) {
            throw new RuntimeException('Interleaved serials changed');
        }

        // January 1, 1904 is valid in 1900 mode but unavailable as a date in 1904 mode.
        $boundary = gmmktime(0, 0, 0, 1, 1, 1904);
        if ($date1904) {
            set_error_handler(static function ($level, $message) { echo "$message\n"; });
            var_dump($row([$a, $b, $c, $a, $boundary]), $col([$a, $b, $c, $a, $boundary]));
            restore_error_handler();
            var_dump($rowOut() === $want && $colOut() === $want);
        } else {
            var_dump($book->packDate($boundary) !== false);
        }
        echo ($xlsx ? 'XLSX' : 'XLS'), ' ', ($date1904 ? '1904' : '1900'), " OK\n";
    }
}
?>
--EXPECT--
bool(true)
XLS 1900 OK
ExcelSheet::writeRow(): writeRow: value for column 6 cannot be written: timestamp is outside the range Excel can store as a date; no cells were modified
ExcelSheet::writeCol(): writeCol: value for row 6 cannot be written: timestamp is outside the range Excel can store as a date; no cells were modified
bool(false)
bool(false)
bool(true)
XLS 1904 OK
bool(true)
XLSX 1900 OK
ExcelSheet::writeRow(): writeRow: value for column 6 cannot be written: timestamp is outside the range Excel can store as a date; no cells were modified
ExcelSheet::writeCol(): writeCol: value for row 6 cannot be written: timestamp is outside the range Excel can store as a date; no cells were modified
bool(false)
bool(false)
bool(true)
XLSX 1904 OK
