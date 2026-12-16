--TEST--
ExcelSheet::rowColToAddr preserves A1 carries, absolute flags and workbook edges
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Addresses');
    $cases = [
        [0, 0, 'A', '1'],
        [8, 25, 'Z', '9'],
        [9, 26, 'AA', '10'],
        [98, 255, 'IV', '99'],
        [65535, 255, 'IV', '65536'],
    ];
    if ($xlsx) {
        $cases[] = [99, 701, 'ZZ', '100'];
        $cases[] = [999, 702, 'AAA', '1000'];
        $cases[] = [1048575, 16383, 'XFD', '1048576'];
    }
    foreach ([false, true] as $r1c1) {
        $book->setRefR1C1($r1c1);
        foreach ($cases as [$row, $col, $letters, $digits]) {
            foreach ([false, true] as $rowRelative) {
                foreach ([false, true] as $colRelative) {
                    $want = ($colRelative ? '' : '$') . $letters
                        . ($rowRelative ? '' : '$') . $digits;
                    $actual = $sheet->rowColToAddr($row, $col, $rowRelative, $colRelative);
                    if ($actual !== $want
                        || $sheet->addrToRowCol($actual) !== [
                            'row' => $row, 'column' => $col,
                            'col_relative' => $colRelative, 'row_relative' => $rowRelative,
                        ]) {
                        echo "bad address: $want\n";
                    }
                }
            }
        }
    }
}
echo "All A1 addresses matched\n";
?>
--EXPECT--
All A1 addresses matched
