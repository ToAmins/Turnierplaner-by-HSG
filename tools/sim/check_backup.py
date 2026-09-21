# -*- coding: utf-8 -*-
"""Spiegel von HT_Backup::export()/import() gegen eine simulierte Datenbank."""

FORMAT = 1

PLAN = {
    'ht_venues':                    (('tournament_id', None),               {'tournament_id': 'ht_tournaments'},                                     ['tournament_id']),
    'ht_age_categories':            (('tournament_id', None),               {'tournament_id': 'ht_tournaments'},                                     ['tournament_id']),
    'ht_teams':                     (('tournament_id', None),               {'tournament_id': 'ht_tournaments', 'age_category_id': 'ht_age_categories'}, ['tournament_id', 'age_category_id']),
    'ht_groups':                    (('tournament_id', None),               {'tournament_id': 'ht_tournaments', 'age_category_id': 'ht_age_categories'}, ['tournament_id', 'age_category_id']),
    'ht_group_teams':               (('group_id', 'ht_groups'),             {'group_id': 'ht_groups', 'team_id': 'ht_teams'},                        ['group_id', 'team_id']),
    'ht_age_category_venues':       (('age_category_id', 'ht_age_categories'), {'age_category_id': 'ht_age_categories', 'venue_id': 'ht_venues'},    ['age_category_id', 'venue_id']),
    'ht_age_category_phase_venues': (('age_category_id', 'ht_age_categories'), {'age_category_id': 'ht_age_categories', 'venue_id': 'ht_venues'},    ['age_category_id', 'venue_id']),
    'ht_referee_crews':             (('tournament_id', None),               {'tournament_id': 'ht_tournaments'},                                     ['tournament_id']),
    'ht_referees':                  (('tournament_id', None),               {'tournament_id': 'ht_tournaments', 'crew_id': 'ht_referee_crews'},      ['tournament_id']),
    'ht_referee_age_categories':    (('referee_id', 'ht_referees'),         {'referee_id': 'ht_referees', 'age_category_id': 'ht_age_categories'},   ['referee_id', 'age_category_id']),
    'ht_referee_availability':      (('referee_id', 'ht_referees'),         {'referee_id': 'ht_referees'},                                           ['referee_id']),
    'ht_matches':                   (('tournament_id', None),               {'tournament_id': 'ht_tournaments', 'age_category_id': 'ht_age_categories',
                                                                             'group_id': 'ht_groups', 'home_team_id': 'ht_teams', 'away_team_id': 'ht_teams',
                                                                             'venue_id': 'ht_venues', 'referee_1_id': 'ht_referees', 'referee_2_id': 'ht_referees'},
                                     ['tournament_id', 'age_category_id']),
}

# Spaltenlisten der installierten Version (fuer den "Datei ist neuer"-Fall).
COLUMNS = {t: None for t in PLAN}
COLUMNS['ht_tournaments'] = None


class DB:
    def __init__(self):
        self.t = {}
        self.next = {}

    def insert(self, table, row):
        self.next[table] = self.next.get(table, 0) + 1
        rid = self.next[table]
        known = COLUMNS.get(table)
        row = {k: v for k, v in row.items() if known is None or k in known}
        if not row:
            return 0
        row = dict(row, id=rid)
        self.t.setdefault(table, []).append(row)
        return rid

    def rows(self, table, col=None, val=None, inset=None):
        out = self.t.get(table, [])
        if col is not None and inset is not None:
            return [r for r in out if r.get(col) in inset]
        if col is not None:
            return [r for r in out if r.get(col) == val]
        return list(out)


def export(db, tid):
    t = next((r for r in db.rows('ht_tournaments') if r['id'] == tid), None)
    if not t:
        return None
    tables = {'ht_tournaments': [dict(t)]}
    ids = {'ht_tournaments': [tid]}
    for table, (scope, _fk, _req) in PLAN.items():
        col, src = scope
        if src is None:
            rows = db.rows(table, col, tid)
        else:
            rows = db.rows(table, col, inset=set(ids.get(src, [])))
        tables[table] = [dict(r) for r in rows]
        ids[table] = [r['id'] for r in rows]
    return {'format': FORMAT, 'plugin': '1.11.0', 'name': t['name'], 'tables': tables}


def remap(value, m):
    old = int(value or 0)
    if old <= 0:
        return None
    return m.get(old)


def remap_source(src, groups):
    if not src or not src.startswith('group:'):
        return src
    p = src.split(':')
    if len(p) != 3:
        return src
    new = remap(p[1], groups)
    return '' if new is None else 'group:%d:%d' % (new, int(p[2]))


def do_import(db, data, new_name=''):
    if data.get('format') != FORMAT:
        return {'error': 'format'}
    tables = data.get('tables', {})
    t = (tables.get('ht_tournaments') or [None])[0]
    if not isinstance(t, dict):
        return {'error': 'kein Turnier'}

    old_tid = t['id']
    row = {k: v for k, v in t.items() if k != 'id'}
    row['name'] = new_name or (row.get('name', 'Turnier') + ' (Sicherung)')
    new_tid = db.insert('ht_tournaments', row)

    m = {'ht_tournaments': {old_tid: new_tid}}
    counts = {'ht_tournaments': 1}
    skipped = 0

    for table, (_scope, fk, req) in PLAN.items():
        for r in tables.get(table, []):
            old = r.get('id', 0)
            r = {k: v for k, v in r.items() if k != 'id'}
            drop = False
            for col, src in fk.items():
                if col not in r:
                    continue
                r[col] = remap(r[col], m.get(src, {}))
                if r[col] is None and col in req:
                    drop = True
            if drop:
                skipped += 1
                continue
            if table == 'ht_matches':
                for c in ('home_source', 'away_source'):
                    if c in r:
                        r[c] = remap_source(r[c], m.get('ht_groups', {}))
            new = db.insert(table, r)
            if new:
                m.setdefault(table, {})[old] = new
                counts[table] = counts.get(table, 0) + 1
            else:
                skipped += 1
    return {'tournament_id': new_tid, 'counts': counts, 'skipped': skipped, 'map': m}


# =========================================================================
# Ein Turnier bauen
# =========================================================================
db = DB()
tid = db.insert('ht_tournaments', {'name': 'Testturnier', 'date_start': '2026-09-04', 'changeover_duration': 10})
# ein zweites Turnier daneben - nichts davon darf in der Kopie auftauchen
other = db.insert('ht_tournaments', {'name': 'Fremdes Turnier'})
ov = db.insert('ht_venues', {'tournament_id': other, 'name': 'Fremde Halle'})
oac = db.insert('ht_age_categories', {'tournament_id': other, 'name': 'Fremde AK'})

v1 = db.insert('ht_venues', {'tournament_id': tid, 'name': 'Kreissporthalle', 'sort_order': 0})
v2 = db.insert('ht_venues', {'tournament_id': tid, 'name': 'Fritz Husemann', 'sort_order': 1})

ac1 = db.insert('ht_age_categories', {'tournament_id': tid, 'name': 'D-Jugend m', 'referee_count': 2, 'has_seventh_place': 1})
ac2 = db.insert('ht_age_categories', {'tournament_id': tid, 'name': 'F-Jugend', 'referee_count': 1})

for ac in (ac1, ac2):
    db.insert('ht_age_category_venues', {'age_category_id': ac, 'venue_id': v1})
db.insert('ht_age_category_phase_venues', {'age_category_id': ac1, 'phase_key': 'final', 'venue_id': v2})

teams = {}
for ac in (ac1, ac2):
    teams[ac] = [db.insert('ht_teams', {'tournament_id': tid, 'age_category_id': ac,
                                        'name': 'Team %d-%d' % (ac, i), 'logo_id': 4711 + i}) for i in range(4)]

groups = {ac: db.insert('ht_groups', {'tournament_id': tid, 'age_category_id': ac, 'name': 'Gruppe A'}) for ac in (ac1, ac2)}
for ac, g in groups.items():
    for t_ in teams[ac]:
        db.insert('ht_group_teams', {'group_id': g, 'team_id': t_})

c1 = db.insert('ht_referee_crews', {'tournament_id': tid, 'name': 'Albers / Bruns'})
r1 = db.insert('ht_referees', {'tournament_id': tid, 'crew_id': c1, 'first_name': 'Ann', 'last_name': 'Albers', 'name': 'Ann Albers'})
r2 = db.insert('ht_referees', {'tournament_id': tid, 'crew_id': c1, 'first_name': 'Ben', 'last_name': 'Bruns', 'name': 'Ben Bruns'})
r3 = db.insert('ht_referees', {'tournament_id': tid, 'crew_id': None, 'first_name': 'Cem', 'last_name': 'Clasen', 'name': 'Cem Clasen'})
for r in (r1, r2):
    db.insert('ht_referee_age_categories', {'referee_id': r, 'age_category_id': ac1})
db.insert('ht_referee_age_categories', {'referee_id': r3, 'age_category_id': ac2})
db.insert('ht_referee_availability', {'referee_id': r3, 'avail_date': '2026-09-05', 'time_from': '12:00', 'time_to': None})

no = 0
for ac in (ac1, ac2):
    for i in range(3):
        no += 1
        db.insert('ht_matches', {'tournament_id': tid, 'age_category_id': ac, 'group_id': groups[ac],
                                 'phase': 'group', 'round': i + 1, 'match_number': no,
                                 'home_team_id': teams[ac][i % 4], 'away_team_id': teams[ac][(i + 1) % 4],
                                 'venue_id': v1, 'scheduled_date': '2026-09-05', 'scheduled_time': '10:%02d' % (i * 25),
                                 'home_source': '', 'away_source': '',
                                 'referee_1_id': r1 if ac == ac1 else r3, 'referee_2_id': r2 if ac == ac1 else None,
                                 'home_score': 10 + i, 'away_score': 8, 'status': 'finished'})
# Endspiel mit Gruppen- und Spielverweis
no += 1
final_no = no
db.insert('ht_matches', {'tournament_id': tid, 'age_category_id': ac1, 'group_id': None,
                         'phase': 'final', 'round': 90, 'match_number': no, 'match_label': 'Finale',
                         'home_team_id': None, 'away_team_id': None, 'venue_id': v2,
                         'home_placeholder': 'Sieger Gruppe A', 'away_placeholder': 'Zweiter Gruppe A',
                         'home_source': 'group:%d:1' % groups[ac1], 'away_source': 'group:%d:2' % groups[ac1],
                         'scheduled_date': '2026-09-05', 'scheduled_time': '15:00', 'status': 'scheduled'})
no += 1
db.insert('ht_matches', {'tournament_id': tid, 'age_category_id': ac1, 'group_id': None,
                         'phase': '3rd_place', 'round': 90, 'match_number': no, 'match_label': 'Spiel um Platz 3',
                         'home_source': 'match:%d:loser' % final_no, 'away_source': 'match:%d:loser' % (final_no - 1),
                         'home_placeholder': 'Verlierer Sp. %d' % final_no, 'away_placeholder': 'Verlierer Sp. %d' % (final_no - 1),
                         'venue_id': v1, 'scheduled_date': '2026-09-05', 'scheduled_time': '14:30', 'status': 'scheduled'})

before = {t: len(db.rows(t)) for t in ['ht_venues', 'ht_age_categories', 'ht_teams', 'ht_groups', 'ht_group_teams',
                                       'ht_age_category_venues', 'ht_age_category_phase_venues', 'ht_referee_crews',
                                       'ht_referees', 'ht_referee_age_categories', 'ht_referee_availability', 'ht_matches']}

data = export(db, tid)
res = do_import(db, data)
new_tid = res['tournament_id']

fails = []


def check(label, ok, detail=''):
    print(('  OK   ' if ok else '  FEHL ') + label + (('  -> ' + detail) if detail and not ok else ''))
    if not ok:
        fails.append(label)


print('=' * 74)
print('Export: %d Tabellen  |  Import: neues Turnier #%d, %d Datensaetze uebersprungen'
      % (len(data['tables']), new_tid, res['skipped']))
print('=' * 74)

check('nichts uebersprungen', res['skipped'] == 0, str(res['skipped']))

bad = []
for t, (scope, _fk, _req) in PLAN.items():
    exported = len(data['tables'][t])
    imported = res['counts'].get(t, 0)
    if exported != imported:
        bad.append((t, exported, imported))
check('jede Tabelle vollstaendig kopiert', not bad, str(bad))

# das fremde Turnier darf nirgends auftauchen
leak = []
for t in ('ht_venues', 'ht_age_categories'):
    for r in data['tables'][t]:
        if r.get('tournament_id') == other:
            leak.append((t, r['id']))
check('kein Datensatz des Nachbarturniers in der Sicherung', not leak, str(leak))

# alle FK der Kopie zeigen in die Kopie
new_ids = {t: {v for v in m.values()} for t, m in res['map'].items()}
bad = []
for t, (_scope, fk, _req) in PLAN.items():
    for r in db.rows(t):
        if r['id'] not in new_ids.get(t, set()):
            continue                        # Originalzeile
        for col, src in fk.items():
            v = r.get(col)
            if v is None:
                continue
            if src == 'ht_tournaments':
                if v != new_tid:
                    bad.append((t, r['id'], col, v))
            elif v not in new_ids.get(src, set()):
                bad.append((t, r['id'], col, v))
check('kein Verweis der Kopie zeigt zurueck ins Original', not bad, str(bad[:4]))

# Gruppenverweise umgeschrieben, Spielnummern unveraendert
copy_matches = [r for r in db.rows('ht_matches') if r['id'] in new_ids.get('ht_matches', set())]
fin = next(r for r in copy_matches if r.get('phase') == 'final')
check('group:-Verweis zeigt auf die kopierte Gruppe',
      fin['home_source'] == 'group:%d:1' % res['map']['ht_groups'][groups[ac1]], fin['home_source'])
third = next(r for r in copy_matches if r.get('phase') == '3rd_place')
check('match:-Verweis unveraendert (Spielnummern bleiben erhalten)',
      third['home_source'] == 'match:%d:loser' % final_no, third['home_source'])
check('Spielnummern der Kopie decken sich mit dem Original',
      sorted(r['match_number'] for r in copy_matches) == list(range(1, 9)))

# Ergebnisse
check('Ergebnisse mitgesichert',
      len([r for r in copy_matches if r.get('status') == 'finished']) == 6)

# Gespann bleibt zusammen
copy_refs = [r for r in db.rows('ht_referees') if r['id'] in new_ids.get('ht_referees', set())]
crew_ids = {r['crew_id'] for r in copy_refs if r['crew_id']}
check('Gespann in der Kopie erhalten und auf die kopierte Crew gemappt',
      len(crew_ids) == 1 and crew_ids.pop() == res['map']['ht_referee_crews'][c1])
check('Einzelschiri bleibt ohne Gespann',
      any(r['crew_id'] is None for r in copy_refs))

# Logo-IDs zeigen weiter auf dieselbe Mediathek
copy_teams = [r for r in db.rows('ht_teams') if r['id'] in new_ids.get('ht_teams', set())]
check('Logo-Zuordnung unveraendert (gleiche Mediathek)',
      sorted(r['logo_id'] for r in copy_teams) == sorted(r['logo_id'] for r in data['tables']['ht_teams']))

print()
print('--- Randfaelle ---')

# defekte Datei: Spiel verweist auf eine Altersklasse, die nicht in der Datei steht
broken = {'format': FORMAT, 'name': 'Kaputt', 'tables': {k: [] for k in ['ht_tournaments'] + list(PLAN)}}
broken['tables']['ht_tournaments'] = [{'id': 99, 'name': 'Kaputt'}]
broken['tables']['ht_matches'] = [{'id': 1, 'tournament_id': 99, 'age_category_id': 777, 'match_number': 1}]
r = do_import(db, broken)
check('Zeile mit unaufloesbarem Pflichtverweis wird uebersprungen, nicht geschrieben',
      r.get('skipped') == 1 and r['counts'].get('ht_matches', 0) == 0, str(r))

# optionaler Verweis faellt auf NULL
opt = {'format': FORMAT, 'name': 'Opt', 'tables': {k: [] for k in ['ht_tournaments'] + list(PLAN)}}
opt['tables']['ht_tournaments'] = [{'id': 5, 'name': 'Opt'}]
opt['tables']['ht_age_categories'] = [{'id': 7, 'tournament_id': 5, 'name': 'AK'}]
opt['tables']['ht_matches'] = [{'id': 1, 'tournament_id': 5, 'age_category_id': 7, 'match_number': 1,
                                'venue_id': 888, 'referee_1_id': 999}]
r = do_import(db, opt)
mm = [x for x in db.rows('ht_matches') if x['id'] in set(r['map'].get('ht_matches', {}).values())]
check('unbekannte Halle/Schiri werden zu NULL statt zu fremden Zeilen',
      len(mm) == 1 and mm[0]['venue_id'] is None and mm[0]['referee_1_id'] is None, str(mm))

# Datei einer neueren Version: unbekannte Spalte wird verworfen
COLUMNS['ht_age_categories'] = ['id', 'tournament_id', 'name']
newer = {'format': FORMAT, 'name': 'Neu', 'tables': {k: [] for k in ['ht_tournaments'] + list(PLAN)}}
newer['tables']['ht_tournaments'] = [{'id': 1, 'name': 'Neu'}]
newer['tables']['ht_age_categories'] = [{'id': 2, 'tournament_id': 1, 'name': 'AK', 'gibt_es_noch_nicht': 'x'}]
r = do_import(db, newer)
ac = [x for x in db.rows('ht_age_categories') if x['id'] in set(r['map'].get('ht_age_categories', {}).values())]
check('Spalte aus einer neueren Version wird verworfen, die Zeile bleibt',
      len(ac) == 1 and 'gibt_es_noch_nicht' not in ac[0], str(ac))
COLUMNS['ht_age_categories'] = None

# falsches Format
check('fremdes Dateiformat wird abgelehnt',
      do_import(db, {'format': 99, 'tables': {}}).get('error') == 'format')
check('Datei ohne Turnier wird abgelehnt',
      'error' in do_import(db, {'format': FORMAT, 'tables': {}}))

print()
print('=' * 74)
print('ALLE PRUEFUNGEN BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fails else 0)
