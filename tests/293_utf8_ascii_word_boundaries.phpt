--TEST--
UTF-8 text survives ASCII word boundaries and header/footer limits count characters
--EXTENSIONS--
excel
--FILE--
<?php
foreach ([false, true] as $xlsx) {
    $book = new ExcelBook(null, null, $xlsx);
    $sheet = $book->addSheet('Text');
    $values = [];
    for ($i = 0; $i < 8; ++$i) {
        $values[] = str_repeat('A', 16 + $i) . 'é東京' . str_repeat('z', 25 - $i);
    }
    if (!$sheet->writeRow(1, $values, 1, null, ExcelFormat::AS_TEXT)
        || !$sheet->writeCol(0, $values, 2, null, ExcelFormat::AS_TEXT)
        || $sheet->readRow(1, 1, 8, false) !== $values
        || $sheet->readCol(0, 2, 9, false) !== $values) {
        throw new RuntimeException('Text did not round trip');
    }

    for ($i = 0; $i < 8; ++$i) {
        $bad = str_repeat('A', 16 + $i) . "\xC3" . str_repeat('z', 25 - $i);
        $warning = null;
        set_error_handler(static function (int $level, string $message) use (&$warning): bool {
            $warning = [$level, $message];
            return true;
        });
        try {
            if ($sheet->writeRow(10, ['unchanged', $bad], 1, null, ExcelFormat::AS_TEXT) !== false
                || $warning !== [E_WARNING, 'ExcelSheet::writeRow(): writeRow: value for column 2 cannot be written: string contains invalid UTF-8; no cells were modified']
                || $sheet->read(10, 1) !== '') {
                throw new RuntimeException("Invalid byte accepted at offset $i");
            }
        } finally {
            restore_error_handler();
        }
    }

    $limit = str_repeat('A', 248) . 'é東京abc' . 'z';
    foreach (['Header', 'Footer'] as $name) {
        $set = "set$name";
        $get = strtolower($name);
        if (!$sheet->$set($limit, 0.5) || $sheet->$get() !== $limit) {
            throw new RuntimeException("$name: valid 255-character text was rejected");
        }
        $warning = null;
        set_error_handler(static function (int $level, string $message) use (&$warning): bool {
            $warning = [$level, $message];
            return true;
        });
        try {
            if ($sheet->$set($limit . 'B', 0.5) !== false
                || $warning !== [E_WARNING, "ExcelSheet::$set(): Header/footer text too long, maximum is 255 characters"]
                || $sheet->$get() !== $limit) {
                throw new RuntimeException("$name: limit or existing value changed");
            }
        } finally {
            restore_error_handler();
        }
    }
    echo $xlsx ? "XLSX ok\n" : "XLS ok\n";
}
?>
--EXPECT--
XLS ok
XLSX ok
