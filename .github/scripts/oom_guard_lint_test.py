#!/usr/bin/env python3
"""Fixture tests for oom_guard_lint.py.

Each case is a small C snippet written to a throwaway file and checked by running the
lint end to end (same path CI uses). A committed passing fixture is a reduced readRow
loop with php_excel_oom_pending() before the read; the failing fixtures are that loop
with the check deleted, or with the partial-result free deleted from the check's branch.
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


def covering_guards(src: str) -> list[int]:
    """Offsets of php_excel_oom_pending() calls that precede a read in some loop body."""
    code = lint.strip_comments_and_strings(src)
    found = set()
    for _kind, _hdr, start, end in lint.iter_loops(code):
        body = code[start:end]
        reads = [r.start() for r in lint.READ_RE.finditer(body)]
        for g in lint.GUARD_RE.finditer(body):
            if any(g.start() < r for r in reads):
                found.add(start + g.start())
    return sorted(found)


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

    def test_repo_excel_c_without_guard_frees_fails(self):
        # Drop the frees from every OOM branch of the real excel.c (the 722b3b1 mutant, all loops).
        src = REPO_EXCEL.read_text()
        mutant, n = re.subn(
            r"(php_excel_oom_pending\(\)\)\) \{\n(?:\s*/\*[^\n]*\*/\n)?)(?:\s*zval_ptr_dtor\([^)]*\);\n)+",
            r"\1",
            src,
        )
        self.assertEqual(n, len(covering_guards(src)))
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
        self.assertFail(run_lint(src), "missing zval_ptr_dtor(return_value)")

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
        # The second check leaks; the first one freeing does not excuse it.
        p = run_lint(src)
        line = line_of(src, "php_excel_oom_pending()) {\n\t\t\tnote_pending")
        self.assertFail(p, f"excel.c:{line}: php_excel_oom_pending() check")
        self.assertEqual(p.stdout.count("::error"), 1, p.stdout)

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

    def test_repo_excel_c_has_five_guarded_loops(self):
        src = REPO_EXCEL.read_text()
        self.assertEqual(len(covering_guards(src)), 5)
        # An apostrophe in a preprocessor line must not hide the readers.
        self.assertEqual(len(covering_guards(UNTERMINATED_QUOTE + src)), 5)

    def test_repo_readers_build_their_result_with_array_init(self):
        # The lint only sees arrays made by array_init*(); a reader that builds
        # return_value another way (RETVAL_ARR, ZVAL_ARR) would pass unchecked.
        def unseen(src):
            code = lint.strip_comments_and_strings(src)
            return [g for g in covering_guards(src)
                    if "return_value" not in lint.live_partial_results(code, g)]

        src = REPO_EXCEL.read_text()
        self.assertEqual(unseen(src), [])
        mutant = src.replace(
            "array_init_size(return_value, col_end - col_start + 1);",
            "RETVAL_ARR(zend_new_array(col_end - col_start + 1));",
            1,
        )
        self.assertNotEqual(mutant, src)
        self.assertEqual(len(unseen(mutant)), 1)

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
