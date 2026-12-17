--TEST--
Excel numeric CSV writes preserve decimal text conversion and atomic overflow rejection
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    foreach (['writeRow' => 'readRow', 'writeCol' => 'readCol'] as $write => $read) {
        $book = new ExcelBook(null, null, $xlsx);
        $sheet = $book->addSheet('Invoice export');
        $type = ExcelFormat::AS_NUMERIC_STRING;
        $data = str_getcsv('184.223957519418,158.522723480618,184.223957519418,00123,credit,158.522723480618,credit,1.25E2', ',', '"', '');
        $expected = [184.223957519418, 158.522723480618, 184.223957519418, 123.0, 'credit', 158.522723480618, 'credit', 125.0];
        if (!$sheet->$write(1, $data, 1, null, $type) || $sheet->$read(1, 1, 8, false) !== $expected) {
            throw new RuntimeException('Wrong CSV values from ' . $write);
        }

        foreach (['1e309', '1E309', str_repeat('9', 309)] as $overflow) {
            $warnings = [];
            set_error_handler(function ($level, $message) use (&$warnings) {
                $warnings[] = $message;
                return true;
            }, E_WARNING);
            try {
                $result = $sheet->$write(1, ['10.5', $overflow], 1, null, $type);
            } finally {
                restore_error_handler();
            }
            $axis = $write === 'writeRow' ? 'column' : 'row';
            $warning = "ExcelSheet::$write(): $write: value for $axis 2 cannot be written: numeric string does not represent a finite number; no cells were modified";
            if ($result !== false || $warnings !== [$warning] || $sheet->$read(1, 1, 8, false) !== $expected) {
                throw new RuntimeException('Wrong warning or partial write for ' . substr($overflow, 0, 16) . ': ' . var_export($warnings, true));
            }
        }
        echo $write, $xlsx ? ' XLSX' : ' XLS', "\n";
    }
}
?>
--EXPECT--
writeRow XLS
writeCol XLS
writeRow XLSX
writeCol XLSX
