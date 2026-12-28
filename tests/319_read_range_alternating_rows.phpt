--TEST--
Dense range reads reuse two alternating nonempty rows without aliasing or stale cache entries
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    foreach ([false, true] as $formula) {
        $book = new ExcelBook(null, null, $xlsx);
        $sheet = $book->addSheet('Dispatch');
        $data = [
            ['queued', 0.0], ['shipped', -0.0], ['queued', 0.0], ['', ''],
            ['shipped', -0.0], ['queued', 0.0], ['express', false],
            ['shipped', -0.0], ['queued', 0.0], ['shipped', -0.0],
            ['queued', 0.0], ['express', false],
            ['queued', 0.0], ['shipped', -0.0],
        ];
        foreach ($data as $i => $row) {
            if ($row === ['', '']) continue;
            $sheet->write($i + 1, 1, $row[0]);
            $sheet->write($i + 1, 2, $row[1]);
        }
        // Formula source versus result is read per call, not globally cached.
        for ($r = 15; $r <= 18; ++$r) {
            $sheet->write($r, 1, $r % 2 ? '1+1' : '2+2', null, ExcelFormat::AS_FORMULA);
            $sheet->write($r, 2, $r % 2 === 1);
        }
        for ($r = 19; $r <= 22; ++$r) {
            $sheet->write($r, 1, $r % 2 ? 'alpha' : 'beta');
            $sheet->write($r, 2, 'same');
        }
        $expected = [];
        for ($r = 1; $r <= 22; ++$r) $expected[] = $sheet->readRow($r, 1, 2, $formula);
        $rows = $sheet->readRange(1, 22, 1, 2, $formula);
        if (serialize($rows) !== serialize($expected)) throw new RuntimeException('row values changed');
        if (pack('d', $rows[0][1]) === pack('d', $rows[1][1])) throw new RuntimeException('signed zero lost');
        $rows[2][0] = 'changed';
        $rows[4][] = 'extra';
        if ($rows[0] !== $expected[0] || $rows[5] !== $expected[5] || $rows[1] !== $expected[1]
            || $rows[7] !== $expected[7] || $rows[3] !== ['', '']) throw new RuntimeException('row aliasing');
        $sheet->write(1, 1, 'revised');
        if ($sheet->readRange(1, 2, 1, 2, $formula)[0][0] !== 'revised') throw new RuntimeException('stale cache');
    }
    // Evicted text entries may have equal bytes but distinct allocations.
    // Read them without releasing anything still borrowed by the text cache.
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Evictions');
    $a = array_map(static fn($i) => str_repeat('queued ', 8) . $i, range(1, 17));
    $b = array_map(static fn($i) => str_repeat('shipped ', 8) . $i, range(1, 17));
    $expected = [$a, $b, $a, $b, $a];
    foreach ($expected as $i => $row) {
        foreach ($row as $c => $value) $sheet->write($i + 1, $c + 1, $value);
    }
    if ($sheet->readRange(1, 5, 1, 17, false) !== $expected) throw new RuntimeException('evicted strings changed');

    $sheet = $book->addSheet('Date failure');
    $date = $book->addFormat();
    $date->numberFormat(ExcelFormat::NUMFORMAT_DATE);
    foreach ([1, 2, 3, 4] as $r) $sheet->write($r, 1, $r % 2 ? 'queued' : 'shipped');
    $sheet->write(5, 1, 1e20, $date);
    $warnings = [];
    set_error_handler(static function ($severity, $message) use (&$warnings) {
        $warnings[] = [$severity, $message]; return true;
    });
    $failed = $sheet->readRange(1, 5, 1, 1);
    restore_error_handler();
    if ($failed !== false || $warnings !== [[E_WARNING, 'ExcelSheet::readRange(): Failed to convert Excel date to timestamp']]
        || $sheet->readRange(1, 4, 1, 1) !== [['queued'], ['shipped'], ['queued'], ['shipped']]) {
        throw new RuntimeException('partial failure handling changed');
    }
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}

function dispatchMemory(bool $xlsx, string $mode): int {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Status');
    for ($r = 1; $r <= 96; ++$r) {
        $sheet->write($r, 1, 'queued');
        $sheet->write($r, 2, match ($mode) {
            'alternate' => $r % 2 ? 'ground' : 'express',
            'grouped' => $r <= 48 ? 'ground' : 'express',
            'hot' => $r % 2 ? 'ground' : ($r % 4 ? 'express' : 'priority'),
            default => $r,
        });
    }
    if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
    $start = memory_get_usage();
    $rows = $sheet->readRange(1, 96, 1, 2, false);
    $peak = memory_get_peak_usage() - $start;
    if ($rows[95] !== ['queued', $mode === 'unique' ? 96.0 : ($mode === 'hot' ? 'priority' : 'express')]) throw new RuntimeException('dispatch values changed');
    return $peak;
}
foreach ([false, true] as $xlsx) {
    $alternate = dispatchMemory($xlsx, 'alternate');
    $grouped = dispatchMemory($xlsx, 'grouped');
    $unique = dispatchMemory($xlsx, 'unique');
    $hot = dispatchMemory($xlsx, 'hot');
    if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
        && getenv('USE_ZEND_ALLOC') !== '0'
        && ($alternate * 3 >= $unique || $alternate > $grouped + 1024 || $hot * 100 >= $unique * 65)) {
        throw new RuntimeException('alternating rows do not share memory');
    }
}
echo "memory OK\n";
?>
--EXPECT--
XLS OK
XLSX OK
memory OK
