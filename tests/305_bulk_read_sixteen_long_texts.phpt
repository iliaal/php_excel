--TEST--
Bulk reads reuse up to sixteen interleaved long text and formula source strings
--EXTENSIONS--
excel
--FILE--
<?php
function verify(bool $ok): void {
    if (!$ok) throw new RuntimeException('incorrect long text reuse');
}

$notes = [];
for ($i = 0; $i < 17; $i++) {
    // Equal lengths and suffixes; each interior code must remain distinct.
    $notes[] = sprintf('Dispatch instruction %02d: ', $i)
        . str_repeat('keep the order protected and record handoff; ', 3);
}

foreach ([false, true] as $xlsx) {
    foreach ([false, true] as $formula) {
        $book = new ExcelBook(null, null, $xlsx);
        $sheet = $book->addSheet('Dispatch');
        // After sixteen misses, the first is still cached. The seventeenth distinct
        // note evicts it; a shorter prefix and a same-length difference
        // must not be mistaken for hits.
        $values = array_merge(array_slice($notes, 0, 16), [
            $notes[0], $notes[16], $notes[0] . ' Signed. ', $notes[0], $notes[1], $notes[16],
        ]);
        if ($formula) {
            $values = array_map(static fn($note) => 'IF(1=1,"' . $note . '","Hold")', $values);
        }
        $dtype = $formula ? ExcelFormat::AS_FORMULA : ExcelFormat::AS_TEXT;
        foreach ($values as $i => $value) {
            verify($sheet->write(1, $i + 1, $value, null, $dtype));
            if ($i > 0) verify($sheet->write($i + 1, 1, $value, null, $dtype));
        }
        $end = count($values);
        if ($formula) {
            $expected = [];
            for ($i = 1; $i <= $end; $i++) {
                $source = $sheet->read(1, $i);
                verify(is_string($source) && strlen($source) >= 32);
                $expected[] = $source;
            }
        } else {
            $expected = $values;
        }
        foreach (['readRow', 'readCol', 'readSparseRow', 'readSparseCol'] as $method) {
            $actual = $sheet->$method(1, 1, $end);
            verify(array_values($actual) === $expected);
            if (str_contains($method, 'Sparse')) verify(array_keys($actual) === range(1, $end));
        }
        $range = $sheet->readRange(1, 1, 1, $end);
        verify($range === [$expected]);
        $range[0][16][0] = 'X';
        verify($range[0][0] === $expected[0] && $range[0][18] === $expected[18]);
        verify($sheet->write(1, 1, $notes[16], null, ExcelFormat::AS_TEXT));
        verify($sheet->readRow(1, 1, 1) === [$notes[16]]);
    }
}

function dispatchPeak(array $notes, int $columns, bool $unique, bool $xlsx): int {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Dispatch');
    $rows = $columns === 8 ? 22 : 28; // At most 198 cells on the trial license.
    $expected = [];
    for ($r = 1; $r <= $rows; $r++) {
        $line = [(float) $r];
        for ($c = 0; $c < $columns; $c++) {
            $line[] = $notes[$c] . ($unique ? sprintf(' %03d', $r) : ' 000');
        }
        verify($sheet->writeRow($r, $line, 1));
        $expected[] = $line;
    }
    if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
    $start = memory_get_usage();
    $actual = $sheet->readRange(1, $rows, 1, $columns + 1, false);
    $peak = memory_get_peak_usage() - $start;
    verify($actual === $expected);
    return $peak;
}

function columnPeak(int $groups, bool $formula, bool $xlsx): int {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Dispatch');
    $values = [];
    for ($r = 1; $r <= 192; $r++) {
        $note = sprintf('Dispatch handling procedure %03d: ', ($r - 1) % $groups)
            . str_repeat('verify the package label before handoff; ', 3);
        $values[] = $formula ? 'IF(1=1,"' . $note . '","Hold")' : $note;
    }
    verify($sheet->writeCol(1, $values, 1, null, $formula ? ExcelFormat::AS_FORMULA : ExcelFormat::AS_TEXT));
    if ($formula) {
        // Compare the library's actual formula spelling, using another trial
        // workbook to avoid counting the single-cell reads against the bulk read.
        $copy = new ExcelBook(null, null, $xlsx);
        verify($copy->load($book->save()));
        $other = $copy->getSheet(0);
        for ($r = 1; $r <= 192; $r++) {
            $values[$r - 1] = $other->read($r, 1);
            verify(is_string($values[$r - 1]) && strlen($values[$r - 1]) >= 32);
        }
        unset($other, $copy);
    }
    if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
    $start = memory_get_usage();
    $actual = $sheet->readCol(1, 1, 192, $formula);
    $peak = memory_get_peak_usage() - $start;
    verify($actual === $values);
    return $peak;
}

foreach ([false, true] as $xlsx) {
    foreach ([6, 8] as $columns) {
        $repeated = dispatchPeak($notes, $columns, false, $xlsx);
        $unique = dispatchPeak($notes, $columns, true, $xlsx);
        if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
            && getenv('USE_ZEND_ALLOC') !== '0') {
            verify($repeated * 2 < $unique);
        }
    }
    foreach ([false, true] as $formula) {
        $twelve = columnPeak(12, $formula, $xlsx);
        $sixteen = columnPeak(16, $formula, $xlsx);
        $seventeen = columnPeak(17, $formula, $xlsx);
        $unique = columnPeak(192, $formula, $xlsx);
        if (function_exists('memory_reset_peak_usage') && PHP_INT_SIZE === 8 && !PHP_DEBUG
            && getenv('USE_ZEND_ALLOC') !== '0') {
            verify($twelve * 2 < $unique && $sixteen * 2 < $unique);
            // The seventeenth cyclic miss evicts the oldest before reuse.
            verify($seventeen > $sixteen * 2);
        }
    }
    echo $xlsx ? "XLSX values and reuse OK\n" : "XLS values and reuse OK\n";
}
?>
--EXPECT--
XLS values and reuse OK
XLSX values and reuse OK
