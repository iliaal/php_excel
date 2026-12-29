--TEST--
All cell readers preserve date-failure warnings, partial-output cleanup and range bounds
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Read diagnostics');
    $date = $book->addFormat();
    $date->numberFormat(ExcelFormat::NUMFORMAT_DATE);
    $sheet->write(1, 4, 'column prefix');
    $sheet->write(3, 2, 'row prefix');
    $sheet->write(3, 4, 1e20, $date);
    $format = $date;
    $calls = [
        ['read', static function () use ($sheet, &$format) { return $sheet->read(3, 4, $format); }],
        ['readRow', static fn() => $sheet->readRow(3, 2, 4)],
        ['readCol', static fn() => $sheet->readCol(4, 1, 3)],
        ['readSparseRow', static fn() => $sheet->readSparseRow(3, 2, 4)],
        ['readSparseCol', static fn() => $sheet->readSparseCol(4, 1, 3)],
        ['readRange', static fn() => $sheet->readRange(3, 3, 2, 4)],
        ['readRange', static fn() => $sheet->readRange(1, 3, 2, 4)],
    ];
    foreach ($calls as [$method, $call]) {
        $warnings = [];
        set_error_handler(static function ($severity, $message) use (&$warnings) {
            $warnings[] = [$severity, $message];
            return true;
        });
        $result = $call();
        restore_error_handler();
        $expected = "ExcelSheet::$method(): Failed to convert Excel date to timestamp";
        if ($result !== false || $warnings !== [[E_WARNING, $expected]]) {
            throw new RuntimeException('warning changed: ' . $method);
        }
        if ($method === 'read' && $format !== null) {
            throw new RuntimeException('format output retained');
        }
        set_error_handler(static function ($severity, $message) {
            throw new RuntimeException($message, $severity);
        });
        try {
            $call();
            throw new LogicException('expected warning exception');
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== $expected || $e->getCode() !== E_WARNING) {
                throw $e;
            }
        } finally {
            restore_error_handler();
        }
        if ($sheet->readRow(3, 2, 3) !== ['row prefix', '']
            || $sheet->readCol(4, 1, 2) !== ['column prefix', '']) {
            throw new RuntimeException('failed read spoiled subsequent reads');
        }
    }
    $lastRow = $sheet->lastRow();
    $lastCol = $sheet->lastCol();
    $bounds = [
        [[-1, 3, 2, 4], "Invalid starting row number '-1'"],
        [[$lastRow + 1, $lastRow + 1, 2, 4], "Invalid starting row number '" . ($lastRow + 1) . "'"],
        [[1, -1, 2, 4], "Invalid ending row number '-1'"],
        [[1, $lastRow + 1, 2, 4], "Invalid ending row number '" . ($lastRow + 1) . "'"],
        [[1, 2, -1, 4], "Invalid starting column number '-1'"],
        [[1, 2, $lastCol + 1, $lastCol + 1], "Invalid starting column number '" . ($lastCol + 1) . "'"],
        [[1, 2, 2, -1], "Invalid ending column number '-1'"],
        [[1, 2, 2, $lastCol + 1], "Invalid ending column number '" . ($lastCol + 1) . "'"],
    ];
    foreach ($bounds as [$args, $message]) {
        $warnings = [];
        set_error_handler(static function ($severity, $message) use (&$warnings) {
            $warnings[] = [$severity, $message];
            return true;
        });
        $result = $sheet->readRange(...$args);
        restore_error_handler();
        if ($result !== false || $warnings !== [[E_WARNING, 'ExcelSheet::readRange(): ' . $message]]) {
            throw new RuntimeException('range bound warning changed');
        }
    }
    echo $xlsx ? "XLSX OK\n" : "XLS OK\n";
}
?>
--EXPECT--
XLS OK
XLSX OK
