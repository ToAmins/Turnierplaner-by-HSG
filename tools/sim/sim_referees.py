"""Python-Spiegel von HT_Referees::auto_assign().

Bildet units_for / unit_free / available / cost / last_gap / book und die
Hauptschleife 1:1 nach, damit die Zuteilung geprueft werden kann, bevor sie in
WordPress laeuft (auf diesem Rechner gibt es kein PHP-CLI).
"""

W_LOAD, W_TEAM, W_HALL, W_REST, W_REST_MIN = 100, 40, 8, 250, 3


def secs(v):
    if not v:
        return None
    p = [int(x) for x in v.split(':')]
    while len(p) < 3:
        p.append(0)
    return p[0] * 3600 + p[1] * 60 + p[2]


def hm(s):
    return '%02d:%02d' % (s // 3600, (s % 3600) // 60)


def units_for(ac_id, need, referees, crew_members, eligible):
    ok = lambda rid: ac_id in eligible.get(rid, [])
    if need > 1:
        out = []
        for members in crew_members.values():
            if len(members) != 2:
                continue
            if not ok(members[0]) or not ok(members[1]):
                continue
            out.append(sorted(members))
        return out
    return [[r] for r in referees if ok(r)]


def available(rid, date, start, end, avail):
    rows = avail.get(rid, [])
    if not rows:
        return True
    for r in rows:
        if r['date'] != date:
            continue
        fr = secs(r.get('from')) or 0
        to = secs(r.get('to'))
        to = 24 * 3600 if to is None else to
        if start >= fr and end <= to:
            return True
    return False


def unit_free(unit, job, avail, state):
    for rid in unit:
        if not available(rid, job['date'], job['start'], job['end'], avail):
            return False
        for iv in state['busy'].get(job['date'], {}).get(rid, []):
            if job['start'] < iv[1] and job['end'] > iv[0]:
                return False
    return True


def last_gap(rid, job, state):
    best, hall = None, 0
    for iv in state['busy'].get(job['date'], {}).get(rid, []):
        if iv[1] > job['start']:
            continue
        if best is None or iv[1] > best:
            best, hall = iv[1], iv[2]
    if best is None:
        return None, True
    return (job['start'] - best) // 60, hall == job['venue_id']


def cost(unit, job, rest_wish, state):
    c = 0
    for rid in unit:
        c += W_LOAD * state['load'].get(rid, 0)
        c += W_HALL * state['hall'].get(rid, {}).get(job['venue_id'], 0)
        for t in job['teams']:
            c += W_TEAM * state['team'].get(rid, {}).get(t, 0)
        gap, same = last_gap(rid, job, state)
        if gap is not None and rest_wish > 0 and gap < rest_wish:
            c += W_REST + (rest_wish - gap) * W_REST_MIN
            if not same:
                c += W_REST
    return c


def book(unit, job, state):
    for rid in unit:
        state['busy'].setdefault(job['date'], {}).setdefault(rid, []).append(
            (job['start'], job['end'], job['venue_id']))
        state['load'][rid] = state['load'].get(rid, 0) + 1
        state['hall'].setdefault(rid, {})
        state['hall'][rid][job['venue_id']] = state['hall'][rid].get(job['venue_id'], 0) + 1
        for t in job['teams']:
            state['team'].setdefault(rid, {})
            state['team'][rid][t] = state['team'][rid].get(t, 0) + 1


def auto_assign(jobs, acs, referees, crew_members, eligible, avail, rest_wish):
    warnings, notes = [], []
    units_for_ac = {}
    for ac_id, ac in acs.items():
        if ac['need'] < 1:
            continue
        units_for_ac[ac_id] = units_for(ac_id, ac['need'], referees, crew_members, eligible)

    jobs = sorted(jobs, key=lambda j: (j['date'], j['start'],
                                       len(units_for_ac.get(j['ac_id'], [])), j['number']))

    state = {'busy': {}, 'load': {}, 'team': {}, 'hall': {}}
    assigned, result = 0, {}
    openc, reason = {}, {}

    for job in jobs:
        units = units_for_ac.get(job['ac_id'], [])
        if not units:
            openc[job['ac_id']] = openc.get(job['ac_id'], 0) + 1
            reason.setdefault(job['ac_id'], 'keine Freigabe')
            continue

        best = None
        for unit in units:
            if not unit_free(unit, job, avail, state):
                continue
            c = cost(unit, job, rest_wish, state)
            if best is None or c < best[1] or (c == best[1] and unit[0] < best[0][0]):
                best = (unit, c)

        if best is None:
            openc[job['ac_id']] = openc.get(job['ac_id'], 0) + 1
            reason.setdefault(job['ac_id'], 'alle im Einsatz oder nicht verfuegbar')
            continue

        unit = best[0]
        result[job['number']] = unit

        for rid in unit:
            gap, same = last_gap(rid, job, state)
            if rest_wish > 0 and gap is not None and gap < rest_wish:
                warnings.append('Spiel %d (%s, %s): %s hat nur %d statt %d min Pause%s.' % (
                    job['number'], hm(job['start']), acs[job['ac_id']]['name'],
                    referees[rid] if isinstance(referees, dict) else rid,
                    gap, rest_wish, '' if same else ' und wechselt dabei die Halle'))

        book(unit, job, state)
        assigned += 1

    for ac_id, n in openc.items():
        warnings.append('%d Spiel(e) der Altersklasse "%s" nicht besetzt - %s.'
                        % (n, acs[ac_id]['name'], reason[ac_id]))

    return {'assigned': assigned, 'unassigned': sum(openc.values()),
            'warnings': warnings, 'notes': notes, 'result': result, 'state': state}
