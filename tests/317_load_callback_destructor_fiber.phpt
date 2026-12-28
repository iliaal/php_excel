--TEST--
Load callback return values and callable destructors cannot suspend a Fiber
--EXTENSIONS--
excel
--SKIPIF--
<?php if (!method_exists('ExcelBook', 'setLoadCallback')) die('skip libxl < 5.3.0'); ?>
--FILE--
<?php
$src = new ExcelBook(null, null, true);
$sheet = $src->addSheet('S');
for ($i = 1; $i <= 30; $i++) $sheet->write($i, 1, "row $i with padding text");
$data = $src->save();
class Result {
    public function __destruct() { Fiber::suspend(); }
}
class Callback {
    public function __construct(private ExcelBook $book) {}
    public function __invoke(int $percent) { $this->book->setLoadCallback(null); }
    public function __destruct() { Fiber::suspend(); }
}
foreach (['result', 'callable'] as $kind) {
    echo $kind, "\n";
    $book = new ExcelBook(null, null, true);
    $book->addSheet('Original');
    if ($kind === 'result') {
        $book->setLoadCallback(function () use ($book) {
            $book->setLoadCallback(null);
            return new Result();
        }, 100);
    } else {
        $book->setLoadCallback(new Callback($book), 100);
    }
    $fiber = new Fiber(function () use ($book, $data) {
        try {
            $book->load($data);
            echo "unexpected success\n";
        } catch (FiberError $e) {
            echo "FiberError\n";
        }
    });
    $fiber->start();
    var_dump($fiber->isTerminated());
    if ($fiber->isSuspended()) $fiber->resume();
    var_dump($book->getSheetName(0));
    var_dump($book->load($data));
}
?>
--EXPECT--
result
FiberError
bool(true)
string(8) "Original"
bool(true)
callable
FiberError
bool(true)
string(8) "Original"
bool(true)
