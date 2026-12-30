--TEST--
Bulk write axes preserve named coordinates, warnings and native failure positions
--EXTENSIONS--
excel
--FILE--
<?php
function check($ok, string $label): void {
    if (!$ok) echo "FAIL: $label\n";
}
$warnings = [];
set_error_handler(function ($errno, $message) use (&$warnings) {
    $warnings[] = $message;
    return true;
});
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet("Axis");
    $fmt = $book->addFormat();
    $fmt->numberFormat(ExcelFormat::NUMFORMAT_TEXT);
    $v = "007";
    check($sheet->writeRow(start_column: 4, data: [7 => &$v, 'x' => '=1+2'], row: 3,
        data_type: ExcelFormat::AS_TEXT, format: $fmt), "named row");
    check($sheet->writeCol(start_row: 6, data: [7 => &$v, 'x' => '=1+2'], column: 2,
        data_type: ExcelFormat::AS_TEXT, format: $fmt), "named column");
    check($sheet->readRow(3, 4, 5) === ['007', '=1+2'], "row values");
    check($sheet->readCol(2, 6, 7) === ['007', '=1+2'], "column values");
    check($sheet->cellFormat(3, 4)->numberFormat() === ExcelFormat::NUMFORMAT_TEXT, "row format");
    check($sheet->cellFormat(6, 2)->numberFormat() === ExcelFormat::NUMFORMAT_TEXT, "column format");

    $warnings = [];
    check(!$sheet->writeRow(3, ['changed', "bad\0value"], 4), "row refusal");
    check(!$sheet->writeCol(2, ['changed', NAN], 6), "column refusal");
    check($sheet->readRow(3, 4, 5) === ['007', '=1+2'], "row unchanged");
    check($sheet->readCol(2, 6, 7) === ['007', '=1+2'], "column unchanged");
    check($warnings === [
        "ExcelSheet::writeRow(): writeRow: value for column 5 cannot be written: string must not contain NUL bytes; no cells were modified",
        "ExcelSheet::writeCol(): writeCol: value for row 7 cannot be written: number is not finite (NAN/INF); no cells were modified",
    ], "preflight diagnostics");

    $maxRow = $xlsx ? 1048575 : 65535;
    $maxCol = $xlsx ? 16383 : 255;
    $warnings = [];
    check(!$sheet->writeRow(3, ['a', 'b'], $maxCol), "column overflow");
    check(!$sheet->writeCol(2, ['a', 'b'], $maxRow), "row overflow");
    check(!$sheet->writeRow(3, [], PHP_INT_MIN), "invalid column even empty");
    check(!$sheet->writeCol(2, [], PHP_INT_MAX), "invalid row even empty");
    check($warnings === [
        "ExcelSheet::writeRow(): writeRow would overflow column range: start=$maxCol, count=2",
        "ExcelSheet::writeCol(): writeCol would overflow row range: start=$maxRow, count=2",
        "ExcelSheet::writeRow(): Invalid coordinates: row=3, column=" . PHP_INT_MIN,
        "ExcelSheet::writeCol(): Invalid coordinates: row=" . PHP_INT_MAX . ", column=2",
    ], "axis limit diagnostics");
    check($sheet->writeRow(3, [], $maxCol), "empty valid row");
    check($sheet->writeCol(2, [], $maxRow), "empty valid column");

    // Exhaust the native style table, so a late date commit fails after a
    // leading null but still reports the actual failing coordinate.
    $exhausted = false;
    for ($i = 0; $i < 70000; $i++) {
        if ($book->addFormat() === false) { $exhausted = true; break; }
    }
    check($exhausted, "native format limit");
    $warnings = [];
    check(!$sheet->writeRow(8, [null, 1700000000], 10, null, ExcelFormat::AS_DATE), "native row failure");
    check(!$sheet->writeCol(9, [null, 1700000000], 11, null, ExcelFormat::AS_DATE), "native column failure");
    check(count($warnings) === 2
        && str_starts_with($warnings[0], "ExcelSheet::writeRow(): Failed to write cell in row 8, column 11 with error '")
        && str_starts_with($warnings[1], "ExcelSheet::writeCol(): Failed to write cell in row 12, column 9 with error '"), "native failure coordinates");
    unset($sheet, $fmt, $book);
}
restore_error_handler();
echo "OK\n";
?>
--EXPECT--
OK
