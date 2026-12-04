--TEST--
ExcelFont::size() and ExcelBook::setDefaultFont() keep fractional point sizes (libxl 5.3.0+)
--EXTENSIONS--
excel
--SKIPIF--
<?php if (hexdec((new ExcelBook())->getLibXlVersion()) < 0x05030000) print "skip libxl < 5.3.0"; ?>
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $tag = $xlsx ? "xlsx" : "xls";
    $book = new ExcelBook(null, null, $xlsx);
    $font = $book->addFont();
    echo "$tag size(10.5): "; var_dump($font->size(10.5));
    echo "$tag size(int 12): "; var_dump($font->size(12));
    echo "$tag size(NAN): "; var_dump(@$font->size(NAN));
    echo "$tag size(INF): "; var_dump(@$font->size(INF));
    echo "$tag size(0.5): "; var_dump(@$font->size(0.5));
    echo "$tag size(409.5): "; var_dump(@$font->size(409.5));
    echo "$tag size(409): "; var_dump($font->size(409));
    $font->size(12);
    echo "$tag unchanged: "; var_dump($font->size());

    $book->setDefaultFont("Arial", 11.5);
    echo "$tag default: "; var_dump($book->getDefaultFont()["font_size"]);
    echo "$tag default(-1.5): "; var_dump(@$book->setDefaultFont("Arial", -1.5));

    $font->size(9.5);
    $format = $book->addFormat();
    $format->setFont($font);
    $sheet = $book->addSheet("S");
    $sheet->write(1, 1, "x", $format);
    $copy = new ExcelBook(null, null, $xlsx);
    var_dump($copy->load($book->save()));
    $read = $copy->getSheet(0)->cellFormat(1, 1)->getFont()->size();
    echo "$tag reloaded: "; var_dump($read);
}
?>
--EXPECT--
xls size(10.5): float(10.5)
xls size(int 12): float(12)
xls size(NAN): bool(false)
xls size(INF): bool(false)
xls size(0.5): bool(false)
xls size(409.5): bool(false)
xls size(409): float(409)
xls unchanged: float(12)
xls default: float(11.5)
xls default(-1.5): bool(false)
bool(true)
xls reloaded: float(9.5)
xlsx size(10.5): float(10.5)
xlsx size(int 12): float(12)
xlsx size(NAN): bool(false)
xlsx size(INF): bool(false)
xlsx size(0.5): bool(false)
xlsx size(409.5): bool(false)
xlsx size(409): float(409)
xlsx unchanged: float(12)
xlsx default: float(11.5)
xlsx default(-1.5): bool(false)
bool(true)
xlsx reloaded: float(9.5)
