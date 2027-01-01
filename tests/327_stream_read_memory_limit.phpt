--TEST--
ExcelBook stream readers stop, free the buffer and close the file on a pending memory-limit error
--EXTENSIONS--
excel
--SKIPIF--
<?php
$deferred = PHP_VERSION_ID >= 80600
    || (PHP_VERSION_ID >= 80512 && PHP_VERSION_ID < 80600)
    || (PHP_VERSION_ID >= 80427 && PHP_VERSION_ID < 80500)
    || (PHP_VERSION_ID >= 80336 && PHP_VERSION_ID < 80400)
    || (PHP_VERSION_ID >= 80235 && PHP_VERSION_ID < 80300);
if (!$deferred) die('skip requires deferred memory-limit errors');
if (!is_readable('/proc/self/maps') || !is_readable('/proc/self/fd')) die('skip requires Linux procfs');
if (!function_exists('proc_open')) die('skip proc_open unavailable');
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
if ($module === null) exit("FAIL: located module\n");
$file = __DIR__ . '/327_large_stream.bin';
$fp = fopen($file, 'wb');
ftruncate($fp, 16 * 1024 * 1024);
fclose($fp);
$code = <<<'CODE'
$book = new ExcelBook(null, null, true);
$book->addSheet('Original')->write(1, 1, 'sentinel');
$file = $argv[2];
register_shutdown_function(static function () use ($book, $file) {
    $growth = memory_get_usage() - $GLOBALS['before'];
    $open = false;
    foreach (glob('/proc/self/fd/*') as $fd) {
        if (@readlink($fd) === $file) $open = true;
    }
    echo 'shutdown: buffer ', $growth < 32768 ? 'freed' : 'held',
        ', source ', $open ? 'open' : 'closed',
        ', workbook ', $book->getSheetName(0), '/', $book->getSheet(0)->read(1, 1), "\n";
});
$before = memory_get_usage();
$path = 'file://' . $file;
switch ($argv[1]) {
    case 'load': $book->loadFile($path); break;
    case 'partial': $book->loadFilePartially($path, 0, 1, 2); break;
    case 'picture': $book->addPictureFromFile($path); break;
    case 'info': $book->loadInfo($path); break;
}
echo "returned\n";
CODE;
$modes = ['load', 'picture'];
if (method_exists('ExcelBook', 'loadFilePartially')) $modes[] = 'partial';
if (method_exists('ExcelBook', 'loadInfoRaw')) $modes[] = 'info';
foreach ($modes as $mode) {
    $process = proc_open([
        '/usr/bin/env', 'USE_ZEND_ALLOC=1', 'USE_TRACKED_ALLOC=0',
        PHP_BINARY, '-n', '-d', "extension=$module", '-d', 'memory_limit=2M',
        '-r', $code, '--', $mode, $file,
    ], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 255 || !str_contains($out, 'Allowed memory size of 2097152 bytes exhausted')
        || !str_contains($out, 'shutdown: buffer freed, source closed, workbook Original/sentinel')
        || str_contains($out, 'Hard memory limit') || str_contains($out, 'returned')) {
        echo "FAIL $mode ($status)\n$out";
    }
}
echo "done\n";
?>
--CLEAN--
<?php
@unlink(__DIR__ . '/327_large_stream.bin');
?>
--EXPECT--
done
