# -*- coding: utf-8 -*-
"""Spiegel des Pausenwunsches in der Fassung 1.13.1.

  - Wunsch zuerst als harte Pause versuchen, sonst Ruckfall
  - Untergrenze fuer die Teampause: die Umstellungspause
  - Score auf das schlechteste Team, nicht auf die Summe
  - Absicherung: der Wunsch darf weder Spiele kosten noch den Plan enger machen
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


def feasible_starts(lo, hi, dur, vb, tb, chg, rest, limit):
    if lo + dur > hi:
        return []
    marks = [lo]
    for iv in vb:
        marks.append(iv[1] + max(chg, iv[2] if len(iv) > 2 else 0) * 60)
    for iv in tb:
        marks.append(iv[1] + rest * 60)

    def fits(t):
        if t + dur > hi:
            return False
        return not (clashes(t, t + dur, vb, chg) or clashes(t, t + dur, tb, rest))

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


def worst_shortfall(teams, start, target, tb):
    worst = 0
    for t in teams:
        last = None
        for iv in tb.get(t, []):
            if iv[1] <= start and (last is None or iv[1] > last):
                last = iv[1]
        if last is not None:
            gap = (start - last) // 60
            if gap < target:
                worst = max(worst, target - gap)
    return worst


def shortest_gap(teams, start, tb):
    out = None
    for t in teams:
        last = None
        for iv in tb.get(t, []):
            if iv[1] <= start and (last is None or iv[1] > last):
                last = iv[1]
        if last is not None:
            g = (start - last) // 60
            out = g if out is None else min(out, g)
    return out


def place_all(pairs, fields, win, dur_min, chg, min_rest, target):
    dur = dur_min * 60
    hard = max(min_rest, chg)
    st = {'vb': {v: [] for v in range(fields)}, 'tb': {}}
    placed, unplaced, back = [], 0, 0
    slack = dur + chg * 60

    for (h, a) in pairs:
        tb = st['tb'].get(h, []) + st['tb'].get(a, [])

        def collect(rest, limit):
            out = []
            for v in range(fields):
                for s0 in feasible_starts(win[0], win[1], dur, st['vb'][v], tb, chg, rest, limit):
                    out.append((s0, v))
            return out

        cands = collect(target, 1) if target > hard else []
        if not cands:
            cands = collect(hard, 4 if target > hard else 1)
        if not cands:
            unplaced += 1
            continue

        earliest = min(c[0] for c in cands)
        best, bs = None, None
        for (s0, v) in cands:
            if s0 > earliest + slack:
                continue
            score = (s0 - earliest) / 300.0
            if target > hard:
                score += worst_shortfall([h, a], s0, target, st['tb']) / 5.0
            if bs is None or score < bs:
                bs, best = score, (s0, v)

        s0, v = best
        g = shortest_gap([h, a], s0, st['tb'])
        if g is not None and g <= chg:
            back += 1
        st['vb'][v].append((s0, s0 + dur, chg))
        for t in (h, a):
            st['tb'].setdefault(t, []).append((s0, s0 + dur))
        placed.append((s0, v, h, a))
    return {'placed': sorted(placed), 'unplaced': unplaced, 'back': back, 'st': st}


def plan(pairs, fields, win, dur_min, chg, min_rest, target):
    run = place_all(pairs, fields, win, dur_min, chg, min_rest, target)
    dropped = False
    if target > 0:
        plain = place_all(pairs, fields, win, dur_min, chg, min_rest, 0)
        lost = run['unplaced'] > plain['unplaced']
        denser = run['unplaced'] == plain['unplaced'] and run['back'] > plain['back']
        if lost or denser:
            run, dropped = plain, True
    return run, dropped


def stats(st, dur_min, teams, chg):
    shortest, runs = 999, []
    for t in teams:
        ts = sorted(iv[0] for iv in st['tb'].get(t, []))
        g = [(ts[i + 1] - (ts[i] + dur_min * 60)) // 60 for i in range(len(ts) - 1)]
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
    return shortest, max(runs)


def show(label, pairs, fields, win, dur_min, chg, min_rest, target, teams):
    run, dropped = plan(pairs, fields, win, dur_min, chg, min_rest, target)
    sh, longest = stats(run['st'], dur_min, teams, chg)
    span = ((max(p[0] for p in run['placed']) - min(p[0] for p in run['placed'])) // 60
            if run['placed'] else 0)
    print('  %-30s %2d geplant, %d offen | kuerzeste %2d min | direkt hintereinander %2d x | '
          'Serie %d | Spanne %d min%s'
          % (label, len(run['placed']), run['unplaced'], sh, run['back'], longest, span,
             '  [Wunsch verworfen]' if dropped else ''))
    return {'un': run['unplaced'], 'short': sh, 'back': run['back'], 'run': longest, 'span': span}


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


# =========================================================================
t7 = list(range(7))
p7 = round_robin(t7)
FJ = (10 * 3600, 14 * 3600)

print('=' * 116)
print('Die echte F-Jugend: 7 Teams, 2 Felder, 10:00-14:00, 1x10 min Spielzeit, 10 min Umstellung')
print('=' * 116)
b = show('ohne Wunsch (wie jetzt)', p7, 2, FJ, 10, 10, 0, 0, t7)
w30 = show('Wunsch 30 min', p7, 2, FJ, 10, 10, 0, 30, t7)
w50 = show('Wunsch 50 min', p7, 2, FJ, 10, 10, 0, 50, t7)

check('alle 21 Paarungen bleiben erhalten', w30['un'] == 0 and w50['un'] == 0)
check('weniger Spiele direkt hintereinander', w30['back'] < b['back'], '%d -> %d' % (b['back'], w30['back']))
check('die laengste Serie wird kuerzer', w30['run'] < b['run'], '%d -> %d' % (b['run'], w30['run']))
check('nie kuerzer als die Umstellungspause', w30['short'] >= 10 and w50['short'] >= 10)
check('ein zu hoher Wunsch macht es nicht schlechter',
      w50['back'] <= b['back'] and w50['un'] <= b['un'],
      '%d -> %d hintereinander' % (b['back'], w50['back']))

print()
print('=' * 116)
print('Gegenprobe A: 8 Teams, 2 Felder, ganzer Tag')
print('=' * 116)
t8 = list(range(8))
p8 = round_robin(t8)
DAY = (9 * 3600, 17 * 3600)
a0 = show('ohne Wunsch', p8, 2, DAY, 10, 10, 0, 0, t8)
a1 = show('Wunsch 50 min', p8, 2, DAY, 10, 10, 0, 50, t8)
check('kein Spiel mehr direkt hintereinander', a1['back'] == 0, '%d uebrig' % a1['back'])
check('kein Spiel geht verloren', a1['un'] == a0['un'] == 0)

print()
print('=' * 116)
print('Gegenprobe B: knappes Fenster - der Wunsch darf weder Spiele kosten noch verdichten')
print('=' * 116)
TIGHT = (10 * 3600, 14 * 3600)
c0 = show('ohne Wunsch', p8, 2, TIGHT, 10, 10, 0, 0, t8)
c1 = show('Wunsch 50 min', p8, 2, TIGHT, 10, 10, 0, 50, t8)
check('kein Spiel verloren', c1['un'] <= c0['un'], '%d -> %d' % (c0['un'], c1['un']))
check('nicht enger geworden', c1['back'] <= c0['back'], '%d -> %d' % (c0['back'], c1['back']))

print()
print('=' * 116)
print('Gegenprobe C: ohne Wunsch bleibt alles wie bisher (nur die Untergrenze wirkt)')
print('=' * 116)
d0 = show('Mindestpause 20, kein Wunsch', p7, 2, FJ, 10, 10, 20, 0, t7)
check('harte Mindestpause bleibt fuehrend', d0['short'] >= 20, '%d min' % d0['short'])

print()
print('=' * 116)
print('ALLE PRUEFUNGEN BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fails else 0)
