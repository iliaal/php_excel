--TEST--
Excel bulk numeric-string cache preserves exact values across additional cache hits and collisions
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    foreach (['writeRow' => 'readRow', 'writeCol' => 'readCol'] as $write => $read) {
        $book = new ExcelBook(null, null, $xlsx);
        $sheet = $book->addSheet('Measurements');
        $dtype = ExcelFormat::AS_NUMERIC_STRING;

        // 100.25e-2 and 103.25e-2 have the same cache bucket.
        // Two distinct intervening strings put the first outside the recent pair.
        $values = $expected = [];
        for ($i = 0; $i < 4; $i++) {
            foreach ([100, 101, 102, 103, 101, 102, 100] as $value) {
                $values[] = sprintf('%d.25e-2', $value);
                $expected[] = (float) sprintf('%d.25e-2', $value);
            }
        }
        // Mix integer and double parses, nonnumeric text, and a literal prefix.
        array_push($values, '00023', '1.25e2', 'note', '00023',
            '1.25e2', 'note', "'100.25e-2", '103.25e-2');
        array_push($expected, 23.0, 125.0, 'note', 23.0,
            125.0, 'note', '100.25e-2', 1.0325);

        // Exact length boundary, then a longer value using the recent-pair path.
        $short = str_repeat('0', 61) . '7.5';
        $long = str_repeat('0', 62) . '8.5';
        array_push($values, $short, '1.25e2', 'note', $short, $long, '00023', $long);
        array_push($expected, 7.5, 125.0, 'note', 7.5, 8.5, 23.0, 8.5);

        if (!$sheet->$write(1, $values, 1, null, $dtype)
            || $sheet->$read(1, 1, count($values), false) !== $expected) {
            throw new RuntimeException('Unexpected numeric text values');
        }

        // A newly parsed invalid exponent must still reject the whole bulk write.
        $warnings = [];
        set_error_handler(function ($level, $message) use (&$warnings) {
            $warnings[] = $message;
            return true;
        }, E_WARNING);
        try {
            $bad = $sheet->$write(1, ['100.25e-2', '101.25e-2', '102.25e-2',
                '103.25e-2', '1e999'], 1, null, $dtype);
        } finally {
            restore_error_handler();
        }
        $axis = $write === 'writeRow' ? 'column' : 'row';
        $warn = "ExcelSheet::$write(): $write: value for $axis 5 cannot be written: numeric string does not represent a finite number; no cells were modified";
        if ($bad !== false || $warnings !== [$warn]
            || $sheet->$read(1, 1, count($values), false) !== $expected) {
            throw new RuntimeException('Unexpected warning or partial write');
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
