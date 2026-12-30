--TEST--
Bulk date writes preserve timestamp values across a sixteen-entry cache boundary
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    foreach ([false, true] as $date1904) {
        foreach (['UTC', 'America/Toronto'] as $zone) {
            date_default_timezone_set($zone);
            $dates = [-1, 0];
            for ($i = 0; $i < 15; ++$i) {
                $dates[] = strtotime(sprintf('2026-03-%02d 08:15:%02d', $i + 2, $i));
            }
            foreach ([15, 16, 17] as $distinct) {
                foreach (['Row', 'Col'] as $axis) {
                    foreach ([-3000000000.0, INF] as $badValue) {
                        // Separate books keep repeated reads below the trial limit.
                        $book = new ExcelBook(null, null, $xlsx);
                        $book->setDate1904($date1904);
                        $sheet = $book->addSheet('Two-week shift assignments');
                        $format = $book->addFormat();
                        $values = [];
                        for ($i = 0; $i < 51; ++$i) {
                            $date = $dates[$i % $distinct];
                            // Float timestamps are packed at whole-second precision.
                            $values[] = $i % 2 ? $date + ($date < 0 ? -0.75 : 0.75) : $date;
                        }
                        $values[] = null;
                        $values[] = $dates[0];
                        $expected = array_map(static fn($v) => $v === null ? null : $book->packDate((int)$v), $values);
                        $last = count($values) + 1;
                        $writer = "write$axis";
                        $reader = "read$axis";
                        if (!$sheet->$writer(2, $values, 2, $format, ExcelFormat::AS_DATE)
                            || $sheet->$reader(2, 2, $last, false) !== $expected) {
                            throw new RuntimeException("timestamp mismatch: $zone/$distinct/$axis");
                        }
                        // Every proposed timestamp differs from the stored
                        // prefix, so even writing just the first cell before
                        // rejection must be detected in every cache-size case.
                        $proposed = array_map(static fn($date) => $date + 30 * 86400, $dates);
                        $proposedSerials = array_map(static fn($date) => $book->packDate($date), $proposed);
                        foreach ($proposedSerials as $i => $serial) {
                            if ($serial === false || $serial === $expected[$i]) {
                                throw new RuntimeException("unchanged rejection sentinel: $zone/$distinct/$axis/$i");
                            }
                        }
                        $bad = [...$proposed, $badValue];
                        set_error_handler(static fn() => true);
                        $ok = $sheet->$writer(2, $bad, 2, $format, ExcelFormat::AS_DATE);
                        restore_error_handler();
                        if ($ok !== false || $sheet->$reader(2, 2, $last, false) !== $expected) {
                            throw new RuntimeException("rejected write changed cells: $zone/$distinct/$axis");
                        }
                    }
                }
            }
        }
        echo ($xlsx ? 'XLSX' : 'XLS'), ' ', ($date1904 ? '1904' : '1900'), " OK\n";
    }
}
?>
--EXPECT--
XLS 1900 OK
XLS 1904 OK
XLSX 1900 OK
XLSX 1904 OK
