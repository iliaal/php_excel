--TEST--
Dense range reads share empty-string rows without losing nonempty cells or aliasing edits
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Dispatch');
    $format = $book->addFormat();
    $format->numberFormat(ExcelFormat::NUMFORMAT_TEXT);
    $sheet->write(2, 2, null, $format);
    $sheet->write(4, 2, 0);
    $sheet->write(6, 2, false);
    $sheet->write(8, 2, '0', null, ExcelFormat::AS_TEXT);
    $sheet->write(10, 2, '1+1', null, ExcelFormat::AS_FORMULA);
    $sheet->writeError(12, 2, ExcelSheet::ERRORTYPE_DIV_0);
    $sheet->write(14, 4, 'tail');
    foreach ([false, true] as $formulas) {
        foreach ([[1, 15, 1, 4], [1, 15, 2, 2], [2, 12, 2, 3]] as [$r1, $r2, $c1, $c2]) {
            $expected = [];
            for ($r = $r1; $r <= $r2; ++$r) {
                $expected[] = $sheet->readRow($r, $c1, $c2, $formulas);
            }
            $actual = $sheet->readRange($r1, $r2, $c1, $c2, $formulas);
            if ($actual !== $expected) {
                throw new RuntimeException('range differs from row reads');
            }
        }
    }

    $range = $sheet->readRange(1, 15, 1, 4);
    if ($range[1][1] !== null || $range[3][1] !== 0.0 || $range[5][1] !== false || $range[7][1] !== '0') {
        throw new RuntimeException('nonempty typed cells changed');
    }
    $range[0][0] = 'changed';
    $range[2][] = 'extra';
    if ($range[4] !== ['', '', '', ''] || $range[0][1] !== '' || count($range[6]) !== 4) {
        throw new RuntimeException('rows aliased');
    }
    $sheet->write(1, 1, 'new dispatch');
    if ($sheet->readRange(1, 3, 1, 4)[0][0] !== 'new dispatch') {
        throw new RuntimeException('cache survived the read');
    }
    // Fail after sharing earlier rows; release the partial range and keep
    // subsequent reads independent of the failed call.
    $bad = $book->addSheet('Bad date');
    $date = $book->addFormat();
    $date->numberFormat(ExcelFormat::NUMFORMAT_DATE);
    $bad->write(5, 2, 1e20, $date);
    $warnings = [];
    set_error_handler(static function ($severity, $message) use (&$warnings) {
        $warnings[] = [$severity, $message];
        return true;
    });
    $failed = $bad->readRange(1, 5, 1, 2);
    restore_error_handler();
    if ($failed !== false || $warnings !== [[E_WARNING, 'ExcelSheet::readRange(): Failed to convert Excel date to timestamp']]) {
        throw new RuntimeException('date conversion failure changed');
    }
    if ($bad->readRange(1, 4, 1, 2) !== array_fill(0, 4, ['', ''])) {
        throw new RuntimeException('failed read corrupted next read');
    }
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}

function measure(bool $dense): int {
    $book = new ExcelBook(null, null, true);
    $sheet = $book->addSheet('Schedule');
    for ($row = 1; $row <= 192; ++$row) {
        if ($dense || $row % 24 === 0) {
            $sheet->write($row, 16, $row);
        }
    }
    if (function_exists('memory_reset_peak_usage')) {
        memory_reset_peak_usage();
    }
    $start = memory_get_usage();
    $result = $sheet->readRange(1, 192, 1, 16, false);
    $peak = memory_get_peak_usage() - $start;
    if (count($result) !== 192 || $result[191][15] !== 192.0
        || $result[0][15] !== ($dense ? 1.0 : '')) {
        throw new RuntimeException('schedule values changed');
    }
    return $peak;
}

$sparse = measure(false);
$dense = measure(true);
if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
    && getenv('USE_ZEND_ALLOC') !== '0' && $sparse * 4 >= $dense) {
    throw new RuntimeException('sparse schedule did not use less than one quarter of the peak memory');
}
echo "memory OK\n";
?>
--EXPECT--
XLS OK
XLSX OK
memory OK
