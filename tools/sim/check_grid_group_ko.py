"""Prueft die zwei neuen Fixes:
   1. Taktung  -> parallele Felder werfen auf einem festen Raster an
   2. group_ko -> Endrunde mit Gruppenplatz-Platzhaltern
"""
from collections import defaultdict
from sim_scheduler import build_round_robin, clashes, MIN, hhmm

fail = 0


def plan_grid(acs, venues, changeover):
    """Wie der PHP-Planer, inkl. optionalem Anwurf-Raster je Altersklasse."""
    jobs = []
    for ac in acs:
        for j in build_round_robin(ac["teams"]):
            jobs.append({**j, "ac": ac["name"], "ac_sort": ac["sort"],
                         "duration": ac["duration"], "min_rest": ac["min_rest"],
                         "venues": ac["venues"], "win": ac["win"],
                         "grid": (ac["duration"] + changeover) if ac.get("sync") else 0})
    jobs.sort(key=lambda j: (j["round"], j["ac_sort"], j["ac"], j["seq"]))

    venue_busy, team_busy = defaultdict(list), defaultdict(list)
    venue_team = defaultdict(int)
    placed, unplaced = [], []

    for job in jobs:
        dur = job["duration"] * MIN
        wf, wt = job["win"][0] * MIN, job["win"][1] * MIN
        home, away = job["home"], job["away"]
        grid = job["grid"] * MIN
        tb = team_busy[home] + team_busy[away]

        cands = []
        for vid in job["venues"]:
            v_from, v_to = venues[vid][0] * MIN, venues[vid][1] * MIN
            lo, hi = max(wf, v_from), min(wt, v_to)
            if lo + dur > hi:
                continue
            marks = [lo]
            marks += [e + changeover * MIN for _, e in venue_busy[vid]]
            marks += [e + job["min_rest"] * MIN for _, e in tb]
            if grid > 0:
                marks = [wf if m <= wf else wf + -(-(m - wf) // grid) * grid
                         for m in marks]
            start = None
            for t in sorted({m for m in marks if m >= lo}):
                if t + dur > hi:
                    break
                if clashes(t, t + dur, venue_busy[vid], changeover):
                    continue
                if clashes(t, t + dur, tb, job["min_rest"]):
                    continue
                start = t
                break
            if start is not None:
                cands.append((vid, start))

        if not cands:
            unplaced.append(job)
            continue

        earliest = min(s for _, s in cands)
        best, bs = None, None
        for vid, start in cands:
            if start > earliest + dur:
                continue
            sc = 10 * (venue_team[(home, vid)] + venue_team[(away, vid)]) + (start - earliest) / 300
            if bs is None or sc < bs:
                bs, best = sc, (vid, start)
        vid, start = best
        end = start + dur
        venue_busy[vid].append((start, end))
        for t in (home, away):
            team_busy[t].append((start, end))
            venue_team[(t, vid)] += 1
        placed.append({**job, "venue": vid, "start": start, "end": end})

    return placed, unplaced


# =========================================================================
# 1. Taktung: eine Altersklasse auf zwei Feldern derselben Halle
# =========================================================================
# min_rest 22 erzeugt Freigabezeiten neben dem 15-Minuten-Raster, damit die
# Taktung ueberhaupt etwas zu korrigieren hat.
venues = {1: (10 * 60, 14 * 60), 2: (10 * 60, 14 * 60)}
base = dict(name="F-Jugend", sort=1, teams=list(range(1, 7)),
            duration=10, min_rest=22, venues=[1, 2], win=(10 * 60, 14 * 60))
GRID = 15 * 60
ORIGIN = 10 * 3600

offgrid = {}
for label, sync in (("OHNE Taktung", False), ("MIT Taktung", True)):
    placed, unplaced = plan_grid([{**base, "sync": sync}], venues, changeover=5)
    f1 = sorted(m["start"] for m in placed if m["venue"] == 1)
    f2 = sorted(m["start"] for m in placed if m["venue"] == 2)
    off = sorted({t for t in f1 + f2 if (t - ORIGIN) % GRID})
    offgrid[sync] = off

    print("### " + label)
    print("    Feld 1: " + ", ".join(hhmm(t) for t in f1))
    print("    Feld 2: " + ", ".join(hhmm(t) for t in f2))
    print("    neben dem 15-min-Raster: "
          + (", ".join(hhmm(t) for t in off) if off else "keine"))

    for i, a in enumerate(placed):
        for b in placed[i + 1:]:
            if a["start"] < b["end"] and a["end"] > b["start"]:
                if a["venue"] == b["venue"]:
                    print("    !! Hallenkonflikt " + hhmm(a["start"]))
                    fail += 1
                if {a["home"], a["away"]} & {b["home"], b["away"]}:
                    print("    !! Teamkonflikt " + hhmm(a["start"]))
                    fail += 1
    print()

if not offgrid[False]:
    print("    Hinweis: schon ohne Taktung lagen alle Zeiten im Raster –")
    print("    das Szenario belegt die Wirkung dann nicht.")
    fail += 1
elif offgrid[True]:
    print("    !! Taktung aktiv, aber Zeiten liegen weiter neben dem Raster")
    fail += 1
else:
    print("    Taktung wirkt: {} versetzte Anwurfzeiten ohne Raster, 0 mit Raster"
          .format(len(offgrid[False])))


# =========================================================================
# 2. group_ko: Endrundenstruktur
# =========================================================================
def build_finals(groups, fmt, third):
    R = 90
    at = lambda i, r: {"grp": groups[i], "rank": r}
    jobs = []
    if len(groups) == 1:
        jobs.append((R, "final", at(0, 1), at(0, 2), []))
        if third:
            jobs.append((R, "3rd_place", at(0, 3), at(0, 4), []))
    elif fmt == "final":
        jobs.append((R, "final", at(0, 1), at(1, 1), []))
        if third:
            jobs.append((R, "3rd_place", at(0, 2), at(1, 2), []))
    else:
        jobs.append((R, "semifinal", at(0, 1), at(1, 2), []))
        jobs.append((R, "semifinal", at(1, 1), at(0, 2), []))
        if third:
            jobs.append((R + 1, "3rd_place", {"m": 0, "t": "loser"},
                         {"m": 1, "t": "loser"}, [0, 1]))
        jobs.append((R + 1, "final", {"m": 0, "t": "winner"},
                     {"m": 1, "t": "winner"}, [0, 1]))
    return jobs


def show(side):
    if "grp" in side:
        w = {1: "Sieger", 2: "Zweiter", 3: "Dritter", 4: "Vierter"}[side["rank"]]
        return w + " " + side["grp"]
    return ("Sieger" if side["t"] == "winner" else "Verlierer") + " HF" + str(side["m"] + 1)


for title, fmt in (("Ueberkreuz + Platz 3", "cross"),
                   ("Direktes Finale + Platz 3", "final")):
    print("\n### Endrunde, 2 Gruppen: " + title)
    for rnd, phase, h, a, pre in build_finals(["Gruppe A", "Gruppe B"], fmt, True):
        print("    R{}  {:<10} {:<20} vs {:<20} prereq={}"
              .format(rnd, phase, show(h), show(a), pre))

cross = build_finals(["Gruppe A", "Gruppe B"], "cross", True)
if [p for _, p, _, _, _ in cross] != ["semifinal", "semifinal", "3rd_place", "final"]:
    print("    !! falsche Reihenfolge")
    fail += 1
h0, a0 = cross[0][2], cross[0][3]
if not (h0["grp"] == "Gruppe A" and h0["rank"] == 1
        and a0["grp"] == "Gruppe B" and a0["rank"] == 2):
    print("    !! Ueberkreuz-Paarung stimmt nicht")
    fail += 1
else:
    print("\n    Ueberkreuz korrekt: Sieger A gegen Zweiter B, Platz 3 vor dem Finale")

print("\n" + ("ALLE PRUEFUNGEN BESTANDEN" if fail == 0 else "{} PROBLEM(E)".format(fail)))

if __name__ == '__main__':
    import sys
    sys.exit(1 if fail else 0)
