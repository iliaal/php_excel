--TEST--
ExcelBook::setLoadCallback() reports progress, can be cleared, and a throwing callback leaves the book unchanged (libxl 5.3.0+)
--EXTENSIONS--
excel
--SKIPIF--
<?php if (!method_exists("ExcelBook", "setLoadCallback")) print "skip libxl < 5.3.0"; ?>
--FILE--
<?php
function make_xlsx(string $label): string {
    $b = new ExcelBook(null, null, true);
    $s = $b->addSheet("S");
    for ($r = 1; $r <= 40; $r++) {
        $s->write($r, 1, "$label row $r with some padding text");
        $s->write($r, 2, $r * 1.5);
    }
    return $b->save();
}
$data = make_xlsx("first");
$other = make_xlsx("second");

function check_progress(string $tag, array $seen): void {
    $sorted = $seen;
    sort($sorted);
    $ok = count($seen) > 0 && $seen === $sorted && min($seen) >= 0 && max($seen) <= 100;
    echo "$tag: ", $ok ? "monotonic progress" : "bad progress " . json_encode($seen), "\n";
}

$book = new ExcelBook(null, null, true);
$seen = [];
var_dump($book->setLoadCallback(function (int $p) use (&$seen) { $seen[] = $p; }, 200));
var_dump($book->load($data));
check_progress("load", $seen);

$file = tempnam(sys_get_temp_dir(), "xl");
file_put_contents($file, $other);
$seen = [];
var_dump($book->loadFile($file));
check_progress("loadFile", $seen);
unlink($file);

echo "step 0: "; var_dump(@$book->setLoadCallback(fn($p) => null, 0));
echo "step 2**31: "; var_dump(@$book->setLoadCallback(fn($p) => null, 2 ** 31));

// Cleared callback is not called.
var_dump($book->setLoadCallback(null));
$seen = [];
var_dump($book->load($data));
echo "after clear: ", count($seen), " calls\n";

// A throwing callback: the exception propagates and the book keeps its contents.
$book->load($data);
$book->setLoadCallback(function (int $p) { throw new RuntimeException("stop at $p"); }, 200);
try {
    var_dump($book->load($other));
} catch (RuntimeException $e) {
    echo "caught: ", preg_replace('/\d+/', 'N', $e->getMessage()), "\n";
}
echo "kept: ", $book->getSheet(0)->read(1, 1), "\n";

// A callback that removes itself stops being called.
$calls = 0;
$book->setLoadCallback(function (int $p) use ($book, &$calls) { $calls++; $book->setLoadCallback(null); }, 100);
var_dump($book->load($other));
echo "self-clearing calls: $calls\n";
echo "loaded: ", $book->getSheet(0)->read(1, 1), "\n";

// A nested load on another book from inside the callback.
$inner = new ExcelBook(null, null, true);
$innerSeen = [];
$inner->setLoadCallback(function (int $p) use (&$innerSeen) { $innerSeen[] = $p; }, 200);
$outerSeen = [];
$nested = false;
$book->setLoadCallback(function (int $p) use ($inner, $other, &$outerSeen, &$nested) {
    $outerSeen[] = $p;
    if (!$nested) {
        $nested = true;
        $inner->load($other);
    }
}, 200);
var_dump($book->load($data));
check_progress("outer", $outerSeen);
check_progress("inner", $innerSeen);
echo "inner loaded: ", $inner->getSheet(0)->read(1, 1), "\n";

// A callback that closes over its book is collectable.
$cyc = new ExcelBook(null, null, true);
$cyc->setLoadCallback(function ($p) use ($cyc) {});
unset($cyc);
echo "collected: ", gc_collect_cycles() > 0 ? "yes" : "no", "\n";
?>
--EXPECT--
bool(true)
bool(true)
load: monotonic progress
bool(true)
loadFile: monotonic progress
step 0: bool(false)
step 2**31: bool(false)
bool(true)
bool(true)
after clear: 0 calls
caught: stop at N
kept: first row 1 with some padding text
bool(true)
self-clearing calls: 1
loaded: second row 1 with some padding text
bool(true)
outer: monotonic progress
inner: monotonic progress
inner loaded: second row 1 with some padding text
collected: yes
