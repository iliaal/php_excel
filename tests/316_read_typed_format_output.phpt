--TEST--
ExcelSheet::read respects typed properties used for its format output
--EXTENSIONS--
excel
--FILE--
<?php
class Output {
    public int $number = 42;
    public ?ExcelFormat $nullable = null;
    public ExcelFormat $required;
}
$book = new ExcelBook(null, null, true);
$sheet = $book->addSheet('S');
$date = $book->addFormat();
$date->numberFormat(ExcelFormat::NUMFORMAT_DATE);
$sheet->write(1, 0, 'value');
$sheet->write(2, 0, 1e20, $date);
$out = new Output();
$alias =& $out->number;
try {
    $sheet->read(1, 0, $alias);
    echo "incompatible output accepted\n";
} catch (TypeError $e) {
    echo "incompatible output rejected\n";
}
var_dump($out->number, $alias);
var_dump($sheet->read(1, 0, $out->nullable));
var_dump($out->nullable instanceof ExcelFormat);
$out->required = $date;
try {
    @$sheet->read(2, 0, $out->required);
    echo "null output accepted\n";
} catch (TypeError $e) {
    echo "null output rejected\n";
}
var_dump($out->required === $date);
$other = new ExcelBook(null, null, true);
$otherSheet = $other->addSheet('Invalid date');
$otherDate = $other->addFormat();
$otherDate->numberFormat(ExcelFormat::NUMFORMAT_DATE);
$otherSheet->write(1, 0, 1e20, $otherDate);
var_dump(@$otherSheet->read(1, 0, $out->nullable));
var_dump($out->nullable);
?>
--EXPECT--
incompatible output rejected
int(42)
int(42)
string(5) "value"
bool(true)
null output rejected
bool(true)
bool(false)
NULL
