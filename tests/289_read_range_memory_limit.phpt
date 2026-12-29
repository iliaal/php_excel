--TEST--
ExcelSheet::readRange() stops when a memory-limit error is pending
--EXTENSIONS--
excel
--SKIPIF--
<?php
/* PHP 8.2.35+, 8.3.36+, 8.4.27+, 8.5.12+ and 8.6 let the allocation that
 * crosses memory_limit succeed and raise the error when the call returns.
 * Older engines bail out inside the allocation, so the test would exercise
 * the engine, not the extension. */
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
/* A 256 x 4096 range with a distinct numeric cell in alternating rows
 * still needs about 8 MB of nonempty arrays (even when identical rows
 * are shared). With
 * memory_limit=4M a read that ignores the pending error reaches the hard
 * limit (twice memory_limit), where PHP prints "Hard memory limit" and calls
 * _exit(): no shutdown functions run. The read must instead stop, free what
 * it built, and let the ordinary memory-limit fatal error end the script. */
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
$code = <<<'CODE'
register_shutdown_function(static function () {
    // A row holds 4096 slots (64 KB), so leaking even one shows up here.
    $grown = memory_get_usage() - $GLOBALS['before'];
    echo "shutdown ran, partial result ", $grown < 8192 ? "freed" : "held ($grown bytes)", "\n";
});
$book = new ExcelBook(null, null, true);
$sheet = $book->addSheet('Big');
for ($row = 2; $row <= 256; $row += 2) {
    $sheet->write($row, (int)$argv[1], $row);
}
$sheet->write(256, 4095, 256);
$before = memory_get_usage();
$sheet->readRange(1, 256, 0, 4095, false);
echo "returned\n";
CODE;
// A nonempty row may materialize immediately or on its last cell.
foreach ([0, 4095] as $column) {
    $command = [
        '/usr/bin/env', 'USE_ZEND_ALLOC=1', 'USE_TRACKED_ALLOC=0',
        PHP_BINARY, '-n', '-d', "extension={$module}",
        '-d', 'memory_limit=4M', '-r', $code, '--', (string)$column,
    ];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $ok = $status === 255
        && str_contains($output, 'Allowed memory size of 4194304 bytes exhausted')
        && str_contains($output, 'shutdown ran, partial result freed')
        && !str_contains($output, 'Hard memory limit')
        && !str_contains($output, 'returned');
    echo $ok ? "OK\n" : "FAIL (exit $status)\n" . substr($output, -400) . "\n";
}
?>
--EXPECT--
OK
OK
