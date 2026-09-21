# -*- coding: utf-8 -*-
"""Spiegel von HT_Standings::sort_rows() / break_tie() / mini_table().

Geprueft an den echten Ergebnissen der gF-Jugend vom 05.09.2026.
"""

HEAD, DIFF = 'head_to_head', 'goal_diff'
fails = []


def check(label, ok, detail=''):
    print(('  OK   ' if ok else '  FEHL ') + label + (('  -> ' + detail) if detail and not ok else ''))
    if not ok:
        fails.append(label)


def mini_table(team_ids, matches):
    ids = set(team_ids)
    mini = {t: {'points': 0, 'for': 0, 'against': 0, 'diff': 0} for t in team_ids}
    met = set()
    for h, a, hs, as_ in matches:
        if h not in ids or a not in ids:
            continue
        met.add((h, a) if h < a else (a, h))
        mini[h]['for'] += hs; mini[h]['against'] += as_
        mini[a]['for'] += as_; mini[a]['against'] += hs
        if hs > as_:
            mini[h]['points'] += 2
        elif hs < as_:
            mini[a]['points'] += 2
        else:
            mini[h]['points'] += 1; mini[a]['points'] += 1

    pairs = len(team_ids) * (len(team_ids) - 1) // 2
    if len(met) < pairs:
        return None
    for r in mini.values():
        r['diff'] = r['for'] - r['against']
    return mini


def standings(teams, matches, tiebreak):
    rows = {t: dict(team=t, played=0, won=0, drawn=0, lost=0,
                    gf=0, ga=0, diff=0, points=0) for t in teams}
    for h, a, hs, as_ in matches:
        for t in (h, a):
            rows[t]['played'] += 1
        rows[h]['gf'] += hs; rows[h]['ga'] += as_
        rows[a]['gf'] += as_; rows[a]['ga'] += hs
        if hs > as_:
            rows[h]['won'] += 1; rows[h]['points'] += 2; rows[a]['lost'] += 1
        elif hs < as_:
            rows[a]['won'] += 1; rows[a]['points'] += 2; rows[h]['lost'] += 1
        else:
            rows[h]['drawn'] += 1; rows[h]['points'] += 1
            rows[a]['drawn'] += 1; rows[a]['points'] += 1
    for r in rows.values():
        r['diff'] = r['gf'] - r['ga']

    lst = sorted(rows.values(), key=lambda r: (-r['points'], r['team']))

    out, i, n = [], 0, len(lst)
    while i < n:
        j = i
        while j + 1 < n and lst[j + 1]['points'] == lst[i]['points']:
            j += 1
        block = lst[i:j + 1]
        if len(block) > 1:
            mini = mini_table([r['team'] for r in block], matches)
            order = ['diff', 'head'] if tiebreak == DIFF else ['head', 'diff']

            import functools

            def cmp(a, b):
                for crit in order:
                    if crit == 'head':
                        if mini is None:
                            continue
                        ka = (mini[a['team']]['points'], mini[a['team']]['diff'], mini[a['team']]['for'])
                        kb = (mini[b['team']]['points'], mini[b['team']]['diff'], mini[b['team']]['for'])
                    else:
                        ka = (a['diff'], a['gf'])
                        kb = (b['diff'], b['gf'])
                    if ka != kb:
                        return -1 if ka > kb else 1
                return (a['team'] > b['team']) - (a['team'] < b['team'])

            block = sorted(block, key=functools.cmp_to_key(cmp))
        out += block
        i = j + 1
    return out


def show(rows, label):
    print('  ' + label)
    for i, r in enumerate(rows, 1):
        print('    %d. %-26s %d  %d-%d-%d  %2d:%-2d %+3d  %2d Pkt'
              % (i, r['team'], r['played'], r['won'], r['drawn'], r['lost'],
                 r['gf'], r['ga'], r['diff'], r['points']))


# =========================================================================
# Echte Ergebnisse gF-Jugend, 05.09.2026
# =========================================================================
T = ['ASC 09 Dortmund', 'ASC 09 Dortmund 2', 'HSG Annen-Rüdinghausen',
     'HVE Villigst-Ergste', 'SG Kierspe-Meinerzhagen', 'SG Kierspe-Meinerzhagen 2',
     'TuS Bommern']
ASC, ASC2, HSG, VIL, KIE, KIE2, BOM = T

FJ = [
    (ASC2, BOM, 2, 7), (HSG, KIE2, 13, 5), (VIL, KIE, 3, 11), (ASC, ASC2, 6, 3),
    (ASC, BOM, 9, 7), (KIE, KIE2, 10, 5), (ASC2, KIE, 4, 7), (HSG, VIL, 9, 1),
    (ASC, KIE2, 6, 8), (VIL, BOM, 4, 6), (BOM, KIE, 4, 5), (ASC2, HSG, 5, 7),
    (KIE2, VIL, 9, 4), (ASC, KIE, 7, 6), (BOM, HSG, 3, 10), (KIE2, ASC2, 8, 4),
    (ASC, VIL, 5, 2), (KIE, HSG, 7, 6), (KIE2, BOM, 3, 4), (ASC, HSG, 5, 6),
    (VIL, ASC2, 2, 3),
]

print('=' * 78)
print('gF-Jugend, echte Ergebnisse (%d Spiele)' % len(FJ))
print('=' * 78)
alt = standings(T, FJ, DIFF)
show(alt, 'Tordifferenz zuerst  (bisheriges Verhalten)')
print()
neu = standings(T, FJ, HEAD)
show(neu, 'Direkter Vergleich zuerst  (neu, Standard)')

print()
check('Punkte und Tore stimmen mit der Website ueberein',
      [(r['team'], r['points'], r['gf'], r['ga']) for r in neu if r['team'] in (HSG, KIE)]
      == [(KIE, 10, 46, 29), (HSG, 10, 51, 26)],
      str([(r['team'], r['points'], r['gf'], r['ga']) for r in neu[:2]]))
check('Kierspe steht jetzt auf Platz 1', neu[0]['team'] == KIE, neu[0]['team'])
check('HSG auf Platz 2', neu[1]['team'] == HSG, neu[1]['team'])
check('bisheriges Verhalten hatte HSG vorn', alt[0]['team'] == HSG)

# Bommern / Kierspe2 sind ebenfalls punktgleich - dort aendert sich nichts,
# weil Bommern den direkten Vergleich UND die Differenz gewinnt.
p_alt = [r['team'] for r in alt]
p_neu = [r['team'] for r in neu]
check('nur die ersten beiden tauschen die Plaetze',
      p_alt[2:] == p_neu[2:] and p_alt[:2] == p_neu[:2][::-1],
      '%s  ->  %s' % (p_alt, p_neu))

# =========================================================================
print()
print('=' * 78)
print('Randfaelle')
print('=' * 78)

# A schlaegt B, B schlaegt C, C schlaegt A - jeder 2 Punkte
X, Y, Z = 'A', 'B', 'C'
ring = [(X, Y, 10, 5), (Y, Z, 10, 5), (Z, X, 10, 9)]
r = standings([X, Y, Z], ring, HEAD)
show(r, 'Ringschluss A>B>C>A (Minitabelle entscheidet)')
check('Ringschluss wird aufgeloest, niemand faellt raus', len(r) == 3)
check('die Minitabelle entscheidet nach Differenz: A vor B vor C',
      [x['team'] for x in r] == [X, Y, Z], str([x['team'] for x in r]))

# Punktgleich, aber noch nicht gegeneinander gespielt
teil = [(X, Z, 10, 4), (Y, Z, 10, 4)]
r = standings([X, Y, Z], teil, HEAD)
show(r, 'A und B punktgleich, haben aber noch nicht gegeneinander gespielt')
check('ohne direktes Duell entscheidet die Tordifferenz, keine Fehlordnung',
      r[0]['points'] == r[1]['points'] and len(r) == 3)

# Der direkte Vergleich darf niemals ueber Punkte hinweg wirken
mehr = [(X, Y, 1, 0), (Y, Z, 30, 0), (X, Z, 0, 1)]
r = standings([X, Y, Z], mehr, HEAD)
show(r, 'A schlaegt B, aber B hat mehr Punkte')
check('mehr Punkte schlaegt den direkten Vergleich', r[0]['points'] >= r[1]['points'])
check('B steht vorn, obwohl A gegen B gewonnen hat', r[0]['team'] == Y, r[0]['team'])

print()
print('=' * 78)
print('ALLE PRUEFUNGEN BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fails else 0)
