--TEST--
Reads with and without format output agree on empty and error cells
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Formats');
    $textFormat = $book->addFormat();
    $textFormat->numberFormat(ExcelFormat::NUMFORMAT_TEXT);
    $sheet->writeError(1, 1, ExcelSheet::ERRORTYPE_DIV_0, $textFormat);
    $sheet->write(1, 2, 'ok');
    $sheet->write(2, 0, 7);
    $empty = $err = null;
    $value0 = $sheet->read(1, 0, $empty, false);
    $value1 = $sheet->read(1, 1, $err, false);
    echo $xlsx ? "XLSX\n" : "XLS\n";
    foreach ([
        $sheet->cellType(1, 0) === ExcelSheet::CELLTYPE_EMPTY,
        $sheet->cellType(1, 1) === ExcelSheet::CELLTYPE_ERROR,
        $value0 === '',
        $value1 === ExcelSheet::ERRORTYPE_DIV_0,
        $sheet->read(1, 0) === $value0,
        $sheet->read(1, 1) === $value1,
        $sheet->read(1, 2) === 'ok',
        $sheet->read(2, 0) === 7.0,
        $empty instanceof ExcelFormat && $empty->numberFormat() === ExcelFormat::NUMFORMAT_GENERAL,
        $err instanceof ExcelFormat && $err->numberFormat() === ExcelFormat::NUMFORMAT_TEXT,
        $sheet->readRow(1, 0, 2, false) === ['', $value1, 'ok'],
        $sheet->readCol(1, 1, 2, false) === [$value1, ''],
        $sheet->readRange(1, 2, 0, 2, false) === [['', $value1, 'ok'], [7.0, '', '']],
        $sheet->readSparseRow(1, 0, 2, false) === [1 => $value1, 2 => 'ok'],
        $sheet->readSparseCol(1, 1, 2, false) === [1 => $value1],
    ] as $i => $ok) {
        if (!$ok) throw new RuntimeException("Unexpected result at check $i");
    }
    echo "values and formats preserved\n";
}
?>
--EXPECT--
XLS
values and formats preserved
XLSX
values and formats preserved
