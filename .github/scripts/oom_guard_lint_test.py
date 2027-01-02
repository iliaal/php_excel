#!/usr/bin/env python3
"""Fixture tests for oom_guard_lint.py.

Each case is a small C snippet written to a throwaway file and checked by running the
lint end to end (same path CI uses). A committed passing fixture is a reduced readRow
loop with php_excel_oom_pending() before the read; the failing fixtures are that loop
with the check deleted, with the partial-result free deleted from the check's branch, or
with the branch breaking or falling through instead of returning after the free.
"""
from __future__ import annotations

import importlib.util
import re
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

LINT = Path(__file__).with_name("oom_guard_lint.py").resolve()
REPO_EXCEL = Path(__file__).resolve().parents[2] / "excel.c"
sys.dont_write_bytecode = True
_spec = importlib.util.spec_from_file_location("oom_guard_lint", LINT)
lint = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(lint)


def line_of(src: str, needle: str) -> int:
    """1-based line of the first occurrence of needle in src."""
    return src[: src.index(needle)].count("\n") + 1


def blank_comments_and_literals(src: str) -> str:
    """Own copy of comment/string blanking (offsets preserved), so the repo checks
    below do not depend on the lint's strip_comments_and_strings()."""
    out = []
    i, n = 0, len(src)
    while i < n:
        if src.startswith("//", i):
            j = src.find("\n", i)
            j = n if j < 0 else j
        elif src.startswith("/*", i):
            j = src.find("*/", i + 2)
            j = n if j < 0 else j + 2
        elif src[i] in "'\"":
            quote = src[i]
            j = i + 1
            while j < n and src[j] != quote and src[j] != "\n":
                j += 2 if src[j] == "\\" else 1
            j = j + 1 if j < n and src[j] == quote else j
        else:
            out.append(src[i])
            i += 1
            continue
        out.append("".join("\n" if ch == "\n" else " " for ch in src[i:j]))
        i = j
    return "".join(out)


# The guarded enumeration/read loops and native buffer copy of excel.c, and the partial results each
# php_excel_oom_pending() check has live, listed by hand. This is the independent reference for
# the repo checks: they do not use lint.iter_loops or lint.live_partial_results to
# decide which readers exist or which arrays they build.
EXPECTED_LIVE_BY_READER = {
    # The stream reader owns a smart_str rather than a zval array; its cleanup
    # is exercised by 327_stream_read_memory_limit.phpt.
    "php_excel_stream_read_all": [[]],
    # Copy owns a zend_string rather than a zval array; 328_native_buffer_deferred_oom.phpt
    # checks that a pending fatal leaves the save destination unchanged.
    "php_excel_copy_native_buffer": [[]],
    # Staged save guards own path/stream/string state, not partial zval arrays.
    # PHPT 329 checks destination preservation and staging cleanup.
    "php_excel_wrapper_rename": [[]],
    "php_excel_save_to_local": [[]],
    "php_excel_save_to_stream": [[], []],
    # After a cell read, the caller owns the value and partial result.
    "php_excel_read_cell_with_type": [[]],
    "getAllFormats": [["return_value"]],
    "readRow": [["return_value"]],
    "readCol": [["return_value"]],
    "readRange": [["return_value", "&row_value"], ["return_value", "&row_value"]],
    "readSparseRow": [["return_value"]],
    "readSparseCol": [["return_value"]],
}

# A function definition header is a class method macro (EXCEL_METHOD, PHP_METHOD,
# ZEND_METHOD; indentation allowed), a PHP_*FUNCTION / ZEND_*FUNCTION macro, or a
# column-0 C function with or without `static`. Its span runs to the next header.
METHOD_MACRO = r"(?:EXCEL|PHP|ZEND)_METHOD\(\s*\w+\s*,\s*(\w+)\s*\)"
FUNCTION_MACRO = r"((?:PHP|ZEND)_[A-Z_]*FUNCTION\(\s*\w+\s*\))"
TOP_LEVEL_HEADER_RE = re.compile(
    r"^(?:[ \t]*(?:EXCEL|PHP|ZEND)_METHOD\(|(?:PHP|ZEND)_[A-Z_]*FUNCTION\("
    r"|(?:static\s+)?[A-Za-z_]\w*[\w\s\*]*?\b\w+\s*\()",
    re.M,
)
GUARD_CALL_RE = re.compile(r"\bphp_excel_oom_pending\s*\(\s*\)")
FUNCTION_HEADER_RE = re.compile(
    r"[ \t]*(?:" + METHOD_MACRO + r"\s*\{|" + FUNCTION_MACRO + r"\s*\{"
    r"|(?:static\s+)?[A-Za-z_]\w*[\w\s\*]*?\b(\w+)\s*\([^;{}]*\)\s*\{)"
)


def functions_calling_the_guard(src: str) -> dict[str, list[int]]:
    """Map each top-level function definition that calls php_excel_oom_pending() to its call offsets.

    The definition `php_excel_oom_pending(void)` is not a call and is not counted.
    A column-0 `static` variable or a prototype is not a definition and does not
    start a span, so a call after it stays with its own function.
    """
    code = blank_comments_and_literals(src)
    defs = []
    for h in TOP_LEVEL_HEADER_RE.finditer(code):
        semi = code.find(";", h.start())
        brace = code.find("{", h.start())
        if brace < 0 or (0 <= semi < brace):
            continue
        m = FUNCTION_HEADER_RE.match(code, h.start())
        if m:
            defs.append((m.group(1) or m.group(2) or m.group(3), h.start()))
    found = {}
    for i, (name, start) in enumerate(defs):
        end = defs[i + 1][1] if i + 1 < len(defs) else len(code)
        calls = [start + g.start() for g in GUARD_CALL_RE.finditer(code[start:end])]
        if calls:
            found.setdefault(name, []).extend(calls)
    return found


UNTERMINATED_QUOTE = "#if 0\n#error don't build this\n#endif\n"

READROW_GUARDED = r"""
EXCEL_METHOD(Sheet, readRow)
{
	array_init_size(return_value, col_end - col_start + 1);
	while (lc < (col_end + 1)) {
		zval value;
		ZVAL_UNDEF(&value);

		if (EG(exception)) {
			zval_ptr_dtor(return_value);
			RETURN_THROWS();
		}
		if (UNEXPECTED(php_excel_oom_pending())) {
			/* The queued memory-limit error ends the script. */
			zval_ptr_dtor(return_value);
			RETURN_FALSE;
		}

		{
			int read_rc = php_excel_read_cell(row, lc, &value, sheet, book, text_bobj, &format, read_formula);
			if (read_rc != 1) {
				zval_ptr_dtor(&value);
				zval_ptr_dtor(return_value);
				RETURN_FALSE;
			}
		}
		add_next_index_zval(return_value, &value);
		lc++;
	}
}
"""

READROW_UNGUARDED = r"""
EXCEL_METHOD(Sheet, readRow)
{
	array_init_size(return_value, col_end - col_start + 1);
	while (lc < (col_end + 1)) {
		zval value;
		ZVAL_UNDEF(&value);

		if (EG(exception)) {
			zval_ptr_dtor(return_value);
			RETURN_THROWS();
		}

		{
			int read_rc = php_excel_read_cell(row, lc, &value, sheet, book, text_bobj, &format, read_formula);
			if (read_rc != 1) {
				zval_ptr_dtor(&value);
				zval_ptr_dtor(return_value);
				RETURN_FALSE;
			}
		}
		add_next_index_zval(return_value, &value);
		lc++;
	}
}
"""

def run_lint(text: str, name: str = "excel.c"):
    with tempfile.TemporaryDirectory() as tmp:
        path = Path(tmp) / name
        path.write_text(text)
        return subprocess.run(
            [sys.executable, str(LINT), str(path)],
            capture_output=True,
            text=True,
        )


class LintTest(unittest.TestCase):
    def assertPass(self, p):
        self.assertEqual(p.returncode, 0, p.stdout + p.stderr)
        self.assertEqual(p.stdout, "")

    def assertFail(self, p, needle):
        self.assertEqual(p.returncode, 1, p.stdout + p.stderr)
        self.assertIn(needle, p.stdout)
        self.assertTrue(
            any(l.startswith("::error") and needle in l for l in p.stdout.splitlines()),
            p.stdout,
        )

    def test_readrow_with_check_passes(self):
        self.assertPass(run_lint(READROW_GUARDED))

    def test_readrow_without_check_fails(self):
        p = run_lint(READROW_UNGUARDED)
        self.assertFail(p, "loop that calls php_excel_read_cell must check php_excel_oom_pending() before the read and free the partial result")
        line = line_of(READROW_UNGUARDED, "php_excel_read_cell(")
        self.assertIn(f"excel.c:{line}:", p.stdout)

    def test_guard_after_read_fails(self):
        src = """
void f(void) {
	while (lc < n) {
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		if (php_excel_oom_pending()) {
			return;
		}
	}
}
"""
        self.assertFail(
            run_lint(src),
            "loop that calls php_excel_read_cell must check php_excel_oom_pending() before the read and free the partial result",
        )

    def test_single_cell_read_outside_loop_passes(self):
        src = """
EXCEL_METHOD(Sheet, read)
{
	int read_rc = php_excel_read_cell(row, col, return_value, sheet, book, book_obj, &format, read_formula);
	if (read_rc != 1) {
		RETURN_FALSE;
	}
}
"""
        self.assertPass(run_lint(src))

    def test_unguarded_read_cell_with_type_fails(self):
        src = """
void f(void) {
	for (c = 0; c < n; c++) {
		int read_rc = php_excel_read_cell_with_type(cell_type, row, c, &value, sheet, book, b, &fmt, 1);
	}
}
"""
        self.assertFail(
            run_lint(src),
            "loop that calls php_excel_read_cell_with_type must check php_excel_oom_pending() before the read and free the partial result",
        )

    def test_comment_mention_is_not_a_call(self):
        src = """
void f(void) {
	while (c < n) {
		if (php_excel_oom_pending()) {
			return;
		}
		/* the same cell inside php_excel_read_cell. */
		c++;
	}
}
"""
        self.assertPass(run_lint(src))

    def test_guard_outside_loop_does_not_cover_the_read(self):
        src = """
void f(void) {
	if (php_excel_oom_pending()) {
		return;
	}
	while (lc < n) {
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        self.assertFail(
            run_lint(src),
            "loop that calls php_excel_read_cell must check php_excel_oom_pending() before the read and free the partial result",
        )

    def test_inner_loop_read_is_not_covered_by_outer_guard_only(self):
        # A check only on the outer iteration leaves inner cells unguarded.
        src = """
void f(void) {
	for (r = 0; r < rows; r++) {
		if (php_excel_oom_pending()) {
			return;
		}
		for (c = 0; c < cols; c++) {
			php_excel_read_cell(r, c, &value, sheet, book, b, &fmt, 1);
		}
	}
}
"""
        self.assertFail(
            run_lint(src),
            "loop that calls php_excel_read_cell must check php_excel_oom_pending() before the read and free the partial result",
        )

    def test_inner_loop_guard_covers_nested_reads(self):
        src = """
void f(void) {
	for (r = 0; r < rows; r++) {
		for (c = 0; c < cols; c++) {
			if (php_excel_oom_pending()) {
				return;
			}
			php_excel_read_cell(r, c, &value, sheet, book, b, &fmt, 1);
		}
	}
}
"""
        self.assertPass(run_lint(src))

    def test_string_literal_is_not_a_call(self):
        src = """
void f(void) {
	while (c < n) {
		const char *msg = "php_excel_read_cell(";
		c++;
	}
}
"""
        self.assertPass(run_lint(src))

    def test_unguarded_while_inside_do_fails(self):
        # A do's closer is the while after its body, not a while inside it.
        src = """
void f(void) {
	do {
		while (lc < n) {
			php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
			lc++;
		}
	} while (0);
}
"""
        self.assertFail(
            run_lint(src),
            "loop that calls php_excel_read_cell must check php_excel_oom_pending() before the read and free the partial result",
        )

    def test_guarded_while_inside_do_passes(self):
        src = """
void f(void) {
	do {
		while (lc < n) {
			if (php_excel_oom_pending()) {
				return;
			}
			php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
			lc++;
		}
	} while (0);
}
"""
        self.assertPass(run_lint(src))

    def test_guard_only_in_comment_fails(self):
        src = """
void f(void) {
	while (lc < n) {
		/* php_excel_oom_pending() */
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        self.assertFail(
            run_lint(src),
            "loop that calls php_excel_read_cell must check php_excel_oom_pending() before the read and free the partial result",
        )

    def test_guard_only_in_string_fails(self):
        src = """
void f(void) {
	while (lc < n) {
		const char *s = "php_excel_oom_pending()";
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        self.assertFail(
            run_lint(src),
            "loop that calls php_excel_read_cell must check php_excel_oom_pending() before the read and free the partial result",
        )

    def test_check_without_free_fails(self):
        src = READROW_GUARDED.replace(
            "\t\t\t/* The queued memory-limit error ends the script. */\n\t\t\tzval_ptr_dtor(return_value);\n",
            "",
        )
        self.assertNotEqual(src, READROW_GUARDED)
        p = run_lint(src)
        line = line_of(src, "php_excel_oom_pending()")
        self.assertFail(
            p,
            f"excel.c:{line}: php_excel_oom_pending() check before php_excel_read_cell must free the "
            "partial result before returning: missing zval_ptr_dtor(return_value)",
        )

    def test_free_after_return_fails(self):
        src = READROW_GUARDED.replace(
            "\t\t\tzval_ptr_dtor(return_value);\n\t\t\tRETURN_FALSE;\n\t\t}\n\n\t\t{",
            "\t\t\tRETURN_FALSE;\n\t\t\tzval_ptr_dtor(return_value);\n\t\t}\n\n\t\t{",
        )
        self.assertNotEqual(src, READROW_GUARDED)
        self.assertFail(run_lint(src), "missing zval_ptr_dtor(return_value)")

    def test_repo_readrange_template_requires_its_own_guard(self):
        src = REPO_EXCEL.read_text()
        calls = functions_calling_the_guard(src)["readRange"]
        self.assertEqual(len(calls), 2)
        pos = calls[1]
        mutant = src[:pos] + src[pos:].replace("php_excel_oom_pending()", "false", 1)
        self.assertFail(
            run_lint(mutant),
            "loop that calls php_excel_read_cell_with_type must check php_excel_oom_pending()",
        )

    def test_repo_excel_c_without_guard_frees_fails(self):
        # Drop the frees from every OOM branch of the real excel.c (the 722b3b1 mutant, all loops).
        src = REPO_EXCEL.read_text()
        mutant, n = re.subn(
            r"(php_excel_oom_pending\(\)\)\) \{\n(?:\s*/\*[^\n]*\*/\n)?)(?:\s*zval_ptr_dtor\([^)]*\);\n)+",
            r"\1",
            src,
        )
        self.assertEqual(n, sum(bool(arrays) for guards in EXPECTED_LIVE_BY_READER.values() for arrays in guards))
        p = run_lint(mutant)
        self.assertEqual(p.returncode, 1, p.stdout + p.stderr)
        errs = [l for l in p.stdout.splitlines() if not l.startswith("::") and "must free the partial result" in l]
        self.assertEqual(len(errs), n, p.stdout)

    READRANGE = """
void f(void) {
	array_init_size(return_value, rows);
	for (r = 0; r < rows; r++) {
		zval row_value;
		array_init_size(&row_value, cols);
		for (c = 0; c < cols; c++) {
			if (UNEXPECTED(php_excel_oom_pending())) {
				zval_ptr_dtor(&row_value);
				zval_ptr_dtor(return_value);
				RETURN_FALSE;
			}
			php_excel_read_cell(r, c, &value, sheet, book, b, &fmt, 1);
			add_next_index_zval(&row_value, &value);
		}
		add_next_index_zval(return_value, &row_value);
	}
}
"""

    def test_row_array_freed_passes(self):
        self.assertPass(run_lint(self.READRANGE))

    def test_row_array_not_freed_fails(self):
        src = self.READRANGE.replace("\t\t\t\tzval_ptr_dtor(&row_value);\n", "")
        self.assertFail(run_lint(src), "missing zval_ptr_dtor(&row_value)")

    def test_array_handed_off_before_check_need_not_be_freed(self):
        src = """
void f(void) {
	zval meta;
	array_init(return_value);
	array_init(&meta);
	add_assoc_zval(return_value, "meta", &meta);
	while (lc < n) {
		if (php_excel_oom_pending()) {
			zval_ptr_dtor(return_value);
			RETURN_FALSE;
		}
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        self.assertPass(run_lint(src))

    def test_array_reinitialised_after_handoff_must_be_freed(self):
        src = """
void f(void) {
	zval part;
	array_init(return_value);
	array_init(&part);
	add_next_index_zval(return_value, &part);
	array_init(&part);
	while (lc < n) {
		if (php_excel_oom_pending()) {
			zval_ptr_dtor(return_value);
			RETURN_FALSE;
		}
		php_excel_read_cell(row, lc, &part, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        self.assertFail(run_lint(src), "missing zval_ptr_dtor(&part)")

    def test_array_from_another_function_is_not_live(self):
        src = """
void g(void) {
	zval other;
	array_init(&other);
}

void f(void) {
	array_init(return_value);
	while (lc < n) {
		if (php_excel_oom_pending()) {
			zval_ptr_dtor(return_value);
			RETURN_FALSE;
		}
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        self.assertPass(run_lint(src))

    def test_check_outside_an_if_condition_fails(self):
        src = """
void f(void) {
	array_init(return_value);
	while (lc < n) {
		bool stop = php_excel_oom_pending();
		if (stop) {
			zval_ptr_dtor(return_value);
			RETURN_FALSE;
		}
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        p = run_lint(src)
        self.assertFail(p, "missing zval_ptr_dtor(return_value)")
        # No branch to inspect, so only the free is reported, not a return.
        self.assertEqual(p.stdout.count("::error"), 1, p.stdout)

    def test_every_check_before_the_read_must_free(self):
        src = """
void f(void) {
	array_init(return_value);
	while (lc < n) {
		if (php_excel_oom_pending()) {
			zval_ptr_dtor(return_value);
			RETURN_FALSE;
		}
		if (php_excel_oom_pending()) {
			note_pending();
		}
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        # The second check leaks and falls through; the first one freeing does not excuse it.
        p = run_lint(src)
        line = line_of(src, "php_excel_oom_pending()) {\n\t\t\tnote_pending")
        self.assertFail(p, f"excel.c:{line}: php_excel_oom_pending() check")
        errs = [l for l in p.stdout.splitlines() if l.startswith("::error")]
        self.assertEqual(len(errs), 2, p.stdout)
        self.assertTrue(all(f"excel.c:{line}:" in l for l in errs), p.stdout)

    GUARD_BRANCH = "\t\t\tzval_ptr_dtor(return_value);\n\t\t\tRETURN_FALSE;\n\t\t}\n\n"

    def with_guard_branch(self, body: str) -> str:
        src = READROW_GUARDED.replace(self.GUARD_BRANCH, body + "\t\t}\n\n", 1)
        self.assertNotEqual(src, READROW_GUARDED)
        return src

    def assertMustReturn(self, src: str, how: str):
        p = run_lint(src)
        line = line_of(src, "php_excel_oom_pending()")
        self.assertFail(
            p,
            f"excel.c:{line}: php_excel_oom_pending() check before php_excel_read_cell must "
            f"return after freeing the partial result: its branch {how}",
        )
        # The free is there, so the return is the only complaint.
        self.assertNotIn("missing zval_ptr_dtor", p.stdout)
        self.assertEqual(p.stdout.count("::error"), 1, p.stdout)

    def test_check_that_frees_then_leaves_the_loop_fails(self):
        # Freeing return_value and then breaking keeps using the freed array.
        for jump in ("break;", "continue;", "goto done;"):
            with self.subTest(jump=jump):
                src = self.with_guard_branch(f"\t\t\tzval_ptr_dtor(return_value);\n\t\t\t{jump}\n")
                self.assertMustReturn(src, "leaves by " + jump.split()[0].rstrip(";"))

    def test_check_that_frees_then_falls_through_fails(self):
        src = self.with_guard_branch("\t\t\tzval_ptr_dtor(return_value);\n")
        self.assertMustReturn(src, "falls through")

    def test_break_before_the_return_fails(self):
        src = self.with_guard_branch("\t\t\tzval_ptr_dtor(return_value);\n\t\t\tbreak;\n\t\t\tRETURN_FALSE;\n")
        self.assertMustReturn(src, "leaves by break")

    def test_conditional_return_does_not_count(self):
        src = self.with_guard_branch(
            "\t\t\tzval_ptr_dtor(return_value);\n\t\t\tif (fatal) {\n\t\t\t\tRETURN_FALSE;\n\t\t\t}\n\t\t\tbreak;\n"
        )
        self.assertMustReturn(src, "leaves by break")

    def test_lowercase_return_after_the_free_passes(self):
        src = self.with_guard_branch("\t\t\tzval_ptr_dtor(return_value);\n\t\t\treturn;\n")
        self.assertPass(run_lint(src))

    def test_return_after_other_statements_passes(self):
        src = self.with_guard_branch(
            "\t\t\tzval_ptr_dtor(return_value);\n\t\t\tif (fatal) {\n\t\t\t\tnote_pending();\n\t\t\t}\n\t\t\tRETURN_FALSE;\n"
        )
        self.assertPass(run_lint(src))

    def test_check_with_nothing_to_free_may_break(self):
        # Same scope as the free check: without a live partial result there is nothing
        # freed that the code after the branch could still use.
        src = """
void f(void) {
	while (lc < n) {
		if (php_excel_oom_pending()) {
			break;
		}
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        self.assertPass(run_lint(src))

    def test_repo_excel_c_with_break_instead_of_return_fails(self):
        src = REPO_EXCEL.read_text()
        mutant, n = re.subn(
            r"(php_excel_oom_pending\(\)\)\) \{\n(?:\s*/\*[^\n]*\*/\n)?(?:\s*zval_ptr_dtor\([^)]*\);\n)+\s*)RETURN_FALSE;",
            r"\1break;",
            src,
        )
        self.assertEqual(n, sum(bool(arrays) for guards in EXPECTED_LIVE_BY_READER.values() for arrays in guards))
        p = run_lint(mutant)
        self.assertEqual(p.returncode, 1, p.stdout + p.stderr)
        errs = [l for l in p.stdout.splitlines() if not l.startswith("::") and "its branch leaves by break" in l]
        self.assertEqual(len(errs), n, p.stdout)

    def test_error_names_the_recognised_free_and_handoff(self):
        src = READROW_GUARDED.replace("\t\t\tzval_ptr_dtor(return_value);\n\t\t\tRETURN_FALSE;\n\t\t}\n\n", "\t\t\tRETURN_FALSE;\n\t\t}\n\n", 1)
        self.assertNotEqual(src, READROW_GUARDED)
        self.assertFail(
            run_lint(src),
            "(only a literal zval_ptr_dtor(X) counts as a free and only add_*zval() counts as "
            "handing X off; an alias, macro, goto cleanup or other API is not seen)",
        )

    def test_unterminated_quote_does_not_hide_the_rest_of_the_file(self):
        self.assertFail(
            run_lint(UNTERMINATED_QUOTE + READROW_UNGUARDED),
            "loop that calls php_excel_read_cell must check php_excel_oom_pending()",
        )

    def test_unguarded_do_while_loop_fails(self):
        src = """
void f(void) {
	array_init(return_value);
	do {
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	} while (lc < n);
}
"""
        self.assertFail(
            run_lint(src),
            "loop that calls php_excel_read_cell must check php_excel_oom_pending() before the read and free the partial result",
        )

    def test_do_while_zero_is_not_a_loop(self):
        src = """
void f(void) {
	do {
		php_excel_read_cell(row, col, return_value, sheet, book, b, &fmt, 1);
	} while ( 0 );
}
"""
        self.assertPass(run_lint(src))

    def test_lowercase_return_before_the_free_fails(self):
        src = READROW_GUARDED.replace(
            "\t\t\tzval_ptr_dtor(return_value);\n\t\t\tRETURN_FALSE;\n\t\t}\n\n",
            "\t\t\tif (x) return;\n\t\t\tzval_ptr_dtor(return_value);\n\t\t\tRETURN_FALSE;\n\t\t}\n\n",
            1,
        )
        self.assertNotEqual(src, READROW_GUARDED)
        self.assertFail(run_lint(src), "missing zval_ptr_dtor(return_value)")

    def test_other_destructor_is_not_a_free(self):
        src = READROW_GUARDED.replace(
            "\t\t\tzval_ptr_dtor(return_value);\n\t\t\tRETURN_FALSE;\n\t\t}\n\n",
            "\t\t\tzval_dtor(return_value);\n\t\t\tRETURN_FALSE;\n\t\t}\n\n",
            1,
        )
        self.assertNotEqual(src, READROW_GUARDED)
        self.assertFail(run_lint(src), "missing zval_ptr_dtor(return_value)")

    def test_whitespace_in_the_freed_name_is_ignored(self):
        src = self.READRANGE.replace("zval_ptr_dtor(&row_value);", "zval_ptr_dtor( & row_value );")
        self.assertNotEqual(src, self.READRANGE)
        self.assertPass(run_lint(src))

    def test_nested_commas_in_the_array_name(self):
        src = """
void f(void) {
	array_init(return_value);
	array_init_size(&rows[IDX(r, c)], n);
	add_next_index_zval(return_value, &rows[IDX(r, c)]);
	while (lc < n) {
		if (php_excel_oom_pending()) {
			zval_ptr_dtor(return_value);
			RETURN_FALSE;
		}
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		lc++;
	}
}
"""
        self.assertPass(run_lint(src))

    def test_array_initialised_after_the_check_is_not_live(self):
        src = """
void f(void) {
	array_init(return_value);
	while (lc < n) {
		zval tmp;
		if (php_excel_oom_pending()) {
			zval_ptr_dtor(return_value);
			RETURN_FALSE;
		}
		php_excel_read_cell(row, lc, &value, sheet, book, b, &fmt, 1);
		array_init(&tmp);
		zval_ptr_dtor(&tmp);
		lc++;
	}
}
"""
        self.assertPass(run_lint(src))

    def test_blanking_copy_matches_the_lint(self):
        # The repo checks use their own copy of the lint's comment/string blanking;
        # the two must agree, or one could hide a call the other sees.
        src = REPO_EXCEL.read_text()
        for text in (src, UNTERMINATED_QUOTE, UNTERMINATED_QUOTE + src, 'x = "a\\\nb"; y = \'\\\'\';\n'):
            self.assertEqual(blank_comments_and_literals(text), lint.strip_comments_and_strings(text))

    def test_guard_calls_are_credited_to_their_own_function(self):
        # A reader written as PHP_METHOD / ZEND_METHOD, indented, or after a
        # PHP_*_FUNCTION block keeps its own name instead of the previous function's.
        src = (
            "PHP_GINIT_FUNCTION(excel)\n{\n\tx = 1;\n}\n"
            "PHP_METHOD(Sheet, readA)\n{\n\tif (php_excel_oom_pending()) {}\n}\n"
            "static int helper(void)\n{\n\treturn 0;\n}\n"
            "  ZEND_METHOD(Sheet, readB)\n{\n\tif (php_excel_oom_pending()) {}\n}\n"
            "PHP_FUNCTION(excel_read)\n{\n\tif (php_excel_oom_pending()) {}\n}\n"
        )
        found = functions_calling_the_guard(src)
        self.assertEqual(sorted(found), ["PHP_FUNCTION(excel_read)", "readA", "readB"])
        self.assertEqual([len(found[k]) for k in sorted(found)], [1, 1, 1])

    def test_repo_excel_c_every_guard_call_is_attributed(self):
        code = blank_comments_and_literals(REPO_EXCEL.read_text())
        found = functions_calling_the_guard(REPO_EXCEL.read_text())
        self.assertEqual(
            sorted(o for calls in found.values() for o in calls),
            [g.start() for g in GUARD_CALL_RE.finditer(code)],
        )

    def test_repo_excel_c_guard_calls_are_in_the_listed_readers(self):
        # The readers are listed by hand (EXPECTED_LIVE_BY_READER); the functions that
        # call the guard are found without lint.iter_loops.
        expected = sorted(EXPECTED_LIVE_BY_READER)
        src = REPO_EXCEL.read_text()
        for text in (src, UNTERMINATED_QUOTE + src):
            found = functions_calling_the_guard(text)
            self.assertEqual(sorted(found), expected)
            self.assertEqual([len(found[r]) for r in expected], [len(EXPECTED_LIVE_BY_READER[r]) for r in expected])

    def test_repo_readers_build_their_result_with_array_init(self):
        # The lint only sees arrays made by array_init*(); a reader that builds a
        # partial result another way (RETVAL_ARR, ZVAL_ARR) would pass unchecked.
        # Each listed reader must show exactly its hand-listed live arrays, so
        # readRange must show both return_value and &row_value in each loop.
        def lint_live_by_reader(src):
            code = lint.strip_comments_and_strings(src)
            return {
                name: [lint.live_partial_results(code, g) for g in calls]
                for name, calls in functions_calling_the_guard(src).items()
            }

        expected = EXPECTED_LIVE_BY_READER
        src = REPO_EXCEL.read_text()
        self.assertEqual(lint_live_by_reader(src), expected)
        for before, after in (
            (
                "array_init_size(return_value, col_end - col_start + 1);",
                "RETVAL_ARR(zend_new_array(col_end - col_start + 1));",
            ),
            (
                "array_init_size(&row_value, col_count);",
                "ZVAL_ARR(&row_value, zend_new_array(col_count));",
            ),
        ):
            mutant = src.replace(before, after, 1)
            self.assertNotEqual(mutant, src)
            self.assertNotEqual(lint_live_by_reader(mutant), expected, after)

    def test_format_enumeration_requires_guard_and_cleanup(self):
        src = """
void f(void) {
    array_init_size(return_value, fc);
    for (c = 0; c < fc; c++) {
        if (php_excel_oom_pending()) {
            zval_ptr_dtor(return_value);
            RETURN_FALSE;
        }
        if ((format = xlBookFormat(book, c))) {
            ZVAL_OBJ(&value, excel_object_new_format(excel_ce_format));
            add_next_index_zval(return_value, &value);
        }
    }
}
"""
        self.assertPass(run_lint(src))
        guard = """        if (php_excel_oom_pending()) {
            zval_ptr_dtor(return_value);
            RETURN_FALSE;
        }
"""
        self.assertFail(run_lint(src.replace(guard, "")),
                        "loop that calls excel_object_new_format must check "
                        "php_excel_oom_pending() before the format allocation")
        self.assertFail(run_lint(src.replace("zval_ptr_dtor(return_value);", "")),
                        "check before excel_object_new_format must free the partial result")
        self.assertFail(run_lint(src.replace("RETURN_FALSE;", "break;")),
                        "check before excel_object_new_format must return after freeing")
        # Single-object creation outside a loop is still outside this lint.
        self.assertPass(run_lint("void f(void) { excel_object_new_format(excel_ce_format); }"))

    def test_repo_excel_c_passes(self):
        self.assertTrue(REPO_EXCEL.is_file(), f"missing {REPO_EXCEL}")
        p = subprocess.run(
            [sys.executable, str(LINT), str(REPO_EXCEL)],
            capture_output=True,
            text=True,
        )
        self.assertPass(p)


if __name__ == "__main__":
    unittest.main()
