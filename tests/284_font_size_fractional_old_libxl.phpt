--TEST--
Fractional font sizes are refused before libxl 5.3.0; whole sizes still work and read back as float
--EXTENSIONS--
excel
--SKIPIF--
<?php if (hexdec((new ExcelBook())->getLibXlVersion()) >= 0x05030000) print "skip libxl >= 5.3.0"; ?>
--FILE--
<?php
$book = new ExcelBook(null, null, true);
$font = $book->addFont();
var_dump($font->size(12));
var_dump($font->size(10.5));
var_dump($font->size());
var_dump($book->setDefaultFont("Arial", 11.5));
var_dump($book->setDefaultFont("Arial", 14.0));
var_dump($book->getDefaultFont()["font_size"]);
?>
--EXPECTF--
float(12)

Warning: ExcelFont::size(): Fractional font sizes require LibXL 5.3.0 or later in %s on line %d
bool(false)
float(12)

Warning: ExcelBook::setDefaultFont(): Fractional font sizes require LibXL 5.3.0 or later in %s on line %d
bool(false)
NULL
float(14)
