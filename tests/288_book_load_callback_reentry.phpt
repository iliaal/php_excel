--TEST--
ExcelBook::setLoadCallback() blocks fiber switches and book reinitialization, and keeps the registering scope (libxl 5.3.0+)
--EXTENSIONS--
excel
--SKIPIF--
<?php if (!method_exists("ExcelBook", "setLoadCallback")) print "skip libxl < 5.3.0"; ?>
--FILE--
<?php
$src = new ExcelBook(null, null, true);
$s = $src->addSheet("S");
for ($r = 1; $r <= 30; $r++) {
    $s->write($r, 1, "row $r with some padding text");
}
$data = $src->save();

// Fiber::suspend() from the callback throws instead of interleaving loads.
$book = new ExcelBook(null, null, true);
$book->setLoadCallback(function (int $p) { Fiber::suspend(); }, 100);
$fiber = new Fiber(function () use ($book, $data) {
    try {
        $book->load($data);
        echo "fiber: loaded\n";
    } catch (FiberError $e) {
        echo "fiber: ", get_class($e), "\n";
    }
});
$fiber->start();
echo "fiber terminated: "; var_dump($fiber->isTerminated());

// __construct() and setLocale() on the loading book are refused.
$book = new ExcelBook(null, null, true);
$book->setLoadCallback(function (int $p) use ($book) {
    try {
        $book->__construct(null, null, false);
    } catch (Error $e) {
        echo "construct: ", $e->getMessage(), "\n";
    }
    echo "setLocale: "; var_dump(@$book->setLocale("C"));
    $book->setLoadCallback(null);
}, 100);
var_dump($book->load($data));
echo "still xlsx: "; var_dump($book->getSheet(0)->write(70000, 1, "x"));
echo "construct after load: "; var_dump($book->__construct(null, null, true));

// A private method registered from inside its class is callable from outside.
class Tracker {
    public int $calls = 0;
    public function attach(ExcelBook $b): void {
        $b->setLoadCallback([$this, "tick"], 100);
    }
    private function tick(int $p): void {
        $this->calls++;
    }
}
$t = new Tracker();
$book = new ExcelBook(null, null, true);
$t->attach($book);
var_dump($book->load($data));
echo "private callback called: "; var_dump($t->calls > 0);

// __call trampolines work too.
class Magic {
    public int $calls = 0;
    public function __call($name, $args) { $this->calls++; }
}
$m = new Magic();
$book->setLoadCallback([$m, "anything"], 100);
var_dump($book->load($data));
echo "__call callback called: "; var_dump($m->calls > 0);
echo "step 0 with trampoline: "; var_dump(@$book->setLoadCallback([$m, "other"], 0));
?>
--EXPECT--
fiber: FiberError
fiber terminated: bool(true)
construct: Cannot reinitialize a workbook from its own load callback
setLocale: bool(false)
bool(true)
still xlsx: bool(true)
construct after load: NULL
bool(true)
private callback called: bool(true)
bool(true)
__call callback called: bool(true)
step 0 with trampoline: bool(false)
