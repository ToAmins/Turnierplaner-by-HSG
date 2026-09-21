"""Randfaelle der Schiri-Zuteilung."""
import sys
import os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from sim_referees import auto_assign, units_for, available, secs

D = '2026-01-10'
fails = []


def check(label, ok, detail=''):
    print(('  OK   ' if ok else '  FEHL ') + label + (('  -> ' + detail) if detail and not ok else ''))
    if not ok:
        fails.append(label)


def job(no, ac, start, dur, venue, teams):
    return {'number': no, 'ac_id': ac, 'date': D, 'start': secs(start),
            'end': secs(start) + dur * 60, 'venue_id': venue, 'teams': teams}


print('A) Gespann verlangt, aber nur Einzelschiris freigegeben')
acs = {1: {'name': 'A-Jugend', 'need': 2}}
r = auto_assign([job(1, 1, '09:00', 30, 1, [10, 11])], acs, [1, 2],
                {}, {1: [1], 2: [1]}, {}, 0)
check('kein Spiel besetzt', r['assigned'] == 0)
check('Meldung nennt das fehlende Gespann',
      any('nicht besetzt' in w for w in r['warnings']), str(r['warnings']))
print('       ' + (r['warnings'][0] if r['warnings'] else '-'))

print()
print('B) Niemand fuer die Altersklasse freigegeben')
r = auto_assign([job(1, 1, '09:00', 30, 1, [10, 11])], {1: {'name': 'F-Jugend', 'need': 1}},
                [1, 2], {}, {1: [9], 2: [9]}, {}, 0)
check('kein Spiel besetzt', r['assigned'] == 0)
check('Meldung vorhanden', bool(r['warnings']))
print('       ' + (r['warnings'][0] if r['warnings'] else '-'))

print()
print('C) Spiel liegt nur teilweise im Verfuegbarkeitsfenster')
av = {1: [{'date': D, 'from': '09:00', 'to': '09:20'}]}
check('Spiel 09:00-09:30 wird abgelehnt', not available(1, D, secs('09:00'), secs('09:30'), av))
check('Spiel 09:00-09:20 wird angenommen', available(1, D, secs('09:00'), secs('09:20'), av))
check('Tag ohne Eintrag = frei', not available(1, '2026-01-11', secs('09:00'), secs('09:20'), av))
check('gar kein Eintrag = ganztaegig', available(2, D, secs('09:00'), secs('23:00'), {}))

print()
print('D) Knappste Altersklasse zuerst - gleiche Anwurfzeit, geteilte Schiris')
# AC 1 darf nur Gespann 1 pfeifen, AC 2 darf Gespann 1 und 2.
# Ohne Knappheits-Sortierung wuerde das niedriger nummerierte Spiel (AC 2)
# Gespann 1 nehmen und AC 1 bliebe unbesetzt.
acs = {1: {'name': 'Knapp', 'need': 2}, 2: {'name': 'Reichlich', 'need': 2}}
crews = {1: [1, 2], 2: [3, 4]}
elig = {1: [1, 2], 2: [1, 2], 3: [2], 4: [2]}
r = auto_assign([job(1, 2, '09:00', 30, 1, [20, 21]), job(2, 1, '09:00', 30, 2, [10, 11])],
                acs, [1, 2, 3, 4], crews, elig, {}, 0)
check('beide Spiele besetzt', r['assigned'] == 2, str(r['warnings']))
check('die knappe Altersklasse bekommt ihr einziges Gespann',
      r['result'].get(2) == [1, 2], str(r['result']))

print()
print('E) Pausenwunsch ist ein Wunsch - es wird trotzdem besetzt')
acs = {1: {'name': 'A-Jugend', 'need': 1}}
r = auto_assign([job(1, 1, '09:00', 30, 1, [10, 11]), job(2, 1, '09:35', 30, 1, [12, 13])],
                acs, [1], {}, {1: [1]}, {}, 30)
check('beide Spiele besetzt trotz 5 min Pause', r['assigned'] == 2)
check('der Verstoss steht im Bericht', any('Pause' in w for w in r['warnings']))
print('       ' + (r['warnings'][0] if r['warnings'] else '-'))

print()
print('F) Zwei Altersklassen zur selben Zeit - kein Doppeleinsatz')
acs = {1: {'name': 'A', 'need': 1}, 2: {'name': 'B', 'need': 1}}
r = auto_assign([job(1, 1, '09:00', 30, 1, [10, 11]), job(2, 2, '09:00', 30, 2, [20, 21])],
                acs, [1, 2], {}, {1: [1, 2], 2: [1, 2]}, {}, 0)
check('beide besetzt', r['assigned'] == 2)
check('zwei verschiedene Personen', r['result'][1] != r['result'][2], str(r['result']))

print()
print('G) Nur eine Person, zwei parallele Spiele -> eines bleibt offen und wird gemeldet')
r = auto_assign([job(1, 1, '09:00', 30, 1, [10, 11]), job(2, 2, '09:00', 30, 2, [20, 21])],
                acs, [1], {}, {1: [1, 2]}, {}, 0)
check('genau ein Spiel besetzt', r['assigned'] == 1)
check('das offene Spiel wird gemeldet', r['unassigned'] == 1 and bool(r['warnings']))
print('       ' + (r['warnings'][0] if r['warnings'] else '-'))

print()
print('H) Gespann wird nie aufgeteilt, auch wenn nur einer freigegeben ist')
u = units_for(1, 2, [1, 2, 3, 4], {1: [1, 2], 2: [3, 4]}, {1: [1], 2: [], 3: [1], 4: [1]})
check('Gespann mit nur einem Freigegebenen faellt raus', u == [[3, 4]], str(u))

print()
print('=' * 62)
print('ALLE RANDFAELLE BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fails else 0)
