# -*- coding: utf-8 -*-
"""Findet Steuerzeichen in PHP/JS/CSS/HTML/Markdown.

Anlass: Ein per Shell-Heredoc eingespielter Patch hat einmal ein Regex-`\\b`
als echtes Backspace-Byte in eine PHP-Datei geschrieben. Das ist in jedem
Editor und in jeder sed-Ausgabe unsichtbar - und findet sich nur, wenn man
gezielt nach Bytes unter 0x20 sucht.

    python tools/ctrlcheck.py        # Exit 1, wenn etwas gefunden wird
"""
import io
import os
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ALLOWED = {'\t', '\n', '\r'}
EXTENSIONS = ('.php', '.js', '.css', '.html', '.md')

found = []
for base, dirs, files in os.walk(ROOT):
    dirs[:] = [d for d in dirs if d not in ('.git', '__pycache__')]
    for name in files:
        if not name.endswith(EXTENSIONS):
            continue
        path = os.path.join(base, name)
        try:
            text = io.open(path, encoding='utf-8', newline='').read()
        except UnicodeDecodeError:
            found.append((path, 0, 'kein gueltiges UTF-8'))
            continue
        for i, ch in enumerate(text):
            if ord(ch) < 32 and ch not in ALLOWED:
                found.append((path, text.count('\n', 0, i) + 1, 'Byte 0x%02x' % ord(ch)))

for path, line, what in found:
    print('%s:%d  %s' % (os.path.relpath(path, ROOT), line, what))

if found:
    sys.exit(1)
print('keine Steuerzeichen')
