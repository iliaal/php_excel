--TEST--
ExcelBook staged saves stop on deferred memory-limit errors before replacing files
--EXTENSIONS--
excel
--FILE--
<?php
$dir = __DIR__ . '/329_save_work';
mkdir($dir);
foreach ([false,true] as $xlsx) {
    $book = new ExcelBook(null,null,$xlsx);
    $book->addSheet('S')->write(1,1,'new workbook');
    foreach (PHP_OS_FAMILY === 'Windows' ? ['plain'] : ['plain','url'] as $mode) {
        $dest = "$dir/ordinary";
        $path = $mode === 'url' ? 'file://' . $dest : $dest;
        // The basedir case is exercised below in the subprocess.
        if (!$book->save($path)) die("ordinary save failed\n");
        $other = new ExcelBook(null,null,$xlsx);
        if (!$other->loadFile($dest) || $other->getSheet(0)->read(1,1) !== 'new workbook') die("ordinary read failed\n");
        unlink($dest);
    }
}
echo "controls ok\n";
if (PHP_OS_FAMILY !== 'Linux' || ini_get('memory_hard_limit_percent') === false) {
    echo "Not applicable: deferred tracked allocator unavailable\n";
    return;
}
if (!is_readable('/proc/self/maps') || !function_exists('proc_open') ||
    !preg_match('~\s(/\S+/excel\.so)$~m', file_get_contents('/proc/self/maps'), $match)) die("child unavailable\n");
$env = getenv();
$env['USE_ZEND_ALLOC'] = '0';
$env['USE_TRACKED_ALLOC'] = '1';
function saveChild(array $args, array $env): array {
    $p = proc_open($args, [1=>['pipe','w'],2=>['redirect',1]], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return [proc_close($p),$out];
}
$php = [PHP_BINARY,'-n','-d',"extension={$match[1]}",'-d','memory_limit=-1','-d','memory_hard_limit_percent=150'];
[$rc,$out] = saveChild(array_merge($php,['-r','echo memory_get_usage(true)>0 ? "tracked" : "broken";']),$env);
if ($rc !== 0 || $out !== 'tracked') die("allocator probe failed\n");
$child = <<<'CODE'
[$_, $xlsx, $mode, $existing, $margin, $dest] = $argv;
$b = new ExcelBook(null,null,$xlsx==='1');
$b->addSheet('S')->write(1,1,'new workbook');
$raw = $b->save();
$rawLen = strlen($raw);
unset($raw);
if ($existing==='1') file_put_contents($dest,'old workbook');
if ($mode==='basedir' && ini_set('open_basedir',dirname($dest))===false) exit(42);
$path = $mode==='url' ? 'file://'.$dest : $dest;
$returned = false;
register_shutdown_function(static function() use($b,$dest,$existing,$xlsx,&$returned) {
    ini_set('memory_limit','-1');
    clearstatcache();
    $tmp = count(glob($dest.'.*.tmp') ?: []);
    $ok = $tmp===0 && $b->getSheet(0)->read(1,1)==='new workbook';
    if ($returned) {
        $other = new ExcelBook(null,null,$xlsx==='1');
        $ok = $ok && $other->loadFile($dest) && $other->getSheet(0)->read(1,1)==='new workbook';
    } else {
        $ok = $ok && ($existing==='1' ? file_get_contents($dest)==='old workbook' : !file_exists($dest));
    }
    echo $ok ? "\nshutdown unchanged\n" : "\nshutdown changed\n";
});
$room = (int)$margin + ($mode==='plain' ? 0 : $rawLen);
if (ini_set('memory_limit',(string)(memory_get_usage(true)+$room))===false) exit(43);
echo "saving\n";
$returned = $b->save($path);
echo $returned ? "success\n" : "unexpected return\n";
CODE;
// Each route crosses the staging allocations and includes a successful
// same-workload control. Test existing and absent destinations separately.
foreach (['0','1'] as $xlsx) {
    foreach (['plain','url','basedir'] as $mode) {
        foreach (['0','1'] as $existing) {
            $fatal = $success = 0;
            foreach ([512,640,768,896,1024,1280,8192] as $margin) {
                $dest = "$dir/$xlsx-$mode-$existing-$margin";
                [$rc,$out] = saveChild(array_merge($php,['-r',$child,'--',$xlsx,$mode,$existing,(string)$margin,$dest]),$env);
                if ($rc===255 && str_contains($out,"saving\n") && str_contains($out,'Allowed memory size') &&
                    str_contains($out,"shutdown unchanged\n") && !str_contains($out,"success\n")) ++$fatal;
                elseif ($rc===0 && str_contains($out,"success\n") && str_contains($out,"shutdown unchanged\n")) ++$success;
                else die("FAIL $xlsx $mode $existing $margin rc=$rc\n$out\n");
                if (file_exists($dest)) unlink($dest);
            }
            if (!$fatal || !$success) die("sweep did not cross staging allocations: $xlsx $mode $existing ($fatal/$success)\n");
        }
    }
}
echo "deferred staging cleanup ok\n";
?>
--CLEAN--
<?php
$dir = __DIR__ . '/329_save_work';
foreach (glob($dir.'/*') ?: [] as $file) unlink($file);
rmdir($dir);
?>
--EXPECTREGEX--
controls ok
(?:deferred staging cleanup ok|Not applicable: deferred tracked allocator unavailable)
