--TEST--
readRow(), readCol(), readSparseRow() and readSparseCol() stop when a memory-limit error is pending
--EXTENSIONS--
excel
--SKIPIF--
<?php
/* Same engines as 289: only they defer the memory-limit error until the
 * internal call returns. */
$deferred = PHP_VERSION_ID >= 80600
    || (PHP_VERSION_ID >= 80512 && PHP_VERSION_ID < 80600)
    || (PHP_VERSION_ID >= 80427 && PHP_VERSION_ID < 80500)
    || (PHP_VERSION_ID >= 80336 && PHP_VERSION_ID < 80400)
    || (PHP_VERSION_ID >= 80235 && PHP_VERSION_ID < 80300);
if (!$deferred) {
    print 'skip requires deferred memory-limit errors';
} elseif (!is_readable('/proc/self/maps')) {
    print 'skip requires Linux procfs';
} elseif (!function_exists('proc_open')) {
    print 'skip proc_open unavailable';
}
?>
--FILE--
<?php
/* 180 distinct cells of 30000 characters read back as about 5.4 MB of strings. With
 * memory_limit=2M a read that ignores the pending error reaches the hard
 * limit (4 MB), where PHP prints "Hard memory limit" and calls _exit(). Each
 * reader must instead stop, free what it built, and let the ordinary
 * memory-limit fatal error end the script. 180 cells stay below the LibXL
 * trial read limit. */
$module = null;
foreach (file('/proc/self/maps', FILE_IGNORE_NEW_LINES) as $mapping) {
    if (preg_match('~\s(/\S+/excel\.so)$~', $mapping, $match)) {
        $module = $match[1];
        break;
    }
}
if ($module === null) {
    exit("FAIL: located module\n");
}
$calls = [
    'readRow' => ['$sheet->write(1, $i, $value);', '$sheet->readRow(1, 1, 180);'],
    'readCol' => ['$sheet->write($i, 1, $value);', '$sheet->readCol(1, 1, 180);'],
    'readSparseRow' => ['$sheet->write(1, $i, $value);', '$sheet->readSparseRow(1, 1, 180);'],
    'readSparseCol' => ['$sheet->write($i, 1, $value);', '$sheet->readSparseCol(1, 1, 180);'],
];
foreach ($calls as $name => [$write, $read]) {
    $code = <<<CODE
register_shutdown_function(static function () {
    // One leaked string is 30 KB, so leaking any shows up here.
    \$grown = memory_get_usage() - \$GLOBALS['before'];
    echo "shutdown ran, partial result ", \$grown < 8192 ? "freed" : "held (\$grown bytes)", "\\n";
});
\$book = new ExcelBook(null, null, true);
\$sheet = \$book->addSheet('Big');
\$text = str_repeat('x', 29997);
for (\$i = 1; \$i <= 180; \$i++) {
    // Adjacent duplicates now share memory; keep the test's allocation pressure.
    \$value = sprintf('%03d', \$i) . \$text;
    $write
}
\$before = memory_get_usage();
$read
echo "returned\\n";
CODE;
    $command = [
        '/usr/bin/env', 'USE_ZEND_ALLOC=1', 'USE_TRACKED_ALLOC=0',
        PHP_BINARY, '-n', '-d', "extension={$module}",
        '-d', 'memory_limit=2M', '-r', $code,
    ];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $ok = $status === 255
        && str_contains($output, 'Allowed memory size of 2097152 bytes exhausted')
        && str_contains($output, 'shutdown ran, partial result freed')
        && !str_contains($output, 'Hard memory limit')
        && !str_contains($output, 'returned');
    echo $name, ': ', $ok ? "OK\n" : "FAIL (exit $status)\n" . substr($output, -400) . "\n";
}
?>
--EXPECT--
readRow: OK
readCol: OK
readSparseRow: OK
readSparseCol: OK
