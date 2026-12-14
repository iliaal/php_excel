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
    $other = str_repeat('入荷確認。在庫を帳簿へ記録。 ', 12);
    $values = [$note, $other, $note, $other, '', $note, $other];
    if (!$sheet->writeRow(1, $values, 1, null, ExcelFormat::AS_TEXT)
        || !$sheet->writeCol(0, $values, 2, null, ExcelFormat::AS_TEXT)
        || $sheet->readRow(1, 1, count($values), false) !== $values
        || $sheet->readCol(0, 2, count($values) + 1, false) !== $values) {
        throw new RuntimeException('Repeated text did not round trip');
    }

    foreach ([
        [[$note, $note, "other\0text"], 'string must not contain NUL bytes'],
        [[$note, $other, $note, $other, substr($note, 0, -1) . "\xC3"], 'string contains invalid UTF-8'],
    ] as [$bad, $reason]) {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = [$level, $message];
            return true;
        });
        try {
            $row = $sheet->writeRow(10, $bad, 1, null, ExcelFormat::AS_TEXT);
            $col = $sheet->writeCol(8, $bad, 10, null, ExcelFormat::AS_TEXT);
        } finally {
            restore_error_handler();
        }
        $offset = count($bad) - 1;
        $badCol = 1 + $offset;
        $badRow = 10 + $offset;
        if ($row !== false || $col !== false || $warnings !== [
            [E_WARNING, "ExcelSheet::writeRow(): writeRow: value for column $badCol cannot be written: $reason; no cells were modified"],
            [E_WARNING, "ExcelSheet::writeCol(): writeCol: value for row $badRow cannot be written: $reason; no cells were modified"],
        ] || $sheet->read(10, 1) !== '' || $sheet->read(10, 8) !== '') {
            throw new RuntimeException('Failed write did not preserve the sheet and diagnostics');
        }
    }
}
echo "OK\n";
?>
--EXPECT--
OK
