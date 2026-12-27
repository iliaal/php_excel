#!/usr/bin/env python3
"""Fail when a loop in excel.c reads cells or creates format wrappers without an OOM guard.

A for, while or do body (other than `do { } while (0)`) that calls php_excel_read_cell(),
php_excel_read_cell_with_type() or excel_object_new_format() must check php_excel_oom_pending()
before that call, so a pending memory-limit error stops the loop instead of hitting PHP's hard limit.

The guard must be the condition of an `if` whose branch frees the partial result before
it returns: zval_ptr_dtor(X) for every X that the enclosing function passed to
array_init()/array_init_size() before the guard and has not yet handed to an add_*zval()
call (return_value, plus a row array still being filled, as in readRange). Every such
check before the call must free, not just one of them. Only those three call forms are
recognised; the error message says so. The branch must then leave the function: the
first top-level return/RETURN_*(), break, continue or goto in it must be a return, so a
branch that frees and then breaks or falls through (and keeps using the freed array)
fails.
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

SINK_RE = re.compile(r"\b(php_excel_read_cell(?:_with_type)?|excel_object_new_format)\s*\(")
GUARD_RE = re.compile(r"\bphp_excel_oom_pending\s*\(")
KEYWORD_RE = re.compile(r"\b(do|for|while)\b")
IF_RE = re.compile(r"\bif\s*\(")
ARRAY_INIT_RE = re.compile(r"\barray_init(?:_size)?\s*\(")
HANDOFF_RE = re.compile(r"\badd_\w*zval\s*\(")
FREE_RE = re.compile(r"\bzval_ptr_dtor\s*\(")
RETURN_RE = re.compile(r"\b(?:return|RETURN_\w+)\b")
JUMP_RE = re.compile(r"(return|RETURN_\w+|break|continue|goto)\b")
RECOGNISED = (
    "only a literal zval_ptr_dtor(X) counts as a free and only add_*zval() counts as "
    "handing X off; an alias, macro, goto cleanup or other API is not seen"
)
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
            # A C literal cannot span a raw newline, so an unmatched quote (e.g. an
            # apostrophe in `#error don't`) ends at the line end instead of hiding
            # the rest of the file.
            while i < n and src[i] != quote and src[i] != "\n":
                if src[i] == "\\" and i + 1 < n:
                    out.append("\n" if src[i] == "\n" else " ")
                    out.append("\n" if src[i + 1] == "\n" else " ")
                    i += 2
                    continue
                out.append("\n" if src[i] == "\n" else " ")
                i += 1
            if i < n and src[i] == quote:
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


ZERO_COND_RE = re.compile(r"\(\s*0\s*\)")


def iter_loops(text: str):
    """Yield (loop_kind, header_pos, body_start, body_end) for each for/while/do loop.

    A `do` is paired only with the `while` that follows its body, so a `while`
    inside the `do` body is still yielded. A `do { } while (0)` runs its body once,
    so it is not a loop and is not yielded.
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
            once = False
            if close and close.group(1) == "while":
                closer.add(close.start())
                cond = _skip_space(text, close.end())
                if cond < n and text[cond] == "(":
                    once = bool(ZERO_COND_RE.fullmatch(text, cond, _match_paren(text, cond) + 1))
            if not once:
                yield kind, m.start(), body_start, body_end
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


def _norm(expr: str) -> str:
    return re.sub(r"\s+", "", expr)


def _call_args(text: str, open_pos: int) -> list[str]:
    """Split the argument list of the call whose '(' is at open_pos on top-level commas."""
    close = _match_paren(text, open_pos)
    args, depth, start = [], 0, open_pos + 1
    for i in range(open_pos + 1, close):
        c = text[i]
        if c in "([{":
            depth += 1
        elif c in ")]}":
            depth -= 1
        elif c == "," and depth == 0:
            args.append(_norm(text[start:i]))
            start = i + 1
    args.append(_norm(text[start:close]))
    return args


def _function_start(text: str, pos: int) -> int:
    """Index of the top-level '{' whose block holds pos, or 0 outside any block."""
    depth, start = 0, 0
    for i in range(pos):
        c = text[i]
        if c == "{":
            if depth == 0:
                start = i
            depth += 1
        elif c == "}":
            depth -= 1
    return start if depth > 0 else 0


def live_partial_results(text: str, guard_pos: int) -> list[str]:
    """Arrays the enclosing function initialised before guard_pos and has not handed off."""
    func = text[_function_start(text, guard_pos):guard_pos]
    events = [(m.start(), True, _call_args(func, m.end() - 1)[0])
              for m in ARRAY_INIT_RE.finditer(func)]
    events += [(m.start(), False, _call_args(func, m.end() - 1)[-1])
               for m in HANDOFF_RE.finditer(func)]
    live = []
    for _pos, is_init, name in sorted(events):
        if name in live:
            live.remove(name)
        if is_init:
            live.append(name)
    return live


def guard_branch(text: str, guard_pos: int) -> str | None:
    """Branch of the `if` whose condition holds guard_pos, or None."""
    for m in IF_RE.finditer(text, _function_start(text, guard_pos), guard_pos):
        open_pos = m.end() - 1
        close = _match_paren(text, open_pos)
        if open_pos < guard_pos < close:
            start = _skip_space(text, close + 1)
            return text[start:_statement_end(text, start)]
    return None


def missing_frees(text: str, guard_pos: int) -> list[str]:
    """Partial results the guard's branch does not zval_ptr_dtor() before it returns."""
    live = live_partial_results(text, guard_pos)
    if not live:
        return []
    branch = guard_branch(text, guard_pos)
    if branch is None:
        return live
    ret = RETURN_RE.search(branch)
    upto = branch[:ret.start()] if ret else branch
    freed = {_call_args(upto, m.end() - 1)[0] for m in FREE_RE.finditer(upto)}
    return [x for x in live if x not in freed]


def branch_exit(text: str, guard_pos: int) -> str | None:
    """First top-level return/RETURN_*, break, continue or goto of the guard's branch.

    None when the branch falls through or the guard is not an `if` condition. A jump
    nested in a further statement (e.g. `if (x) return;`) is conditional and not counted.
    """
    branch = guard_branch(text, guard_pos)
    if branch is None:
        return None
    body = branch[1:-1] if branch.startswith("{") else branch
    i = 0
    while True:
        i = _skip_space(body, i)
        if i >= len(body):
            return None
        jump = JUMP_RE.match(body, i)
        if jump:
            return jump.group(1)
        i = max(_statement_end(body, i), i + 1)


def leaves_without_return(text: str, guard_pos: int) -> str | None:
    """How a branch that must free leaves instead of returning, or None if it returns."""
    if not live_partial_results(text, guard_pos) or guard_branch(text, guard_pos) is None:
        return None
    exit_ = branch_exit(text, guard_pos)
    if exit_ is not None and RETURN_RE.fullmatch(exit_):
        return None
    return f"leaves by {exit_}" if exit_ else "falls through"


def lint_text(src: str, filename: str = "excel.c") -> list[str]:
    """Return error strings for unguarded cell reads or format allocations inside loops."""
    code = strip_comments_and_strings(src)
    errors = []
    seen = set()
    for _kind, _header_pos, body_start, body_end in iter_loops(code):
        body = code[body_start:body_end]
        guards = [body_start + g.start() for g in GUARD_RE.finditer(body)]
        for m in SINK_RE.finditer(body):
            name = m.group(1)
            sink_pos = body_start + m.start()
            before = [g for g in guards if g < sink_pos]
            if before:
                # Every check before the call must free: one that frees does not
                # excuse a later one that leaks.
                for g in before:
                    leaves = leaves_without_return(code, g)
                    key = (filename, g, "return")
                    if leaves and key not in seen:
                        seen.add(key)
                        errors.append(
                            f"{filename}:{_line_at(src, g)}: php_excel_oom_pending() check before "
                            f"{name} must return after freeing the partial result: its "
                            f"branch {leaves}"
                        )
                    gap = missing_frees(code, g)
                    key = (filename, g, "free")
                    if not gap or key in seen:
                        continue
                    seen.add(key)
                    frees = ", ".join(f"zval_ptr_dtor({x})" for x in gap)
                    errors.append(
                        f"{filename}:{_line_at(src, g)}: php_excel_oom_pending() check before "
                        f"{name} must free the partial result before returning: "
                        f"missing {frees} ({RECOGNISED})"
                    )
                continue
            key = (filename, sink_pos, name)
            if key in seen:
                continue
            seen.add(key)
            line = _line_at(src, sink_pos)
            action = "format allocation" if name == "excel_object_new_format" else "read"
            errors.append(
                f"{filename}:{line}: loop that calls {name} must check "
                f"php_excel_oom_pending() before the {action} and free the partial result"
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
