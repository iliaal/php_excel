--TEST--
Date conversion follows PHP's timezone and rejects timestamps outside PHP's integer range
--EXTENSIONS--
excel
--ENV--
TZ=UTC
--INI--
date.timezone=America/New_York
--FILE--
<?php
$book = new ExcelBook();
foreach (['1969-12-31 12:00:00', '2024-01-15 12:30:45', '2024-07-15 12:30:45'] as $date) {
    $timestamp = strtotime($date);
    $parts = array_map('intval', explode(' ', date('Y n j G i s', $timestamp)));
    $serial = $book->packDateValues(...$parts);
    var_dump($book->unpackDate($serial) === $timestamp);
    var_dump($book->packDate($timestamp) === $serial);
}
var_dump($book->unpackDate(0.0));
var_dump($book->unpackDate(0.5));
var_dump($book->unpackDate($book->packDateValues(0, 0, 0, 12, 30, 0)));
date_default_timezone_set('UTC');
$beyond32 = $book->unpackDate($book->packDateValues(2038, 1, 19, 3, 14, 8));
var_dump(PHP_INT_SIZE === 4 ? $beyond32 === false : $beyond32 === 2147483648);
var_dump($book->unpackDate($book->packDateValues(2038, 1, 19, 3, 14, 7)) === 2147483647);
var_dump($book->unpackDate($book->packDateValues(1901, 12, 13, 20, 45, 52)) === -2147483647 - 1);
$before32 = $book->unpackDate($book->packDateValues(1901, 12, 13, 20, 45, 51));
var_dump(PHP_INT_SIZE === 4 ? $before32 === false : $before32 === -2147483649);
// Fixed-width date fields still follow local time, preserve zeroes, and
// round-trip year widths beyond four digits when the platform can hold them.
foreach ([false, true] as $xlsx) {
    $workbook = new ExcelBook(null, null, $xlsx);
    $sheet = $workbook->addSheet('Date writes');
    $first = gmmktime(3, 4, 5, 2, 9, 2024);
    $second = gmmktime(23, 59, 58, 11, 29, 2024);
    $row = [$first, $second + 0.75];
    $ok = $sheet->write(1, 1, $first, null, ExcelFormat::AS_DATE)
        && $sheet->writeRow(2, $row, 1, null, ExcelFormat::AS_DATE)
        && $sheet->writeCol(3, $row, 1, null, ExcelFormat::AS_DATE);
    var_dump($ok
        && $sheet->read(1, 1) === $first
        && $sheet->readRow(2, 1, 2) === [$first, $second]
        && $sheet->readCol(3, 1, 2) === [$first, $second]);
}
// Exercise a hit and replacement, int/float equivalence, and call-local timezone.
foreach ([false, true] as $xlsx) {
    $workbook = new ExcelBook(null, null, $xlsx);
    $sheet = $workbook->addSheet('Repeated dates');
    $numberFormat = $workbook->addFormat(); // Read the packed serial, not a timestamp.
    $a = gmmktime(6, 4, 37, 2, 9, 2024);
    $b = gmmktime(23, 59, 18, 11, 29, 2024);
    $values = [$a, $b, $a, $a + 0.75, null, $a];
    foreach ([true, false] as $row) {
        $initialSerial = null;
        foreach (['UTC', 'America/New_York'] as $zone) {
            date_default_timezone_set($zone);
            $serial = $workbook->packDate($a);
            if ($initialSerial !== null) {
                // A same-timestamp call must not reuse the previous timezone's serial.
                $written = $row
                    ? $sheet->writeRow(6, [$a, $a], 3, $numberFormat, ExcelFormat::AS_DATE)
                    : $sheet->writeCol(13, [$a, $a], 3, $numberFormat, ExcelFormat::AS_DATE);
                $actual = $row ? $sheet->readRow(6, 3, 4) : $sheet->readCol(13, 3, 4);
                if (!$written || $actual !== [$serial, $serial]) {
                    throw new RuntimeException('Incorrect cached date serial for ' . $zone);
                }
            }
            $other = $workbook->packDate($b);
            $want = [$serial, $other, $serial, $serial, null, $serial];
            $written = $row
                ? $sheet->writeRow(5, $values, 3, $numberFormat, ExcelFormat::AS_DATE)
                : $sheet->writeCol(12, $values, 3, $numberFormat, ExcelFormat::AS_DATE);
            $actual = $row ? $sheet->readRow(5, 3, 8) : $sheet->readCol(12, 3, 8);
            if (!$written || $actual !== $want || $serial === $initialSerial) {
                throw new RuntimeException('Incorrect cached date serial for ' . $zone);
            }
            $initialSerial = $serial;
        }
    }
}
date_default_timezone_set('UTC');
echo "bulk date cache preserves values and timezone\n";
$book->setDate1904(true);
var_dump($book->packDate(gmmktime(12, 30, 45, 1, 1, 1904)) === false
    && $book->packDate(gmmktime(0, 0, 0, 1, 2, 1904)) === 1.0);
if (PHP_INT_SIZE >= 8) {
    $book->setDate1904(false);
    var_dump($book->packDate(gmmktime(3, 4, 5, 2, 9, 10000))
        === $book->packDateValues(10000, 2, 9, 3, 4, 5));
    var_dump($book->packDate(PHP_INT_MIN) === false
        && $book->packDate(PHP_INT_MAX) === false
        && $book->packDate(gmmktime(0, 0, 0, 1, 1, 2147483648)) === false);
} else {
    var_dump(true, true);
}
?>
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
int(0)
int(43200)
int(45000)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bulk date cache preserves values and timezone
bool(true)
bool(true)
bool(true)
