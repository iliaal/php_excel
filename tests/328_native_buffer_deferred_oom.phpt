--TEST--
ExcelBook stops after a deferred native-buffer copy OOM before replacing a destination
--EXTENSIONS--
excel
--FILE--
<?php
$dir = __DIR__ . '/328_native_buffer_work';
mkdir($dir);
function bitmap(int $rows): string {
    $width = 256;
    $bytes = $width * $rows * 3;
    return "BM" . pack('VvvV', 54 + $bytes, 0, 0, 54)
        . pack('V3v2V6', 40, $width, $rows, 1, 24, 0, $bytes, 0, 0, 0, 0)
        . str_repeat("\x11\x22\x33", $width * $rows);
}
foreach ([false,true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('S');
    $sheet->write(1, 1, 'sentinel');
    $bmp = bitmap(2);
    $id = $book->addPictureFromString($bmp);
    if ($id === false || $book->getPicture($id)['data'] !== ($xlsx ? $bmp : substr($bmp,14))) die("picture control failed\n");
    $raw = $book->save();
    $reloaded = new ExcelBook(null, null, $xlsx);
    if (!$reloaded->load($raw) || $reloaded->getSheet(0)->read(1, 1) !== 'sentinel') {
        die("raw save control failed\n");
    }
    $name = $dir . '/ordinary.' . ($xlsx ? 'xlsx' : 'xls');
    if (!$book->save($name) || !$reloaded->loadFile($name) ||
        $reloaded->getSheet(0)->read(1, 1) !== 'sentinel') die("path save control failed\n");
    unlink($name);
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
$env = getenv();
$env['USE_ZEND_ALLOC'] = '0';
$env['USE_TRACKED_ALLOC'] = '1';
function runChild(array $args, array $env): array {
    $p = proc_open($args, [1 => ['pipe','w'], 2 => ['redirect',1]], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($p), $out];
}
$php = [PHP_BINARY, '-n', '-d', "extension={$match[1]}", '-d', 'memory_limit=-1',
    '-d', 'memory_hard_limit_percent=150'];
[$rc,$out] = runChild(array_merge($php, ['-r',
    'echo ini_get("memory_hard_limit_percent") === "150" && memory_get_usage(true) > 0 ? "tracked" : "broken";']), $env);
if ($rc !== 0 || $out !== 'tracked') die("allocator probe failed: $rc $out\n");
$child = <<<'CODE'
[$_, $xlsx, $mode, $dest] = $argv;
$book = new ExcelBook(null,null,$xlsx === '1');
$sheet = $book->addSheet('S');
$sheet->write(1,1,'sentinel');
$id = null;
if ($mode === 'picture') {
    $width = 256; $rows = 170; $bytes = $width * $rows * 3;
    $bmp = "BM" . pack('VvvV',54+$bytes,0,0,54)
        . pack('V3v2V6',40,$width,$rows,1,24,0,$bytes,0,0,0,0)
        . str_repeat("\x11\x22\x33",$width*$rows);
    $id = $book->addPictureFromString($bmp);
    $pic = $book->getPicture($id);
    if ($id === false || $pic['data'] !== ($xlsx === '1' ? $bmp : substr($bmp,14))) exit(41);
    $size = strlen($pic['data']);
    unset($pic,$bmp);
} else {
    // 80 cells, below the trial read limit; deterministic, poorly compressible strings.
    for ($r=2; $r<=81; ++$r) {
        $s='';
        for ($i=0; $i<128; ++$i) $s .= hash('sha256', "$r/$i");
        if (!$sheet->write($r,1,$s)) exit(42);
    }
    unset($s);
    $raw = $book->save();
    $size = strlen($raw);
    unset($raw);
}
if ($size < 100000) exit(43);
$recoveryBook = new ExcelBook(null,null,$xlsx === '1');
$recoveryBook->addSheet('Recovered')->write(1,1,'reused');
$recovery = $recoveryBook->save();
unset($recoveryBook);
$existing = !str_ends_with($mode,'-absent');
if ($existing) file_put_contents($dest,'old workbook');
if (str_starts_with($mode,'basedir')) ini_set('open_basedir',dirname($dest));
$before = 0;
register_shutdown_function(static function () use ($book,$mode,$dest,$existing,$id,$recovery,&$before) {
    $freed = memory_get_usage(true) - $before < 65536;
    ini_set('memory_limit','-1');
    clearstatcache();
    $ok = $existing ? file_get_contents($dest) === 'old workbook' : !file_exists($dest);
    $ok = $ok && $freed && count(glob($dest . '.*.tmp') ?: []) === 0;
    $ok = $ok && $book->getSheet(0)->read(1,1) === 'sentinel';
    if ($mode === 'picture') $ok = $ok && $book->getNumPictures() > $id;
    // Loading on the same object is refused if the native buffer is still borrowed.
    $ok = $ok && $book->load($recovery) && $book->getSheetName(0) === 'Recovered'
        && $book->getSheet(0)->read(1,1) === 'reused';
    echo $ok ? "\nshutdown unchanged\n" : "\nshutdown changed\n";
});
$before = memory_get_usage(true);
if (ini_set('memory_limit',(string)($before + (int)($size * .75))) === false) exit(44);
echo "operation reached\n";
if ($mode === 'raw') $book->save();
elseif ($mode === 'picture') $book->getPicture($id);
elseif (str_starts_with($mode,'url')) $book->save('file://' . $dest);
else $book->save($dest);
echo "unexpected return\n";
CODE;
foreach (['0','1'] as $xlsx) {
    foreach (['raw','picture','url-existing','url-absent','basedir-existing','basedir-absent'] as $mode) {
        $dest = "$dir/$xlsx-$mode";
        [$rc,$out] = runChild(array_merge($php, ['-r',$child,'--',$xlsx,$mode,$dest]), $env);
        if ($rc !== 255 || !str_contains($out,"operation reached\n") ||
            !str_contains($out,'Allowed memory size') || !str_contains($out,"shutdown unchanged\n") ||
            str_contains($out,'unexpected return')) {
            die("FAIL $xlsx $mode ($rc)\n$out\n");
        }
    }
}
echo "deferred buffer cleanup ok\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/328_native_buffer_work';
foreach (glob($dir . '/*') ?: [] as $file) @unlink($file);
@rmdir($dir);
?>
--EXPECTREGEX--
controls ok
(?:deferred buffer cleanup ok|Not applicable: deferred tracked allocator unavailable)
