# php_excel

[![Tests](https://github.com/iliaal/php_excel/actions/workflows/tests.yml/badge.svg)](https://github.com/iliaal/php_excel/actions/workflows/tests.yml)
[![Windows Build](https://github.com/iliaal/php_excel/actions/workflows/windows.yml/badge.svg)](https://github.com/iliaal/php_excel/actions/workflows/windows.yml)
[![Stars](https://img.shields.io/github/stars/iliaal/php_excel)](https://github.com/iliaal/php_excel/stargazers)
[![Version](https://img.shields.io/github/v/release/iliaal/php_excel)](https://github.com/iliaal/php_excel/releases)
[![License: PHP-3.01](https://img.shields.io/badge/License-PHP--3.01-green.svg)](http://www.php.net/license/3_01.txt)
[![Follow @iliaa](https://img.shields.io/badge/Follow-@iliaa-000000?style=flat&logo=x&logoColor=white)](https://x.com/intent/follow?screen_name=iliaa)

![php_excel: 7-10× faster Excel I/O for PHP](images/php_excel-hero.jpg)

Native C extension for reading and writing Excel files in PHP, powered by [LibXL](http://www.libxl.com/). 7-10× faster than PhpSpreadsheet with substantially lower memory pressure. Full XLS and XLSX support: rich text, conditional formatting, formulas, autofilters, form controls, embedded charts, and structured tables. PHP 8.1+ minimum. 2.0 ground-up modernization shipped April 2026.

## 🚀 Install

### Unix source builds

The PIE and manual commands below build the extension from source. Source
builds require [LibXL](https://www.libxl.com/) headers version 4.6.0 or later
and the corresponding library. Some APIs require a newer LibXL version.

LibXL 5.3.0 changed font sizes from integers to doubles, so an extension built
against LibXL headers older than 5.3.0 does not work with LibXL 5.3.0 or later,
and the reverse. Starting with php_excel 3.0.0, a mismatch disables the
extension at startup with a warning. Rebuild it whenever you upgrade LibXL
across 5.3.0.

Via [PIE](https://github.com/php/pie) (PHP Foundation's PECL successor):

```bash
pie install iliaal/php-excel \
  --with-libxl-incdir=/path/to/libxl/include_c \
  --with-libxl-libdir=/path/to/libxl/lib64
```

Or build from source:

```bash
phpize
./configure --with-excel \
  --with-libxl-incdir=/path/to/libxl/include_c \
  --with-libxl-libdir=/path/to/libxl/lib64
make
sudo make install
```

Then add `extension=excel.so` to your `php.ini`.

LibXL is a commercial library. Download it from [libxl.com](https://www.libxl.com/)
and point the configure flags at the appropriate header and library directories.

### Windows release archives

Check the assets for the [release you want](https://github.com/iliaal/php_excel/releases)
and select the archive matching your PHP minor version, architecture (x86 or
x64), and thread-safety mode (TS or NTS). Both
[3.0.0](https://github.com/iliaal/php_excel/releases/tag/3.0.0) and
[2.10.0](https://github.com/iliaal/php_excel/releases/tag/2.10.0) list all four
variants for each PHP minor from 8.1 through 8.6.

- **php_excel 3.0.0:** Use LibXL 5.3.0 with these archives. If PHP loads a
  `libxl.dll` older than 5.3.0, php_excel disables itself at startup and warns.
- **php_excel 2.10.0:** Use LibXL 5.2.0.1 with these archives. Do not substitute
  a 5.3.0 or newer `libxl.dll`. This release has no startup check for the ABI
  change: the extension can load without warning and corrupt the stack when
  `ExcelBook::getDefaultFont()` is called.

## 🛠️ Getting started

```php
<?php
$book = new ExcelBook(null, null, true); // xlsx mode

$sheet = $book->addSheet('Sheet1');

$data = [
    [1, 1500, 'John', 'Doe'],
    [2,  750, 'Jane', 'Doe'],
];

$row = 1;
foreach ($data as $item) {
    $sheet->writeRow($row++, $item);
}

// formula
$sheet->write($row, 1, '=SUM(B1:B3)');

// untrusted input: AS_TEXT stores the string verbatim, with no '=' formula
// promotion. It takes a string, so cast first. See SECURITY.md.
$sheet->write($row, 2, (string) $userSuppliedValue, null, ExcelFormat::AS_TEXT);

// date with format
$dateFormat = new ExcelFormat($book);
$dateFormat->numberFormat(ExcelFormat::NUMFORMAT_DATE);
$sheet2 = $book->addSheet('Sheet2');
$sheet2->write(1, 0, (new DateTime('2024-08-02'))->getTimestamp(), $dateFormat, ExcelFormat::AS_DATE);

$book->save('output.xlsx');
```

`save()` stages the workbook to a temporary sibling file and renames it into place, so a failed save leaves the destination untouched. If the rename fails, local-path saves fail closed (return `false`); stream wrappers that omit `rename()` fall back to a direct write with a warning. Failed handle creation and rejected header, footer, font-size, and staging inputs emit warnings naming the cause. Suppress them with `@` only where you handle `false` explicitly.

### Dates and timezones

A calendar date stored by `ExcelFormat::AS_DATE` is an Excel serial without
a timezone. php_excel uses PHP's current default timezone to convert a Unix
timestamp into local date and time fields when writing, and to interpret
those fields when LibXL recognizes a cell as a date. This also applies to
`ExcelBook::packDate()` and `ExcelBook::unpackDate()`. Strict XLSX cells
containing ISO 8601 dates also return timestamps without needing a date
number format.

Reading in a different timezone can return a different timestamp. Even in
the same timezone, two instants during the repeated hour at the end of
daylight saving time can become the same serial. For instant-based data, use
UTC on both write and read if you control the workbook's date convention,
or store the timestamp or UTC offset separately.

### Using sheets after deletion or reordering

A successful `deleteSheet()` invalidates every existing `ExcelSheet` wrapper
from that workbook, including wrappers for sheets that were not deleted.
Their sheet-owned wrappers, such as autofilters, filter columns, tables, form
controls, and conditional formatting, also become stale. Calls through stale
wrappers warn and return `false`; constructors given stale sheet-owned wrappers
throw an exception. Re-fetch a surviving sheet and its children before using
them again. Workbook-owned fonts and formats remain usable.

```php
$book = new ExcelBook(null, null, true);
$book->addSheet('Temporary');
$keep = $book->addSheet('Keep');
$keep->write(1, 0, 'retained');

if ($book->deleteSheet(0)) {
    // The old $keep wrapper is stale, even though its sheet still exists.
    $keep = $book->getSheetByName('Keep');
    $keep->read(1, 0); // 'retained'
}
```

Deleting a sheet also shifts the indexes of later sheets. Re-fetch by name,
or use the updated zero-based index with `getSheet()`. A failed deletion
returns `false` and leaves existing wrappers usable.

The same wrapper invalidation applies after a successful `moveSheet()`, even
for sheets whose position did not change. Re-fetch by name or the new index;
workbook-owned fonts and formats remain usable. If `moveSheet()` returns
`false`, existing wrappers remain usable.

```php
$book->addSheet('First'); // after the deletion example, Keep is at index 0
if ($book->moveSheet(1, 0)) {
    $keep = $book->getSheetByName('Keep');
}
```

### Text encoding

By default, books read and write text as UTF-8 whatever the process locale is, so non-ASCII text works the same in Docker containers, PHP-FPM pools, and systemd services that run under the plain `C` locale. Methods that store text reject a string that is not valid UTF-8 with a warning and return `false`; the `ExcelSheet` and `ExcelTable` constructors throw an exception instead. LibXL 4.6 drops characters outside the Basic Multilingual Plane, such as emoji, so builds against LibXL older than 5.1 reject them the same way. When a suitable UTF-8 locale is available, text that another application stored with an unpaired UTF-16 surrogate reads back with `?` in its place. Call `setLocale()` only when your strings use another byte encoding, for example `setLocale('de_DE.ISO-8859-1')` for Latin-1.

`setLocale()` selects the encoding of both input and returned text. For example,
a workbook using a Latin-1 locale returns Latin-1 cell text, including after
`load()` or `loadFile()`. See the [API reference](docs/ExcelBook.php).

### Threads and the locale

LibXL changes the C locale when it creates, loads, saves, or releases a workbook, and in `setLocale()`. A process has one locale, so under a thread-safe (ZTS) PHP such as FrankenPHP those changes would reach every thread. On Linux with glibc (x86_64 and aarch64), ZTS builds give LibXL a locale of its own on each thread instead. LibXL's locale changes apply only to LibXL's own calls on that thread; PHP code, PHP's `setlocale()`, and other threads never see them. LibXL's locale starts as `C` in every category LibXL has not set itself, so the locale you set with PHP's `setlocale()` does not change how LibXL converts or formats text. `phpinfo()` shows the state as "LibXL locale isolation", with the reason when it is disabled. On other platforms and on non-thread-safe builds, LibXL changes the process locale as before.

This keeps LibXL from changing the locale under other threads. It does not make PHP's `setlocale()` safe on ZTS: glibc frees the previous locale names when the locale changes, so a thread that reads the process locale at the same moment can read freed memory. Set the locale before requests run, or only while no other thread is working.

## 📊 Performance

Write 100,000 rows × 20 columns vs PhpSpreadsheet 5.5.0 on PHP 8.4.19 NTS, Apple M3:

| Rows | Cells | php_excel | PhpSpreadsheet | Speedup |
|------|-------|-----------|----------------|---------|
| 1,000 | 20K | 0.05s / 85 MB | 0.45s / 162 MB | 10× |
| 10,000 | 200K | 0.55s / 153 MB | 4.59s / 282 MB | 9× |
| 50,000 | 1M | 2.72s / 508 MB | 24.7s / 790 MB | 9× |
| 100,000 | 2M | 5.37s / 908 MB | 51.1s / 1,415 MB | 10× |

Reads are 8-9× faster than PhpSpreadsheet and 3× faster than OpenSpout, at the cost of memory that grows with the file, where OpenSpout streams in a flat 130 MB.

For read-heavy import paths, prefer `readRow()`, `readCol()`, or `readRange()` over per-cell `read()` loops. Pass `false` for `$read_formula` when cached values are enough, to skip the per-cell formula-text probe. For sparse sheets, `readSparseRow()` and `readSparseCol()` return only occupied cells keyed by their original column or row indexes.

### Bulk-read bounds and indexes

Cell coordinates are zero-based. `lastRow()` and `lastCol()` return the
**exclusive** end of the used range, while bulk readers take **inclusive** end
coordinates. Subtract one when passing a used-range end to `readRange()`;
`readRow()` and `readCol()` do this automatically for their default end of `-1`.
Check that a range is nonempty before subtracting and reading it. The used
range can extend beyond nonempty values, for example because of formatting.

`firstFilledRow()` and `firstFilledCol()` return inclusive start indexes;
`lastFilledRow()` and `lastFilledCol()` also return **exclusive** ends, not
the indexes of the last filled cells. For example, if the largest filled
row and column indexes are 3 and 5, the end indexes are 4 and 6. Check that each start
is less than its end, then subtract one from both ends when passing these
bounds to `readRange()`. LibXL trial content can also contribute to the
filled range, so its first indexes need not match your first written cell.

Dense readers return packed arrays keyed from zero, even when the requested
range starts elsewhere. Sparse readers keep the original sheet indexes and
omit empty cells, but retain values such as numeric zero and boolean false.

```php
$sheet = $book->addSheet('Read example');
$sheet->write(1, 1, 'A');
$sheet->write(1, 3, false);
$sheet->write(3, 1, 0);

$sheet->readRow(1, 1, 3);       // [0 => 'A', 1 => '', 2 => false]
$sheet->readSparseRow(1, 1, 3); // [1 => 'A', 3 => false]

// Read the data from row/column 1 through the last used cell.
$rowEnd = $sheet->lastRow();
$colEnd = $sheet->lastCol();
$rows = ($rowEnd > 1 && $colEnd > 1)
    ? $sheet->readRange(1, $rowEnd - 1, 1, $colEnd - 1)
    : [];
// $rows[0][0] corresponds to sheet cell (1, 1).
```

### Bulk-write array keys

`writeRow()` and `writeCol()` consume values in PHP array iteration order and
write consecutive cells starting at `$start_column` or `$start_row`. Array keys
are ignored: neither numeric gaps nor associative keys select cell coordinates,
and values are not sorted by key.

In particular, passing a `readSparseRow()` or `readSparseCol()` result directly
to a bulk writer compacts its positions. To preserve sparse coordinates, write
each returned value using its key (and an explicit offset if needed):

```php
$source = $book->addSheet('Source');
$target = $book->addSheet('Copy');
$source->write(1, 1, 'A');
$source->write(1, 3, false);

$values = $source->readSparseRow(1, 1, 3); // [1 => 'A', 3 => false]
$target->writeRow(1, $values, 1);          // writes to columns 1 and 2
foreach ($values as $column => $value) {
    $target->write(2, $column, $value);    // preserves columns 1 and 3
}
```

For a sparse column, iterate `readSparseCol()` as `$row => $value` and call
`write($row, $targetColumn, $value)`. This copies returned values only; it does
not copy formatting or clear cells omitted by the sparse reader. If empty
positions should also be written, use a dense reader and pass the matching
start coordinate to the bulk writer instead, subject to `excel.skip_empty`.

### Formula text versus cached results

`read()`, `readRow()`, `readCol()`, `readRange()`, `readSparseRow()`, and
`readSparseCol()` return formula text for formula cells by default, without its
leading `=`.
Pass `false` for `$read_formula` to read the stored cached result instead.
This does **not** evaluate the formula: [LibXL has no calculation engine](https://www.libxl.com/faq.html).

Cached results may be stale or absent, especially after writing a formula or
changing its inputs. Saving and reloading through php_excel does not refresh
them. If you need current calculated results, recalculate and save the workbook
in Excel or another compatible calculation engine before importing it.

```php
$sheet->write(1, 1, 7);          // B2
$sheet->write(1, 2, '=B2*2');    // C2
$sheet->readRow(1, 2, 2);        // ['B2*2']
$sheet->readRow(1, 2, 2, false); // [0.0], not the calculated value 14
```

The zero above is the initial cached value for this newly written numeric
formula, not a general signal that a formula is missing or invalid. Existing
files can contain other cached values; php_excel does not check their freshness.

### Native memory and PHP's `memory_limit`

PHP's `memory_get_peak_usage()` reports about 2 MB for php_excel in the benchmark above because LibXL allocates on the C heap, outside PHP's memory manager and `memory_limit`. [PHP's memory counters](https://www.php.net/manual/en/function.memory-get-usage.php) do not include these native allocations, even with `real_usage` set to `true`. This allows php_excel to write 100,000 rows without raising PHP's 128 MB limit, but the same run still peaked at 908 MB of process virtual memory (VmPeak). `save()` without a path, to a stream-wrapper URL, or while `open_basedir` is set copies the entire workbook into a PHP string, so that copy also counts against `memory_limit`.

php_excel can still run out of memory or hit an operating-system or container memory limit. Size your workers and concurrency using process-level memory measurements (such as resident set size), not PHP's memory counters alone. PHP arrays, strings, and buffered stream input also consume PHP-managed memory and remain subject to `memory_limit`; see [stream-loading limits](SECURITY.md#memory-use-when-loading-buffering).

## 📦 Classes

| Class | Description |
|-------|-------------|
| ExcelBook | Workbook management: create, load, save, sheets, fonts, formats, pictures |
| ExcelSheet | Cell read/write, formatting, printing, protection, hyperlinks, data validation |
| ExcelFormat | Cell formatting: colors, borders, number formats, alignment, patterns |
| ExcelFont | Font properties: name, size, bold, italic, underline, color |
| ExcelAutoFilter | AutoFilter operations and sorting |
| ExcelFilterColumn | Filter column criteria |
| ExcelRichString | Mixed-font text in a single cell |
| ExcelFormControl | Form controls: checkboxes, dropdowns, spinners, buttons |
| ExcelConditionalFormat | Conditional formatting style rules |
| ExcelConditionalFormatting | Conditional formatting ranges and rule application |
| ExcelCoreProperties | Workbook metadata: title, author, dates, categories |
| ExcelTable | Structured table support (xlsx) |

2.0 added six new classes (ExcelRichString, ExcelFormControl, ExcelConditionalFormat, ExcelConditionalFormatting, ExcelCoreProperties, ExcelTable) plus full arginfo coverage: 399 typed parameters and 277 typed return values across the surface.

## php.ini settings

Store LibXL credentials in `php.ini` instead of source code. The extension reads them automatically when you pass `null` to the constructor.

```ini
[excel]
excel.license_name="YOUR_LICENSE_NAME"
excel.license_key="YOUR_LICENSE_KEY"
excel.skip_empty=0
```

### Skipping empty writes

`excel.skip_empty` controls `write()`, `writeRow()`, and `writeCol()`:

- `0` (default): write `null` as a blank cell and write empty strings.
- `1`: skip `null`; still write empty strings.
- `2`: skip both `null` and empty strings, unless the write passes
  `ExcelFormat::AS_TEXT`.

A skipped write returns success but leaves the existing cell value and format
unchanged. It does **not** clear the cell. Bulk writes still advance to the next
coordinate, so skipped values leave gaps rather than shifting later values.
Numeric zero, boolean `false`, and the string `'0'` are never skipped.

```php
$sheet->writeRow(1, ['keep', 'replace', 'old'], 1);
$previous = ini_set('excel.skip_empty', '2');
$sheet->writeRow(1, [null, '', 0], 1);
$sheet->readRow(1, 1, 3); // ['keep', 'replace', 0.0]
ini_set('excel.skip_empty', $previous);
```

The setting is request-wide, not per workbook, and can be changed with
`ini_set()`. Restore the previous value after a temporary override. To clear an
existing cell with `null`, use mode `0`. An explicit `ExcelFormat::AS_TEXT`
writes an empty string even in mode `2`. A blank formula, meaning an empty or
whitespace-only body after an optional leading `=` (such as `''` with
`ExcelFormat::AS_FORMULA`, or `'='`), is written as an empty string, so mode `2`
skips it. `ExcelFormat::AS_NUMERIC_STRING` empty strings are skipped like the
default type. A lone `'` is unescaped to an empty string and always written.
`null` follows `excel.skip_empty` regardless of the data type.

## 🔗 Native PHP extensions

Companion native PHP extensions:

- **[mdparser](https://github.com/iliaal/mdparser)**: native CommonMark + GFM markdown parser via md4c. 15-30× faster than pure-PHP libraries.
- **[php_clickhouse](https://github.com/iliaal/php_clickhouse)**: native ClickHouse client speaking the wire protocol directly. Picks up where SeasClick left off.
- **[pdo_duckdb](https://github.com/iliaal/pdo_duckdb)**: PDO driver for DuckDB, analytical SQL in your PHP stack.
- **[fastjson](https://github.com/iliaal/fastjson)**: drop-in faster `ext/json`, backed by yyjson. 6× encode, 2.7× decode, 5× validate.
- **[phpser](https://github.com/iliaal/phpser)**: decoder-optimized binary serializer for cache workloads. Faster than igbinary on packed numerics and DTO batches.
- **[fast_uuid](https://github.com/iliaal/fast_uuid)**: high-throughput UUID generation (v1/v4/v7), batched CSPRNG and SIMD hex formatter, ramsey-compatible API.
- **[fastchart](https://github.com/iliaal/fastchart)**: native chart-rendering extension. 38 chart types behind one fluent OO API, SVG-canonical with PNG/JPG/WebP and optional PDF output.
- **[statgrab](https://github.com/iliaal/statgrab)**: system statistics (CPU, memory, disk, network) via libstatgrab, no parsing /proc by hand.
- **[phonetic](https://github.com/iliaal/phonetic)**: native phonetic name matching (Double Metaphone, Beider-Morse, Daitch-Mokotoff, NYSIIS, Match Rating), the encoders PHP core lacks.

## 📚 Read more

The launch post covers background, design rationale, and benchmark methodology: [php_excel 2.0: The C Extension for Excel That PHP Should Have Had All Along](https://ilia.ws/blog/php-excel-2-0-the-c-extension-for-excel-that-php-should-have-had-all-along).

API reference lives in `docs/`; usage examples live in `tests/`.

## License

PHP License 3.01. See [LICENSE](LICENSE).

LibXL itself is commercial. See [libxl.com](http://www.libxl.com/) for licensing.

---

[Follow @iliaa on X](https://x.com/iliaa) • [Blog](https://ilia.ws) • If this sped up your stack, ⭐ star it!
