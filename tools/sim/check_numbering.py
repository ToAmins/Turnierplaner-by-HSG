# -*- coding: utf-8 -*-
"""Vergleicht die alte (rundenweise) mit der neuen (chronologischen) Nummerierung.

Nachgebildet ist das Turnier aus dem Screenshot: Mixed Senioren spielt am
04.09. abends, die Jugendklassen am 05.09. Die alte Nummerierung sprang damit
zwischen den Tagen hin und her (1, 20, 39 an Tag 1).
"""
import datetime

def ts(d, t):
    return int(datetime.datetime.strptime(d + ' ' + t, '%Y-%m-%d %H:%M').timestamp())


# ac_id: (Name, Anzeigereihenfolge, Tag, Startzeit, Takt, Runden, Spiele je Runde)
ACS = {
    1: ('Mixed Senioren',   0, '2026-09-04', '17:00', 75, 3, 1),
    2: ('D-Jugend m',       1, '2026-09-05', '10:00', 25, 5, 2),
    3: ('E-Jugend w',       2, '2026-09-05', '10:00', 25, 5, 2),
    4: ('F-Jugend',         3, '2026-09-05', '13:00', 20, 4, 2),
}

jobs = []
for ac_id, (name, sort, day, start, tick, rounds, per) in ACS.items():
    for rnd in range(rounds):
        for k in range(per):
            jobs.append({
                'key': '%d-%d-%d' % (ac_id, rnd, k),
                'ac_id': ac_id, 'ac_sort': sort, 'ac_name': name,
                'round': rnd + 1, 'seq': rnd * per + k,
                'start': ts(day, start) + rnd * tick * 60,
                'day': day,
            })

# --- alt: rundenweise durchnummerieren, bevor geplant wird ---------------
old = sorted(jobs, key=lambda j: (j['round'], j['ac_sort'], j['ac_id'], j['seq']))
old_no = {j['key']: i + 1 for i, j in enumerate(old)}

# --- neu: number_jobs() - nach der Platzierung, nach der Uhr -------------
new = sorted(jobs, key=lambda j: (j['start'], j['ac_sort'], j['ac_id'], j['seq']))
new_no = {j['key']: i + 1 for i, j in enumerate(new)}

chrono = sorted(jobs, key=lambda j: (j['start'], j['ac_sort'], j['ac_id'], j['seq']))

print('=' * 72)
print('%-4s %-4s  %-10s %-6s %-16s' % ('alt', 'neu', 'Tag', 'Zeit', 'Altersklasse'))
print('=' * 72)
for j in chrono:
    print('%-4d %-4d  %-10s %-6s %-16s' % (
        old_no[j['key']], new_no[j['key']], j['day'][8:] + '.' + j['day'][5:7] + '.',
        datetime.datetime.fromtimestamp(j['start']).strftime('%H:%M'), j['ac_name']))

fails = []


def check(label, ok, detail=''):
    print(('  OK   ' if ok else '  FEHL ') + label + (('  -> ' + detail) if detail and not ok else ''))
    if not ok:
        fails.append(label)


print()
seq_new = [new_no[j['key']] for j in chrono]
seq_old = [old_no[j['key']] for j in chrono]
check('neu: Nummern laufen chronologisch durch', seq_new == sorted(seq_new))
check('alt: sie taten es nicht (Symptom reproduziert)', seq_old != sorted(seq_old),
      'alte Reihenfolge war bereits chronologisch')

# gleiche Anwurfzeit -> kleinere Anzeigereihenfolge zuerst
bad = []
for a in jobs:
    for b in jobs:
        if a['start'] == b['start'] and a['ac_sort'] < b['ac_sort'] and new_no[a['key']] > new_no[b['key']]:
            bad.append((a['ac_name'], b['ac_name']))
check('bei gleicher Zeit zuerst die Altersklasse mit kleinerer Anzeigereihenfolge',
      not bad, str(bad[:3]))

check('keine Luecken, keine Doppelvergabe',
      sorted(new_no.values()) == list(range(1, len(jobs) + 1)))

# Platzierungskette: gleiche Zeit, ein Feld -> seq entscheidet
chain = [
    {'key': 'p7', 'ac_id': 9, 'ac_sort': 5, 'seq': 0, 'start': ts('2026-09-05', '16:00')},
    {'key': 'p5', 'ac_id': 9, 'ac_sort': 5, 'seq': 1, 'start': ts('2026-09-05', '16:00')},
    {'key': 'p3', 'ac_id': 9, 'ac_sort': 5, 'seq': 2, 'start': ts('2026-09-05', '16:00')},
    {'key': 'fi', 'ac_id': 9, 'ac_sort': 5, 'seq': 3, 'start': ts('2026-09-05', '16:00')},
]
cn = {j['key']: i + 1 for i, j in enumerate(
    sorted(chain, key=lambda j: (j['start'], j['ac_sort'], j['ac_id'], j['seq'])))}
check('zeitgleiche Platzierungsspiele behalten ihre Reihenfolge (P7<P5<P3<Finale)',
      cn['p7'] < cn['p5'] < cn['p3'] < cn['fi'], str(cn))

# Vorgaenger (KO): endet vor dem Anwurf des Folgespiels -> kleinere Nummer
pre = [
    {'key': 'hf1', 'ac_id': 9, 'ac_sort': 5, 'seq': 0, 'start': ts('2026-09-05', '15:00')},
    {'key': 'hf2', 'ac_id': 9, 'ac_sort': 5, 'seq': 1, 'start': ts('2026-09-05', '15:00')},
    {'key': 'fin', 'ac_id': 9, 'ac_sort': 5, 'seq': 2, 'start': ts('2026-09-05', '16:00')},
]
pn = {j['key']: i + 1 for i, j in enumerate(
    sorted(pre, key=lambda j: (j['start'], j['ac_sort'], j['ac_id'], j['seq'])))}
check('"Sieger Sp. N" verweist immer auf eine kleinere Nummer',
      pn['hf1'] < pn['fin'] and pn['hf2'] < pn['fin'], str(pn))

print()
print('=' * 72)
print('ALLE PRUEFUNGEN BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fails else 0)
