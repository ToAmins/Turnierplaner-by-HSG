# -*- coding: utf-8 -*-
"""Wirkt der Pausenwunsch - und was kostet er?

Spiegel von feasible_starts(), find_slot_in() und der Absicherung in run(),
die den Wunsch verwirft, sobald er ein Spiel kosten wuerde.

Gemessen wird, was der Algorithmus tatsaechlich optimiert: die Summe der
Minuten, die Mannschaften unter dem Wunsch bleiben, und die kuerzeste Pause
im ganzen Plan. Die "laengste Serie" allein taugt nicht - bei kleinen Feldern
ist jeder Plan gleich gut, und die Kennzahl bewegt sich dann nie.
"""

fails = []


def check(label, ok, detail=''):
    print(('  OK   ' if ok else '  FEHL ') + label + (('  -> ' + detail) if detail and not ok else ''))
    if not ok:
        fails.append(label)


def clashes(start, end, ivs, pad_min):
    for iv in ivs:
        pad = max(pad_min, iv[2] if len(iv) > 2 else 0) * 60
        if start < iv[1] + pad and end + pad > iv[0]:
            return True
    return False


def feasible_starts(lo, hi, dur, vb, tb, chg, min_rest, limit):
    if lo + dur > hi:
        return []
    marks = [lo]
    for iv in vb:
        marks.append(iv[1] + max(chg, iv[2] if len(iv) > 2 else 0) * 60)
    for iv in tb:
        marks.append(iv[1] + min_rest * 60)

    def fits(t):
        if t + dur > hi:
            return False
        return not (clashes(t, t + dur, vb, chg) or clashes(t, t + dur, tb, min_rest))

    first = None
    for t in sorted({m for m in marks if m >= lo}):
        if t + dur > hi:
            break
        if fits(t):
            first = t
            break
    if first is None:
        return []
    if limit <= 1:
        return [first]

    step = dur + chg * 60
    marks += [first + k * step for k in range(1, limit)]

    out = []
    for t in sorted({m for m in marks if m >= first}):
        if t + dur > hi:
            break
        if not fits(t):
            continue
        out.append(t)
        if len(out) >= limit:
            break
    return out


def shortfall(teams, start, target, tb):
    short = 0
    for t in teams:
        last = None
        for iv in tb.get(t, []):
            if iv[1] <= start and (last is None or iv[1] > last):
                last = iv[1]
        if last is not None:
            gap = (start - last) // 60
            if gap < target:
                short += target - gap
    return short


def place_all(pairs, fields, win, dur_min, chg, min_rest, target):
    dur = dur_min * 60
    st = {'vb': {v: [] for v in range(fields)}, 'tb': {}}
    placed, unplaced = [], 0
    limit = 4 if target > 0 else 1
    slack = dur + chg * 60

    for (h, a) in pairs:
        tb = st['tb'].get(h, []) + st['tb'].get(a, [])
        cands = []
        for v in range(fields):
            for s0 in feasible_starts(win[0], win[1], dur, st['vb'][v], tb, chg, min_rest, limit):
                cands.append((s0, v))
        if not cands:
            unplaced += 1
            continue
        earliest = min(c[0] for c in cands)
        best, best_score = None, None
        for (s0, v) in cands:
            if s0 > earliest + slack:
                continue
            score = (s0 - earliest) / 300.0
            if target > 0:
                score += shortfall([h, a], s0, target, st['tb']) / 5.0
            if best_score is None or score < best_score:
                best_score, best = score, (s0, v)
        s0, v = best
        st['vb'][v].append((s0, s0 + dur, chg))
        for t in (h, a):
            st['tb'].setdefault(t, []).append((s0, s0 + dur))
        placed.append((s0, v, h, a))
    return sorted(placed), unplaced, st


def plan(pairs, fields, win, dur_min, chg, min_rest, target):
    """Wie run(): mit Wunsch planen, aber verwerfen, wenn er Spiele kostet."""
    res = place_all(pairs, fields, win, dur_min, chg, min_rest, target)
    dropped = False
    if target > 0 and res[1] > 0:
        plain = place_all(pairs, fields, win, dur_min, chg, min_rest, 0)
        if plain[1] < res[1]:
            res, dropped = plain, True
    return res + (dropped,)


def stats(st, dur_min, teams, target):
    """Kuerzeste Pause, Summe der Minuten unter dem Wunsch, laengste Serie."""
    shortest, deficit, runs = None, 0, []
    for t in teams:
        ts = sorted(iv[0] for iv in st['tb'].get(t, []))
        gaps = [(ts[i + 1] - (ts[i] + dur_min * 60)) // 60 for i in range(len(ts) - 1)]
        for g in gaps:
            shortest = g if shortest is None else min(shortest, g)
            if g < target:
                deficit += target - g
        run, best = 1, 1
        for g in gaps:
            if g < target:
                run += 1
                best = max(best, run)
            else:
                run = 1
        runs.append(best)
    return shortest or 0, deficit, (max(runs) if runs else 0)


def report(label, res, dur_min, teams, target):
    placed, unplaced, st = res[0], res[1], res[2]
    dropped = res[3] if len(res) > 3 else False
    short, deficit, run = stats(st, dur_min, teams, target)
    span = (max(p[0] for p in placed) - min(p[0] for p in placed)) // 60 if placed else 0
    print('  %-26s %2d geplant, %d offen | kuerzeste Pause %2d min | Defizit %4d min | '
          'Serie %d | Spanne %d min%s'
          % (label, len(placed), unplaced, short, deficit, run, span,
             '  [Wunsch verworfen]' if dropped else ''))
    return {'placed': len(placed), 'unplaced': unplaced, 'short': short,
            'deficit': deficit, 'run': run, 'span': span}


def round_robin(teams):
    """Rotierendes Verfahren wie build_round_robin_pairs()."""
    ts = list(teams)
    if len(ts) % 2:
        ts.append(None)
    n = len(ts)
    out = []
    for _ in range(n - 1):
        for i in range(n // 2):
            a, b = ts[i], ts[n - 1 - i]
            if a is not None and b is not None:
                out.append((a, b))
        ts = [ts[0]] + [ts[-1]] + ts[1:-1]
    return out


DAY = (9 * 3600, 17 * 3600)

# =========================================================================
print('=' * 108)
print('A) 4 Teams auf 2 Feldern - hier ist strukturell nichts zu holen:')
print('   zwei parallele Spiele beschaeftigen alle vier Teams, niemand setzt je aus.')
print('=' * 108)
teams = list(range(4))
pairs = round_robin(teams)
a0 = report('ohne Wunsch', plan(pairs, 2, DAY, 20, 10, 10, 0), 20, teams, 60)
a1 = report('mit Wunsch 60 min', plan(pairs, 2, DAY, 20, 10, 10, 60), 20, teams, 60)
check('der Wunsch macht es nicht schlechter',
      a1['deficit'] <= a0['deficit'] and a1['span'] <= a0['span'],
      'Defizit %d -> %d, Spanne %d -> %d' % (a0['deficit'], a1['deficit'], a0['span'], a1['span']))
check('kein Spiel geht verloren', a1['unplaced'] == a0['unplaced'] == 0)
print()
print('  Der Wunsch tauscht hier nur, welche Paarung in welcher Schiene liegt -')
print('  die Zeiten bleiben zwangslaeufig dieselben. Erst wenn mehr Teams da sind,')
print('  als gleichzeitig spielen koennen, entsteht Spielraum (siehe B).')

print()
print('=' * 108)
print('B) 8 Teams auf 2 Feldern, ganzer Tag Zeit')
print('=' * 108)
teams = list(range(8))
pairs = round_robin(teams)
b0 = report('ohne Wunsch', plan(pairs, 2, DAY, 14, 6, 10, 0), 14, teams, 45)
b1 = report('mit Wunsch 45 min', plan(pairs, 2, DAY, 14, 6, 10, 45), 14, teams, 45)
check('das Defizit sinkt deutlich', b1['deficit'] < b0['deficit'],
      '%d -> %d min' % (b0['deficit'], b1['deficit']))
check('die laengste Serie wird kuerzer', b1['run'] < b0['run'], '%d -> %d' % (b0['run'], b1['run']))
check('kein Spiel geht verloren', b1['unplaced'] == b0['unplaced'] == 0)
print()
print('  Das ist der Fall, um den es geht - und der Preis steht daneben: der Tag')
print('  wird %d min laenger. Passt das nicht ins Fenster, greift die Absicherung.'
      % (b1['span'] - b0['span']))

print()
print('=' * 108)
print('B2) Dieselben 8 Teams in einem knappen Fenster - die Absicherung')
print('=' * 108)
TIGHT = (10 * 3600, 14 * 3600)
t0 = report('ohne Wunsch', plan(pairs, 2, TIGHT, 14, 6, 10, 0), 14, teams, 45)
t1 = report('mit Wunsch 45 min', plan(pairs, 2, TIGHT, 14, 6, 10, 45), 14, teams, 45)
check('im knappen Fenster kostet der Wunsch kein Spiel', t1['unplaced'] <= t0['unplaced'],
      '%d -> %d offen' % (t0['unplaced'], t1['unplaced']))

print()
print('=' * 108)
print('C) 6 Teams auf 1 Feld - die Rotation ist hier schon optimal')
print('=' * 108)
teams = list(range(6))
pairs = round_robin(teams)
c0 = report('ohne Wunsch', plan(pairs, 1, DAY, 20, 10, 10, 0), 20, teams, 60)
c1 = report('mit Wunsch 60 min', plan(pairs, 1, DAY, 20, 10, 10, 60), 20, teams, 60)
check('der Wunsch macht es nicht schlechter',
      c1['deficit'] <= c0['deficit'] and c1['unplaced'] <= c0['unplaced'])

print()
print('=' * 108)
print('D) Die echte F-Jugend: 7 Teams, 2 Felder, 10:00-14:00, 14+6 min, Mindestpause 20')
print('=' * 108)
teams = list(range(7))
pairs = round_robin(teams)
FJ = (10 * 3600, 14 * 3600)
d0 = report('ohne Wunsch', plan(pairs, 2, FJ, 14, 6, 20, 0), 14, teams, 40)
d1 = report('mit Wunsch 40 min', plan(pairs, 2, FJ, 14, 6, 20, 40), 14, teams, 40)
check('der Wunsch kostet hier kein einziges Spiel', d1['unplaced'] <= d0['unplaced'],
      '%d -> %d offen' % (d0['unplaced'], d1['unplaced']))
print()
print('  Das Fenster ist randvoll: 3 Paarungen passen ohnehin nicht hinein. Mit dem')
print('  Wunsch waeren es 4 - deshalb wird er verworfen und der Plan bleibt wie er war.')
print('  Eine fehlende Paarung verzerrt die Tabelle staerker als eine kurze Pause.')

print()
print('=' * 108)
print('E) Dieselbe F-Jugend, sobald sie Luft bekommt')
print('=' * 108)
for label, f, w, d, c in [
    ('Fenster bis 15:00',   2, (10 * 3600, 15 * 3600), 14, 6),
    ('3 Felder bis 14:00',  3, (10 * 3600, 14 * 3600), 14, 6),
    ('12 min bis 14:40',    2, (10 * 3600, 14 * 3600 + 2400), 12, 6),
]:
    x0 = report(label + ' ohne', plan(pairs, f, w, d, c, 20, 0), d, teams, 40)
    x1 = report(label + ' mit',  plan(pairs, f, w, d, c, 20, 40), d, teams, 40)
    check('  %s: nie schlechter' % label,
          x1['deficit'] <= x0['deficit'] and x1['unplaced'] <= x0['unplaced'],
          'Defizit %d -> %d, offen %d -> %d' % (x0['deficit'], x1['deficit'], x0['unplaced'], x1['unplaced']))

print()
print('=' * 108)
print('ALLE PRUEFUNGEN BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fails else 0)
