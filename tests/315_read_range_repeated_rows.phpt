--TEST--
Dense range reads share identical nonempty rows without changing their scalar values
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    foreach ([false, true] as $formulas) {
        $book = new ExcelBook(null, null, $xlsx);
        $sheet = $book->addSheet('Dispatch');
        $format = $book->addFormat();
        $format->numberFormat(ExcelFormat::NUMFORMAT_TEXT);
        foreach ([1, 2, 4, 5] as $row) {
            $sheet->write($row, 1, 'queued');
            $sheet->write($row, 2, $row === 5 ? 'express' : 'ground');
        }
        $sheet->write(6, 1, 0.0);
        $sheet->write(7, 1, -0.0);
        $sheet->write(8, 1, null, $format);
        $sheet->write(9, 1, false);
        $sheet->write(10, 1, '0', null, ExcelFormat::AS_TEXT);
        foreach ([11, 12, 13] as $row) {
            $sheet->write($row, 1, $row === 13 ? '2+2' : '1+1', null, ExcelFormat::AS_FORMULA);
        }
        $sheet->writeError(14, 1, ExcelSheet::ERRORTYPE_DIV_0);
        $sheet->writeError(15, 1, ExcelSheet::ERRORTYPE_NA);
        $sheet->write(16, 2, 'tail');

        $expected = [];
        for ($row = 1; $row <= 16; ++$row) {
            $expected[] = $sheet->readRow($row, 1, 2, $formulas);
        }
        $actual = $sheet->readRange(1, 16, 1, 2, $formulas);
        if (serialize($actual) !== serialize($expected)) {
            throw new RuntimeException('range values differ from row reads');
        }
        if (pack('d', $actual[5][0]) === pack('d', $actual[6][0])) {
            throw new RuntimeException('signed zero lost');
        }
        $actual[0][1] = 'changed';
        $actual[1][] = 'extra';
        if ($actual[3] !== ['queued', 'ground'] || $actual[4] !== ['queued', 'express']
            || $actual[1][1] !== 'ground' || $actual[2] !== ['', '']) {
            throw new RuntimeException('rows aliased');
        }
        $sheet->write(1, 1, 'shipped');
        if ($sheet->readRange(1, 5, 1, 2, $formulas)[0][0] !== 'shipped') {
            throw new RuntimeException('cache survived the read');
        }
    }
    // These short strings collide in the text cache; equal bytes need
    // not share the same allocation. The long sequence evicts its own
    // entries too. Reading subsequent cells must not use freed strings.
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Collisions');
    $short = ['aa', 'ee'];
    $long = array_map(static fn($i) => str_repeat('status ', 8) . $i, range(1, 17));
    foreach ([$short, $long] as $values) {
        $sheet = $book->addSheet('Cache' . count($values));
        foreach ([1, 2, 3] as $r) {
            foreach ($values as $i => $value) {
                $sheet->write($r, $i + 1, $value);
            }
        }
        $sheet->write(4, 1, $values[count($values) - 1]);
        $expected = [$values, $values, $values, array_pad([$values[count($values) - 1]], count($values), '')];
        if ($sheet->readRange(1, 4, 1, count($values), false) !== $expected) {
            throw new RuntimeException('evicted string cache entry changed');
        }
    }

    $sheet = $book->addSheet('Bad date');
    $date = $book->addFormat();
    $date->numberFormat(ExcelFormat::NUMFORMAT_DATE);
    $sheet->write(1, 1, 'queued');
    $sheet->write(2, 1, 'queued');
    $sheet->write(3, 1, 1e20, $date);
    $warnings = [];
    set_error_handler(static function ($severity, $message) use (&$warnings) {
        $warnings[] = [$severity, $message];
        return true;
    });
    $failed = $sheet->readRange(1, 3, 1, 1);
    restore_error_handler();
    if ($failed !== false || $warnings !== [[E_WARNING, 'ExcelSheet::readRange(): Failed to convert Excel date to timestamp']]
        || $sheet->readRange(1, 2, 1, 1) !== [['queued'], ['queued']]) {
        throw new RuntimeException('partial result cleanup changed');
    }
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}

function memoryForDispatch(bool $repeated): int {
    $book = new ExcelBook(null, null, true);
    $sheet = $book->addSheet('Status');
    for ($r = 1; $r <= 120; ++$r) {
        $sheet->write($r, 1, 'queued');
        $sheet->write($r, 2, $repeated ? 'ground' : $r);
    }
    if (function_exists('memory_reset_peak_usage')) {
        memory_reset_peak_usage();
    }
    $start = memory_get_usage();
    $values = $sheet->readRange(1, 120, 1, 2, false);
    $peak = memory_get_peak_usage() - $start;
    if ($values[119] !== ['queued', $repeated ? 'ground' : 120.0]) {
        throw new RuntimeException('dispatch values changed');
    }
    return $peak;
}
$repeated = memoryForDispatch(true);
$unique = memoryForDispatch(false);
if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
    && getenv('USE_ZEND_ALLOC') !== '0' && $repeated * 3 >= $unique) {
    throw new RuntimeException('repeated rows did not use less than a third of peak memory');
}
echo "memory OK\n";
?>
--EXPECT--
XLS OK
XLSX OK
memory OK
