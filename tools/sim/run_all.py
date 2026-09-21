# -*- coding: utf-8 -*-
"""Fuehrt alle Pruefungen in tools/sim/ aus (check_*.py).

Jede Pruefung ist ein eigenstaendiges Skript, das den Algorithmus aus dem
Plugin in Python nachbildet, Szenarien durchrechnet und mit Exit-Code 0
(bestanden) oder 1 (fehlgeschlagen) endet.

    python tools/sim/run_all.py        # Exit 1, sobald eine Pruefung scheitert
    python tools/sim/run_all.py -v     # zusaetzlich die volle Ausgabe jeder Pruefung
"""
import glob
import os
import subprocess
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
verbose = '-v' in sys.argv[1:]

failed = []
checks = sorted(glob.glob(os.path.join(HERE, 'check_*.py')))
for path in checks:
    name = os.path.basename(path)
    run = subprocess.run([sys.executable, path], cwd=HERE, capture_output=True,
                         text=True, encoding='utf-8', errors='replace')
    lines = [l for l in run.stdout.splitlines() if l.strip()]
    last = lines[-1].strip() if lines else '(keine Ausgabe)'
    ok = run.returncode == 0
    print('%-4s %-26s %s' % ('OK' if ok else 'FEHL', name, last))
    if verbose or not ok:
        print(run.stdout)
        if run.stderr:
            print(run.stderr)
    if not ok:
        failed.append(name)

print()
if failed:
    print('%d von %d Pruefungen fehlgeschlagen: %s' % (len(failed), len(checks), ', '.join(failed)))
    sys.exit(1)
print('Alle %d Pruefungen bestanden.' % len(checks))
