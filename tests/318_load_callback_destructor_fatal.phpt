--TEST--
A fatal error in a load callback result destructor restores the load state
--EXTENSIONS--
excel
--SKIPIF--
<?php if (!method_exists('ExcelBook', 'setLoadCallback')) die('skip libxl < 5.3.0'); ?>
--FILE--
<?php
$src = new ExcelBook(null, null, true);
$src->addSheet('S')->write(1, 1, 'before');
$data = $src->save();
class FatalResult {
    public function __destruct() {
        eval('class DestructorFatal {}');
        eval('class DestructorFatal {}');
    }
}
$book = new ExcelBook(null, null, true);
$book->addSheet('Original');
register_shutdown_function(function () use ($book) {
    echo 'shutdown: ', $book->getSheetName(0), "\n";
    try {
        $book->__construct(null, null, true);
        echo "load state restored\n";
    } catch (Error $e) {
        echo $e->getMessage(), "\n";
    }
});
$book->setLoadCallback(fn(int $percent) => new FatalResult(), 100);
$book->load($data);
echo "not reached\n";
?>
--EXPECTF--
Fatal error: Cannot %sclass DestructorFatal%s on line %d
shutdown: Original
load state restored
