--TEST--
Date unpacking preserves PHP calendar parsing and timezone behavior for fixed-width fields
--EXTENSIONS--
excel
--FILE--
<?php
function expectedTimestamp(string $text): int|false {
    $date = DateTime::createFromFormat('!Y-m-d H:i:s', $text);
    if (!$date) {
        return false;
    }
    try {
        return $date->getTimestamp();
    } catch (Throwable) {
        // A valid parsed date may be outside the platform's integer range.
        return false;
    }
}
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    foreach ([false, true] as $date1904) {
        $book->setDate1904($date1904);
        foreach (['UTC', 'America/New_York', 'Asia/Kathmandu'] as $zone) {
            date_default_timezone_set($zone);
            foreach ([
                [1905, 1, 2, 3, 4, 5],
                [1969, 12, 31, 23, 59, 59],
                [2000, 2, 29, 0, 0, 0],
                [2024, 3, 10, 2, 30, 0], // DST gap
                [2024, 11, 3, 1, 30, 0], // DST fold
                [2024, 9, 8, 7, 6, 5],
                [9999, 12, 31, 23, 59, 59],
            ] as $fields) {
                $text = sprintf('%04d-%02d-%02d %02d:%02d:%02d', ...$fields);
                $want = expectedTimestamp($text);
                $errors = date_get_last_errors();
                $serial = $book->packDateValues(...$fields);
                if ($serial === false || $book->unpackDate($serial) !== $want
                    || date_get_last_errors() !== $errors) {
                    throw new RuntimeException("Incorrect result for $text in $zone");
                }
            }
            // A time-only serial bypasses calendar parsing.
            if ($book->unpackDate(0.5) !== 43200) {
                throw new RuntimeException('Incorrect time-only serial');
            }
            // The existing wider-year fallback preserves the parser's rejection.
            $wide = $book->packDateValues(10000, 2, 9, 3, 4, 5);
            if ($wide !== false && $book->unpackDate($wide) !== false) {
                throw new RuntimeException('Unexpected wide-year acceptance');
            }
        }
        if (!$date1904) {
            date_default_timezone_set('UTC');
            $want = expectedTimestamp('1900-02-29 00:00:00');
            $errors = date_get_last_errors();
            if ($book->unpackDate(60.0) !== $want || date_get_last_errors() !== $errors) {
                throw new RuntimeException('Incorrect fictitious leap-day result or diagnostic');
            }
        }
    }
}
echo "Date results and parser diagnostics preserved\n";
?>
--EXPECT--
Date results and parser diagnostics preserved
