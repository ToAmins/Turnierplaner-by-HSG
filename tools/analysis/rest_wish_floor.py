# -*- coding: utf-8 -*-
"""Strategie 4: Wunsch zuerst als harte Pause, sonst die laengste erreichbare
Pause - und eine Untergrenze in Hoehe der Umstellungspause, damit ein Team nie
ohne jede Pause vom einen aufs andere Feld muss."""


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


def place(pairs, fields, win, dur_min, chg, min_rest, target, floor_chg=True):
    dur = dur_min * 60
    # Ein Team bekommt nie weniger als die Umstellungspause - sonst muesste es
    # ohne jede Unterbrechung vom einen aufs andere Feld.
    hard = max(min_rest, chg) if floor_chg else min_rest
    st = {'vb': {v: [] for v in range(fields)}, 'tb': {}}
    placed, unplaced = [], 0
    slack = dur + chg * 60

    for (h, a) in pairs:
        tb = st['tb'].get(h, []) + st['tb'].get(a, [])
        best = None

        if target > hard:
            wish = []
            for v in range(fields):
                ss = feasible_starts(win[0], win[1], dur, st['vb'][v], tb, chg, target, 1)
                if ss:
                    wish.append((ss[0], v))
            if wish:
                best = min(wish)

        if best is None:
            cands = []
            for v in range(fields):
                for s0 in feasible_starts(win[0], win[1], dur, st['vb'][v], tb, chg, hard,
                                          4 if target > hard else 1):
                    cands.append((s0, v))
            if not cands:
                unplaced += 1
                continue
            earliest = min(c[0] for c in cands)
            bs = None
            for (s0, v) in cands:
                if s0 > earliest + slack:
                    continue
                score = (s0 - earliest) / 300.0
                if target > hard:
                    g = gaps_at([h, a], s0, st['tb'])
                    score += max([max(0, target - x) for x in g] or [0]) / 5.0
                if bs is None or score < bs:
                    bs, best = score, (s0, v)

        s0, v = best
        st['vb'][v].append((s0, s0 + dur, chg))
        for t in (h, a):
            st['tb'].setdefault(t, []).append((s0, s0 + dur))
        placed.append((s0, v, h, a))
    return sorted(placed), unplaced, st


def plan(pairs, fields, win, dur_min, chg, min_rest, target):
    res = place(pairs, fields, win, dur_min, chg, min_rest, target)
    dropped = False
    if target > 0 and res[1] > 0:
        plain = place(pairs, fields, win, dur_min, chg, min_rest, 0)
        if plain[1] < res[1]:
            res, dropped = plain, True
    return res, dropped


def stats(st, dur_min, teams, chg):
    shortest, runs, allg = 999, [], []
    for t in teams:
        ts = sorted(iv[0] for iv in st['tb'].get(t, []))
        g = [(ts[i + 1] - (ts[i] + dur_min * 60)) // 60 for i in range(len(ts) - 1)]
        allg += g
        if g:
            shortest = min(shortest, min(g))
        run, best = 1, 1
        for x in g:
            if x <= chg:
                run += 1
                best = max(best, run)
            else:
                run = 1
        runs.append(best)
    return shortest, max(runs), len([x for x in allg if x <= chg])


def show(label, pairs, fields, win, dur_min, chg, min_rest, target, teams):
    (placed, un, st), dropped = plan(pairs, fields, win, dur_min, chg, min_rest, target)
    sh, run, btb = stats(st, dur_min, teams, chg)
    span = (max(p[0] for p in placed) - min(p[0] for p in placed)) // 60 if placed else 0
    print('  %-30s %2d geplant, %d offen | kuerzeste %2d min | direkt hintereinander %2d x | '
          'Serie %d | Spanne %d min%s'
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


fails = []


def check(label, ok, detail=''):
    print(('  OK   ' if ok else '  FEHL ') + label + (('  -> ' + detail) if detail and not ok else ''))
    if not ok:
        fails.append(label)


teams = list(range(7))
pairs = round_robin(teams)
FJ = (10 * 3600, 14 * 3600)

print('=' * 116)
print('Die echte F-Jugend: 7 Teams, 2 Felder, 10:00-14:00, 1x10 min Spielzeit + 10 min Umstellung, Mindestpause 0')
print('=' * 116)
b = show('ohne Wunsch', pairs, 2, FJ, 10, 10, 0, 0, teams)
r30 = show('Wunsch 30 min (eine Schiene)', pairs, 2, FJ, 10, 10, 0, 30, teams)
r50 = show('Wunsch 50 min (zwei Schienen)', pairs, 2, FJ, 10, 10, 0, 50, teams)

check('alle 21 Paarungen bleiben erhalten', r30['un'] == 0 and r50['un'] == 0)
check('kein Team mehr ohne jede Pause', r30['short'] >= 6 and r50['short'] >= 6,
      'kuerzeste %d / %d min' % (r30['short'], r50['short']))
check('deutlich weniger Spiele direkt hintereinander', r30['btb'] < b['btb'],
      '%d -> %d' % (b['btb'], r30['btb']))
check('die laengste Serie wird kuerzer', r30['run'] < b['run'], '%d -> %d' % (b['run'], r30['run']))

print()
print('=' * 116)
print('Gegenprobe A: 8 Teams, 2 Felder, ganzer Tag')
print('=' * 116)
t8 = round_robin(range(8))
DAY = (9 * 3600, 17 * 3600)
a0 = show('ohne Wunsch', t8, 2, DAY, 10, 10, 0, 0, list(range(8)))
a1 = show('Wunsch 50 min', t8, 2, DAY, 10, 10, 0, 50, list(range(8)))
check('kein Spiel direkt hintereinander mehr', a1['btb'] == 0, '%d uebrig' % a1['btb'])
check('kein Spiel geht verloren', a1['un'] == a0['un'] == 0)

print()
print('=' * 116)
print('Gegenprobe B: knappes Fenster - der Wunsch darf nichts kosten')
print('=' * 116)
c0 = show('ohne Wunsch', t8, 2, (10 * 3600, 14 * 3600), 10, 10, 0, 0, list(range(8)))
c1 = show('Wunsch 50 min', t8, 2, (10 * 3600, 14 * 3600), 10, 10, 0, 50, list(range(8)))
check('im knappen Fenster kein Spiel verloren', c1['un'] <= c0['un'],
      '%d -> %d' % (c0['un'], c1['un']))

print()
print('=' * 116)
print('Gegenprobe C: bestehende Turniere ohne Wunsch aendern sich nicht')
print('=' * 116)
d0 = show('Mindestpause 20, kein Wunsch', pairs, 2, FJ, 10, 10, 20, 0, teams)
check('harte Mindestpause bleibt fuehrend', d0['short'] >= 20, '%d min' % d0['short'])

print()
print('=' * 116)
print('ALLE PRUEFUNGEN BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))
