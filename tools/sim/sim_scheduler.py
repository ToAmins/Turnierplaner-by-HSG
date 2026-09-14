"""Faithful Python mirror of HT_Scheduler's placement logic.

Purpose: validate the ALGORITHM (constraints, rotation, unplaced reporting)
before testing the PHP in WordPress. Mirrors find_slot() and book() exactly,
including the scoring weights. If this produces collisions, so will the PHP.
"""
from collections import defaultdict

MIN = 60  # seconds per minute


def build_round_robin(team_ids):
    ids = list(team_ids)
    n = len(ids)
    if n % 2:
        ids.append(0)
        n += 1
    jobs, seq = [], 0
    for r in range(n - 1):
        for m in range(n // 2):
            home, away = ids[m], ids[n - 1 - m]
            if home == 0 or away == 0:
                continue
            jobs.append({"seq": seq, "round": r + 1, "home": home, "away": away,
                         "prereq": []})
            seq += 1
        ids.insert(1, ids.pop())
    return jobs



def earliest_fit(lo, hi, dur, venue_busy, team_busy, changeover, min_rest):
    if lo + dur > hi:
        return None
    marks = [lo]
    marks += [e + changeover * MIN for _, e in venue_busy]
    marks += [e + min_rest * MIN for _, e in team_busy]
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


def clashes(start, end, intervals, pad_min):
    pad = pad_min * MIN
    return any(start < e + pad and end + pad > s for s, e in intervals)


def plan(acs, venues, changeover):
    """acs: list of dicts(name, sort, teams, duration, min_rest, venues, win)
       venues: {vid: (open, close)}  minutes from midnight"""
    jobs = []
    for ac in acs:
        for j in build_round_robin(ac["teams"]):
            jobs.append({**j, "ac": ac["name"], "ac_sort": ac["sort"],
                         "duration": ac["duration"], "min_rest": ac["min_rest"],
                         "venues": ac["venues"], "win": ac["win"],
                         "key": f'{ac["name"]}:{j["seq"]}'})

    jobs.sort(key=lambda j: (j["round"], j["ac_sort"], j["ac"], j["seq"]))

    venue_busy = defaultdict(list)
    team_busy = defaultdict(list)
    venue_ac = defaultdict(int)
    venue_team = defaultdict(int)
    job_end = {}

    placed, unplaced = [], []

    for job in jobs:
        dur = job["duration"] * MIN
        wf, wt = job["win"][0] * MIN, job["win"][1] * MIN
        home, away = job["home"], job["away"]

        after = wf
        for pk in job["prereq"]:
            if pk in job_end:
                after = max(after, job_end[pk] + changeover * MIN)

        tb = team_busy[home] + team_busy[away]

        cands = []
        for vid in job["venues"]:
            v_from, v_to = venues[vid][0] * MIN, venues[vid][1] * MIN
            start = earliest_fit(max(after, v_from), min(wt, v_to), dur,
                                 venue_busy[vid], tb, changeover,
                                 job["min_rest"])
            if start is None:
                continue
            cands.append((vid, start))

        if not cands:
            unplaced.append(job)
            continue

        earliest = min(s for _, s in cands)
        best, best_score = None, None
        for vid, start in cands:
            if start > earliest + dur:
                continue
            score = (10 * (venue_team[(home, vid)] + venue_team[(away, vid)])
                     + 1 * venue_ac[(job["ac"], vid)]
                     + (start - earliest) / 300)
            if best_score is None or score < best_score:
                best_score, best = score, (vid, start)

        vid, start = best
        end = start + dur
        venue_busy[vid].append((start, end))
        job_end[job["key"]] = end
        venue_ac[(job["ac"], vid)] += 1
        for t in (home, away):
            team_busy[t].append((start, end))
            venue_team[(t, vid)] += 1

        placed.append({**job, "venue": vid, "start": start, "end": end})

    return placed, unplaced


def hhmm(sec):
    return f"{sec // 3600:02d}:{(sec % 3600) // 60:02d}"


def audit(placed, label):
    """Hard constraints that must never be violated."""
    errs = []
    for i, a in enumerate(placed):
        for b in placed[i + 1:]:
            overlap = a["start"] < b["end"] and a["end"] > b["start"]
            if not overlap:
                continue
            if a["venue"] == b["venue"]:
                errs.append(f'HALLE {a["venue"]}: #{a["key"]} und #{b["key"]} '
                            f'{hhmm(a["start"])}/{hhmm(b["start"])}')
            shared = {a["home"], a["away"]} & {b["home"], b["away"]}
            if shared:
                errs.append(f'TEAM {shared}: #{a["key"]} und #{b["key"]} '
                            f'{hhmm(a["start"])}/{hhmm(b["start"])}')
    print(f"\n### {label}")
    print(f"    geplant: {len(placed)}   Konflikte: {len(errs)}")
    for e in errs[:6]:
        print("    !! " + e)
    return errs
