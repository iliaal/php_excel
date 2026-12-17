--TEST--
Read ISO 8601 dates from Strict XLSX in single-cell, dense, and sparse readers
--EXTENSIONS--
excel
--INI--
date.timezone=UTC
--FILE--
<?php
// Synthetic Strict OOXML: A2/A3 use t="d" with July/January ISO dates,
// B2 is a regular number (42.25), and B3 is absent. No date number format.
$book = new ExcelBook(null, null, true);
var_dump($book->load(file_get_contents(__DIR__ . '/strict-dates.xlsx')));
$sheet = $book->getSheet(0);
$summer = strtotime('2026-07-15 12:30:00');
$winter = strtotime('2026-01-15 09:15:00');

var_dump($sheet->cellType(1, 0) === ExcelSheet::CELLTYPE_STRICTDATE);
var_dump($sheet->isDate(1, 0), $sheet->isDate(1, 1));
var_dump($sheet->read(1, 0) === $summer, $sheet->read(1, 1) === 42.25);
var_dump($sheet->readRow(1, 0, 1) === [$summer, 42.25]);
var_dump($sheet->readCol(0, 1, 2) === [$summer, $winter]);
var_dump($sheet->readRange(1, 2, 0, 1, false) === [[$summer, 42.25], [$winter, '']]);
var_dump($sheet->readSparseRow(2, 0, 1) === [0 => $winter]);
var_dump($sheet->readSparseCol(0, 1, 2) === [1 => $summer, 2 => $winter]);
?>
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(false)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
