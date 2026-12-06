#!/usr/bin/env python3
"""Fixture tests for oom_guard_lint.py.

Each case is a small C snippet written to a throwaway file and checked by running the
lint end to end (same path CI uses). A committed passing fixture is a reduced readRow
loop with php_excel_oom_pending() before the read; the failing fixture is that loop
with the check deleted.
"""
from __future__ import annotations

import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

LINT = Path(__file__).with_name("oom_guard_lint.py").resolve()
REPO_EXCEL = Path(__file__).resolve().parents[2] / "excel.c"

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
        # line 15 is the php_excel_read_cell call in the unguarded fixture
        self.assertFail(p, "loop that calls php_excel_read_cell must check php_excel_oom_pending() before the read and free the partial result")
        self.assertIn("excel.c:15:", p.stdout)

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
