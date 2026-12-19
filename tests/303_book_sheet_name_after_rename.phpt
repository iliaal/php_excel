--TEST--
Book::getSheetName returns the current XLS sheet name and retains metadata-only lookup
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $book->addSheet('Production')->write(1, 0, 'orders');
    $book->addSheet('Unchanged');
    $bytes = $book->save();
    $loaded = new ExcelBook(null, null, $xlsx);
    if (!$loaded->load($bytes)) {
        throw new RuntimeException('load failed');
    }

    $sheet = $loaded->getSheet(0);
    $sheet->setName('Expédition');
    var_dump($sheet->name(), $loaded->getSheetName(0), $loaded->getSheetName(1));
    var_dump($loaded->getSheetByName('Expédition')->read(1, 0));
    var_dump(@$loaded->getSheetName(-1), $loaded->getSheetName(2));

    $info = new ExcelBook(null, null, $xlsx);
    $path = tempnam(sys_get_temp_dir(), 'excel-sheet-names-');
    try {
        if (file_put_contents($path, $bytes) !== strlen($bytes) || !$info->loadInfo($path)) {
            throw new RuntimeException('metadata load failed');
        }
    } finally {
        unlink($path);
    }
    var_dump($info->getSheetName(0), $info->getSheetName(1));
}
?>
--EXPECT--
string(11) "Expédition"
string(11) "Expédition"
string(9) "Unchanged"
string(6) "orders"
bool(false)
bool(false)
string(10) "Production"
string(9) "Unchanged"
string(11) "Expédition"
string(11) "Expédition"
string(9) "Unchanged"
string(6) "orders"
bool(false)
bool(false)
string(10) "Production"
string(9) "Unchanged"
