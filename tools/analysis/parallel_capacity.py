"""Reproduziert den F-Jugend-Fall und prueft, ob mehr Parallelitaet
ueberhaupt moeglich waere oder ob eine harte Bedingung sie verhindert."""
from collections import defaultdict
import os, sys
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "sim"))
from sim_scheduler import build_round_robin, MIN, hhmm
from check_grid_group_ko import plan_grid

TEAMS = 7
DUR, REST, CHG = 10, 15, 5
GRID = DUR + CHG
venues = {1: (10 * 60, 14 * 60), 2: (10 * 60, 14 * 60)}


def run(rest, label):
    ac = dict(name="F-Jugend", sort=1, teams=list(range(1, TEAMS + 1)),
              duration=DUR, min_rest=rest, venues=[1, 2],
              win=(10 * 60, 14 * 60), sync=True)
    placed, unplaced = plan_grid([ac], venues, changeover=CHG)

    per_slot = defaultdict(int)
    for m in placed:
        per_slot[m["start"]] += 1
    slots = sorted(per_slot)

    print("### " + label)
    print("    Spiele: {} geplant, {} offen".format(len(placed), len(unplaced)))
    print("    Belegung je Anwurfzeit:")
    line = "      "
    for s in slots:
        line += "{} x{}   ".format(hhmm(s), per_slot[s])
    print(line)
    par = sum(1 for s in slots if per_slot[s] == 2)
    print("    parallel belegt: {} von {} Anwurfzeiten".format(par, len(slots)))
    print("    Ende: {}".format(hhmm(max(m["end"] for m in placed))))
    return placed, per_slot


print("=" * 70)
print("Warum kann nicht jede Anwurfzeit doppelt belegt sein?")
print("=" * 70)
print("Ein Team braucht zwischen zwei eigenen Anwuerfen:")
print("   Spielzeit {} min + Pause {} min = {} min".format(DUR, REST, DUR + REST))
step = -(-(DUR + REST) // GRID)
print("   auf {}-min-Raster aufgerundet = {} Rasterschritte = {} min"
      .format(GRID, step, step * GRID))
print()
print("Zwei parallele Spiele brauchen 4 frische Teams je Anwurfzeit.")
print("Bei {} Teams und einer Sperre von {} Rasterschritten stehen pro"
      .format(TEAMS, step))
print("Anwurfzeit hoechstens {} Teams zur Verfuegung ->  {} Spiel(e).".format(
    TEAMS - 4 if step > 1 else TEAMS, (TEAMS - 4) // 2 if step > 1 else TEAMS // 2))
print()

p1, s1 = run(REST, "Aktuelle Einstellung: Pause Team = {} min".format(REST))
print()
p2, s2 = run(5, "Alternative: Pause Team = 5 min")
print()

# Obergrenze: wie viele Spiele koennten theoretisch je Anwurfzeit laufen?
print("=" * 70)
print("Gegenprobe: reicht die Teamzahl fuer durchgehende Parallelitaet?")
print("=" * 70)
for rest in (15, 5):
    st = -(-(DUR + rest) // GRID)
    needed = 4 * st          # Teams, die fuer 2 parallele Spiele im Umlauf sein muessen
    ok = "ja" if TEAMS >= needed else "nein"
    print("   Pause {:2d} min -> Sperre {} Raster -> es braucht {} Teams, "
          "vorhanden {} -> durchgehend parallel: {}"
          .format(rest, st, needed, TEAMS, ok))
