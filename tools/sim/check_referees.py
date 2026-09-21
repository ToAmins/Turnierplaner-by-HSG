"""Prueft die Schiri-Zuteilung an einem Turnier im Zuschnitt des Testturniers."""
import sys
import os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_referees import auto_assign, secs, hm

DATE = '2026-01-10'

acs = {
    1: {'name': 'A-Jugend',        'need': 2, 'dur': 30, 'halls': [1],    'teams': 6},
    2: {'name': 'C-Jugend',        'need': 2, 'dur': 26, 'halls': [1, 2], 'teams': 6},
    3: {'name': 'E-Jugend',        'need': 1, 'dur': 20, 'halls': [2, 3], 'teams': 6},
    4: {'name': 'F-Jugend',        'need': 1, 'dur': 14, 'halls': [3],    'teams': 6},
    5: {'name': 'Mixed (ohne SR)', 'need': 0, 'dur': 20, 'halls': [3],    'teams': 4},
}

names, eligible, crew_members = {}, {}, {}
rid = 0


def add(last, acl, crew=None):
    global rid
    rid += 1
    names[rid] = last
    eligible[rid] = acl
    if crew is not None:
        crew_members.setdefault(crew, []).append(rid)
    return rid


add('Albers',  [1, 2],    crew=1); add('Bruns',   [1, 2],    crew=1)
add('Clasen',  [1, 2, 3], crew=2); add('Deters',  [1, 2, 3], crew=2)
add('Evers',   [2, 3],    crew=3); add('Fricke',  [2, 3],    crew=3)
add('Gerdes',  [1],       crew=4); add('Harms',   [1],       crew=4)   # nur A-Jugend: knappste Ressource
add('Imhoff',  [3, 4])
add('Janssen', [3, 4])
add('Kruse',   [4])
referees = list(names)

# Kruse erst ab 12:00; Evers/Fricke nur bis 13:30.
avail = {
    11: [{'date': DATE, 'from': '12:00', 'to': None}],
    5:  [{'date': DATE, 'from': None,    'to': '13:30'}],
    6:  [{'date': DATE, 'from': None,    'to': '13:30'}],
}

# --- Spielplan: rundenweise, alle Altersklassen parallel durch den Tag ----
jobs, no = [], 0
clock = {v: secs('09:00') for v in (1, 2, 3)}
queues = {}
for ac_id, ac in acs.items():
    t = list(range(ac_id * 100, ac_id * 100 + ac['teams']))
    queues[ac_id] = [(t[i], t[j]) for i in range(len(t)) for j in range(i + 1, len(t))]

while any(queues.values()):
    for ac_id, ac in acs.items():
        if not queues[ac_id]:
            continue
        # eine Runde je Halle der Altersklasse
        for venue in ac['halls']:
            if not queues[ac_id]:
                break
            h, a = queues[ac_id].pop(0)
            no += 1
            start = clock[venue]
            clock[venue] = start + (ac['dur'] + 10) * 60
            jobs.append({'number': no, 'ac_id': ac_id, 'date': DATE, 'start': start,
                         'end': start + ac['dur'] * 60, 'venue_id': venue, 'teams': [h, a]})

# Wie in PHP: Altersklassen ohne Schiri-Bedarf gehen gar nicht erst in die Liste.
plan = [j for j in jobs if acs[j['ac_id']]['need'] > 0]

REST = 20
r = auto_assign(plan, acs, names, crew_members, eligible, avail, REST)
job_by_no = {j['number']: j for j in jobs}

last = max(j['end'] for j in jobs)
print('=' * 74)
print('Turniertag 09:00 - %s   |   %d Spiele, davon %d mit Schiri-Bedarf'
      % (hm(last), len(jobs), len(plan)))
print('besetzt: %d   offen: %d' % (r['assigned'], r['unassigned']))
print('=' * 74)

fails = []


def check(label, ok, detail=''):
    print(('  OK   ' if ok else '  FEHL ') + label + (('  -> ' + detail) if detail and not ok else ''))
    if not ok:
        fails.append(label)


clash = []
for rid_, ivs in r['state']['busy'][DATE].items():
    s = sorted(ivs)
    for i in range(len(s) - 1):
        if s[i + 1][0] < s[i][1]:
            clash.append((names[rid_], hm(s[i][0]), hm(s[i + 1][0])))
check('kein Schiri parallel eingeteilt', not clash, str(clash[:3]))

bad = [(names[rid_], acs[job_by_no[n]['ac_id']]['name'])
       for n, u in r['result'].items() for rid_ in u
       if job_by_no[n]['ac_id'] not in eligible[rid_]]
check('nur freigegebene Altersklassen', not bad, str(bad[:3]))

bad = []
for n, u in r['result'].items():
    j = job_by_no[n]
    for rid_ in u:
        for w in avail.get(rid_, []):
            fr = secs(w['from']) or 0
            to = secs(w['to']) if w['to'] else 24 * 3600
            if not (j['start'] >= fr and j['end'] <= to):
                bad.append((names[rid_], n, hm(j['start'])))
check('niemand ausserhalb seines Zeitfensters', not bad, str(bad[:3]))

bad = []
for n, u in r['result'].items():
    need = acs[job_by_no[n]['ac_id']]['need']
    if need != len(u):
        bad.append((n, 'Groesse', need, len(u)))
    if need == 2 and not any(set(u) <= set(m) for m in crew_members.values()):
        bad.append((n, 'kein festes Gespann', u))
check('Gespanne bleiben zusammen, Einzel bleibt einzeln', not bad, str(bad[:3]))

check('Altersklasse ohne Schiri-Bedarf erzeugt keine Fehlmeldung',
      not any('Mixed' in w for w in r['warnings']))

viol = []
for rid_, ivs in r['state']['busy'][DATE].items():
    s = sorted(ivs)
    for i in range(len(s) - 1):
        gap = (s[i + 1][0] - s[i][1]) // 60
        if gap < REST:
            viol.append((names[rid_], gap))
reported = len([w for w in r['warnings'] if 'Pause' in w])
check('jeder Pausen-Verstoss steht im Bericht (%d Verstoesse / %d Meldungen)'
      % (len(viol), reported), reported >= len(viol))

check('kein Spiel unbesetzt', r['unassigned'] == 0, str(r['warnings'][-1:]))

print()
print('  Einsaetze je Schiri:')
by_load = sorted(r['state']['load'].items(), key=lambda x: -x[1])
for k, v in by_load:
    win = avail.get(k)
    w = '  [%s-%s]' % (win[0]['from'] or '09:00', win[0]['to'] or 'Ende') if win else ''
    print('    %-9s %2d   (%s)%s' % (names[k], v,
          ', '.join(acs[a]['name'] for a in eligible[k]), w))

full = [v for k, v in by_load if k not in avail]
check('Auslastung der ganztaegig Verfuegbaren ausgeglichen (Spanne %d)'
      % (max(full) - min(full)), max(full) - min(full) <= 3)

worst = max(max(tc.values()) for tc in r['state']['team'].values())
avg = sum(r['state']['load'].values()) / len(r['state']['load'])
print()
print('  Haeufigste Team/Schiri-Paarung: %dx (bei im Schnitt %.1f Einsaetzen)' % (worst, avg))
check('kein Team haengt an einem Schiri fest', worst <= 5, 'worst=%d' % worst)

print('  Hallen je Schiri:')
for rid_, hc in sorted(r['state']['hall'].items()):
    print('    %-9s %s' % (names[rid_], dict(sorted(hc.items()))))

if r['warnings']:
    print()
    print('  Bericht (%d Zeilen):' % len(r['warnings']))
    for w in r['warnings'][:6]:
        print('    - ' + w)
    if len(r['warnings']) > 6:
        print('    ... %d weitere' % (len(r['warnings']) - 6))

print()
print('=' * 74)
print('ALLE PRUEFUNGEN BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fails else 0)
