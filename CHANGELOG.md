# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed
- A pending memory-limit error during an Excel cell read now stops before allocating result buckets, copying an empty-row template or constructing a format wrapper. Bulk readers free the partial result, and a single-cell read leaves the format out-parameter unchanged. Shutdown functions can run on deferred-OOM PHP engines.
- Staged workbook saves no longer replace an existing destination or create a new one after PHP queues a memory-limit error during staging, including plain local paths and stream-based atomic saves. The completed temporary file is discarded instead, and a pending error cannot trigger the non-atomic direct-write fallback. This applies on PHP engines with deferred memory-limit errors.
- Stream-based workbook, partial workbook, metadata and picture reads stop and close the source when PHP reports a pending memory-limit error, rather than continuing to allocate until the process exits without running shutdown functions. This affects deferred-OOM PHP engines; `loadInfo()` stream support requires LibXL 5.0.1+.
- A queued PHP memory-limit error while copying the native workbook save buffer now stops stream-based saves before opening, creating or replacing the destination. The shared buffer copy also stops `getPicture()` before allocating its result array, preventing a deferred error from escalating to a hard process exit. The native-buffer borrow state is cleared before returning.

### Performance
- Bulk sheet reads cache the last thirty-two successful distinct date serial
  conversions per call (previously sixteen), without changing timezone or
  workbook date-system handling. Reading 144 generated March dispatch
  appointments cycling 31 dates with `readCol()` used 67–69% less CPU in XLS
  and 45–55% less in XLSX (median paired reductions, PHP 8.4.28, LibXL
  4.6.0/5.3.0, AMD EPYC 9V74 Linux x86-64). The 21-, 28- and 32-date cycles
  also improved; one-, two-, sixteen-, thirty-three- and unique-date and
  numeric controls were noisy, with some slower medians. Values, failure
  behavior and incremental peak PHP heap are unchanged.
- Dense `readRange()` reads can reuse the four most recently used distinct
  nonempty rows instead of two, when scalar cells have identical values and
  any strings already share storage. A generated 96-row shipment dispatch
  table cycling three/four status rows used 3,680/3,960 instead of
  23,552/23,616 bytes of incremental peak PHP memory (84.4%/83.2% less,
  XLS and XLSX, PHP 8.4.28, LibXL 4.6.0/5.3.0, AMD EPYC 9V74 Linux x86-64).
  One-, two-, grouped-, five-template and unique-row controls had unchanged
  peak memory. CPU timings were noisy with some slower medians, including
  four-template XLS on LibXL 4.6.0; no speed improvement claimed. Cell values,
  independent edits and failure behavior are unchanged.
- `AS_DATE` writes through `writeRow()` and `writeCol()` reuse packed
  whole-second timestamps matching one of the last sixteen successful cache
  misses during preflight and commit of the same call (previously eight).
  Writing 144 generated two-week shift assignments cycling fourteen timestamps
  through `writeCol()` took 52.53 instead of 151.05 µs in XLSX (65.2% less CPU
  time) and 50.90 instead of 132.01 µs in XLS (61.4% less), on PHP 8.4.28,
  LibXL 5.3.0, AMD EPYC 9V74 Linux x86-64 (medians of seven alternating
  process pairs). LibXL 4.6.0 and row writes also improved. Two-, eight-,
  seventeen- and unique-date and ordinary text/number controls had overlapping
  timing ranges; some control medians were slower. Stored serials and rejection
  behavior are unchanged.
- Bulk sheet readers retain the two most recently used distinct 2–31-byte
  cell texts or formula sources in each of the 32 short-text cache buckets.
  Reading 220 XLS/XLSX shipment statuses cycling 22 status names with
  `readCol()` used 10,280 instead of 13,304 bytes of incremental peak PHP
  memory (PHP 8.4.28, LibXL 4.6.0/5.3.0, AMD EPYC 9V74 Linux x86-64).
  An alternating colliding pair used 8,328 instead of 17,048 bytes; unique
  values and strict three-way collisions had unchanged peak memory.
  Values and independent edits are unchanged; no speed improvement claimed.
- After `readRange()` encounters an all-empty-string row, later rows
  probe each cell but reuse the empty template until a nonempty result
  requires an independent copy. Blank cells, formulas, errors, values and
  copy-on-write semantics are unchanged. A generated 192 × 240 dispatch
  schedule with one numeric entry every 24 rows took 347.90 instead of
  633.57 µs in XLS (45.1% less CPU time) and 2,148.27 instead of
  2,594.70 µs in XLSX (17.2% less) on LibXL 5.3.0, PHP 8.4.28,
  AMD EPYC 9V74 Linux x86-64 (medians of seven alternating process pairs).
  LibXL 4.6.0 also improved; ranges without an empty row showed no reliable
  timing change. Peak PHP memory was unchanged.

## [3.0.1] - 2026-12-28

### Changed
- Windows release DLLs are built against LibXL 5.3.1.
- On `AS_NUMERIC_STRING` row and column writes, retain the two most recent
  parse misses and index additional exact text up to 64 bytes in a bounded
  16-slot cache shared by preflight and commit of that call. Writing 144 XLSX
  calibration readings cycling four scientific-notation strings through
  `writeCol()` took 43.70 instead of 79.64 µs; a 144-cell row cycling four
  decimal prices through `writeRow()` took 36.40 instead of 57.90 µs (AMD
  EPYC 9V74 Linux x86-64, PHP 8.4.28, LibXL 5.3.0). Mixed calibration records,
  one- and two-value controls and ordinary integer/text writes overlapped.
  Unique-value medians were 0.8–4.3% slower across the tested row/column and
  workbook combinations. Values and overflow rejection are unchanged; text
  longer than 64 bytes retains the recent-pair path.
- Bulk sheet readers cache repeated 2–3-byte cell text and formula source
  within a single read. Reading 240 recurring XLSX shipment state codes with
  `readCol()` used 8,376 instead of 15,928 bytes of incremental peak PHP memory
  (Intel Xeon Platinum 8573C Linux x86-64, PHP 8.4.28, LibXL 5.3.1). A mixed
  80-row `readRange()` used 20,152 instead of 25,016 bytes. Values were
  unchanged; elapsed time showed no clear difference.
- Bulk sheet reads reuse PHP's shared strings for empty and single-byte cell
  text and formula source. Reading 240 XLSX shipment flags with `readCol()`
  used 8,248 instead of 15,928 bytes of incremental peak PHP memory (Intel
  Xeon Platinum 8573C Linux x86-64, PHP 8.4.28, LibXL 5.3.0). Values were
  identical; elapsed time showed no clear difference.
- Bulk sheet reads use 32 slots for 4–31-byte cell text and formula source
  within each read. The middle byte splits the existing buckets without
  merging them; a hit still requires every byte to match. Reading 240 XLSX
  shipment statuses with ten recurring values through `readCol()` used 8,616
  instead of 15,240 bytes of incremental peak PHP memory (AMD EPYC 9V74 Linux x86-64,
  PHP 8.4.28, LibXL 5.3.0). Values are unchanged; elapsed time showed no
  clear difference.
- `AS_NUMERIC_STRING` bulk writes skip a redundant preflight conversion when
  short exponent-free text cannot overflow, and reuse parses for byte-identical
  CSV fields. Writing 240 repeated XLSX decimal prices took 62.70 µs instead of
  77.93 µs per row (AMD EPYC 9V74 Linux x86-64, PHP 8.4.28, LibXL 5.3.0).
  Values and overflow rejection are unchanged.
- `AS_NUMERIC_STRING` row and column writes share the two-entry exact-text
  parse cache between commit and overflow preflight for strings containing
  `e`/`E` or longer than `DBL_MAX_10_EXP` bytes. Writing 144 XLSX calibration readings
  cycling two scientific-notation strings via `writeCol()` took 39.86 µs
  instead of 57.23 µs (AMD EPYC 9V74 Linux x86-64, PHP 8.4.28, LibXL
  5.3.0). Ordinary decimal strings showed no clear improvement; stored
  values and overflow rejection are unchanged.
- `ExcelSheet::rowColToAddr()` formats A1 references directly, preserving XLS/XLSX
  limits and relative markers. Building formulas for 240 XLSX invoice rows took
  65.02 µs instead of 171.47 µs (Linux x86-64, PHP 8.4.28, LibXL 5.3.0).
- Bulk sheet date reads reuse a serial that matches one of the last eight
  successful date conversion cache misses within the same read. Hits do not
  change eviction order. Reading an 18-row, eight-column dispatch schedule
  with eight recurring dates through `readRange()` took 15.89 µs instead of
  110.38 µs for XLS, and 53.11 µs instead of 171.61 µs for XLSX (AMD EPYC
  9V74 Linux x86-64, PHP 8.4.28, LibXL 5.3.0). Nine cyclic dates and unique
  dates showed no clear gain. Earlier measurements during this change:
  48-row XLSX work orders with three interleaved dates took 92.19 µs instead
  of 216.98 µs, two alternating dates took 89.48 µs instead of 177.38 µs,
  and grouped inventory dates took 78.02 µs instead of 122.63 µs on Linux
  x86-64 (PHP 8.4.28, LibXL 5.3.0). Returned values are unchanged.
- `ExcelBook::getSheetByName()` checks XLSX names before opening a sheet
  handle. On an unlicensed LibXL 5.3.0 build, mixed hits and misses in a loaded
  64-tab XLSX workbook took 1,360.07 → 23.44 µs per lookup (PHP 8.4.28,
  AMD EPYC 9V74 Linux x86-64). XLS still reads the live sheet names.
- Two-argument `ExcelSheet::read()` calls skip format lookups for empty cells and error values when returning the cell value. A 480-cell read took 87.51 µs instead of 120.86 µs on a sparse sheet and 118.73 µs instead of 146.02 µs on a half-populated sheet (LibXL 5.3.0). Returned values and reads that request a format are unchanged.
- `ExcelBook::packDate()` and `AS_DATE` sheet writes read fixed-width PHP date fields without a formatted scan. Writing a 16-cell XLSX row of shipment timestamps with `ExcelSheet::writeRow()` took 14.10 µs instead of 22.28 µs per call on Linux x86-64 (AMD EPYC 9V74, PHP 8.4.28, LibXL 5.3.0). Cell values and date boundaries are unchanged.
- Date unpacking in `ExcelBook::unpackDate()` and single-cell/bulk sheet reads
  formats four-digit years and two-digit calendar fields directly when
  conversion is needed, retaining PHP's date parser and the fallback for
  wider fields. Reading 144 distinct shipment dates through `readRange()`
  took 98.95 instead of 112.25 µs for XLS and 154.26 instead of 170.87 µs
  for XLSX (AMD EPYC 9V74 Linux x86-64, PHP 8.4.28, LibXL 5.3.0, generated
  shipment schedule). Mixed date/staff rows took 125.78 instead of 139.93 µs.
  Eight recurring dates showed a smaller difference. Values, timezone
  behavior and date parsing diagnostics are unchanged.
- `AS_DATE` writes through `writeRow()` and `writeCol()` reuse packed serials
  for whole-second timestamps matching one of the last eight successful cache
  misses during preflight and commit of the same call. Writing 144 shift
  assignments cycling through eight timestamps with `writeCol()` took
  94.19 → 22.63 µs in XLS and 119.71 → 36.46 µs in XLSX (AMD EPYC 9V74
  Linux x86-64, PHP 8.4.28, LibXL 5.3.0). Stored serials and rejection are unchanged.
- Bulk sheet readers skip unused format lookups when returning an empty cell or an error value. Returned values and single-cell format output are unchanged.
- Bulk sheet readers reuse matching cell text and formula source of at least
  32 bytes from the last sixteen cache misses within the same read; hits do
  not change eviction order. Reading 192 XLSX shipment notes with twelve
  recurring descriptions via `readCol()` used 10,552 instead of 45,112 bytes
  of incremental peak PHP memory; a mixed 14-row, 13-column `readRange()`
  used 7,944 instead of 37,896 bytes (AMD EPYC 9V74 Linux x86-64,
  PHP 8.4.28, LibXL 5.3.0). Seventeen or more cyclic descriptions and unique
  descriptions showed no memory gain. Timing varied; there is no speedup
  claim, and the 24-description XLSX control's median read time rose from
  533 to 718 µs. Earlier, reading 28 dispatch rows with six recurring
  note columns used 7,896 instead of 39,000 bytes of incremental peak PHP
  memory in both XLS and XLSX (AMD EPYC 9V74 Linux x86-64, PHP 8.4.28,
  LibXL 5.3.0). Earlier incremental peak PHP memory measurements during
  these changes on the same system: 40-row XLSX dispatch reads with three
  interleaved note columns used 10,312 instead of 23,416 bytes; 48-row XLSX
  inventory reads with two note columns used 12,472 instead of 48,568 bytes;
  a 48-row XLSX dispatch sheet with two recurring formulas read through
  `readRange()` used 13,464 instead of 23,992 bytes. Returned values,
  formulas and sparse indices are unchanged; elapsed time showed no clear
  difference.
- Bulk sheet reads reuse matching cell text and formula source from 4 to 31
  bytes within the same read, separately from the long-string cache. On AMD
  EPYC 9V74 Linux x86-64 (PHP 8.4.28, LibXL 5.3.0), reading 240 shipment
  statuses with `ExcelSheet::readCol()` used 8,312 instead of 15,928 bytes
  of incremental peak PHP memory. Returned values are unchanged.
- UTF-8 text validation skips eight ASCII bytes at a time before LibXL writes the cell. Writing a 96-cell XLSX row of 357-byte inventory notes with `ExcelSheet::writeRow()` and `AS_TEXT` took 612.00 µs before and 545.24 µs after per call on Linux x86-64 (PHP 8.4.28, LibXL 5.3.0). Returned values are unchanged.
- On UTF-8 books, `ExcelSheet::writeRow()` and `writeCol()` reuse preflight validation when cells share the same PHP string within one call. Writing 192 repeated localized inventory notes took 954.80 instead of 1,094.83 µs per row and 944.16 instead of 1,091.29 µs per column on PHP 8.4.28, LibXL 5.3.0, AMD EPYC 9V74 Linux x86-64. Cell values and error behavior are unchanged.
- When an `AS_DATE` value in `ExcelSheet::writeRow()` or `writeCol()` has the same whole-second timestamp as the last date packed in that call, reuse the serial during validation and writing. On AMD EPYC 9V74 Linux x86-64 (PHP 8.4.28, LibXL 5.3.0), writing 192 grouped shipment dates took 45.29 instead of 148.75 µs per row and 48.53 instead of 156.19 µs per column. Cell values are unchanged.
- During `AS_NUMERIC_STRING` bulk writes, `ExcelSheet::writeRow()` and
  `writeCol()` reuse parses for the two most recently parsed byte strings
  across preflight and commit. A cache hit does not change eviction order.
  The original two-entry cache cut the time to write 120 alternating XLSX prices from
  41.88 µs to 29.92 µs on Linux x86-64 (PHP 8.4.28, LibXL 5.3.0).
  Stored values and diagnostics are unchanged.
- On UTF-8 books, `ExcelSheet::writeRow()` and `writeCol()` reuse preflight
  validation for the two most recently added PHP string pointers in that call.
  Writing 192 alternating localized inventory notes took 587.02 instead of
  665.66 µs per row and 578.57 instead of 669.21 µs per column (PHP 8.4.28,
  LibXL 5.3.0, AMD EPYC 9V74 Linux x86-64). Cell values and diagnostics
  are unchanged.

### Performance
- `ExcelSheet::readRange()` reuses the two most recently used distinct
  nonempty result rows when scalar values (including double bits) match
  exactly and strings share allocations. A 96-row alternating shipment
  status/service schedule used 3,360 instead of 23,448 bytes of
  incremental peak PHP memory in XLS and XLSX (PHP 8.4.28, LibXL 4.6.0
  and 5.3.0, AMD EPYC 9V74 Linux x86-64). Grouped and unique rows retain
  their previous memory use. PHP 8.1 retains the hash-table comparator;
  PHP 8.2 and later compare packed cells directly. Values and independent
  PHP edits are unchanged.
- `ExcelSheet::readRange()` also reuses the last nonempty result row when
  its scalar values match exactly and its strings already share allocations.
  Reading 120 shipment status/service rows grouped by identical values used
  6,304 instead of 31,360 bytes of incremental peak PHP memory in both XLS
  and XLSX (AMD EPYC 9V74 Linux x86-64, PHP 8.4.28, LibXL 5.3.0).
  Alternating or unique rows showed no memory gain; comparison adds work
  and timing was variable. Cell values and independent PHP edits are unchanged.
- `ExcelSheet::readRange()` shares identical rows containing only empty strings
  within a single result. Reading a 192-row, 24-column dispatch schedule
  with an entry every 24 rows used 19,176 instead of 146,544 bytes of
  incremental peak PHP memory in both XLS and XLSX (AMD EPYC 9V74 Linux
  x86-64, PHP 8.4.28, LibXL 5.3.0). With alternating populated rows the
  peak dropped to 80,424 bytes; dense controls showed unchanged peak memory.
  Values and independent PHP edits are unchanged; no clear speed difference.
- Single-cell `ExcelSheet::write()` calls with a valid non-null `AS_DATE`
  timestamp reuse the packed serial from validation during the same call.
  Writing 144 distinct dispatch timestamps through `write()` with an explicit
  number format took 183.45 instead of 249.82 µs for XLS and 215.98 instead of
  294.71 µs for XLSX (AMD EPYC 9V74 Linux x86-64, PHP 8.4.28, LibXL 5.3.0).
  Mixed date/text writes also improved; plain number and text controls showed
  no clear change. Values, format and timestamp rejection are unchanged.
- Bulk sheet date reads reuse serials matching one of the last sixteen
  successful conversion misses within the same read (hits do not change
  eviction order). Reading a generated 18-row, eight-column two-week rota
  with fourteen recurring timestamps through `readRange()` took
  36.90 instead of 221.36 µs for XLS and 112.33 instead of 325.53 µs
  for XLSX (AMD EPYC 9V74 Linux x86-64, PHP 8.4.28, LibXL 5.3.0).
  Mixed staff/date rows also improved; two-, eight-, seventeen-date and
  unique-date controls had overlapping timing ranges. Returned values
  are unchanged.

### Fixed
- `ExcelSheet::read()` enforces typed-property references passed as its
  `$format` output parameter, throwing `TypeError` and preserving the existing
  value instead of writing `null` on a failed read or an incompatible
  `ExcelFormat` on success.
- Destructors of `ExcelBook::setLoadCallback()` return values and replaced
  callables run inside the native load guard, so `Fiber::suspend()` throws
  `FiberError` and a fatal error restores the workbook load state before
  shutdown handlers run.
- `ExcelBook::getAllFormats()` stops and frees the partial format wrappers when
  a deferred PHP memory-limit error is pending, rather than reaching the hard
  process limit and skipping shutdown handlers.
- ExcelSheet::readRange(), readRow(), readCol(), readSparseRow() and readSparseCol() stop reading as soon as a memory-limit error is pending, free the partial result, and let the usual "Allowed memory size exhausted" fatal error end the script, with shutdown functions running. On PHP 8.2.35+, 8.3.36+, 8.4.27+, 8.5.12+ and 8.6, which defer that error until the call returns, a large read kept going until twice memory_limit, where PHP ends the process without shutdown; under FrankenPHP that took down the whole server process.
- Strict XLSX ISO 8601 date cells are recognized by `isDate()` and return
  timestamps in single-cell and bulk readers, even without a date number format.
- `ExcelBook::getSheetName()` returns the current name after an XLS sheet is
  renamed. Info-only lookups still use the workbook metadata.

## [3.0.0] - 2026-12-04

### Added
- ExcelSheet::rowOutlineLevel() and ExcelSheet::colOutlineLevel() return the grouping level of a row or column: 0 when ungrouped, 1 or more for each nesting level. Requires LibXL 5.3.0.
- ExcelBook::setLoadCallback() calls a PHP callable with the percentage loaded while any load method reads a workbook; `$step_bytes` (default 10240) sets how often. A callback that throws makes the load fail with that exception and leaves the book unchanged. The callback cannot switch fibers, reinitialize the book with __construct(), or call setLocale() on it. Requires LibXL 5.3.0.

### Changed
- Font sizes are floats. ExcelFont::size() takes and returns `float`, ExcelBook::setDefaultFont() takes a `float` size, and ExcelBook::getDefaultFont() returns `font_size` as a `float`. With LibXL 5.3.0 or later, fractional sizes such as 10.5 are stored and read back exactly; before 5.3.0 LibXL stores whole points only, so a fractional size is refused with a warning. Integer arguments still work, but code that compares a returned size with `===` against an integer must compare against a float. Sizes outside 1 to 409 points, which LibXL ignored without an error, are refused with a warning.
- Windows release DLLs are built against LibXL 5.3.0 and disable themselves with an older `libxl.dll`.

### Fixed
- The extension disables itself with a startup warning, registering no classes, when it was built against LibXL headers on one side of 5.3.0 and loads a LibXL library from the other side; the rest of PHP keeps running. LibXL 5.3.0 changed font sizes from `int` to `double` without renaming the functions, so such a mix loaded cleanly, then corrupted the stack in ExcelBook::getDefaultFont() and returned garbage from ExcelFont::size(). phpinfo() reports the state and the loaded library as "LibXL Runtime Version".
- Build against LibXL 5.3.0, which reports the default font size as a `double`: ExcelBook::getDefaultFont() passed an `int *`, which GCC 14 and later reject as an incompatible pointer type.

## [2.10.0] - 2026-11-20

### Added
- Windows release DLLs for PHP 8.6 (x64 and x86, TS and NTS).

### Fixed
- On thread-safe PHP builds such as FrankenPHP on Linux with glibc, the locale changes LibXL makes while it creates, loads, saves, or releases a workbook, and in setLocale(), no longer reach other threads or PHP code. Concurrent saves could leave `LC_NUMERIC` set to `C` for the whole process, and an open workbook switched `LC_CTYPE` for every thread. LibXL now runs on a per-thread locale built from its own changes on top of `C`. phpinfo() reports the state as "LibXL locale isolation".
- ExcelBook::packDateValues() rejects calendar years before 1900 and calendar serials below 1, matching packDate() boundaries while preserving explicit all-zero date fields for time-only values. Other LibXL calendar normalization remains unchanged.
- ExcelBook::packDate() accepts supported pre-epoch timestamps instead of rejecting every negative timestamp. packDate() and AS_DATE writes reject local dates before 1900-01-01 (1900 system) or 1904-01-02 (1904 system), whose serials are unsupported, collide, or are reserved for time-only values.
- Reject unsupported data-validation types, operators, and error styles with a warning and false instead of silently omitting the corresponding XLSX attributes.
- Reject unsupported custom-filter operators with a warning and false before LibXL writes empty XLSX operator attributes. All six documented operators and the optional second-criterion sentinel remain accepted.
- Reject unsupported conditional-formatting rule and color-scale value types with a warning and false before LibXL writes empty XLSX type attributes. All documented types remain accepted.
- Reject unsupported operators in conditional-formatting numeric and string rules with a warning and false before LibXL can write an empty XLSX operator. All twelve documented operators remain accepted.

### Documentation
- Correct lastFilledRow() and lastFilledCol() documentation: both return exclusive ends, not the last filled cell indexes.
- Clarify null getter mode for ExcelFormat alignment and boolean properties, ExcelSheet gridline/zoom parameter types, and getIndexRange() warnings for indexes outside the native integer range.
- Clarify nullable integer parameters and getter mode for individual ExcelFormat borders and fill properties.
- Document the name returned by ExcelSheet::getIndexRange(), its zero-based index, and false result for missing ranges.
- Clarify that ExcelFormat::borderStyle() and borderColor() are write-only setters: omitted or null arguments leave borders unchanged, rather than reading their values.
- Document that ExcelTable::autoFilter() creates the filter when absent, and show checking its handle before chaining; isAutoFilter() is a read-only probe on LibXL 5.2.0 and later.
- Document null|false returns for ExcelSheet and ExcelBook setters that extension validation can reject, and false returns from ExcelConditionalFormat, ExcelFormControl, and ExcelTable getters on an uninitialized or stale wrapper.
- Document that a successful ExcelSheet::removeFilter() or ExcelTable::removeFilter() invalidates every ExcelAutoFilter and ExcelFilterColumn wrapper in the workbook.
- Correct the print-repeat row and column parameter types to int in the ExcelSheet docs.

### Changed
- On thread-safe PHP builds on Linux with glibc, LibXL no longer follows the locale PHP code sets with setlocale(). It starts from `C` and changes only through setLocale() and its own requests, so code that relied on setlocale() reaching LibXL must call ExcelBook::setLocale() instead. Non-thread-safe builds still follow setlocale().
- Reuse the shared row-coordinate validator in setRowHeight() and setRowPx(), preserving workbook-specific bounds and warning order.
- Remove unreachable range-order checks from print-repeat and print-area setters; shared validators retain the existing warnings and return values.

## [2.9.1] - 2026-10-16

### Changed
- Workbooks now read and write text as UTF-8 regardless of the process locale, so non-ASCII text behaves the same under the `C` locale used by Docker, PHP-FPM, and systemd, and on Windows. Applications that relied on the process locale to pass non-UTF-8 bytes must call setLocale() with that locale; getters on such books now return UTF-8.
- ExcelBook::setLocale() returns true on success. A locale name LibXL rejects now warns, returns false, and leaves the previous locale in effect.
- Header and footer text is limited to 255 characters rather than 255 bytes.
- Builds against LibXL older than 5.1 reject text with characters above U+FFFF, which LibXL 4.6 drops silently.

### Fixed
- Every method that stores text in a workbook now rejects a string the workbook cannot decode with a warning and false, before LibXL sees it. Previously LibXL dropped or mangled the text, leaked memory on XLS comments, or wrote an XLSX file that would not load after an invalid core property. writeRow() and writeCol() reject the whole array before writing any cell.
- Text that another application stored with an unpaired UTF-16 surrogate now reads back with `?` in its place instead of failing, and an XLS file with such a sheet name loads. Text read this way is always valid UTF-8.
- A non-UTF-8 locale set with setLocale() now survives load() and loadFile().
- On ZTS builds, save(), loadFile(), loadFilePartially(), loadFileWithoutEmptyCells(), loadInfo(), addPictureFromFile(), and addPictureAsLink() now resolve file names against the directory set by chdir(). Previously save() with a relative name returned true but left an empty file and wrote the workbook as a stray `.tmp` in the process start directory, the loaders read a same-named file from that directory, and saving through a symlinked directory followed by `..` failed and left a `.tmp` behind.
- save(), loadFile(), loadFilePartially(), and loadInfo() accept file names LibXL cannot decode, such as a Latin-1 `café.xlsx` under the `C` locale, by reading and writing through PHP streams. loadFileWithoutEmptyCells() on XLSX, and loadInfo() on XLSX with LibXL older than 5.0.1, have no stream route and return false with a warning for such names.

- On Windows, the ExcelCoreProperties title, subject, creator, and comments keep non-ASCII text: setters store it as UTF-8 instead of mojibake, getters return it unchanged, and a value the Windows ANSI code page cannot represent is refused with a warning.

### Known issues
- LibXL cannot reload an XLS file whose comment contains non-ASCII text. With the UTF-8 default, such comments are now stored instead of dropped under the `C` locale.
- On Windows, after setLocale() selects a non-UTF-8 locale, setTags(), setCategories(), and setLastModifiedBy() return true but LibXL drops non-ASCII bytes in that locale's encoding. UTF-8 input is stored.

## [2.9.0] - 2026-10-16

### Security
- ExcelBook::colorUnpack() now warns and returns false for colors that have no RGB value in an XLS book, such as the automatic colors `COLOR_DEFAULT_FOREGROUND`, `COLOR_DEFAULT_BACKGROUND`, and `0x7FFF`, or codes 0 to 7. Previously it returned uninitialized memory as the color components. Palette colors 8 to 63 and XLSX colors are unchanged.
- ExcelBook::save() no longer uses a freed workbook when a user stream wrapper reachable without `://` (a `data:` name, or any path while the `file` wrapper is replaced) reloads or reinitializes the book from a callback. Such names now go through PHP streams, as fopen() resolves them, and save the workbook as it was when save() was called. loadFile(), loadFilePartially(), loadInfo(), and addPictureFromFile() follow the same resolution, and loadFileWithoutEmptyCells() rejects these names. A save whose destination stops resolving to a local file, or whose book is replaced, during the save returns false and leaves the destination unchanged.
- ExcelRichString::addText() now warns and returns false when LibXL cannot decode the text: invalid UTF-8 after `setLocale('UTF-8')`, or otherwise bytes that the current LC_CTYPE locale cannot convert (under the C locale, any non-ASCII text). Previously it returned true while LibXL dropped the text, and the next save() of an XLS book crashed inside LibXL. If LibXL still drops text from an XLS book, save() refuses until the book is reloaded, cleared, or reconstructed.
- ExcelBook::loadInfo() and loadInfoRaw() now put the book in info-only mode. Until a full load*(), clear(), or __construct(), every method except sheetCount(), getSheetName(), and the version getters warns and returns false, and the ExcelFont, ExcelFormat, ExcelSheet, ExcelRichString, ExcelConditionalFormat, and ExcelCoreProperties constructors throw. Previously the font, format, rich-string, and conditional-format APIs crashed the process on XLSX books loaded this way; XLS books in info-only mode are refused the same way.
- ExcelBook::getPicture() no longer passes a NULL buffer to memcpy() for XLSX pictures added with addPictureAsLink() without embedding. It returns `"data" => ""` with the picture type.
- ExcelFilterColumn::getCustomFilter() now reports `OPERATOR_EQUAL` for an operator outside the `OPERATOR_*` range. With LibXL 4.6.0, a one-condition filter returned an arbitrary value as `operator_2`. Other getters with output parameters now start them at zero, so a partial write from LibXL never returns stack contents.

### Changed

- Timestamp packing, date-cell writes and reads, and `ExcelBook::unpackDate()`
  now use PHP's configured timezone instead of the operating system timezone.
  Time-only Excel serials return seconds since midnight, rather than a
  timestamp derived from an all-zero calendar date.

### Fixed

- Floating-point `AS_DATE` writes now respect PHP's integer width, rejecting
  out-of-range timestamps on 32-bit builds before an unsafe integer conversion.
- `ExcelConditionalFormatting::addTimePeriodRule()` now rejects unsupported
  time periods instead of saving an XLSX rule with an empty `timePeriod` value.
- Blank formula writes, such as `''` with `ExcelFormat::AS_FORMULA` or a
  bare `'='`, store an empty string instead of a formula that LibXL cannot read
  back from XLS files, and `excel.skip_empty=2` skips them.
- Date conversion now accepts pre-epoch timestamps on Windows and rejects
  calendar dates outside PHP's integer range instead of truncating them.
- Failed saves to a read-only directory no longer leave a read-only staging
  file behind on Windows.
- `ExcelSheet::writeError()` now accepts only the seven writable `ERRORTYPE_*` values (`ERRORTYPE_NULL`, `ERRORTYPE_DIV_0`, `ERRORTYPE_VALUE`, `ERRORTYPE_REF`, `ERRORTYPE_NAME`, `ERRORTYPE_NUM`, `ERRORTYPE_NA`). Every other value, including the registered `ExcelSheet::ERRORTYPE_NOERROR` sentinel, now warns and returns false instead of silently writing a non-error cell.
- `ExcelBook::save()` through a user stream wrapper without `rename()` or `__call()` now always stages the workbook first, whatever other methods the wrapper implements. A short or failed staged write leaves the destination unchanged. Only a completed staged write falls back to the warned non-atomic direct write. Explicit and magic `rename()` handlers that fail or throw leave the destination unchanged. Wrappers that also lack `unlink()` keep the documented leftover sibling.
- Validate write data types, filters, form controls, calculation modes, and
  table styles before mutating workbook state. Table styles accept the full
  LibXL range, including styles without a registered PHP constant. Save
  reservations fail closed when closing or renaming fails.

## [2.8.0] - 2026-09-03

### Docs
- Documented that `ExcelSheet::writeRow()`/`writeCol()` are non-atomic on libxl-side failure: PHP-side validation rejects the whole row or column before any cell is written, but a failure inside libxl can leave earlier cells committed.

### Fixed
- Stream-wrapper saves whose rename() is present but fails now also fail closed (destination left unchanged) instead of falling back to a truncating direct write. Only wrappers that omit rename() keep the warned fallback.
- ExcelBook::save() to a local path no longer falls back to a truncating direct write when replacing the destination with the staged file fails. It now removes the staged file, warns that the destination was left unchanged, and returns false. Stream wrappers that do not implement rename() keep the previous direct-write fallback with its warning.
- ExcelBook::load(), loadFile(), loadPartially(), loadFilePartially(), loadFileWithoutEmptyCells(), loadInfo(), and loadInfoRaw() no longer destroy the previously loaded workbook when the new load fails. The existing book and its live child wrappers survive a failed reload.
- ExcelBook::save() to a local path now checks the staging-stream close result before handing the path to LibXL instead of saving over a failed reservation.
- Failed handle creation (getSheet, sheet copies, fonts, formats, custom number formats, default font) and rejected header, footer, font-size, and staging inputs now emit warnings naming the cause instead of failing silently.
### Changed
- Stream-backed loads set a read timeout where the wrapper supports it, and bulk read and write loops now honor executor interruption. Wrappers without stream_set_option support are unaffected.

## [2.7.0] - 2026-09-01

### Breaking
- ExcelRichString::addText() now rejects a font that belongs to a different ExcelBook, matching every other cross-book handle check. Code that passed a foreign font to addText() in 2.5.0 or 2.6.0 has to add the font to the rich string's own book first. ExcelRichString::addFont() keeps accepting a foreign font as a copy template.

### Fixed
- ExcelBook::unpackDate() no longer rejects the valid timestamp -1 (the instant 1969-12-31T23:59:59 in the configured timezone), which mktime() returns as a legitimate value rather than only as an error code. Date cells holding that timestamp read back instead of failing.
- ExcelBook::loadInfoRaw() now rejects an empty data string up front, like ExcelBook::load(), instead of forwarding it to LibXL.

## [2.6.0] - 2026-07-27

### Breaking
- ExcelFormat::borderDiagonalStyle() now addresses the diagonal line style (BORDERSTYLE_*) instead of the diagonal direction it had been wired to. Code passing a BORDERDIAGONAL_* constant keeps running without error but stops drawing its diagonal, and has to move to ExcelFormat::borderDiagonal().

### Added
- ExcelFormat::borderDiagonal() gets and sets which diagonals of a cell are drawn, one of the BORDERDIAGONAL_* constants. Styles above BORDERDIAGONAL_BOTH reach borderDiagonalStyle() intact rather than being clamped away.

## [2.5.0] - 2026-07-27

### Security
- Stream-backed load, save, read, write, and picture operations now remain safe when user callbacks reconstruct the workbook during the operation.
- Stream callbacks can now unregister their wrapper or throw during read, write, flush, or close without leaving native code with a freed wrapper pointer or committing incomplete input.
- Releasing a child wrapper no longer exposes a live WeakReference to an object whose native storage is already being destroyed.
- Path operations now use PHP streams while open_basedir is active, closing the gap between a policy check and LibXL reopening a changed path. The LibXL APIs that require a pathname (ExcelBook::loadFileWithoutEmptyCells(), ExcelBook::addPictureAsLink(), and ExcelBook::loadInfo() with LibXL older than 5.0.1) reject calls while open_basedir is active.
- Stream saves now create unpredictable temporary files exclusively, so an existing file or symlink cannot redirect the staged write.
- ExcelBook::save() to a local path now carries the destination's existing permission bits onto the staged file, so replacing a restricted workbook no longer widens it to the process umask.

### Changed
- ExcelBook::save() now stages every write and renames it into place, including plain local paths. A save that fails while writing the staged file leaves the destination untouched. Consequences on local paths: a symlink destination is replaced by a regular file instead of being written through, an existing hard link is broken, and saving into a writable file inside a non-writable directory now fails instead of succeeding.
- ExcelSheet::write(), writeRow() and writeCol() now reject a value whose type cannot satisfy an explicitly requested data type, instead of silently storing a different kind (previously `AS_DATE` with a string stored text, and `AS_NUMERIC_STRING` with an int stored a plain number). `null` is still accepted for every data type and writes a blank cell, so bulk writes of a typed column with gaps keep working.
- Write rejections now name the reason, and writeRow()/writeCol() name the cell they stopped at.
- ExcelRichString::addText() once again accepts a font from another workbook. LibXL copies the font attributes into the rich string, so the source workbook can be released immediately after the call.
- Re-invoking a constructor on a child wrapper now throws instead of rebinding or replacing its native handle.
- ExcelSheet::addrToRowCol() now accepts only complete A1 references within the active XLS or XLSX limits; trailing text, row zero, and out-of-range addresses return false.
- ExcelBook::save() through a stream wrapper stages the workbook to a sibling temporary URL and renames it into place. A wrapper that does not implement rename() still saves: the staged replacement falls back to a direct write and warns that the save was not atomic. The same fallback now applies when a wrapper's rename() fails, so a failed rename no longer leaves the destination unchanged.

### Fixed
- ExcelBook::save() to a local path streams through LibXL again rather than materializing the whole workbook in memory first, so its peak memory no longer scales with the workbook and the archive no longer counts against `memory_limit`. Measured on a 3.3 MB workbook: 67.7 MB of peak RSS back down to 0.7 MB, with no change in save time.
- ExcelBook::save() now rejects flush and close failures, removes the staged file after write exceptions, and re-resolves wrapper metadata after every user callback.
- Stream-backed load, partial load, metadata load, and picture import now reject read and close failures instead of passing accumulated bytes to LibXL.
- ExcelBook::insertSheet() no longer invalidates wrappers for existing sheets; LibXL keeps those sheet handles stable across insertion.
- ExcelSheet::setAutoFitArea() and direct ExcelConditionalFormatting construction now reject inverted finite ranges.
- Direct ExcelTable construction now rejects inverted rows and columns before LibXL can corrupt the workbook.
- Public double parameters now reject NAN and infinity before calling LibXL.
- ExcelSheet::setHeader() and setFooter() now apply the 255-character limit by character when the book uses a UTF-8 locale.
- ExcelBook::colorUnpack() now accepts packed black (`0`) and returns its RGB components.
- ExcelBook::unpackDate() now accepts time-only Excel serials in `[0,1)` instead of returning false.
- ExcelSheet::readRow(), readCol(), readSparseRow() and readSparseCol() return an empty array on a sheet with no used range, instead of false with a misleading "Invalid ending column number '-1'" warning.
- ExcelBook::loadPartially() and loadFilePartially() now report the LibXL error message when a load fails.
- ExcelSheet::cellFormat() rejects a null format handle instead of wrapping it.
- Strict-date cells (`CELLTYPE_STRICTDATE`) are now recognized by ExcelSheet::read() and isDate().
- ExcelSheet::read() clears its by-reference `$format` argument again when the cell read fails, rather than leaving the previous cell's format in place.
- The API reference now carries an `@since` marker on every version-gated method.
- Sparse row and column reads with an omitted end now start at LibXL's first filled row or column, avoiding full-sheet scans for data near the XLSX limits.
- ExcelAutoFilter::getSort() now builds with both the transient LibXL 5.2.0 sort-level API and the restored 5.2.0.1 signature.
- The API reference now matches every public runtime signature, including parameter names, types, defaults, and return types.
- The API reference now matches all runtime constant values and documents the LibXL 4.6.0 through 5.0.x conditional-formatting signatures.
- Added the PHP License 3.01 file referenced by the source headers and package documentation.

### For contributors
- CI now rejects all-skipped PHPT runs and verifies that the extension loaded before running the suite.
- GitHub Actions workflows are pinned and permission-scoped, with a zizmor security lane.
- The PHPTs that exercise LibXL 5.x-only APIs now skip cleanly against LibXL 4.6.0, so the minimum-version suite runs green.
- The main ASan suite now runs without LibXL leak suppressions. Only the two tests that exercise a confirmed LibXL leak use the vendor suppression.
- Configure now keeps automatic header and library discovery under one prefix and rejects a library that lacks symbols required by the selected LibXL headers.
- CONTRIBUTING.md now states the supported PHP 8.1 minimum.

## [2.4.0] - 2026-07-09

### Security
- excel.license_key and excel.license_name are now PHP_INI_SYSTEM, so a per-request ini_set() or .user.ini can no longer overwrite the commercial license in a shared pool (a runtime key can still be passed to the ExcelBook constructor).

### Added
- ExcelSheet::getIndexRange() now includes the range's "name" in the returned array (libxl exposes it; it was previously discarded).

### Changed
- ExcelBook::load(), loadFile(), and save() now emit an E_WARNING carrying the underlying libxl error message on failure, matching ExcelSheet::write(); they previously returned a bare false with no diagnostic.
- SECURITY.md and the README now document writing untrusted values with ExcelFormat::AS_TEXT to prevent spreadsheet formula injection (the implicit leading-'=' formula promotion is unchanged).
- Documented the previously-undocumented ExcelSheet::removeComment() method and the load()/loadFile() contract that a load invalidates any previously-fetched child wrappers (they must be re-fetched), success or failure.

### Fixed
- ExcelFont::size() now rejects a non-positive size (E_WARNING + false) instead of silently ignoring it and returning the current size as if it were a getter. Getter mode (no argument or null) and valid sizes are unchanged.
- ExcelBook::save() to a stream path (e.g. file://) no longer truncates and destroys the caller's existing file on a short or interrupted write. Native wrappers without rename support use a non-atomic direct write; PHP user-defined wrappers must implement rename() and unlink() because PHP's adapter advertises both operations.
- load(), loadFile(), loadInfoRaw(), and addPictureFromString()/addPictureFromFile() now reject buffers larger than UINT_MAX instead of silently truncating a >4 GiB payload at libxl's unsigned size parameter.
- ExcelSheet::writeRow()/writeCol() now reject an unwritable value (bad type, embedded NUL, unpackable AS_DATE) before writing any cell, instead of committing earlier cells and then failing mid-array.
- Inverted ranges (first > last) are now rejected across the range methods (hyperlinks, autofilter setRef, conditional formatting, data validation, clear, insert/remove row/col) instead of being stored as garbage coordinates; equal endpoints stay valid.
- ExcelSheet::write() with ExcelFormat::AS_DATE now fails (returns false) when no date format can be allocated (the xlsx style table is exhausted), instead of writing a bare number and reporting success.
- ExcelSheet::autoFilter() and ExcelAutoFilter::column()/columnByIndex() now return false when libxl yields no handle, matching their documented `|false` return, instead of a usable-looking object that only failed on the next method call.
- ExcelRichString::addText() now rejects a font that belongs to a different ExcelBook, closing the last cross-book handle gap (the other use-sites were already guarded).
- ExcelSheet::write() with ExcelFormat::AS_DATE now packs float timestamps as dates; previously only integer timestamps were treated as dates.
- ExcelBook::addPictureFromFile() now fails closed with a single warning when a plain path is denied by open_basedir, instead of emitting a duplicate warning and falling through to the stream wrapper.
- Re-invoking a child object's __construct() (e.g. ExcelFont, ExcelFilterColumn) no longer leaks a reference to the previously bound parent.
- docs/ API reference signatures now match the implementation: ExcelAutoFilter::setRef() argument order, the removed nonexistent third argument on ExcelSheet::insertRow()/insertCol()/removeRow()/removeCol(), and the corrected bool/int/required parameter types on the ExcelConditionalFormatting rule methods.
- ExcelSheet::write()/writeRow()/writeCol() now reject a non-finite (NAN/INF) number, and an AS_DATE double beyond zend_long range, instead of storing a corrupt cell or casting out of range.
- A reference cycle through a child wrapper's hidden parent (e.g. $book->prop = $sheet) is now reclaimable by the cycle collector; get_gc handlers expose the parent that previously leaked such cycles until request shutdown.
- Zero-arg methods across all classes now throw ArgumentCountError on surplus arguments instead of triggering a debug-build arginfo/zpp mismatch fatal (the earlier pass missed the methods whose arginfo is a shared alias).
- ExcelFormat::fillPattern()'s named argument is now $pattern (was misspelled $patern in the generated arginfo), so pattern: named calls resolve.
- ExcelBook::loadInfo() and loadInfoRaw() now emit the libxl error message on failure, matching load()/loadFile().
- ExcelBook::save()'s stub return type is now string|bool (was the invalid string|true|false union that broke stub linting and regeneration); the runtime signature is unchanged.

### Hardening
- ExcelBook::loadFile(), loadFilePartially(), and addPictureFromFile() reject a seekable stream whose stat size is >= UINT_MAX up front, and otherwise cap the read at UINT_MAX, so an oversized source cannot allocate ~4 GiB before rejection.
- Module globals now install the ZTS TLS cache (ZEND_TSRMLS_CACHE_*), so EXCEL_G access on a threaded build no longer does a per-access thread-local lookup.
- CI build and test steps now fail on a non-zero make/run-tests exit (previously a compile failure with no 'warning:' output, or a runner crash before the summary line, could pass green).

## [2.3.0] - 2026-07-03

### Added
- ExcelSheet::readRange() reads a rectangular block of cells into a 2D array in one call, avoiding per-cell PHP dispatch on read-heavy import paths.
- ExcelSheet::readSparseRow()/readSparseCol() return only the occupied cells of a row or column, keyed by their original column or row index.
- ExcelBook::loadPartially()/loadFilePartially() load a single sheet's row slice from an Excel string or file, with an optional flag to keep the remaining sheets (requires libxl 5.0.0+).
- ExcelBook::loadFileWithoutEmptyCells() loads an xls file while dropping empty cells (xls format only; requires libxl 5.0.0+).
- ExcelSheet::writeRow() now accepts an optional $data_type argument, matching writeCol(), to apply an explicit cell data type across the row.

### Fixed
- ExcelSheet::read() now sets the format out-param for error-type cells; it previously returned an uninitialized ExcelFormat that warned on use.
- ExcelBook::packDate() now accepts the Unix epoch; timestamp 0 was wrongly rejected as invalid.
- ExcelBook::loadFile()/save() no longer emit a duplicate open_basedir warning when a plain path is denied.
- Child wrappers (ExcelAutoFilter, ExcelFilterColumn, ExcelConditionalFormatting) fetched before their autofilter, table filter, or conditional formatting is removed are now invalidated and reject reuse, while the owning sheet, table, or book stays valid.

## [2.2.0] - 2026-06-11

### Added
- PHP 8.1 support (lowered the minimum from 8.3).
- ExcelFormat::AS_TEXT data type for ExcelSheet::write()/writeCol(): writes
  the string verbatim with no leading-quote stripping, no implicit formula
  promotion, and no numeric coercion. Use it when writing untrusted input to
  prevent formula injection.

### Changed
- The implicit "leading '=' becomes a formula" promotion now applies only
  when no data type argument is passed; an explicitly passed type (e.g.
  AS_NUMERIC_STRING) is honored instead of being overridden.

### Fixed
- excel.skip_empty was backed by an int global while OnUpdateLong stores a
  zend_long; the setting read as 0 on big-endian 64-bit. The field is now
  zend_long.
- ExcelAutoFilter::getRef() returned rowLast as col_first and colFirst as
  row_last; the libxl call passed the output pointers in the wrong order.
- ExcelAutoFilter::setRef() declared its parameters as (row_first, col_first,
  row_last, col_last) while the implementation reads (row_first, row_last,
  col_first, col_last); named-argument callers got rows and columns crossed.
  The signature now matches the implementation.
- Methods on wrappers derived from a subclassed Excel class (e.g. class
  MyBook extends ExcelBook) failed with a spurious "handle is stale" warning;
  the book resolver now walks the parent chain with instanceof checks.
- ExcelSheet::printArea() returned rowLast as col_start and colFirst as
  row_end; the libxl call passed the output pointers in the wrong order.
- ExcelSheet::setNamedRange() declared its parameters as (row, col, to_row,
  to_col) while the implementation reads (row_first, row_last, col_first,
  col_last); the signature now matches, fixing named-argument callers.
- ExcelFilterColumn::setTop10() required all three arguments despite the
  declared defaults; $top and $percent are now optional ($top defaults true).
- ExcelFilterColumn::setCustomFilter() now accepts null for $value_2 and
  declares the -1/null no-second-criterion defaults; passing the previously
  documented defaults (0, "") warned and failed.
- ExcelFont::name() crashed on a null name from libxl; it now returns false.
- Declared defaults corrected to match behavior: addTable() $hasHeaders
  (true), rowColToAddr() relatives (true), named-range $scope_id (-1,
  workbook scope), setProtect() $enhancedProtection (-1, libxl default),
  setAutoFitArea() ends (-1, no limit).
- Return types corrected for the stale-book error path:
  dataValidationSize() is int|false, the nine ExcelCoreProperties string
  getters are string|null|false.
- The module now unregisters its INI entries at shutdown; previously they
  stayed registered after a dl-unload and dangled.

## [2.1.0] - 2026-06-01

### Added
- libxl 5.2.0 support. New methods, available when built against
  libxl 5.2.0 or newer:
  - `ExcelSheet::dataValidationSize()`: number of data validations on
    the sheet.
  - `ExcelSheet::dataValidation(int $index)`: read a data validation by
    zero-based index, returned as an associative array (`type`, `op`,
    `row_first`, `row_last`, `col_first`, `col_last`, `value1`,
    `value2`); `false` for an out-of-range index. Note: libxl only
    surfaces validations parsed from xlsx files written by Excel (or
    another standards-compliant writer), not those added in the same
    session via `addDataValidation()`.
  - `ExcelTable::isAutoFilter()`: whether the table has an autofilter.
  - `ExcelTable::removeFilter()`: remove the table's autofilter.

### Fixed
- Reject child-wrapper handles from a different `ExcelBook`. libxl
  Format/Font/RichString/AutoFilter/ConditionalFormat handles are scoped to
  the workbook that created them; applying one to another workbook silently
  produced wrong output and could dangle once the source book was freed.
  `ExcelSheet::write`/`writeRow`/`writeCol`/`setCellFormat`/`writeError`/
  `setColWidth`/`setRowHeight`/`setColPx`/`setRowPx`/`writeRichStr`/
  `applyFilter2`, `ExcelFormat::setFont`, and the `ExcelConditionalFormatting`
  rule methods now return `false` with a warning instead. Template-copy
  methods (`ExcelBook::addFormat`/`addFont`) still accept a
  handle from another book by design (`ExcelBook::insertSheet` requires the same book).
- Reject out-of-range values at every public libxl integer/enum/color boundary
  instead of silently truncating the 64-bit argument to `int`. This covers the
  full surface, not only `set*` methods:
  - Setters: `ExcelSheet` (`setZoom`, `setZoomPrint`, `setPaper`, `setPrintFit`,
    `setBorder`, `setColPx`/`setRowPx` pixel sizes, `setTabColor`,
    `setRightToLeft`, `writeComment` width/height, `setProtect`
    enhanced-protection bitmask), `ExcelBook` (`setCalcMode`, `setDefaultFont`
    size), `ExcelConditionalFormat` (all `setBorder*`, `setNumFormat`,
    `setFillPattern`, `setPattern*Color`), `ExcelFormControl` (`setChecked`,
    `setDropLines`, `setDx`, `setFirstButton`, `setHoriz`, `setInc`, `setMax`,
    `setMin`, `setSel`), `ExcelTable::setStyle`, and
    `ExcelFilterColumn::setCustomFilter` operators.
  - Other `ExcelBook` int boundaries: `colorUnpack` (colour index, now also
    upper-bounded), `addFormatFromStyle` (builtin-style id), `packDateValues`
    (year upper bound; month/day/time were already checked), and
    `getCustomFormat` (id; had a `< 1` check but no upper bound).
  - Named-range scope: `ExcelSheet::setNamedRange`, `delNamedRange`, and
    `getNamedRange` passed `scope_id` to libxl unchecked, so a 64-bit value
    could alias the `SCOPE_WORKBOOK (-1)` sentinel or a different sheet after
    narrowing. Now bounded to `[SCOPE_UNDEFINED (-2), INT_MAX]`, preserving both
    documented scope sentinels.
  - Add/rule/constructor APIs: `ExcelSheet::addDataValidation`/
    `addDataValidationDouble` (type/op/error-style), `addIgnoredError`,
    `addTable` (style), the `ExcelConditionalFormatting` rule methods
    (`addRule`, `addTopRule`, `addOpNumRule`, `addOpStrRule`,
    `addAboveAverageRule`, `addTimePeriodRule`, and the 2-/3-colour-scale
    rules' colour and type enums), and `ExcelTable::__construct` (style).
  - `ExcelSheet::setTabRgbColor` requires each component in 0-255.
  Documented `-1` sentinels (`PROT_DEFAULT`, `setCustomFilter`'s absent second
  operator, named-range scope) are preserved. `ExcelFormat`/`ExcelFont` setters
  were already range-checked.

### Changed
- Tightened the published parameter types for several `ExcelSheet` setters that
  were declared `mixed` but parse a concrete scalar: `setZoom`/`setZoomPrint`
  (`int`), `setPrintGridlines`/`setLandscape`/`setHCenter`/`setVCenter`
  (`bool`), `setMarginLeft`/`setMarginRight`/`setMarginTop`/`setMarginBottom`
  (`float`), and `setHeader`/`setFooter` (`string`, `float`). Reflection and
  static analysis now report the real signatures.

## [2.0.1] - 2026-05-03

### Changed (semantics)
- Optional getter/setter methods on `ExcelFormat` and `ExcelFont` now
  treat explicit `null` as "getter mode" instead of silently mutating
  state. Previously the `|l` ZPP weak-coerced `null` to `0`, fired the
  setter, and reset the underlying slot: `$F->numberFormat(null)`
  reset format `7` to `0` on a Format already pointed at format `7`,
  and `$f->name(null)` reset `"Arial"` to `""` because `|S` weak-
  coerced `null` to `""`. The new semantics: argument omitted or
  `null` → getter; any non-null value → setter (range-checked against
  the libxl `int` boundary). Affects `ExcelFormat::numberFormat`,
  `horizontalAlign`, `verticalAlign`, `wrap`, `rotate`, `indent`,
  `shrinkToFit`, `borderLeftStyle`/
  `Color`, `borderRightStyle`/`Color`, `borderTopStyle`/`Color`,
  `borderBottomStyle`/`Color`, `borderDiagonalStyle`/`Color`,
  `fillPattern`, `patternForegroundColor`, `patternBackgroundColor`,
  `locked`, `hidden`, `ExcelFont::size`, `italics`, `strike`, `bold`,
  `color`, `mode`, `underline`, `name`. Stubs and IDE reference docs
  are updated accordingly (`?int $foo = null`, `?bool $foo = null`,
  `?string $name = null`). The write-only `borderStyle` and
  `borderColor` methods instead leave borders unchanged and return `true`
  for a valid format when the argument is omitted or `null`.

### Added
- Test coverage for all 7 FormControl control types
- Tests for previously untested methods: Book::addPictureAsLink,
  Book::conditionalFormat, Sheet::removeComment
- Tests for untested optional parameters across ExcelBook, ExcelSheet,
  ExcelFormat, ExcelFilterColumn, ExcelRichString, ExcelConditionalFormatting,
  and ExcelTable classes
- Licensed-only test for row 0 access and large cell counts

### Changed
- Tag convention: 2.0.1+ uses bare semver tags (e.g. `2.0.1`). 2.0.0 was tagged as `v2.0.0`.
- Migrated to stub-driven arginfo (`excel.stub.php` + generated
  `excel_arginfo.h`). Method parameter and return types are now declared
  and visible to Reflection / IDEs / static analyzers; previously they
  were untyped at the engine boundary on most methods. Behavior is
  unchanged. `excel.c` shrinks by 2010 lines (the inline arginfo blocks
  and per-class function-entry tables now come from the generated header).
  libxl-version-conditional methods (`addConditionalFormatting`,
  `loadInfoRaw`, `setPassword`, etc.) use `#if LIBXL_VERSION >= ...`
  blocks in the stub; gen_stub passes them through to the generated
  header.
- `php_excel.h` carries a polyfill for
  `zend_register_internal_class_with_flags` (added in PHP 8.4) so the
  generated arginfo header compiles cleanly against the project's
  PHP 8.3 minimum.

### Fixed (correctness)
- `Book::getSheet()`, `Book::deleteSheet()`, `Book::getSheetName()`,
  `Book::sheetType()`, `Book::copySheet()`, `Book::setActiveSheet()`,
  `Book::activeSheet()`, `Book::conditionalFormat()`, `Book::getPicture()`,
  `Book::moveSheet()`, `Sheet::delHyperlink()`, `Sheet::merge()`,
  `Sheet::delMergeByIndex()`, `Sheet::getNamedRange()`,
  `Sheet::getVerPageBreak()`, `Sheet::getHorPageBreak()`,
  `Sheet::getPictureInfo()`, `Sheet::hyperlink()`, `Sheet::table()`,
  `Sheet::removePictureByIndex()`, `Sheet::formControl()`,
  `Sheet::getTableByIndex()`, `Sheet::conditionalFormatting()`,
  `Sheet::removeConditionalFormatting()`, `Sheet::addPictureScaled()`,
  `Sheet::addPictureDim()`, `AutoFilter::column()`,
  `AutoFilter::columnByIndex()`, `AutoFilter::setSort()`,
  `AutoFilter::addSort()`, `FilterColumn::__construct()`,
  `FilterColumn::filter()`, `RichString::getText()`,
  `FormControl::__construct()`, `FormControl::item()`, and
  `Table::columnName()` now reject sheet/index values that exceed
  `INT_MAX` instead of silently wrapping when libxl narrows to `int`.
  Previously `getSheet(2**32)` aliased to index `0` and
  `deleteSheet(2**32)` deleted sheet `0`; the same narrowing
  applied to every other `zend_long`-to-libxl-`int` boundary,
  including `addPictureScaled` / `addPictureDim` where `pic_id`
  and the dimensional / offset / pos arguments wrapped. A
  `pic_id = 2**32` call used to alias to picture index 0 and
  silently embed the wrong picture into the sheet.
- Non-index integer setters on `ExcelFormat` and `ExcelFont`
  (`numberFormat`, all `border*Style` / `border*Color`,
  `fillPattern`, `pattern*Color`, `Font::size`, `Font::color`,
  `Font::mode`, `Font::underline`, `rotate`, `indent`) now reject
  values outside `[0, INT_MAX]` instead of silently truncating
  on the implicit `int` cast: `numberFormat(2**32 + 1)` and
  `Font::color(2**32 + 1)` previously both became `1`.
- Stub argument types and runtime ZPP signatures for `Sheet::groupRows()`,
  `Sheet::groupCols()`, `Sheet::setPrintHeaders()`, and
  `ExcelFormat::wrap()` / `shrinkToFit()` / `locked()` / `hidden()` are
  now consistent. The stubs declared `int`/`string`/`mixed` for
  parameters the C parsed as `bool`, fataling under debug PHP's arginfo
  / ZPP checker on calls like `setPrintHeaders(true)`. The IDE
  reference files in `docs/` (`ExcelSheet.php`, `ExcelFormat.php`,
  `ExcelAutoFilter.php`) were also updated so their published
  signatures match runtime reflection: `groupRows`/`groupCols` now
  publish `bool $collapse = false`, `setPrintHeaders` publishes
  `bool $value`, `wrap`/`shrinkToFit`/`locked`/`hidden` publish
  `bool ... = false`, and `ExcelAutoFilter::setRef` publishes the
  required four `int` arguments instead of optional defaults.
- `ExcelAutoFilter::__construct()` stub now requires the `ExcelSheet`
  argument (was advertised as optional nullable). The C had always
  required it; reflection-driven callers replaying the documented
  default `null` got `TypeError`.
- `Sheet::addDataValidationDouble()` left the optional `$val_2` parameter
  uninitialized when the caller used a non-(NOT)BETWEEN operator. The C
  declared `double val_1, val_2;` without a default, so the unused slot
  forwarded a stack-garbage value to `xlSheetAddDataValidationDoubleEx`.
  Initialized to `0.0` so the unused slot is deterministic.
- Stub defaults for `Sheet::addDataValidation()` and
  `Sheet::addDataValidationDouble()` now match the C implementation:
  `allow_blank=true`, `show_inputmessage=true`, `show_errormessage=true`,
  `error_style=1`. The previous stub said `false`/`0`, so reflection-
  driven callers using `getDefaultValue()` got opposite behavior from
  the documented defaults.
- `Sheet::addDataValidation()` and `Sheet::addDataValidationDouble()`
  now treat `null` (and, for the string variant, an empty string) as
  "second value not supplied". The check that BETWEEN/NOT-BETWEEN
  operators require a second endpoint previously only looked at
  `ZEND_NUM_ARGS()`, so a reflection-driven caller replaying
  `getDefaultValue()` (`""` for string, `0.0` for double) sneaked past
  the guard and produced a one-sided rule. Stub `$val_2` is now
  `?string $val_2 = null` / `?float $val_2 = null`. The double variant
  uses FAST_ZPP `Z_PARAM_DOUBLE_OR_NULL` so PHP's standard `d`
  coercion (numeric strings, bool, int) still applies to `$val_2`,
  matching `$val_1`. Only explicit `null` (or omission) trips the
  BETWEEN guard.
- `Book::activeSheet()`'s stub default is now `-1` (the C "getter mode"
  sentinel). The previous default of `0` caused reflection-driven calls
  to silently switch the workbook back to sheet index 0 instead of just
  returning the current active sheet.
- Stale ZPP comments in `excel.stub.php` for `insertSheet`, `setCellFormat`,
  and `writeError` now reflect the typed-object signatures actually
  parsed by the C (`O`/`O!`).

### Security
- `ExcelSheet::setColWidth()` and `setRowHeight()` now reject non-`ExcelFormat`
  objects with `TypeError` instead of crashing. ZPP previously parsed the
  optional format as a generic zval, so passing a scalar would feed garbage
  to `FORMAT_FROM_OBJECT()` and segfault.
- `Sheet::applyFilter2()`, `ConditionalFormatting::addRule()` /
  `addTopRule()` / `addOpNumRule()` / `addOpStrRule()` /
  `addAboveAverageRule()` / `addTimePeriodRule()`, and `Sheet::writeRichStr()`
  now route their object arguments through the standard `*_FROM_OBJECT`
  macros so a stale `ExcelAutoFilter`/`ExcelConditionalFormat`/
  `ExcelRichString` (after `Book::load()` etc.) raises a warning and
  returns `false` instead of dereferencing a freed libxl handle.
- ZPP signatures for `Sheet::setCellFormat()`, `Sheet::writeError()`, and
  `Book::insertSheet()` were tightened from generic `o` to `O`/`O!` with
  the expected class entry. Previously the methods accepted any object,
  reaching the `*_FROM_OBJECT` macros with a `stdClass` and producing an
  arginfo/ZPP fatal under debug PHP and undefined behaviour otherwise.
  Calls now raise `TypeError` at the boundary as the stub advertises.
- `Book::loadInfo()` and `Book::addPictureAsLink()` now run
  `php_check_open_basedir()` before handing the path to libxl. The two
  methods talked to libxl directly without a stream wrapper, so paths
  outside `open_basedir` were readable / linkable into otherwise
  permitted output workbooks.
- `ExcelFormat::__construct()`, `ExcelFont::__construct()`,
  `ExcelSheet::__construct()`, `ExcelRichString::__construct()`,
  `ExcelConditionalFormat::__construct()`, and
  `ExcelCoreProperties::__construct()` now throw when handed an
  uninitialized `ExcelBook` (e.g. one obtained via
  `ReflectionClass::newInstanceWithoutConstructor()`). Previously
  `BOOK_FROM_OBJECT` warned and returned `false`, but PHP ignores
  constructor return values, so the caller received an unusable child
  wrapper that crashed only on first use.
- `Sheet::writeRow()` and `Sheet::writeCol()` pre-validate the full target
  range before mutating any cell. An overflowing run (e.g. XLS
  `writeRow(1, [a, b], 255)` where col `255+1=256` is past the limit)
  used to write the first cells and only fail on the overflowing one,
  leaving partial data behind. Now it fails before any write. The
  start coordinate is validated before any signed arithmetic on it,
  so extreme inputs (`PHP_INT_MIN` / `PHP_INT_MAX`) don't trip UBSan.
- `Book::moveSheet()` bumps the book generation on success. Previously
  existing `ExcelSheet` wrappers silently retargeted to the wrong sheet
  when indices shifted under them.

- Stale child wrapper crashes: an `ExcelSheet`/`ExcelFormat`/`ExcelFont`/etc.
  retained from before `Book::load()`, `Book::loadFile()`, `Book::loadInfo()`,
  `Book::loadInfoRaw()`, `Book::clear()`, `Book::deleteSheet()`, or a manual
  `Book::__construct()` reuse now refuses to call libxl with a stale handle.
  Previously, calling a method on such a wrapper could segfault
  (`pure virtual method called`, `SEGV in xlFormatNumFormatA`, etc.). A
  book-level generation counter is bumped on each invalidating operation;
  child wrappers stamp the value at creation and check it before every libxl
  call, returning `false` with a warning when stale. Sibling sheets must be
  re-fetched after `deleteSheet()`.
- Stale-wrapper checks extended to `ExcelFont` and `ExcelFormat` clone
  handlers, which previously bypassed the FROM_OBJECT macros and called
  `xlBookAddFont`/`xlBookAddFormat` directly with freed handles. `clone $f`
  on a stale wrapper now throws an exception instead of producing an ASAN
  SEGV.
- NUL-byte protection extended to
  `ExcelConditionalFormatting::add2ColorScaleFormulaRule()` and
  `add3ColorScaleFormulaRule()` (formula strings) and to
  `ExcelSheet::addDataValidationDouble()` (prompt/error strings). All
  previously passed `ZSTR_VAL()` directly to libxl, where embedded NULs
  would silently truncate the value while peer methods rejected it.
- `ExcelBook::__construct()` with a NUL-bearing license name or key now
  throws an exception. Previously it emitted a warning and returned an
  initialized workbook, since PHP ignores constructor return values, so
  callers received a usable object built from rejected input.
- NUL-byte gaps closed on the libxl boundary. Embedded NUL bytes are now
  rejected (rather than silently truncating the value) in `Sheet::write()`,
  `Sheet::writeRow()`, `Sheet::writeCol()` cell strings; `Book::getSheetByName()`;
  `Book::loadFile()`, `Book::save()`, `Book::addPictureFromFile()` paths; and
  the `ExcelBook::__construct()` license name/key arguments.
- `Book::getSheetByName()` now compares names with binary-safe length-aware
  comparison rather than `strcmp`/`strcasecmp`, eliminating prefix-match
  false positives on names that differ only past an embedded NUL.

### Fixed
- `Sheet::write()` / `writeRow()` / `writeCol()` now return `false` for
  unsupported zval types (array, object, resource). Previously they emitted a
  warning but returned `true`, leading callers to believe data was persisted
  when the cell was actually left empty.
- Coordinate validation: `Sheet::read()`, `Sheet::write()`, `Sheet::cellType()`,
  `Sheet::cellFormat()`, `Sheet::setCellFormat()`, `Sheet::isDate()`,
  `Sheet::isFormula()`, `Sheet::writeRow()`, and `Sheet::writeCol()` now
  reject cell coordinates outside the workbook's format-specific limits:
  XLSX (1048576 rows x 16384 cols) for books created with
  `new ExcelBook(null, null, true)`, XLS (65536 rows x 256 cols) otherwise,
  instead of silently truncating to libxl's `int` and returning empty cells.
  Read paths previously accepted any in-range integer because libxl doesn't
  range-check reads. `Sheet::insertRow()`, `Sheet::removeRow()`,
  `Sheet::insertCol()`, and `Sheet::removeCol()` validate against the
  appropriate axis limit for both arguments (the second argument is a row
  or column endpoint, not the perpendicular axis). Coordinate validation
  also covers `Sheet::rowColToAddr()`, `setActiveCell()`, `setPrintArea()`,
  `setMerge()`, `getMerge()`, `deleteMerge()`, `clear()` (range), `copy()`,
  `splitSheet()`, `setTopLeftView()`, `readComment()`, `writeComment()`,
  `removeComment()`, `removePicture()`, `readRichStr()`, `writeRichStr()`,
  `hyperlinkIndex()`, `writeError()`, `addPictureScaled()`, `addPictureDim()`,
  `setColWidth()`, `setColPx()`, `setRowPx()`, `setBorder()`, `addTable()`,
  `setPrintRepeatRows()`, `setPrintRepeatCols()`,
  `addDataValidation()`/`addDataValidationDouble()`,
  `AutoFilter::setRef()`, `Sheet::addConditionalFormatting()`,
  `ConditionalFormatting::addRange()`,
  `ConditionalFormatting::__construct()` (libxl 5.1.0+ 5-arg form),
  `Sheet::colWidth()`, `rowHeight()`, `colWidthPx()`, `rowHeightPx()`,
  `colFormat()`, `rowFormat()`, `rowHidden()`, `setRowHidden()`,
  `colHidden()`, `setColHidden()`, `groupRows()`, `groupCols()`,
  `setAutoFitArea()`, and `addIgnoredError()`.
- `ExcelConditionalFormatting::__construct()` stub now exposes the
  libxl-5.1.0+ 5-argument form via gen_stub `#if/#else` so reflection
  reports the same shape that ZPP actually parses. Previously the stub
  advertised a 1-argument constructor and instantiating it on libxl 5.1.0
  failed with `ArgumentCountError`. Bad-coordinate inputs now throw an
  exception (PHP ignores constructor return values, so `RETURN_FALSE`
  would have left the caller with an uninitialized wrapper).
- `ExcelAutoFilter::__construct()`, `ExcelFilterColumn::__construct()`,
  `ExcelConditionalFormatting::__construct()`, `ExcelTable::__construct()`,
  and `ExcelFormControl::__construct()` now throw when handed a stale
  parent (sheet or autofilter from a book that has been reloaded,
  cleared, or reinitialized). Previously the underlying `*_FROM_OBJECT`
  macros emitted a warning and `RETURN_FALSE`, but PHP ignores
  constructor return values, so callers received an uninitialized
  wrapper that failed only on first use.
- `ExcelBook::addFont(null)`, `ExcelBook::addFormat(null)`, and
  `ExcelSheet::writeRow(..., null)` now match the nullable arginfo
  declared in the stub. ZPP was `|O` / `la|lO` (non-nullable), so
  passing the explicit `null` advertised by reflection raised
  `TypeError`. Switched to `|O!` / `la|lO!`.
- `ExcelSheet::writeCol()`'s first argument is now named `$column` in
  the stub (was `$row`). The C implementation has always parsed it as
  the column index; reflection and named arguments were misleading
  callers.
- `Sheet::read()`, `Sheet::readRow()`, and `Sheet::readCol()` stub
  defaults aligned with the C implementation. The stubs declared
  `read_formula = false` and `end_column/end_row = 0`; the C parses
  defaults are `1` (true) and `-1` ("read to last column/row"). Calling
  these methods with no optional arguments behaves as the C has always
  behaved, but reflection and static analysis now match.

### Performance
- `Book::loadFile()`, `Book::save($path)`, and `Book::addPictureFromFile()`
  use libxl's direct path APIs (`xlBookLoad`/`xlBookSave`/`xlBookAddPicture`)
  for plain filesystem paths that pass the `open_basedir` check. Previously
  every call read or wrote the entire workbook through a PHP stream into a
  full in-memory buffer before handing the bytes to libxl, doubling peak
  memory for large files. Stream-wrapper paths (`phar://`, `php://`, etc.)
  still go through the original wrapper machinery.
- `Sheet::write()` / `writeRow()` / `writeCol()` with `ExcelFormat::AS_DATE`
  and no explicit format now share a single book-cached date format
  instead of allocating a new format per cell. Five sequential AS_DATE
  writes used to grow `Book::getAllFormats()` by five entries; they now
  grow by one. Bulk date exports stay well below libxl's per-book
  format-table cap. The cache is cleared on book-state resets that
  free libxl's format table (`load()`, `loadFile()`, `loadInfo()`,
  `loadInfoRaw()`, `clear()`, `__construct()` reuse), so post-reset
  AS_DATE writes don't reuse the freed handle and still record as
  dates. Sheet-index shifts (`deleteSheet()`, `moveSheet()`) preserve
  the cache because libxl preserves the format table across them.
- `Sheet::horPageBreak()` and `Sheet::verPageBreak()` validate the page-
  break coordinate against the row/column axis of the workbook
  respectively. They previously accepted up to `INT_MAX`, so XLSX
  `horPageBreak(1048576)` and XLS `verPageBreak(300)` would succeed and
  silently produce a no-op break.
- `Sheet::addHyperlink()` and `Sheet::setNamedRange()` now use the
  workbook-aware row- and column-range validators instead of the generic
  `INT_MAX` check, matching the rest of the range-taking sheet methods.
- `Sheet::autoFilter()`, `Sheet::applyFilter()`, `Sheet::removeFilter()`, and
  `Sheet::splitInfo()` now call `ZEND_PARSE_PARAMETERS_NONE()` so calling
  them with extra arguments raises `ArgumentCountError` rather than a debug-
  PHP arginfo/ZPP mismatch fatal.
- Stub signatures corrected to match the C implementation:
  `Book::addPictureFromFile(string)`, `Book::addPictureFromString(string)`
  (were `mixed`/`bool`); `Sheet::insertRow/insertCol/removeRow/removeCol(int, int)`
  (the spurious third `update_named_ranges` parameter is removed;
  the underlying C ZPP only ever parsed `"ll"`); `Sheet::horPageBreak(int, bool)`,
  `Sheet::verPageBreak(int, bool)` (were `int, int`); `Sheet::setPaper(int)`
  (was `string`); `Sheet::setPrintRepeatRows/Cols(int, int)` (had drifted
  to `mixed`/`bool`); `ConditionalFormatting::addRule/addOpNumRule/
  addOpStrRule/addAboveAverageRule/addTimePeriodRule` `stopIfTrue` is
  `bool` (was `string`/`float`/`int`); `ConditionalFormatting::addTopRule`
  `bottom` is `bool` (was `int`); `ConditionalFormatting::addAboveAverageRule`
  `stdDev` is `int` (was `bool`); `ExcelTable::__construct` `rowFirst:int`
  / `hasHeaders:bool` / `style:int` (were `string`/`int`/`bool`).
  Reflection, IDEs, and static analyzers now see the true signatures.
- LibXL 4.6.0 test compatibility: tests calling LibXL 5.x-only APIs
  (`addConditionalFormatting` 4-arg, `dpiAwareness`, `conditionalFormatSize`,
  etc.) now skip via `method_exists()` instead of failing.
- Test 002 (date pack/unpack) timezone detection to work cross-platform

## [2.0.0] - 2026-04-05
	* Added PHP 8.3, 8.4, 8.5 and master support
	* Minimum PHP version is now 8.3
	* Minimum LibXL version is now 4.6.0
	* Added PIE (PHP Installer for Extensions) support via composer.json
	* Fixed crash when trying to read an empty file (from unreleased 1.0.3)
	* Fixed bug with writing references (see issue #234, from unreleased 1.0.3)
	* Fixed memory leaks in setProtect(), addDataValidation(), addDataValidationDouble()
	* Fixed use-after-free when parent object is GC'd before child
	* Fixed memory corruption in getIndexRange() on 64-bit (int/zend_long aliasing)
	* Fixed NULL pointer dereferences in FilterColumn::filter(), getCustomFilter(),
	  addPicture(), Sheet::writeError()
	* Fixed Sheet::autoFilter() returning true instead of ExcelAutoFilter object
	* Fixed AutoFilter::column()/columnByIndex() returning true instead of FilterColumn
	* Fixed AutoFilter::getRef()/getSortRange() writing wrong value to col_last key
	* Fixed FilterColumn::__construct() arginfo/parameter mismatch
	* Fixed Book::getSheetName() rejecting 0-based index
	* Fixed Sheet::cellFormat() not setting book handle on returned format
	* Fixed constructors returning false on error (now throw exceptions)
	* Replaced all zend_bool with bool, long with zend_long
	* Replaced getThis() with ZEND_THIS, ZEND_NUM_ARGS() checks with
	  ZEND_PARSE_PARAMETERS_NONE()
	* All classes marked ZEND_ACC_NOT_SERIALIZABLE
	* Added typed parameter arginfo (399 parameters) and return type arginfo
	  (277 methods)
	* Added new classes:
		- ExcelRichString (rich text with mixed fonts in a single cell)
		- ExcelFormControl (checkboxes, dropdowns, buttons, spinners, etc.)
		- ExcelConditionalFormat (conditional formatting style rules)
		- ExcelConditionalFormatting (conditional formatting ranges and rules)
		- ExcelCoreProperties (workbook metadata: title, author, dates, etc.)
		- ExcelTable (structured table support for xlsx)
	* Added new ExcelBook methods:
		- addRichString(), calcMode(), setCalcMode()
		- addConditionalFormat(), addFormatFromStyle()
		- removeVBA(), removePrinterSettings()
		- dpiAwareness(), setDpiAwareness()
		- coreProperties(), removeAllPhonetics()
		- getLibXlVersion(), getPhpExcelVersion()
		- addPictureAsLink(), moveSheet()
	* Added new ExcelBook methods (requires LibXL 5.0.0+):
		- setPassword(), dpiAwareness(), setDpiAwareness()
	* Added new ExcelBook methods (requires LibXL 5.0.1+):
		- loadInfoRaw()
	* Added new ExcelBook methods (requires LibXL 5.1.0+):
		- errorCode(), conditionalFormat(), conditionalFormatSize(), clear()
	* Added new ExcelSheet methods:
		- firstFilledRow(), lastFilledRow(), firstFilledCol(), lastFilledCol()
		- removePicture(), removePictureByIndex()
		- isRichStr(), readRichStr(), writeRichStr()
		- formControlSize(), formControl()
		- getActiveCell(), setActiveCell()
		- selectionRange(), addSelectionRange(), removeSelection()
		- tabColor(), getTabRgbColor(), setTabRgbColor()
		- hyperlinkIndex()
		- colWidthPx(), rowHeightPx(), colFormat(), rowFormat()
		- setColPx(), setRowPx(), setBorder()
		- addTable(), getTableByName(), getTableByIndex()
		- applyFilter2()
		- addConditionalFormatting()
		- addDataValidation(), addDataValidationDouble(), removeDataValidations()
	* Added new ExcelSheet methods (requires LibXL 5.1.0+):
		- conditionalFormatting(), removeConditionalFormatting()
		- conditionalFormattingSize()
	* Added ExcelAutoFilter::addSort()
	* Added ExcelSheet::AS_STRING const (from unreleased 1.0.3, PR 183 by ederuiter)
	* Added constants for CalcMode, CellStyle, TableStyle, FormControl types,
	  ConditionalFormat types/operators/time periods, and CFVOType

## [1.0.2] - 2016-06-23
	* Fixed bug in ExcelSheet::addPictureDim() (see issue #120)
	* Fixed bug in ExcelSheet::isLicensed() (see issue #122)
	* Added new methods (requires LibXL 3.6.2)
		- ExcelBook::setAutoFitArea()
		- ExcelBook::printArea()
		- ExcelBook::printRepeatCols()
		- ExcelBook::printRepeatRows()
	* Added support for LibXL 3.6.3
	* ExcelSheet::addPictureDim() & ExcelSheet::addPictureScaled() now support position parameters
	* Includes official PHP7 release
	* Added support for libxl compiled from source

## [1.0.1] - 2015-02-26
	* Added methods
		- ExcelBook::sheetType()
		- ExcelSheet::colHidden()
		- ExcelSheet::rowHidden()
		- ExcelSheet::setColHidden()
		- ExcelSheet::setRowHidden()
		- ExcelSheet::isLicensed()
	* Added new methods (requires LibXL 3.6.0)
		- ExcelSheet::hyperlinkSize()
		- ExcelSheet::hyperlink()
		- ExcelSheet::delHyperlink()
		- ExcelSheet::addHyperlink()
		- ExcelSheet::mergeSize()
		- ExcelSheet::merge()
		- ExcelSheet::delMergeByIndex()
		- ExcelSheet::splitInfo()
	* Added data type argument for ExcelSheet::writeCol() (see issue #29)
	* Fixed bug in ExcelSheet::read() (see issue #86)
	* Fixed bug in ExcelBook::setDefaultFont() (see issue #66)
	* Added autofit support for ExcelBook::setColWidth()
	* Added implicit formula recognition on ExcelSheet::write() operations (prefix formula with '=')
	* Added multibyte support for license name and license key (see issue #60 and README)
	* Added default date format when writing dates
	* Added ExcelSheet::__construct(ExcelBook $book, $name) for customized ExcelSheets
	* Added warnings on read/write errors
	* Removed final keyword for ExcelFormat::__construct(ExcelBook $book)
	* Removed invalid PAPER_* constants in ExcelSheet
	* Removed invalid COLOR_* constants in ExcelFormat
	* Updated documentation and README
	* Changed php.ini variable name: excel.ini_skip_empty --> excel.skip_emtpy

## [1.0] - 2014-06-03
	* Fixed issue #63 writing for NULL values using writeRow()
	* Added excel.ini_skip_empty INI setting that allows null values to be skipped, if set to 2 the empty strings will be skipped as well
	* Added Sheet::setRightToLeft() and Sheet::setRightToLeft() methods that specifies whether the sheet in is "right to left" display mode
	* Added Book::isTemplate() and Book::setTemplate() methods for detecting xltx files and converting from xlsx to xltx and vice versa
	* Fixed compilation with LibXL 3.5.4
	* Added optional scope parameter to setNamedRange()/delNamedRange()/getNamedRange() methods
	* Updated getNamedRange()/getIndexRange() methods to retrieve hidden state
	* Added parameter to readRow/readCol/read methods that specifiy whether to parse formula or its value.
	* Added ExcelBook::packDateValues() method for generating Excel date value
	* Added ExcelBook::setPrintArea() method for setting print area
	* Fixed parsing of non-numeric formulas inside read() method
	* Fixed parameter processing inside ExcelSheet::getVerPageBreak()/getHorPageBreak() methods
	* Fixed parameter order inside ExcelSheet::getNamedRange()/getIndexRange() methods
	* Fixed return value processing inside ExcelBook::setActiveSheet() method

## [0.9.9] - 2013-11-18
	* Added ExcelBook::isDate1904()/ExcelBook::setDate1904() methods to set/retrieve base date format
	* Allow compilation against LibXL 3.5.3
	* Fixed bug with parameter order inside setNamedRange method (jacksonja)

## [0.9.8] - 2012-12-31
	* Allow compilation against LibXL 3.4
	* Updated ExcelSheet::addPictureScaled() and ExcelSheet::addPictureDim() to support optional x/y offset parameters

## [0.9.7] - 2012-10-16
	* Updated INFO section of the extension to show libXL version
	* Added new methods (requires LibXL 3.2.4+):
		- added ExcelSheet::getTopLeftView() and ExcelSheet::setTopLeftView() methods for getting/setting a view position in the sheet
		- added ExcelSheet::addrToRowCol() and ExcelSheet::rowColToAddr() methods for translating Excel cell position to row/column definitions

## [0.9.6] - 2011-10-12
	* Added new methods (requires LibXL 3.2.3+):
		- ExcelSheet::isHidden() that whether sheet is hidden.
		- ExcelSheet::setHidden(bool flag) that hides/unhides the sheet.
	* Allow compilation against LibXL 3.2.3/3.2.2
	* Added a work-around for image index bug inside LibXL 3.2.2

## [0.9.1] - 2011-08-03
	* Added new methods (requires LibXL 3.2.0+):
		- ExcelSheet::setPrintFit(int wPages, int hPages) that fits sheet width and sheet height to wPages and hPages respectively
		- ExcelSheet::getPrintFit() that returns whether fit to page option is enabled, and if so to what width & height
		- ExcelSheet::getNamedRange(string name) that gets the named range coordianates by name, returns false if range is not found
		- ExcelSheet::getIndexRange(int index) that gets the named range coordianates by index, returns false if range is not found
		- ExcelSheet::namedRangeSize() that returns the number of named ranges in the sheet
		- ExcelSheet::getVerPageBreak(int index) that returns column with vertical page break at position index
		- ExcelSheet::getVerPageBreakSize() that returns a number of vertical page breaks in the sheet
		- ExcelSheet::getHorPageBreak(int index) that eturns column with horizontal page break at position index
		- ExcelSheet::getHorPageBreakSize() that returns a number of horizontal page breaks in the sheet
		- ExcelSheet::getPictureInfo(int index) that returns a information about a workbook picture at position index in worksheet
		- ExcelSheet::getNumPictures() that returns a number of pictures in this worksheet
		- ExcelBook::biffVersion() that returns BIFF version of binary file. (Used for xls format only)
		- ExcelBook::getRefR1C1() that returns whether the R1C1 reference mode is active
		- ExcelBook::setRefR1C1(bool active) that sets the R1C1 reference mode
		- ExcelBook::getPicture(int picture_index) that returns a picture at position index
		- ExcelBook::getNumPictures() that returns a number of pictures in this workbook
		- ExcelSheet ExcelBook::insertSheet(int index, string name [, ExcelSheet sh]) that inserts a new sheet to this book at position index,
		  returns the sheet handle. If ExcelSheet parameter is missing a new sheet will be created.

## [0.9.1] - 2011-01-14
	* Added support for LibXL 3.1.0+
	* Added work-around for a bug inside xlSheetIsDate() that detects treats custom number formats as dates
	* Added ExcelBook::getSheetByName() method to retrieve sheet by name (original patch by Rob Gagnon)
	* Added basic documentation
	* Fixed a bug with ExcelSheet::readRow()/ExcelSheet::readCol() when end parameter is specified

## [0.9.0] - 2010-08-27
	* Added support for LibXL 3.1.0
	* Added new methods
		- ExcelSheet::setNamedRange(string name, int row, int col, int to_row, int to_col)
		- ExcelSheet::delNamedRange(string name)
		- ExcelSheet::setPrintRepeatRows(int rowFirst, int rowLast)
		- ExcelSheet::setPrintRepeatCols(int colFirst, int colLast)
		- ExcelSheet::getGroupSummaryBelow()
		- ExcelSheet::setGroupSummaryBelow(bool direction)
		- ExcelSheet::getGroupSummaryRight()
		- ExcelSheet::setGroupSummaryRight(bool direction)
		- ExcelSheet::clearPrintRepeats()
		- ExcelSheet::clearPrintArea()

## [0.8.6] - 2010-08-27
	* Added support for LibXL 3.0.0
	* Added support for generating Excel 2007/2010 (xlsx files)
		- the ExcelBook() method now has a constructor parameter that can be used to toggle xlsx mode
	* Added ExcelBook methods for xlsx color
		- colorUnpack, colorPack, setRGBMode, rgbMode
	* Added missing validation checks and fixed on-error memory leak

## [0.8.5] - 2010-08-11
	* Fixed build on 5.4 (patch from Felipe Pena)

## [0.8.2] - 2010-08-01
	* Fixed shared build

## [0.8.1] - 2010-08-01
	* Fixed build on 5.3 (patch from Felipe Pena)
	* Allow compilation against LibXL 2.4.3k
	* Added ExcelSheet::setProtect(), ExcelSheet::protect() to set/get sheet protection
	* Added ExcelSheet::setPrintHeaders() to set printability of column/row headers
	* Added ExcelSheet::setCellFormat() method (LibXL 2.4.3k+) to set a cell format
	* Added ExcelBook::getAllFormats() method (LibXL 2.4.3k+) to get a list of all document formats

## [0.8] - 2010-08-01
	* Initial Release

[Unreleased]: https://github.com/iliaal/php_excel/compare/3.0.1...HEAD
[3.0.1]: https://github.com/iliaal/php_excel/releases/tag/3.0.1
[3.0.0]: https://github.com/iliaal/php_excel/releases/tag/3.0.0
[2.10.0]: https://github.com/iliaal/php_excel/releases/tag/2.10.0
[2.9.1]: https://github.com/iliaal/php_excel/releases/tag/2.9.1
[2.9.0]: https://github.com/iliaal/php_excel/releases/tag/2.9.0
[2.7.0]: https://github.com/iliaal/php_excel/releases/tag/2.7.0
[2.8.0]: https://github.com/iliaal/php_excel/releases/tag/2.8.0
[2.6.0]: https://github.com/iliaal/php_excel/releases/tag/2.6.0
[2.5.0]: https://github.com/iliaal/php_excel/releases/tag/2.5.0
[2.4.0]: https://github.com/iliaal/php_excel/releases/tag/2.4.0
[2.3.0]: https://github.com/iliaal/php_excel/releases/tag/2.3.0
[2.2.0]: https://github.com/iliaal/php_excel/releases/tag/2.2.0
[2.1.0]: https://github.com/iliaal/php_excel/releases/tag/2.1.0
[2.0.1]: https://github.com/iliaal/php_excel/releases/tag/2.0.1
[2.0.0]: https://github.com/iliaal/php_excel/releases/tag/v2.0.0
