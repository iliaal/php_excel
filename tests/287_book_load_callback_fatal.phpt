--TEST--
A fatal error inside an ExcelBook::setLoadCallback() callback does not unwind through LibXL (libxl 5.3.0+)
--EXTENSIONS--
excel
--SKIPIF--
<?php if (!method_exists("ExcelBook", "setLoadCallback")) print "skip libxl < 5.3.0"; ?>
--FILE--
<?php
$src = new ExcelBook(null, null, true);
$src->addSheet("S")->write(1, 1, "before");
$data = $src->save();

$book = new ExcelBook(null, null, true);
$book->load($data);
register_shutdown_function(function () use ($book) {
    echo "shutdown: ", $book->getSheet(0)->read(1, 1), "\n";
});
$book->setLoadCallback(function (int $p) {
    eval('class LoadCallbackFatal {}');
    eval('class LoadCallbackFatal {}');
}, 100);
$book->load($data);
echo "not reached\n";
?>
--EXPECTF--
Fatal error: Cannot %sclass LoadCallbackFatal%s on line %d
shutdown: before
