--TEST--
Single AS_DATE writes preserve the current timezone, date system, format and rejection behavior
--EXTENSIONS--
excel
--FILE--
<?php
$dates = [0, -1, 1706966048, 1710053999, 1710054000, 1730613599, 1730613600, 2147483647];
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Dispatch');
    $format = $book->addFormat();
    foreach ([false, true, false] as $date1904) {
        $book->setDate1904($date1904);
        foreach (['UTC', 'America/Toronto', 'Asia/Kolkata', 'UTC'] as $zone) {
            date_default_timezone_set($zone);
            foreach ($dates as $i => $ts) {
                $value = $i % 2 ? $ts + 0.75 : $ts;
                if ($i === 7) {
                    $value = (float) $ts; // No fractional overflow at the 32-bit limit.
                }
                $expected = $book->packDate((int) $value);
                $ok = $sheet->write(2, 1, $value, $format, ExcelFormat::AS_DATE);
                if (!$ok || $sheet->read(2, 1) !== $expected) {
                    throw new RuntimeException('Serial mismatch for ' . $zone);
                }
            }
        }
    }
    date_default_timezone_set('UTC');
    // A separate call with no format must still apply the shared date format.
    var_dump($sheet->write(3, 1, 1706966048.75, null, ExcelFormat::AS_DATE)
        && $sheet->isDate(3, 1) && $sheet->read(3, 1) === 1706966048);
    $sheet->write(4, 1, 'keep');
    foreach ([NAN, INF, -INF, -(float) PHP_INT_MIN, -3000000000.0, '1706966048', []] as $invalid) {
        $warnings = [];
        set_error_handler(static function ($severity, $message) use (&$warnings) {
            $warnings[] = $severity;
            return true;
        });
        $ok = $sheet->write(4, 1, $invalid, null, ExcelFormat::AS_DATE);
        restore_error_handler();
        if ($ok !== false || $warnings !== [E_WARNING] || $sheet->read(4, 1) !== 'keep') {
            throw new RuntimeException('Invalid timestamp modified cell');
        }
    }
    var_dump($sheet->write(4, 1, null, $format, ExcelFormat::AS_DATE)
        && $sheet->read(4, 1) === null);
    var_dump($sheet->write(5, 1, 1706966048, $format) && $sheet->read(5, 1) === 1706966048.0);
    var_dump($sheet->write(5, 2, '1706966048', $format, ExcelFormat::AS_TEXT)
        && $sheet->read(5, 2) === '1706966048');
}
?>
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
