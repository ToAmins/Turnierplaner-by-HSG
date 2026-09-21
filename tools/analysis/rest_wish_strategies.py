# -*- coding: utf-8 -*-
"""Vergleicht drei Umsetzungen des Pausenwunsches an der echten F-Jugend.

  (0) ohne Wunsch                  - Stand vor 1.13.0
  (1) Score mit Summe der Defizite - Stand 1.13.0, offenbar zu schwach
  (2) Score mit dem schlechtesten  - schuetzt die benachteiligte Mannschaft
  (3) Wunsch zuerst als harte Pause, sonst Rueckfall auf die Mindestpause
"""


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


def gaps_at(teams, start, tb):
    out = []
    for t in teams:
        last = None
        for iv in tb.get(t, []):
            if iv[1] <= start and (last is None or iv[1] > last):
                last = iv[1]
        if last is not None:
            out.append((start - last) // 60)
    return out


def place(pairs, fields, win, dur_min, chg, min_rest, target, strategy):
    dur = dur_min * 60
    st = {'vb': {v: [] for v in range(fields)}, 'tb': {}}
    placed, unplaced = [], 0
    slack = dur + chg * 60

    for (h, a) in pairs:
        tb = st['tb'].get(h, []) + st['tb'].get(a, [])
        best = None

        if strategy == 3 and target > 0:
            # Erst versuchen, den Wunsch wie eine harte Pause einzuhalten.
            hard = []
            for v in range(fields):
                ss = feasible_starts(win[0], win[1], dur, st['vb'][v], tb, chg,
                                     max(min_rest, target), 1)
                if ss:
                    hard.append((ss[0], v))
            if hard:
                best = min(hard)

        if best is None:
            limit = 4 if (target > 0 and strategy in (1, 2)) else 1
            cands = []
            for v in range(fields):
                for s0 in feasible_starts(win[0], win[1], dur, st['vb'][v], tb, chg, min_rest, limit):
                    cands.append((s0, v))
            if not cands:
                unplaced += 1
                continue
            earliest = min(c[0] for c in cands)
            best_score = None
            for (s0, v) in cands:
                if s0 > earliest + slack:
                    continue
                score = (s0 - earliest) / 300.0
                if target > 0 and strategy in (1, 2):
                    g = gaps_at([h, a], s0, st['tb'])
                    short = [max(0, target - x) for x in g] or [0]
                    score += (sum(short) if strategy == 1 else max(short)) / 5.0
                if best_score is None or score < best_score:
                    best_score, best = score, (s0, v)

        s0, v = best
        st['vb'][v].append((s0, s0 + dur, chg))
        for t in (h, a):
            st['tb'].setdefault(t, []).append((s0, s0 + dur))
        placed.append((s0, v, h, a))
    return sorted(placed), unplaced, st


def plan(pairs, fields, win, dur_min, chg, min_rest, target, strategy):
    res = place(pairs, fields, win, dur_min, chg, min_rest, target, strategy)
    dropped = False
    if target > 0 and res[1] > 0:
        plain = place(pairs, fields, win, dur_min, chg, min_rest, 0, 0)
        if plain[1] < res[1]:
            res, dropped = plain, True
    return res, dropped


def stats(st, dur_min, teams, chg):
    shortest, runs, gaps_all = 999, [], []
    for t in teams:
        ts = sorted(iv[0] for iv in st['tb'].get(t, []))
        gaps = [(ts[i + 1] - (ts[i] + dur_min * 60)) // 60 for i in range(len(ts) - 1)]
        gaps_all += gaps
        if gaps:
            shortest = min(shortest, min(gaps))
        run, best = 1, 1
        for g in gaps:
            if g <= chg:
                run += 1
                best = max(best, run)
            else:
                run = 1
        runs.append(best)
    btb = len([g for g in gaps_all if g <= chg])
    return shortest, max(runs), btb


def show(label, pairs, fields, win, dur_min, chg, min_rest, target, strategy, teams):
    (placed, un, st), dropped = plan(pairs, fields, win, dur_min, chg, min_rest, target, strategy)
    sh, run, btb = stats(st, dur_min, teams, chg)
    span = (max(p[0] for p in placed) - min(p[0] for p in placed)) // 60 if placed else 0
    print('  %-34s %2d geplant, %d offen | kuerzeste Pause %2d min | '
          'direkt hintereinander: %2d x | laengste Serie %d | Spanne %d min%s'
          % (label, len(placed), un, sh, btb, run, span, '  [verworfen]' if dropped else ''))
    return {'un': un, 'short': sh, 'run': run, 'btb': btb, 'span': span}


def round_robin(ts):
    ts = list(ts)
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


teams = list(range(7))
pairs = round_robin(teams)
FJ = (10 * 3600, 14 * 3600)

print('=' * 118)
print('Die echte F-Jugend: 7 Teams, 2 Felder, 10:00-14:00, 14 min Spielzeit, 6 min Umstellung,')
print('Mindestpause 0 - so wie der Plan auf der Website aussieht (21 Spiele, 4 in Folge)')
print('=' * 118)
base = show('(0) ohne Wunsch', pairs, 2, FJ, 14, 6, 0, 0, 0, teams)
for strat, name in ((1, '(1) Summe der Defizite [1.13.0]'), (2, '(2) schlechtestes Team'),
                    (3, '(3) Wunsch zuerst hart')):
    for tgt in (26, 46):
        show('%s, Wunsch %d' % (name, tgt), pairs, 2, FJ, 14, 6, 0, tgt, strat, teams)

print()
print('=' * 118)
print('Gegenprobe: 8 Teams, 2 Felder, ganzer Tag - da ist Luft')
print('=' * 118)
t8 = list(range(8))
p8 = round_robin(t8)
DAY = (9 * 3600, 17 * 3600)
show('(0) ohne Wunsch', p8, 2, DAY, 14, 6, 0, 0, 0, t8)
for strat, name in ((1, '(1) Summe [1.13.0]'), (2, '(2) schlechtestes Team'), (3, '(3) Wunsch zuerst hart')):
    show('%s, Wunsch 46' % name, p8, 2, DAY, 14, 6, 0, 46, strat, t8)
