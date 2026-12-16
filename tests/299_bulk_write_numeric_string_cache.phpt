--TEST--
Excel bulk numeric text writes reuse parses without changing values or validation
--EXTENSIONS--
excel
--FILE--
<?php
$price = '184.223957519418';
$count = '00123677';
$note = 'not a number';
$over = '1e999';
$values = [$price, $count, &$price, $count, $note, $note, null, $price];
$expected = [184.223957519418, 123677.0, 184.223957519418, 123677.0,
    'not a number', 'not a number', null, 184.223957519418];
foreach (['writeRow' => 'readRow', 'writeCol' => 'readCol'] as $write => $read) {
    foreach ([false, true] as $xlsx) {
        $book = new ExcelBook(null, null, $xlsx);
        $sheet = $book->addSheet('Prices');
        $ok = $sheet->$write(1, $values, 1, null, ExcelFormat::AS_NUMERIC_STRING);
        $before = $sheet->$read(1, 1, 8, false);
        $expected[6] = $xlsx ? '' : null;
        if (!$ok || $before !== $expected) {
            throw new RuntimeException($write . ': unexpected data ' . var_export($before, true));
        }
        $warnings = [];
        set_error_handler(function ($level, $message) use (&$warnings) {
            $warnings[] = $message;
            return true;
        }, E_WARNING);
        try {
            $bad = $sheet->$write(1, ['2', $over, $over], 1, null, ExcelFormat::AS_NUMERIC_STRING);
        } finally {
            restore_error_handler();
        }
        $axis = $write === 'writeRow' ? 'column' : 'row';
        $warn = "ExcelSheet::$write(): $write: value for $axis 2 cannot be written: numeric string does not represent a finite number; no cells were modified";
        if ($bad !== false || $warnings !== [$warn] || $before !== $sheet->$read(1, 1, 8, false)) {
            throw new RuntimeException($write . ': unexpected warning or partial write ' . var_export($warnings, true));
        }
        printf("%s %s\n", $write, $xlsx ? 'XLSX' : 'XLS');
    }
}
?>
--EXPECT--
writeRow XLS
writeRow XLSX
writeCol XLS
writeCol XLSX
