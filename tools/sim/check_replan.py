# -*- coding: utf-8 -*-
"""Spiegel von HT_Scheduler::seed_state() + Platzierung + renumber().

Prueft den Einzellauf: eine Altersklasse neu planen, waehrend alle anderen
Spiele auf ihrer Zeit und in ihrer Halle bleiben - und danach fortlaufende,
chronologische Spielnummern ueber das ganze Turnier.
"""
import math
import re
import datetime

DAY = '2026-09-05'


def ts(t):
    return int(datetime.datetime.strptime(DAY + ' ' + t, '%Y-%m-%d %H:%M').timestamp())


def hm(x):
    return datetime.datetime.fromtimestamp(x).strftime('%H:%M')


# --- Spiegel von clashes() / earliest_fit() ------------------------------
def clashes(start, end, intervals, pad_min):
    for iv in intervals:
        pad = max(pad_min, iv[2] if len(iv) > 2 else 0) * 60
        if start < iv[1] + pad and end + pad > iv[0]:
            return True
    return False


def earliest_fit(lo, hi, dur, venue_busy, team_busy, changeover, min_rest, grid=0, origin=0):
    if lo + dur > hi:
        return None
    marks = [lo]
    for iv in venue_busy:
        marks.append(iv[1] + max(changeover, iv[2] if len(iv) > 2 else 0) * 60)
    for iv in team_busy:
        marks.append(iv[1] + min_rest * 60)
    if grid > 0:
        marks = [origin if m <= origin else origin + math.ceil((m - origin) / grid) * grid for m in marks]
    marks = sorted({m for m in marks if m >= lo})
    for t in marks:
        if t + dur > hi:
            break
        if clashes(t, t + dur, venue_busy, changeover):
            continue
        if clashes(t, t + dur, team_busy, min_rest):
            continue
        return t
    return None


# --- Spiegel von seed_state() -------------------------------------------
def seed_state(matches, acs):
    st = {'venue_busy': {}, 'team_busy': {}}
    for m in matches:
        if m['start'] is None or not m['venue']:
            continue
        ac = acs[m['ac']]
        st['venue_busy'].setdefault(m['venue'], []).append((m['start'], m['end'], ac['chg']))
        for t in m['teams']:
            st['team_busy'].setdefault(t, []).append((m['start'], m['end']))
    return st


# --- Spiegel von renumber() ---------------------------------------------
def renumber(matches, acs):
    def key(m):
        return (1 if m['start'] is None else 0,
                m['start'] if m['start'] is not None else 0,
                acs[m['ac']]['sort'], m['ac'], m['no'])

    ordered = sorted(matches, key=key)
    mapping = {m['no']: i + 1 for i, m in enumerate(ordered)}

    for i, m in enumerate(ordered):
        m['no'] = i + 1
        for side in ('home', 'away'):
            src = m.get(side + '_source', '')
            hit = re.match(r'^match:(\d+):(winner|loser)$', src or '')
            if not hit:
                # Spiele aus der Zeit vor 1.3.1 tragen den Verweis nur im Text.
                ph = m.get(side + '_placeholder', '') or ''
                got = re.search(r'\bSp\. (\d+)\b', ph) if not src else None
                if got and int(got.group(1)) in mapping:
                    n_old = int(got.group(1))
                    m[side + '_placeholder'] = re.sub(
                        r'\bSp\. %d\b' % n_old, 'Sp. %d' % mapping[n_old], ph, count=1)
                continue
            old = int(hit.group(1))
            if old not in mapping:
                continue
            new = mapping[old]
            m[side + '_source'] = 'match:%d:%s' % (new, hit.group(2))
            m[side + '_placeholder'] = ('Verlierer' if hit.group(2) == 'loser' else 'Sieger') + ' Sp. %d' % new
    return ordered


fails = []


def check(label, ok, detail=''):
    print(('  OK   ' if ok else '  FEHL ') + label + (('  -> ' + detail) if detail and not ok else ''))
    if not ok:
        fails.append(label)


# =========================================================================
# Ausgangslage: drei Altersklassen, zwei Hallen, Gesamtplan steht
# =========================================================================
acs = {
    1: {'name': 'C-Jugend', 'sort': 0, 'dur': 26, 'chg': 10, 'rest': 20, 'halls': [1]},
    2: {'name': 'D-Jugend', 'sort': 1, 'dur': 20, 'chg': 10, 'rest': 15, 'halls': [1, 2]},
    3: {'name': 'F-Jugend', 'sort': 2, 'dur': 14, 'chg': 6,  'rest': 10, 'halls': [2]},
}
WIN = (ts('09:00'), ts('17:00'))

matches = []
no = 0


def add(ac, teams, venue, start, src_h='', src_a='', ph_h='', ph_a='', ident=None):
    global no
    no += 1
    d = acs[ac]['dur'] * 60
    matches.append({'no': no, 'ac': ac, 'venue': venue, 'teams': list(teams),
                    'start': start, 'end': (start + d) if start is not None else None,
                    'home_source': src_h, 'away_source': src_a,
                    'home_placeholder': ph_h, 'away_placeholder': ph_a,
                    'ident': ident or ('m%d' % no)})
    return matches[-1]


def place(state, ac_id, teams, halls=None):
    """Setzt ein Spiel in die frueheste passende Luecke - wie find_slot()."""
    ac = acs[ac_id]
    dur = ac['dur'] * 60
    best = None
    for v in (halls or ac['halls']):
        vb = state['venue_busy'].get(v, [])
        tb = []
        for t_ in teams:
            tb += state['team_busy'].get(t_, [])
        start = earliest_fit(WIN[0], WIN[1], dur, vb, tb, ac['chg'], ac['rest'])
        if start is not None and (best is None or start < best[0]):
            best = (start, v)
    if best is None:
        return None
    start, v = best
    state['venue_busy'].setdefault(v, []).append((start, start + dur, ac['chg']))
    for t_ in teams:
        state['team_busy'].setdefault(t_, []).append((start, start + dur))
    return {'start': start, 'venue': v}


# Die Ausgangslage entsteht mit demselben Verfahren wie der Einzellauf - von Hand
# getaktet waere sie unrealistisch: Bei vier Teams auf einem Feld gibt es keine
# Reihenfolge ohne Doppeleinsatz in Folge, der Planer laesst dort einen Slot frei.
RR4 = [(0, 1), (2, 3), (0, 2), (1, 3), (0, 3), (1, 2)]
base = {'venue_busy': {}, 'team_busy': {}}

for (i, j) in RR4:                                   # C-Jugend, nur Halle 1
    sl = place(base, 1, [100 + i, 100 + j], [1])
    add(1, [100 + i, 100 + j], sl['venue'], sl['start'])

for (i, j) in RR4[:4]:                               # D-Jugend, hier noch 4 Teams
    sl = place(base, 2, [200 + i, 200 + j], [2])
    add(2, [200 + i, 200 + j], sl['venue'], sl['start'])

sl = place(base, 3, [300, 301], [2]); hf1 = add(3, [300, 301], sl['venue'], sl['start'])
sl = place(base, 3, [302, 303], [2]); hf2 = add(3, [302, 303], sl['venue'], sl['start'])
sl = place(base, 3, [], [2])
fin = add(3, [], sl['venue'], sl['start'],
          src_h='match:%d:winner' % hf1['no'], src_a='match:%d:winner' % hf2['no'],
          ph_h='Sieger Sp. %d' % hf1['no'], ph_a='Sieger Sp. %d' % hf2['no'], ident='finale')
fin['prereq'] = (hf1['ident'], hf2['ident'])

print('=' * 76)
print('Ausgangslage: %d Spiele, Nummern %d-%d' % (len(matches), min(m['no'] for m in matches), max(m['no'] for m in matches)))
for m in sorted(matches, key=lambda x: (x['start'], acs[x['ac']]['sort'])):
    print('  %2d  %s  %-9s Halle %d' % (m['no'], hm(m['start']), acs[m['ac']]['name'], m['venue']))

# =========================================================================
# Einzellauf: D-Jugend hat ein Team mehr bekommen -> 10 statt 4 Spiele
# =========================================================================
print()
print('=' * 76)
print('Einzellauf: D-Jugend bekommt ein 5. Team -> 10 Gruppenspiele statt 4')
print('=' * 76)

frozen = [m for m in matches if m['ac'] != 2]
frozen_before = {m['ident']: (m['start'], m['venue']) for m in frozen}

state = seed_state(frozen, acs)

teams5 = [200, 201, 202, 203, 204]
pairs = [(teams5[i], teams5[j]) for i in range(5) for j in range(i + 1, 5)]

ac = acs[2]
dur_s = ac['dur'] * 60
placed = []
for (h, a) in pairs:
    best = None
    for v in ac['halls']:
        vb = state['venue_busy'].get(v, [])
        tb = state['team_busy'].get(h, []) + state['team_busy'].get(a, [])
        start = earliest_fit(WIN[0], WIN[1], dur_s, vb, tb, ac['chg'], ac['rest'])
        if start is not None and (best is None or start < best[0]):
            best = (start, v)
    if best is None:
        placed.append(None)
        continue
    start, v = best
    state['venue_busy'].setdefault(v, []).append((start, start + dur_s, ac['chg']))
    for t_ in (h, a):
        state['team_busy'].setdefault(t_, []).append((start, start + dur_s))
    placed.append({'start': start, 'venue': v, 'teams': [h, a]})

check('alle 10 Spiele der D-Jugend platziert', all(p is not None for p in placed),
      '%d offen' % placed.count(None))

# neue Spielliste: eingefrorene + neu geplante (provisorische Nummern oben drauf)
new_matches = [dict(m) for m in frozen]
nxt = max(m['no'] for m in matches)
for p in placed:
    if p is None:
        continue
    nxt += 1
    new_matches.append({'no': nxt, 'ac': 2, 'venue': p['venue'], 'teams': p['teams'],
                        'start': p['start'], 'end': p['start'] + dur_s,
                        'home_source': '', 'away_source': '',
                        'home_placeholder': '', 'away_placeholder': '', 'ident': 'neu%d' % nxt})

# --- 1. keine Doppelbelegung ---------------------------------------------
bad = []
for v in {m['venue'] for m in new_matches}:
    ivs = sorted([(m['start'], m['end'], m['ac']) for m in new_matches if m['venue'] == v])
    for i in range(len(ivs) - 1):
        if ivs[i + 1][0] < ivs[i][1]:
            bad.append((v, hm(ivs[i][0]), hm(ivs[i + 1][0])))
check('keine Halle doppelt belegt', not bad, str(bad[:3]))

# --- 2. Umstellungspause zwischen zwei Spielen derselben Halle ------------
bad = []
for v in {m['venue'] for m in new_matches}:
    ivs = sorted([(m['start'], m['end'], m['ac']) for m in new_matches if m['venue'] == v])
    for i in range(len(ivs) - 1):
        gap = (ivs[i + 1][0] - ivs[i][1]) // 60
        need = max(acs[ivs[i][2]]['chg'], acs[ivs[i + 1][2]]['chg'])
        if gap < need:
            bad.append((v, hm(ivs[i][1]), gap, need))
check('Umstellungspause eingehalten (laengere der beiden Altersklassen)', not bad, str(bad[:3]))

# --- 3. Mindestpause je Team ---------------------------------------------
bad = []
per_team = {}
for m in new_matches:
    for t_ in m['teams']:
        per_team.setdefault(t_, []).append((m['start'], m['end'], m['ac']))
for t_, ivs in per_team.items():
    ivs.sort()
    for i in range(len(ivs) - 1):
        gap = (ivs[i + 1][0] - ivs[i][1]) // 60
        if gap < acs[ivs[i][2]]['rest']:
            bad.append((t_, gap, acs[ivs[i][2]]['rest']))
pre = [b for b in bad if b[0] < 200]
new = [b for b in bad if b[0] >= 200]
check('Ausgangslage ist selbst sauber (sonst taugt die Pausenpruefung nichts)', not pre, str(pre[:3]))
check('Mindestpause der neu geplanten Altersklasse eingehalten', not new, str(new[:3]))

# --- 4. die anderen Altersklassen haben sich nicht bewegt -----------------
moved = [(m['ident'], frozen_before[m['ident']], (m['start'], m['venue']))
         for m in new_matches if m['ident'] in frozen_before
         and (m['start'], m['venue']) != frozen_before[m['ident']]]
check('kein Spiel der anderen Altersklassen verschoben', not moved, str(moved[:3]))

# =========================================================================
# Neunummerierung
# =========================================================================
print()
print('=' * 76)
print('Nach renumber()')
print('=' * 76)

# Wer war vor dem Umnummerieren Vorgaenger des Finales?
ident_by_no = {m['no']: m['ident'] for m in new_matches}
fin_before = next(m for m in new_matches if m['ident'] == 'finale')
prereq_idents = (ident_by_no[int(re.match(r'match:(\d+):', fin_before['home_source']).group(1))],
                 ident_by_no[int(re.match(r'match:(\d+):', fin_before['away_source']).group(1))])

ordered = renumber(new_matches, acs)

for m in ordered:
    ref = ''
    if m['home_source']:
        ref = '   %s / %s' % (m['home_placeholder'], m['away_placeholder'])
    print('  %2d  %s  %-9s Halle %d%s' % (m['no'], hm(m['start']), acs[m['ac']]['name'], m['venue'], ref))

nums = [m['no'] for m in ordered]
check('Nummern 1..N lueckenlos und eindeutig', nums == list(range(1, len(ordered) + 1)))
check('Nummern laufen chronologisch', all(ordered[i]['start'] <= ordered[i + 1]['start'] for i in range(len(ordered) - 1)))

bad = []
for a in ordered:
    for b in ordered:
        if a['start'] == b['start'] and acs[a['ac']]['sort'] < acs[b['ac']]['sort'] and a['no'] > b['no']:
            bad.append((a['ac'], b['ac']))
check('bei gleicher Zeit zuerst die kleinere Anzeigereihenfolge', not bad, str(bad[:3]))

# Verweis-Integritaet: zeigt das Finale noch auf dieselben Spiele?
ident_by_no2 = {m['no']: m['ident'] for m in ordered}
fin_after = next(m for m in ordered if m['ident'] == 'finale')
after = (ident_by_no2[int(re.match(r'match:(\d+):', fin_after['home_source']).group(1))],
         ident_by_no2[int(re.match(r'match:(\d+):', fin_after['away_source']).group(1))])
check('das Finale verweist nach dem Umnummerieren auf dieselben Halbfinals',
      after == prereq_idents, '%s statt %s' % (after, prereq_idents))

check('Platzhaltertext passt zur Quelle',
      fin_after['home_placeholder'] == 'Sieger Sp. %s' % re.match(r'match:(\d+):', fin_after['home_source']).group(1),
      fin_after['home_placeholder'] + ' / ' + fin_after['home_source'])

hf_nos = {m['no'] for m in ordered if m['ident'] in prereq_idents}
check('Vorgaenger haben kleinere Nummern als das Finale',
      all(n < fin_after['no'] for n in hf_nos), str(sorted(hf_nos)) + ' vs ' + str(fin_after['no']))

# unbekannte Referenz bleibt unangetastet
probe = [{'no': 1, 'ac': 1, 'start': ts('09:00'), 'end': ts('09:30'), 'venue': 1, 'teams': [],
          'home_source': 'match:999:winner', 'away_source': 'group:5:1',
          'home_placeholder': 'Sieger Sp. 999', 'away_placeholder': 'Sieger Gruppe A', 'ident': 'x'}]
renumber(probe, acs)
check('unbekannte Spielnummer wird nicht verbogen', probe[0]['home_source'] == 'match:999:winner')
check('group:-Verweis bleibt unangetastet', probe[0]['away_source'] == 'group:5:1')

# Alt-Platzhalter ohne maschinenlesbare Quelle wird mitgezogen ...
legacy = [
    {'no': 5,  'ac': 1, 'start': ts('09:00'), 'end': ts('09:30'), 'venue': 1, 'teams': [],
     'home_source': '', 'away_source': '', 'home_placeholder': '', 'away_placeholder': '', 'ident': 'a'},
    {'no': 51, 'ac': 1, 'start': ts('10:00'), 'end': ts('10:30'), 'venue': 1, 'teams': [],
     'home_source': '', 'away_source': '', 'home_placeholder': '', 'away_placeholder': '', 'ident': 'b'},
    {'no': 60, 'ac': 1, 'start': ts('11:00'), 'end': ts('11:30'), 'venue': 1, 'teams': [],
     'home_source': '', 'away_source': '',
     'home_placeholder': 'Sieger Sp. 5', 'away_placeholder': 'Sieger Sp. 51', 'ident': 'c'},
]
renumber(legacy, acs)
c = next(m for m in legacy if m['ident'] == 'c')
check('Alt-Platzhalter ohne Quelle wird umgeschrieben', c['home_placeholder'] == 'Sieger Sp. 1',
      c['home_placeholder'])
check('"Sp. 5" verbiegt nicht die 51 gleich mit', c['away_placeholder'] == 'Sieger Sp. 2',
      c['away_placeholder'])

print()
print('=' * 76)
print('ALLE PRUEFUNGEN BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fails else 0)
