"""Lightweight PHP sanity check: bracket balance + unterminated strings.

No PHP binary on this machine, so this catches the errors that splicing and
hand-editing actually produce: an unbalanced brace, a stray quote, a comment
that swallows code. It is not a parser and does not claim to be.

Usage: python phpcheck.py <file.php> [more.php ...]
"""
import sys

PAIRS = {"}": "{", ")": "(", "]": "["}
OPENERS = set(PAIRS.values())


def check(path):
    src = open(path, encoding="utf-8").read()
    n = len(src)
    i = 0
    line = 1
    stack = []          # (char, line)
    problems = []

    while i < n:
        c = src[i]

        if c == "\n":
            line += 1
            i += 1
            continue

        # Line comments
        if src.startswith("//", i) or c == "#":
            j = src.find("\n", i)
            i = n if j == -1 else j
            continue

        # Block comments
        if src.startswith("/*", i):
            j = src.find("*/", i + 2)
            if j == -1:
                problems.append(f"Zeile {line}: Blockkommentar nicht geschlossen")
                break
            line += src.count("\n", i, j)
            i = j + 2
            continue

        # Heredoc / nowdoc
        if src.startswith("<<<", i):
            j = src.find("\n", i)
            if j == -1:
                break
            tag = src[i + 3:j].strip().strip("'\"")
            end = src.find("\n" + tag, j)
            if end == -1:
                # allow indented closing tag
                import re
                m = re.search(r"\n\s*" + tag, src[j:])
                end = j + m.start() if m else -1
            if end == -1:
                problems.append(f"Zeile {line}: Heredoc {tag} nicht geschlossen")
                break
            line += src.count("\n", i, end)
            i = end + 1
            continue

        # Strings
        if c in "'\"":
            quote = c
            start_line = line
            i += 1
            closed = False
            while i < n:
                if src[i] == "\\":
                    i += 2
                    continue
                if src[i] == "\n":
                    line += 1
                    # A single-quoted string spanning many lines is legal but
                    # almost always a sign of a lost quote in this codebase.
                if src[i] == quote:
                    closed = True
                    i += 1
                    break
                i += 1
            if not closed:
                problems.append(f"Zeile {start_line}: String {quote} nicht geschlossen")
                break
            continue

        if c in OPENERS:
            stack.append((c, line))
        elif c in PAIRS:
            if not stack:
                problems.append(f"Zeile {line}: schliessendes '{c}' ohne Gegenstueck")
            elif stack[-1][0] != PAIRS[c]:
                op, ol = stack[-1]
                problems.append(
                    f"Zeile {line}: '{c}' passt nicht zu '{op}' aus Zeile {ol}"
                )
                stack.pop()
            else:
                stack.pop()

        i += 1

    for op, ol in stack:
        problems.append(f"Zeile {ol}: '{op}' nie geschlossen")

    return problems


rc = 0
for path in sys.argv[1:]:
    probs = check(path)
    if probs:
        rc = 1
        print(f"FEHLER  {path}")
        for p in probs[:10]:
            print(f"        {p}")
    else:
        print(f"ok      {path}")
sys.exit(rc)
