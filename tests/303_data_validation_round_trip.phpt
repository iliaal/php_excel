--TEST--
Sheet::dataValidationSize counts a validation before and after an xlsx round trip
--EXTENSIONS--
excel
--SKIPIF--
<?php if (hexdec((new ExcelBook())->getLibXlVersion()) < 0x05030100) print "skip libxl < 5.3.1"; ?>
--FILE--
<?php
$book = new ExcelBook(null, null, true);
$sheet = $book->addSheet("Rules");
var_dump($sheet->dataValidationSize());
var_dump($sheet->addDataValidation(
    ExcelSheet::VALIDATION_TYPE_WHOLE, ExcelSheet::VALIDATION_OP_BETWEEN,
    2, 5, 1, 1, "10", "100"
));
var_dump($sheet->dataValidationSize());

$copy = new ExcelBook(null, null, true);
var_dump($copy->load($book->save()));
$loaded = $copy->getSheet(0);
var_dump($loaded->dataValidationSize());
$rule = $loaded->dataValidation(0);
var_dump($rule['value1'], $rule['value2']);
?>
--EXPECT--
int(0)
bool(true)
int(1)
bool(true)
int(1)
string(2) "10"
string(3) "100"
