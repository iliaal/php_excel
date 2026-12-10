--TEST--
Bulk writes reuse validation for repeated strings without weakening atomic rejection
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Inventory');
    $note = str_repeat('検品済み。在庫を棚へ移動。 ', 12);
    $values = [$note, '', $note, 'another note', $note];
    if (!$sheet->writeRow(1, $values, 1, null, ExcelFormat::AS_TEXT)
        || !$sheet->writeCol(0, $values, 2, null, ExcelFormat::AS_TEXT)
        || $sheet->readRow(1, 1, 5, false) !== $values
        || $sheet->readCol(0, 2, 6, false) !== $values) {
        throw new RuntimeException('Repeated text did not round trip');
    }

    $warnings = [];
    set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
        $warnings[] = [$level, $message];
        return true;
    });
    try {
        $bad = [$note, $note, "other\0text"];
        $row = $sheet->writeRow(10, $bad, 1, null, ExcelFormat::AS_TEXT);
        $col = $sheet->writeCol(8, $bad, 10, null, ExcelFormat::AS_TEXT);
    } finally {
        restore_error_handler();
    }
    if ($row !== false || $col !== false || $warnings !== [
        [E_WARNING, 'ExcelSheet::writeRow(): writeRow: value for column 3 cannot be written: string must not contain NUL bytes; no cells were modified'],
        [E_WARNING, 'ExcelSheet::writeCol(): writeCol: value for row 12 cannot be written: string must not contain NUL bytes; no cells were modified'],
    ] || $sheet->read(10, 1) !== '' || $sheet->read(10, 8) !== '') {
        throw new RuntimeException('Failed write did not preserve the sheet and diagnostics');
    }
}
echo "OK\n";
?>
--EXPECT--
OK
