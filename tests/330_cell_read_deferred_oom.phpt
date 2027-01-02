--TEST--
Cell reads stop on a queued memory-limit error before allocating result storage
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Read');
    $sheet->write(1, 1, 'dispatch');
    $sheet->write(1, 3, 7);
    $sheet->write(3, 1, 9);
    $format = null;
    if ($sheet->read(1, 1, $format) !== 'dispatch' || !$format instanceof ExcelFormat
        || $sheet->readRow(1, 1, 3) !== ['dispatch', '', 7.0]
        || $sheet->readCol(1, 1, 3) !== ['dispatch', '', 9.0]
        || $sheet->readSparseRow(1, 1, 3) !== [1 => 'dispatch', 3 => 7.0]
        || $sheet->readSparseCol(1, 1, 3) !== [1 => 'dispatch', 3 => 9.0]
        || $sheet->readRange(1, 3, 1, 3) !== [['dispatch', '', 7.0], ['', '', ''], [9.0, '', '']]) {
        die("ordinary reader control failed\n");
    }
}
echo "controls ok\n";
if (PHP_OS_FAMILY !== 'Linux' || ini_get('memory_hard_limit_percent') === false) {
    echo "Not applicable: deferred tracked allocator unavailable\n";
    return;
}
if (!is_readable('/proc/self/maps') || !function_exists('proc_open') ||
    !preg_match('~\s(/\S+/excel\.so)$~m', file_get_contents('/proc/self/maps'), $match)) {
    die("could not locate loaded shared module or start child\n");
}
// Keep loader/sanitizer settings without importing arbitrary parent padding.
$env = ['USE_ZEND_ALLOC' => '0', 'USE_TRACKED_ALLOC' => '1'];
foreach (['TMPDIR', 'TEMP', 'TMP', 'LD_LIBRARY_PATH', 'LD_PRELOAD',
    'ASAN_OPTIONS', 'UBSAN_OPTIONS', 'LSAN_OPTIONS', 'MSAN_OPTIONS'] as $key) {
    if (getenv($key) !== false) $env[$key] = getenv($key);
}
function runReadChild(array $args, array $env): array {
    $p = proc_open($args, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($p), $out];
}
$php = [PHP_BINARY, '-n', '-d', "extension={$match[1]}", '-d', 'memory_limit=-1',
    '-d', 'memory_hard_limit_percent=110'];
[$rc, $out] = runReadChild(array_merge($php, ['-r',
    'echo ini_get("memory_hard_limit_percent") === "110" && memory_get_usage(true) > 0'
    . ' ? "tracked " . (int)PHP_DEBUG : "broken";']), $env);
if ($rc !== 0 || $out !== 'tracked ' . (int)PHP_DEBUG) die("allocator probe failed: $rc $out\n");
$child = <<<'CODE'
[$_, $kind, $xlsx, $control] = $argv;
$xlsx = $xlsx === '1';
$b = new ExcelBook(null, null, $xlsx);
$s = $b->addSheet('Read');
$width = $kind === 'template' ? 4096 : 8192;
$row = $kind === 'template' ? 2 : 1;
$text = str_repeat('x', 30000);
if (!$s->write($row, 1, $text)) exit(41);
if (in_array($kind, ['row', 'range', 'template'], true)) {
    if (!$s->write($row, $width, 7)) exit(42);
} elseif (in_array($kind, ['col', 'sparsecol'], true)) {
    if (!$s->write($width, 1, 7)) exit(42);
} elseif ($kind === 'sparserow') {
    if (!$s->write(1, $xlsx ? $width : 250, 7)) exit(42);
}
unset($text);
$fmt = 'sentinel';
$warnings = 0;
set_error_handler(static function () use (&$warnings) { ++$warnings; return true; });
$before = 0;
register_shutdown_function(static function () use ($s, $row, &$fmt, &$warnings, &$before) {
    $retained = memory_get_usage(true) - $before;
    ini_set('memory_limit', '-1');
    $ok = $retained < 24000 && $warnings === 0 && $fmt === 'sentinel'
        && $s->read($row, 1) === str_repeat('x', 30000);
    echo $ok ? "\nshutdown ok\n" : "\nshutdown failed ($retained bytes, $warnings warnings)\n";
});
echo "read reached\n";
$before = memory_get_usage(true);
$margin = $control === '1' ? 2 * 1024 * 1024 : ($kind === 'template' ? 80000 : 2000);
if (ini_set('memory_limit', (string)($before + $margin)) === false) exit(43);
$result = match ($kind) {
    'row' => $s->readRow(1, 1, $width),
    'col' => $s->readCol(1, 1, $width),
    'range' => $s->readRange(1, 1, 1, $width),
    'template' => $s->readRange(1, 2, 1, $width),
    'sparserow' => $s->readSparseRow(1, 1, $xlsx ? $width : 250),
    'sparsecol' => $s->readSparseCol(1, 1, $width),
    'single' => $s->read(1, 1, $fmt),
};
if ($control === '1') {
    $first = match ($kind) {
        'single' => $result,
        'template' => $result[1][0],
        'range' => $result[0][0],
        'sparserow', 'sparsecol' => $result[1],
        default => $result[0],
    };
    if ($first !== str_repeat('x', 30000) || ($kind === 'single' && !$fmt instanceof ExcelFormat)) exit(44);
    unset($first, $result);
    $fmt = 'sentinel';
    echo "success control\n";
} else {
    echo "unexpected return\n";
}
CODE;
foreach (['1', '0'] as $xlsx) {
    $kinds = $xlsx === '1'
        ? ['row', 'col', 'range', 'template', 'sparserow', 'sparsecol', 'single']
        : ['col', 'sparserow', 'sparsecol', 'single'];
    foreach ($kinds as $kind) {
        [$rc, $out] = runReadChild(array_merge($php, ['-r', $child, '--', $kind, $xlsx, '0']), $env);
        if ($rc !== 255 || !str_contains($out, "read reached\n")
            || !str_contains($out, 'Allowed memory size') || !preg_match('/allocate 30[0-9]{3} bytes/', $out)
            || !str_contains($out, "shutdown ok\n") || str_contains($out, 'unexpected return')) {
            die("FAIL $xlsx $kind rc=$rc\n$out\n");
        }
        [$rc, $out] = runReadChild(array_merge($php, ['-r', $child, '--', $kind, $xlsx, '1']), $env);
        if ($rc !== 0 || !str_contains($out, "success control\n") || !str_contains($out, "shutdown ok\n")) {
            die("FAIL success $xlsx $kind rc=$rc\n$out\n");
        }
    }
}
echo "deferred cell cleanup ok\n";
?>
--EXPECTREGEX--
controls ok
(?:deferred cell cleanup ok|Not applicable: deferred tracked allocator unavailable)
