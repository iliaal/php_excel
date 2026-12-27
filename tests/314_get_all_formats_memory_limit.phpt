--TEST--
ExcelBook::getAllFormats() frees partial wrappers when a memory-limit error is pending
--EXTENSIONS--
excel
--SKIPIF--
<?php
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
function bookRefcount(ExcelBook $book): int {
    ob_start();
    debug_zval_dump($book);
    $dump = ob_get_clean();
    if (!preg_match('/refcount\((\d+)\)/', $dump, $match)) {
        throw new RuntimeException('Missing refcount');
    }
    return (int)$match[1];
}
$book = new ExcelBook(null, null, true);
// LibXL owns the native formats; the transient PHP wrappers are released.
for ($i = 0; $i < 35000; $i++) {
    if (!$book->addFormat()) {
        exit("FAIL: format creation $i\n");
    }
}
$before = bookRefcount($book);
register_shutdown_function(static function () {
    // Each enumerated wrapper retains the book, so leaked wrappers increase
    // its reference count even if the engine keeps object-store capacity.
    echo "shutdown ran, partial wrappers ",
        bookRefcount($GLOBALS['book']) === $GLOBALS['before'] ? "freed\n" : "held\n";
});
$book->getAllFormats();
echo "returned\n";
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
    && str_contains($output, 'shutdown ran, partial wrappers freed')
    && !str_contains($output, 'Hard memory limit')
    && !str_contains($output, 'returned');
echo $ok ? "OK\n" : "FAIL (exit $status)\n" . substr($output, -400) . "\n";
?>
--EXPECT--
OK
