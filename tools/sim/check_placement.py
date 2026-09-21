from collections import defaultdict
from sim_scheduler import plan, audit, hhmm

fail = 0

# --- Szenario 1: eine Altersklasse, 6 Teams, zwei Hallen -------------------
acs = [dict(name="A-Jugend", sort=1, teams=[1, 2, 3, 4, 5, 6],
            duration=35, min_rest=20, venues=[10, 20], win=(9 * 60, 18 * 60))]
venues = {10: (9 * 60, 18 * 60), 20: (9 * 60, 18 * 60)}
placed, unplaced = plan(acs, venues, changeover=5)
fail += len(audit(placed, "1 AK / 6 Teams / 2 Hallen"))
print(f"    nicht platziert: {len(unplaced)}")

per_team = defaultdict(set)
for m in placed:
    per_team[m["home"]].add(m["venue"])
    per_team[m["away"]].add(m["venue"])
solo = [t for t, v in per_team.items() if len(v) == 1]
print(f"    Teams in beiden Hallen: {sum(1 for v in per_team.values() if len(v) > 1)}/{len(per_team)}")
if solo:
    print(f"    !! nur eine Halle gesehen: {solo}")
    fail += 1
print(f"    Ende letztes Spiel: {hhmm(max(m['end'] for m in placed))}")

# --- Szenario 2: drei Altersklassen, versetzte Hallenfenster ---------------
acs = [
    dict(name="A-Jugend", sort=1, teams=list(range(1, 7)),  duration=35, min_rest=20,
         venues=[10, 20], win=(9 * 60, 18 * 60)),
    dict(name="B-Jugend", sort=2, teams=list(range(11, 17)), duration=30, min_rest=15,
         venues=[10, 20], win=(9 * 60, 18 * 60)),
    dict(name="E-Jugend", sort=3, teams=list(range(21, 26)), duration=20, min_rest=10,
         venues=[20],      win=(10 * 60, 14 * 60)),
]
venues = {10: (9 * 60, 14 * 60), 20: (10 * 60, 18 * 60)}
placed, unplaced = plan(acs, venues, changeover=5)
fail += len(audit(placed, "3 AK / versetzte Hallenfenster"))
print(f"    nicht platziert: {len(unplaced)}")

# Hallenfenster hart einhalten
for m in placed:
    lo, hi = venues[m["venue"]]
    if m["start"] < lo * 60 or m["end"] > hi * 60:
        print(f"    !! ausserhalb Hallenfenster: {m['key']} in {m['venue']}")
        fail += 1

use = defaultdict(int)
for m in placed:
    use[(m["ac"], m["venue"])] += 1
print("    Verteilung AK x Halle:", dict(use))

# --- Szenario 3: Fenster zu eng -> muss als nicht platzierbar melden -------
acs = [dict(name="C-Jugend", sort=1, teams=list(range(1, 9)), duration=40, min_rest=15,
            venues=[10], win=(9 * 60, 11 * 60))]
venues = {10: (9 * 60, 11 * 60)}
placed, unplaced = plan(acs, venues, changeover=5)
print(f"\n### Enges Fenster (8 Teams, 2 Stunden, 1 Halle)")
print(f"    geplant: {len(placed)}   nicht platziert: {len(unplaced)}")
if not unplaced:
    print("    !! erwartet wurden nicht platzierbare Spiele")
    fail += 1

# --- Szenario 4: Mindestpause wird eingehalten ----------------------------
acs = [dict(name="D-Jugend", sort=1, teams=[1, 2, 3, 4], duration=20, min_rest=45,
            venues=[10, 20], win=(9 * 60, 18 * 60))]
venues = {10: (9 * 60, 18 * 60), 20: (9 * 60, 18 * 60)}
placed, unplaced = plan(acs, venues, changeover=5)
audit(placed, "Mindestpause 45 min")
by_team = defaultdict(list)
for m in placed:
    by_team[m["home"]].append(m)
    by_team[m["away"]].append(m)
worst = None
for t, ms in by_team.items():
    ms.sort(key=lambda x: x["start"])
    for a, b in zip(ms, ms[1:]):
        gap = (b["start"] - a["end"]) // 60
        if worst is None or gap < worst[0]:
            worst = (gap, t)
print(f"    kuerzeste Team-Pause: {worst[0]} min (Team {worst[1]}), gefordert 45")
if worst[0] < 45:
    print("    !! Mindestpause verletzt")
    fail += 1

print("\n" + ("ALLE PRUEFUNGEN BESTANDEN" if fail == 0 else f"{fail} PROBLEM(E)"))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fail else 0)
