#!/usr/bin/env python3
"""Fail when a for/while loop in excel.c calls php_excel_read_cell without an OOM guard.

A for or while body that calls php_excel_read_cell() or php_excel_read_cell_with_type()
must call php_excel_oom_pending() before that read, so a pending memory-limit error can
free the partial result instead of hitting PHP's hard limit.
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

READ_RE = re.compile(r"\bphp_excel_read_cell(_with_type)?\s*\(")
GUARD_RE = re.compile(r"\bphp_excel_oom_pending\s*\(")
KEYWORD_RE = re.compile(r"\b(do|for|while)\b")
DEFAULT_PATH = Path("excel.c")


def _line_at(text: str, pos: int) -> int:
    return text.count("\n", 0, pos) + 1


def strip_comments_and_strings(src: str) -> str:
    """Replace comments and string/char literals with spaces, keeping newlines."""
    out = []
    i, n = 0, len(src)
    while i < n:
        c = src[i]
        nxt = src[i + 1] if i + 1 < n else ""
        if c == "/" and nxt == "/":
            while i < n and src[i] != "\n":
                out.append(" ")
                i += 1
            continue
        if c == "/" and nxt == "*":
            out.extend("  ")
            i += 2
            while i < n and not (src[i] == "*" and i + 1 < n and src[i + 1] == "/"):
                out.append("\n" if src[i] == "\n" else " ")
                i += 1
            if i < n:
                out.extend("  ")
                i += 2
            continue
        if c in ("'", '"'):
            quote = c
            out.append(" ")
            i += 1
            while i < n and src[i] != quote:
                if src[i] == "\\" and i + 1 < n:
                    out.append("\n" if src[i] == "\n" else " ")
                    out.append("\n" if src[i + 1] == "\n" else " ")
                    i += 2
                    continue
                out.append("\n" if src[i] == "\n" else " ")
                i += 1
            if i < n:
                out.append(" ")
                i += 1
            continue
        out.append(c)
        i += 1
    return "".join(out)



def _skip_space(text: str, i: int) -> int:
    n = len(text)
    while i < n and text[i].isspace():
        i += 1
    return i


def _match_paren(text: str, open_pos: int) -> int:
    """Return the index of the closing ')' / '}' / ']' matching text[open_pos]."""
    open_ch = text[open_pos]
    close_ch = {"(": ")", "{": "}", "[": "]"}[open_ch]
    depth = 0
    i, n = open_pos, len(text)
    while i < n:
        c = text[i]
        if c == open_ch:
            depth += 1
        elif c == close_ch:
            depth -= 1
            if depth == 0:
                return i
        i += 1
    raise ValueError(f"unbalanced {open_ch} at line {_line_at(text, open_pos)}")


def _statement_end(text: str, i: int) -> int:
    """End index (exclusive) of a single statement starting at i, or a `{...}` block."""
    i = _skip_space(text, i)
    if i >= len(text):
        return i
    if text[i] == "{":
        return _match_paren(text, i) + 1
    n = len(text)
    while i < n and text[i] not in ";{":
        if text[i] == "(":
            i = _match_paren(text, i) + 1
            continue
        i += 1
    if i < n and text[i] == "{":
        return _match_paren(text, i) + 1
    if i < n and text[i] == ";":
        return i + 1
    return i


def iter_loops(text: str):
    """Yield (loop_kind, header_pos, body_start, body_end) for each for/while loop.

    A `do` is paired only with the `while` that follows its body, so a `while`
    inside the `do` body is still yielded.
    """
    n = len(text)
    i = 0
    closer = set()
    while i < n:
        m = KEYWORD_RE.search(text, i)
        if not m:
            return
        kind = m.group(1)
        after = m.end()
        if kind == "do":
            body_start = _skip_space(text, after)
            body_end = _statement_end(text, body_start)
            j = _skip_space(text, body_end)
            close = KEYWORD_RE.match(text, j)
            if close and close.group(1) == "while":
                closer.add(close.start())
            i = body_start if body_start > after else after
            continue
        if kind == "while" and m.start() in closer:
            i = _skip_space(text, after)
            if i < n and text[i] == "(":
                i = _match_paren(text, i) + 1
            continue
        i = _skip_space(text, after)
        if i >= n or text[i] != "(":
            i = after
            continue
        header_end = _match_paren(text, i)
        body_start = _skip_space(text, header_end + 1)
        body_end = _statement_end(text, body_start)
        yield kind, m.start(), body_start, body_end
        i = body_start if body_start > after else after


def _read_name(m: re.Match) -> str:
    return "php_excel_read_cell_with_type" if m.group(1) else "php_excel_read_cell"


def lint_text(src: str, filename: str = "excel.c") -> list[str]:
    """Return error strings for unguarded read-cell calls inside for/while bodies."""
    code = strip_comments_and_strings(src)
    errors = []
    seen = set()
    for _kind, _header_pos, body_start, body_end in iter_loops(code):
        body = code[body_start:body_end]
        guards = [body_start + g.start() for g in GUARD_RE.finditer(body)]
        for m in READ_RE.finditer(body):
            read_pos = body_start + m.start()
            if any(g < read_pos for g in guards):
                continue
            key = (filename, read_pos, _read_name(m))
            if key in seen:
                continue
            seen.add(key)
            name = _read_name(m)
            line = _line_at(src, read_pos)
            errors.append(
                f"{filename}:{line}: loop that calls {name} must check "
                f"php_excel_oom_pending() before the read and free the partial result"
            )
    return errors


def lint_path(path: Path) -> list[str]:
    return lint_text(path.read_text(), filename=path.name)


def report(errors: list[str], path: Path) -> int:
    for err in errors:
        # excel.c:N: ...
        try:
            loc, _ = err.split(": ", 1)
            _file, line = loc.rsplit(":", 1)
            print(f"::error file={path.as_posix()},line={line}::{err}")
        except ValueError:
            print(f"::error file={path.as_posix()}::{err}")
        print(err)
    return 1 if errors else 0


def main(argv: list[str] | None = None) -> int:
    args = sys.argv[1:] if argv is None else argv
    path = Path(args[0]) if args else DEFAULT_PATH
    if not path.is_file():
        print(f"error: {path} not found", file=sys.stderr)
        return 2
    return report(lint_path(path), path)


if __name__ == "__main__":
    sys.exit(main())
