--TEST--
Dense range reads reuse four recent nonempty row templates without aliasing
--EXTENSIONS--
excel
--FILE--
<?php
function makeRange(bool $xlsx, array $pattern, bool $formula, bool $emptyFirst): int {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Dispatch');
    $templates = [
        ['ground', 0.0, false],
        ['express', -0.0, true],
        ['priority', 'same', false],
        ['pickup', 'same', true],
        ['freight', 'same', false],
    ];
    $expected = [];
    if ($emptyFirst) $expected[] = ['', '', ''];
    foreach ($pattern as $i => $n) {
        $r = $i + 1 + (int)$emptyFirst;
        $v = $templates[$n];
        $sheet->writeRow($r, $v, 1);
        $expected[] = $v;
    }
    // Compare exact scalar representation (including signed zero).
    if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
    $start = memory_get_usage();
    $actual = $sheet->readRange(1, count($expected), 1, 3, $formula);
    $peak = memory_get_peak_usage() - $start;
    if (serialize($actual) !== serialize($expected)) throw new RuntimeException('row values changed');
    $actual[(int)$emptyFirst][0] = 'changed';
    $actual[(int)$emptyFirst][] = 9;
    if (serialize(array_slice($actual, 1 + (int)$emptyFirst)) !== serialize(array_slice($expected, 1 + (int)$emptyFirst))) {
        throw new RuntimeException('shared rows alias');
    }
    return $peak;
}
foreach ([false, true] as $xlsx) {
    foreach ([false, true] as $formula) {
        foreach ([false, true] as $empty) {
            $three = array_map(static fn($i) => $i % 3, range(0, 89));
            $four = array_map(static fn($i) => $i % 4, range(0, 89));
            $five = array_map(static fn($i) => $i % 5, range(0, 89));
            $p3 = makeRange($xlsx, $three, $formula, $empty);
            $p4 = makeRange($xlsx, $four, $formula, $empty);
            $p5 = makeRange($xlsx, $five, $formula, $empty);
            $hot = array_map(static fn($i) => $i % 2 === 0 ? 0 : 1 + intdiv($i, 2) % 4, range(0, 89));
            $ph = makeRange($xlsx, $hot, $formula, $empty);
            if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
                && getenv('USE_ZEND_ALLOC') !== '0' && ($p3 * 3 >= $p5 || $p4 * 3 >= $p5 || $ph * 100 >= $p5 * 65)) {
                throw new RuntimeException('recent row templates did not share memory');
            }
        }
    }
    // Reordering a hit must preserve other recent templates; after an
    // eviction the former hit may still be reused if it remains recent.
    makeRange($xlsx, [0,1,2,3,0,4,0,2,3,4,2,1,0,1,4,2,3,0], false, true);

    // An error after four retained rows must discard the partial result.
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Failure');
    foreach ([0,1,2,3,0,1,2,3] as $i => $n) $sheet->write($i+1, 1, 'status' . $n);
    $format = $book->addFormat();
    $format->numberFormat(ExcelFormat::NUMFORMAT_DATE);
    $sheet->write(9, 1, 1e20, $format);
    $warnings = [];
    set_error_handler(static function ($severity, $message) use (&$warnings) {
        $warnings[] = [$severity, $message]; return true;
    });
    $failed = $sheet->readRange(1, 9, 1, 1);
    restore_error_handler();
    if ($failed !== false || $warnings !== [[E_WARNING, 'ExcelSheet::readRange(): Failed to convert Excel date to timestamp']]) {
        throw new RuntimeException('failure changed');
    }
    $sheet->write(1, 1, 'updated');
    if ($sheet->readRange(1, 4, 1, 1) !== [['updated'], ['status1'], ['status2'], ['status3']]) {
        throw new RuntimeException('cache survived');
    }
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}
?>
--EXPECT--
XLS OK
XLSX OK
