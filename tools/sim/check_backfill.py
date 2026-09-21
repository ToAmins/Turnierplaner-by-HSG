"""Regressionstest: Rueckfuellen frueher Hallenzeiten.

Eine spaet einsortierte Altersklasse mit fruehem Zeitfenster muss eine Halle
nutzen koennen, die eine frueher einsortierte Altersklasse schon fuer den
Nachmittag belegt hat. Der alte Vorwaerts-Zeiger konnte das nicht - genau das
Symptom aus dem Screenshot.

Der Test ist bewusst UNTER der Kapazitaetsgrenze dimensioniert, damit ein
uebrig gebliebenes Spiel eindeutig ein Logikfehler ist und keine Ueberbuchung.
"""
from collections import defaultdict
from sim_scheduler import (plan, audit, hhmm, build_round_robin,
                           earliest_fit, MIN)

venues = {10: (9 * 60, 20 * 60), 20: (9 * 60, 20 * 60)}
acs = [
    dict(name="B-Jugend (nachmittags)", sort=1, teams=list(range(1, 6)),
         duration=30, min_rest=15, venues=[10, 20], win=(15 * 60, 19 * 60)),
    dict(name="D-Jugend (vormittags)",  sort=2, teams=list(range(11, 15)),
         duration=30, min_rest=15, venues=[10, 20], win=(9 * 60, 13 * 60)),
    dict(name="E-Jugend (vormittags)",  sort=3, teams=list(range(21, 25)),
         duration=25, min_rest=10, venues=[10, 20], win=(9 * 60, 13 * 60)),
]

# --- Kapazitaetsnachweis --------------------------------------------------
print("### Dimensionierung")
by_win = defaultdict(lambda: [0, 0])
for ac in acs:
    n = len(build_round_robin(ac["teams"]))
    by_win[ac["win"]][0] += n * (ac["duration"] + 5)
for win in by_win:
    by_win[win][1] = (win[1] - win[0]) * len(venues)
    need, have = by_win[win]
    print(f"    Fenster {win[0]//60:02d}:00-{win[1]//60:02d}:00  "
          f"Bedarf {need:4d} min / Kapazitaet {have:4d} min  "
          f"{'OK' if need <= have else 'UEBERBUCHT'}")


# --- Alte Logik nachstellen (Vorwaerts-Zeiger) -----------------------------
def plan_old(acs, venues, changeover):
    jobs = []
    for ac in acs:
        for j in build_round_robin(ac["teams"]):
            jobs.append({**j, "ac": ac["name"], "ac_sort": ac["sort"],
                         "duration": ac["duration"], "min_rest": ac["min_rest"],
                         "venues": ac["venues"], "win": ac["win"]})
    jobs.sort(key=lambda j: (j["round"], j["ac_sort"], j["ac"], j["seq"]))

    venue_free, team_free = defaultdict(int), defaultdict(int)
    placed, unplaced = [], []
    for job in jobs:
        dur = job["duration"] * MIN
        wf, wt = job["win"][0] * MIN, job["win"][1] * MIN
        home, away = job["home"], job["away"]
        after = max(wf, team_free[home], team_free[away])
        cands = []
        for vid in job["venues"]:
            v_from, v_to = venues[vid][0] * MIN, venues[vid][1] * MIN
            start = max(after, v_from, venue_free[vid])
            if start + dur > min(wt, v_to):
                continue
            cands.append((vid, start))
        if not cands:
            unplaced.append(job)
            continue
        vid, start = min(cands, key=lambda c: c[1])
        end = start + dur
        venue_free[vid] = end + changeover * MIN
        for t in (home, away):
            team_free[t] = end + job["min_rest"] * MIN
        placed.append({**job, "venue": vid, "start": start, "end": end})
    return placed, unplaced


total = sum(len(build_round_robin(a["teams"])) for a in acs)

old_p, old_u = plan_old(acs, venues, changeover=5)
new_p, new_u = plan(acs, venues, changeover=5)

print(f"\n### Vergleich (insgesamt {total} Spiele)")
print(f"    alte Logik (Zeiger):    geplant {len(old_p):2d}   offen {len(old_u):2d}")
print(f"    neue Logik (Intervalle):geplant {len(new_p):2d}   offen {len(new_u):2d}")

fail = 0
fail += len(audit(new_p, "Neue Logik: harte Bedingungen"))
if new_u:
    print(f"    !! {len(new_u)} Spiele offen trotz ausreichender Kapazitaet")
    fail += 1

per_ac = defaultdict(lambda: [0, 0])
for m in new_p:
    per_ac[m["ac"]][0] += 1
for j in new_u:
    per_ac[j["ac"]][1] += 1
for name, (ok, no) in sorted(per_ac.items()):
    print(f"    {name:<26} geplant {ok:2d}   offen {no:2d}")

for m in new_p:
    ac = next(a for a in acs if a["name"] == m["ac"])
    if m["start"] < ac["win"][0] * MIN or m["end"] > ac["win"][1] * MIN:
        print(f"    !! ausserhalb AK-Fenster: {m['ac']} {hhmm(m['start'])}")
        fail += 1

print("\n### Belegung Halle 10 (neue Logik)")
for m in sorted([x for x in new_p if x["venue"] == 10], key=lambda x: x["start"]):
    print(f"    {hhmm(m['start'])}-{hhmm(m['end'])}  {m['ac']}")

if len(old_u) <= len(new_u):
    print("\n    !! Der Fix zeigt keine Verbesserung gegenueber der alten Logik")
    fail += 1

print("\n" + ("REGRESSION BEHOBEN" if fail == 0 else f"{fail} PROBLEM(E)"))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fail else 0)
