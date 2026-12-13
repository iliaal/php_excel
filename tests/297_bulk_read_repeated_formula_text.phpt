--TEST--
Bulk reads reuse repeated formula source strings without changing values
--EXTENSIONS--
excel
--FILE--
<?php
$first = 'IF($A$1>0,"Dispatch confirmation required","Hold pending regional approval")';
$second = str_replace('Dispatch', 'Delivery', $first);
$write = static function ($sheet, int $r, int $c, string $text, int $type): void {
    if (!$sheet->write($r, $c, $text, null, $type)) {
        throw new RuntimeException("cell $r,$c could not be written");
    }
};

foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Dispatch');
    $sheet->write(1, 1, 9);
    $write($sheet, 1, 2, $first, ExcelFormat::AS_FORMULA);
    $write($sheet, 1, 3, $second, ExcelFormat::AS_FORMULA);
    $a = $sheet->read(1, 2);
    $b = $sheet->read(1, 3);
    if (!is_string($a) || !is_string($b) || $a === $b || strlen($a) < 32
        || strlen($a) !== strlen($b) || substr($a, -10) !== substr($b, -10)) {
        throw new RuntimeException('the two formulas do not share a length and suffix');
    }

    $inputs = [
        [$first, ExcelFormat::AS_FORMULA, $a],
        [$second, ExcelFormat::AS_FORMULA, $b],
        [$first, ExcelFormat::AS_FORMULA, $a],
        [$a, ExcelFormat::AS_TEXT, $a],
        [$second, ExcelFormat::AS_FORMULA, $b],
        ['1+1', ExcelFormat::AS_FORMULA, '1+1'],
        [$first, ExcelFormat::AS_FORMULA, $a],
    ];
    $expected = array_column($inputs, 2);
    foreach ($inputs as $i => [$value, $type]) {
        $write($sheet, 2, $i + 2, $value, $type);
        if ($i > 0) {
            $write($sheet, $i + 2, 2, $value, $type);
        }
    }
    $range = $sheet->readRange(2, 8, 2, 8);
    foreach ([
        $sheet->readRow(2, 2, 8),
        $sheet->readCol(2, 2, 8),
        $sheet->readSparseRow(2, 2, 8),
        $sheet->readSparseCol(2, 2, 8),
        $range[0],
        array_column($range, 0),
    ] as $i => $result) {
        if (array_values($result) !== $expected
            || (($i === 2 || $i === 3) && array_keys($result) !== range(2, 8))) {
            throw new RuntimeException("wrong formula source or indices in bulk reader $i");
        }
    }
    $format = null;
    $cached = $sheet->read(2, 2, $format, false);
    if ($cached === $a || $sheet->readRow(2, 2, 2, false) !== [$cached]) {
        throw new RuntimeException('value-only reads returned formula source');
    }
    $range[0][0][0] = 'X';
    if ($range[0][2] !== $a || $range[0][3] !== $a) {
        throw new RuntimeException('editing one result changed another result cell');
    }
    $write($sheet, 2, 2, $second, ExcelFormat::AS_FORMULA);
    if ($sheet->readRow(2, 2, 3) !== [$b, $b]) {
        throw new RuntimeException('the next read returned stale formula source');
    }
    echo $xlsx ? "XLSX values OK
" : "XLS values OK
";
}

function formulaPeak(string $first, string $second, bool $unique): int {
    $book = new ExcelBook(null, null, true);
    $sheet = $book->addSheet('Dispatch');
    $sheet->write(1, 1, 9);
    for ($r = 2; $r <= 49; $r++) {
        $a = $unique ? str_replace('Dispatch', sprintf('Dispatch%02d', $r), $first) : $first;
        $b = $unique ? str_replace('Delivery', sprintf('Delivery%02d', $r), $second) : $second;
        if (!$sheet->write($r, 2, $a, null, ExcelFormat::AS_FORMULA)
            || !$sheet->write($r, 3, $r)
            || !$sheet->write($r, 4, $b, null, ExcelFormat::AS_FORMULA)
            || !$sheet->write($r, 5, 'Depot')) {
            throw new RuntimeException("could not write dispatch row $r");
        }
    }
    if (function_exists('memory_reset_peak_usage')) {
        memory_reset_peak_usage();
    }
    $start = memory_get_usage();
    $result = $sheet->readRange(2, 49, 2, 5);
    $peak = memory_get_peak_usage() - $start;
    if (count($result) !== 48 || ($result[0][0] === $result[47][0]) !== !$unique
        || !str_contains($result[47][0], 'Dispatch') || !str_contains($result[47][2], 'Delivery')) {
        throw new RuntimeException('unexpected dispatch formulas');
    }
    return $peak;
}

$distinct = formulaPeak($first, $second, true);
$repeated = formulaPeak($first, $second, false);
if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
    && getenv('USE_ZEND_ALLOC') !== '0' && $repeated * 4 >= $distinct * 3) {
    throw new RuntimeException('repeated formulas did not lower peak PHP allocation by at least a quarter');
}
echo "Repeated sources OK
";
?>
--EXPECT--
XLS values OK
XLSX values OK
Repeated sources OK
