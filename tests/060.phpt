--TEST--
getSheetByName() tests
--EXTENSIONS--
excel
--FILE--
<?php 
	$x = new ExcelBook();
	for ($i = 0; $i < 5; $i++) {
		$x->addSheet("Sheet " . $i);
	}

	var_dump($x->getSheetByName("Sheet 3"));
	var_dump($x->getSheetByName("sheet 2"));
	var_dump($x->getSheetByName("sheet 2", true));

    foreach ([false, true] as $xlsx) {
        $book = new ExcelBook(null, null, $xlsx);
        $book->addSheet('Production 001')->write(1, 0, 'first');
        $book->addSheet('Production 012')->write(1, 0, 'last');
        $book->addSheet('Résumé hebdomadaire')->write(1, 0, 'summary');

        $loaded = new ExcelBook(null, null, $xlsx);
        if (!$loaded->load($book->save())) {
            throw new RuntimeException('load failed');
        }
        if ($loaded->getSheetByName('production 012') !== false
            || $loaded->getSheetByName('production 012', true)->read(1, 0) !== 'last'
            || $loaded->getSheetByName('Production') !== false
            || $loaded->getSheetByName('not present') !== false
            || $loaded->getSheetByName('Résumé hebdomadaire')->read(1, 0) !== 'summary') {
            throw new RuntimeException('wrong lookup result');
        }
        $loaded->getSheet(1)->setName('Production renamed');
        if ($loaded->getSheetByName('Production 012') !== false
            || $loaded->getSheetByName('Production renamed')->read(1, 0) !== 'last') {
            throw new RuntimeException('lookup is stale after rename');
        }
        echo $xlsx ? "XLSX lookup OK\n" : "XLS lookup OK\n";
    }
?>
--EXPECT--
object(ExcelSheet)#2 (0) {
}
bool(false)
object(ExcelSheet)#2 (0) {
}
XLS lookup OK
XLSX lookup OK
