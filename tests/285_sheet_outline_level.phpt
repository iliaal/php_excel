--TEST--
ExcelSheet::rowOutlineLevel() and colOutlineLevel() report nested groups and survive a save (libxl 5.3.0+)
--EXTENSIONS--
excel
--SKIPIF--
<?php if (!method_exists("ExcelSheet", "rowOutlineLevel")) print "skip libxl < 5.3.0"; ?>
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $tag = $xlsx ? "xlsx" : "xls";
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet("S");
    for ($r = 1; $r < 8; $r++) {
        $sheet->write($r, 1, $r);
    }
    $sheet->groupRows(2, 5);
    $sheet->groupRows(3, 4);
    $sheet->groupCols(2, 3, true);

    $rows = [];
    for ($r = 1; $r <= 6; $r++) {
        $rows[] = $sheet->rowOutlineLevel($r);
    }
    $cols = [];
    for ($c = 1; $c <= 4; $c++) {
        $cols[] = $sheet->colOutlineLevel($c);
    }
    echo "$tag rows 1-6: ", implode(",", $rows), "\n";
    echo "$tag cols 1-4: ", implode(",", $cols), "\n";

    $copy = new ExcelBook(null, null, $xlsx);
    $copy->load($book->save());
    $s2 = $copy->getSheet(0);
    echo "$tag reloaded row 3: ", $s2->rowOutlineLevel(3), ", col 2: ", $s2->colOutlineLevel(2), "\n";

    echo "$tag row -1: "; var_dump(@$sheet->rowOutlineLevel(-1));
    echo "$tag col -1: "; var_dump(@$sheet->colOutlineLevel(-1));
    echo "$tag row past max: "; var_dump(@$sheet->rowOutlineLevel($xlsx ? 1048576 : 65536));
    echo "$tag col past max: "; var_dump(@$sheet->colOutlineLevel($xlsx ? 16384 : 256));
}
?>
--EXPECT--
xls rows 1-6: 0,1,2,2,1,0
xls cols 1-4: 0,1,1,0
xls reloaded row 3: 2, col 2: 1
xls row -1: bool(false)
xls col -1: bool(false)
xls row past max: bool(false)
xls col past max: bool(false)
xlsx rows 1-6: 0,1,2,2,1,0
xlsx cols 1-4: 0,1,1,0
xlsx reloaded row 3: 2, col 2: 1
xlsx row -1: bool(false)
xlsx col -1: bool(false)
xlsx row past max: bool(false)
xlsx col past max: bool(false)
