"""Kapazitaets- und KO-Reihenfolgepruefung."""
from collections import defaultdict
from sim_scheduler import plan, audit, hhmm, MIN

fail = 0

# --- Szenario A: realistisch dimensioniert --------------------------------
# 3 Altersklassen, 3 Hallen, ganztags. Bedarf muss unter Kapazitaet liegen.
acs = [
    dict(name="A-Jugend", sort=1, teams=list(range(1, 7)),   duration=35, min_rest=20,
         venues=[10, 20, 30], win=(9 * 60, 18 * 60)),
    dict(name="B-Jugend", sort=2, teams=list(range(11, 17)), duration=30, min_rest=15,
         venues=[10, 20, 30], win=(9 * 60, 18 * 60)),
    dict(name="E-Jugend", sort=3, teams=list(range(21, 26)), duration=20, min_rest=10,
         venues=[20, 30],     win=(9 * 60, 18 * 60)),
]
venues = {10: (9 * 60, 18 * 60), 20: (9 * 60, 18 * 60), 30: (9 * 60, 18 * 60)}

demand = sum(len(plan([a], venues, 5)[0]) * (a["duration"] + 5) for a in acs)
capacity = sum((hi - lo) for lo, hi in venues.values())
print(f"### Kapazitaet: Bedarf {demand} min gegen {capacity} min in 3 Hallen")

placed, unplaced = plan(acs, venues, changeover=5)
fail += len(audit(placed, "3 AK / 3 Hallen / ganztags"))
print(f"    nicht platziert: {len(unplaced)}")
if unplaced:
    print("    !! bei ausreichender Kapazitaet duerfte nichts uebrig bleiben")
    fail += 1

end = max(m["end"] for m in placed)
print(f"    Turnierende: {hhmm(end)}")

# Hallenauslastung: wie viel Leerlauf erzeugt die Greedy-Platzierung?
for vid in sorted(venues):
    ms = sorted([m for m in placed if m["venue"] == vid], key=lambda x: x["start"])
    if not ms:
        continue
    busy = sum(m["end"] - m["start"] for m in ms)
    span = ms[-1]["end"] - ms[0]["start"]
    print(f"    Halle {vid}: {len(ms):2d} Spiele, "
          f"{hhmm(ms[0]['start'])}-{hhmm(ms[-1]['end'])}, "
          f"Auslastung {100 * busy // span}%")

per_team = defaultdict(set)
for m in placed:
    per_team[m["home"]].add(m["venue"])
    per_team[m["away"]].add(m["venue"])
dist = defaultdict(int)
for v in per_team.values():
    dist[len(v)] += 1
print(f"    Hallen je Team: {dict(sorted(dist.items()))}  (1 = immer dieselbe Halle)")

# --- Szenario B: KO-Reihenfolge -------------------------------------------
# Spiegelt build_ko_structure fuer 4 Teams mit Spiel um Platz 3.
def build_ko(team_ids, third_place):
    size = 1
    while size < max(len(team_ids), 2):
        size *= 2
    slots = [{"t": "team", "id": i} for i in team_ids] + \
            [{"t": "bye"} for _ in range(size - len(team_ids))]
    jobs, seq, rnd, semis = [], 0, 1, []
    while len(slots) > 1:
        nxt = []
        phase = {2: "final", 4: "semifinal", 8: "quarterfinal"}.get(len(slots), "ko")
        for k in range(0, len(slots), 2):
            h, a = slots[k], slots[k + 1]
            if h["t"] == "bye" and a["t"] == "bye":
                continue
            if h["t"] == "bye":
                nxt.append(a); continue
            if a["t"] == "bye":
                nxt.append(h); continue
            pre = [x["seq"] for x in (h, a) if x["t"] == "ref"]
            jobs.append({"seq": seq, "round": rnd, "phase": phase,
                         "home": h.get("id", 0), "away": a.get("id", 0),
                         "prereq": [f"KO:{p}" for p in pre]})
            if phase == "semifinal":
                semis.append(seq)
            nxt.append({"t": "ref", "seq": seq})
            seq += 1
        if third_place and phase == "semifinal" and len(semis) == 2:
            jobs.append({"seq": seq, "round": rnd + 1, "phase": "3rd_place",
                         "home": 0, "away": 0,
                         "prereq": [f"KO:{s}" for s in semis]})
            seq += 1
        slots = nxt
        rnd += 1
    jobs.sort(key=lambda j: (j["round"], j["seq"]))
    return jobs

ko_jobs = build_ko([1, 2, 3, 4], third_place=True)
print("\n### KO-Struktur 4 Teams + Spiel um Platz 3")
for j in ko_jobs:
    print(f"    seq {j['seq']}  Runde {j['round']}  {j['phase']:<12} prereq={j['prereq']}")

order = [j["phase"] for j in ko_jobs]
if order != ["semifinal", "semifinal", "3rd_place", "final"]:
    print(f"    !! erwartete Reihenfolge verletzt: {order}")
    fail += 1
else:
    print("    Reihenfolge korrekt: HF, HF, Platz 3, Finale")

# Platzierung mit Vorgaengerbedingung
ko_ac = [dict(name="KO", sort=1, teams=[], duration=30, min_rest=10,
              venues=[10], win=(9 * 60, 18 * 60))]
jobs = [{**j, "ac": "KO", "ac_sort": 1, "duration": 30, "min_rest": 10,
         "venues": [10], "win": (9 * 60, 18 * 60), "key": f'KO:{j["seq"]}'}
        for j in ko_jobs]

# Direkt die Platzierungsschleife nutzen
venue_free = defaultdict(int); team_free = defaultdict(int)
venue_ac = defaultdict(int); venue_team = defaultdict(int); job_end = {}
out = []
for job in sorted(jobs, key=lambda j: (j["round"], j["seq"])):
    dur = job["duration"] * MIN
    after = job["win"][0] * MIN
    for pk in job["prereq"]:
        if pk in job_end:
            after = max(after, job_end[pk] + 5 * MIN)
    start = max(after, venue_free[10], venues[10][0] * MIN)
    end = start + dur
    venue_free[10] = end + 5 * MIN
    job_end[job["key"]] = end
    out.append({**job, "venue": 10, "start": start, "end": end})

print("    Platzierung:")
for m in out:
    print(f"      {hhmm(m['start'])}-{hhmm(m['end'])}  {m['phase']}")

by_key = {m["key"]: m for m in out}
for m in out:
    for pk in m["prereq"]:
        if by_key[pk]["end"] > m["start"]:
            print(f"      !! {m['phase']} startet vor Ende von {pk}")
            fail += 1
print("    Vorgaengerbedingung eingehalten" if fail == 0 else "")

print("\n" + ("ALLE PRUEFUNGEN BESTANDEN" if fail == 0 else f"{fail} PROBLEM(E)"))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fail else 0)
