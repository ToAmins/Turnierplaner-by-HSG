# -*- coding: utf-8 -*-
"""Realismuspruefung WHC 2026 – Stand nach Version 1.7.0."""
from collections import defaultdict

def M(t):
    h, mi = t.split(':'); return int(h) * 60 + int(mi)
def T(x):
    return f"{x//60:02d}:{x%60:02d}"

# Dauer je Altersklasse (aus der Frontend-Kopfzeile abgelesen)
DUR = {"D-Jugend m":15, "F-Jugend":8, "B-Jugend m":20, "B-Jugend w":25,
       "E-Jugend m":15, "E-Jugend w":15, "C-Jugend m":20, "C-Jugend w":20}
KSH, FHH, F1, F2 = "Kreissporthalle", "Fritz Husemann", "FHH Feld 1", "FHH Feld 2"

R = []
def a(nr, day, t, ac, h, g, hall, ph="Gruppe"):
    R.append(dict(nr=nr, day=day, start=M(t), end=M(t)+DUR[ac], ac=ac,
                  home=h, away=g, hall=hall, phase=ph))

# ---- Samstag: D-Jugend (1 Gruppe, 5 Teams) ----
for nr,t,h,g in [(1,"10:00","Annen","Herdecke"),(2,"10:25","Annen 2","Rauxel"),
                 (19,"10:50","ASC","Herdecke"),(20,"11:15","Annen","Annen 2"),
                 (37,"11:40","ASC","Rauxel"),(38,"12:05","Herdecke","Annen 2"),
                 (55,"12:30","ASC","Annen 2"),(56,"12:55","Rauxel","Annen"),
                 (63,"13:20","ASC","Annen"),(64,"13:45","Rauxel","Herdecke")]:
    a(nr,"Sa",t,"D-Jugend m",h,g,KSH)

# ---- Samstag: F-Jugend (8 Teams, 2 Felder) ----
F = [(3,"10:00","ASC","Bommern",F1),(4,"10:00","ASC 2","Kierspe 2",F2),
 (5,"10:14","Annen","Kierspe",F1),(6,"10:14","Rauxel","Villigst",F2),
 (21,"10:28","ASC","Kierspe 2",F1),(22,"10:42","Bommern","Kierspe",F2),
 (23,"10:42","ASC 2","Villigst",F1),(24,"10:56","Annen","Rauxel",F2),
 (39,"11:10","ASC","Kierspe",F2),(40,"11:10","Kierspe 2","Villigst",F1),
 (41,"11:24","Bommern","Rauxel",F1),(42,"11:24","ASC 2","Annen",F2),
 (57,"11:38","ASC","Villigst",F2),(58,"11:52","Kierspe","Rauxel",F1),
 (59,"11:52","Kierspe 2","Annen",F2),(60,"12:06","Bommern","ASC 2",F1),
 (65,"12:20","ASC","Rauxel",F1),(66,"12:20","Villigst","Annen",F2),
 (67,"12:34","Kierspe","ASC 2",F1),(68,"12:34","Kierspe 2","Bommern",F2),
 (71,"12:48","ASC","Annen",F1),(72,"13:02","Rauxel","ASC 2",F2),
 (73,"13:02","Villigst","Bommern",F1),(74,"13:16","Kierspe","Kierspe 2",F2),
 (75,"13:30","ASC","ASC 2",F2),(76,"13:30","Annen","Bommern",F1),
 (77,"13:44","Rauxel","Kierspe 2",F1),(78,"13:44","Villigst","Kierspe",F2)]
for nr,t,h,g,hall in F: a(nr,"Sa",t,"F-Jugend",h,g,hall)

# ---- Samstag: B-Jugend ----
for nr,t,h,g,hall,ph in [(7,"15:00","Annen","Rauxel 2",KSH,"Gruppe"),
 (8,"15:30","EN-ergy 2","Langenfeld",KSH,"Gruppe"),(25,"16:00","Welper","Rauxel 2",KSH,"Gruppe"),
 (26,"16:30","Rauxel","Langenfeld",KSH,"Gruppe"),(43,"17:00","Welper","Annen",KSH,"Gruppe"),
 (44,"17:30","Rauxel","EN-ergy 2",KSH,"Gruppe"),
 (79,"18:15","2. Gr.A","2. Gr.B",KSH,"Platz 3"),(80,"19:00","Sieger A","Sieger B",FHH,"Finale")]:
    a(nr,"Sa",t,"B-Jugend m",h,g,hall,ph)
for nr,t,h,g in [(9,"15:00","Aplerbeck","Kierspe"),(10,"15:35","Duisburg","Annen"),
 (27,"16:25","Aplerbeck","Annen"),(28,"17:00","Kierspe","Duisburg"),
 (45,"17:50","Aplerbeck","Duisburg"),(46,"18:25","Annen","Kierspe")]:
    a(nr,"Sa",t,"B-Jugend w",h,g,FHH)

# ---- Sonntag: E-Jugend ----
for nr,t,h,g,ph in [(11,"09:00","Kierspe","Bommern 2","Gruppe"),(12,"09:25","Kierspe 2","Bommern","Gruppe"),
 (29,"09:50","Annen","Bommern 2","Gruppe"),(30,"10:15","Rauxel","Bommern","Gruppe"),
 (47,"10:40","Annen","Kierspe","Gruppe"),(48,"11:05","Rauxel","Kierspe 2","Gruppe"),
 (81,"11:45","3. Gr.A","3. Gr.B","Platz 5"),(82,"12:10","2. Gr.A","2. Gr.B","Platz 3"),
 (83,"12:35","Sieger A","Sieger B","Finale")]:
    a(nr,"So",t,"E-Jugend m",h,g,FHH,ph)
for nr,t,h,g in [(13,"09:00","Annen","Wellinghofen"),(14,"09:25","Rauxel","Bommern"),
 (31,"09:50","Welper","Wellinghofen"),(32,"10:15","Annen","Rauxel"),
 (49,"10:40","Welper","Bommern"),(50,"11:05","Wellinghofen","Rauxel"),
 (61,"11:45","Welper","Rauxel"),(62,"12:10","Bommern","Annen"),
 (69,"12:50","Welper","Annen"),(70,"13:15","Bommern","Wellinghofen")]:
    a(nr,"So",t,"E-Jugend w",h,g,KSH)

# ---- Sonntag: C-Jugend ----
for nr,t,h,g,hall,ph in [(15,"14:00","Herdecke","Langenfeld",FHH,"Gruppe"),
 (16,"14:30","EN-ergy 2","Kierspe",FHH,"Gruppe"),(33,"15:00","Annen","Langenfeld",FHH,"Gruppe"),
 (34,"15:30","Rauxel","Kierspe",FHH,"Gruppe"),(51,"16:00","Annen","Herdecke",FHH,"Gruppe"),
 (52,"16:30","Rauxel","EN-ergy 2",FHH,"Gruppe"),
 (84,"17:15","2. Gr.A","2. Gr.B",FHH,"Platz 3"),(85,"18:15","Sieger A","Sieger B",FHH,"Finale")]:
    a(nr,"So",t,"C-Jugend m",h,g,hall,ph)
for nr,t,h,g,hall,ph in [(17,"14:00","Annen","Menden",KSH,"Gruppe"),
 (18,"14:30","Kierspe","Halden",KSH,"Gruppe"),(35,"15:00","Duisburg","Menden",KSH,"Gruppe"),
 (36,"15:30","Annen 2","Halden",KSH,"Gruppe"),(53,"16:00","Duisburg","Annen",KSH,"Gruppe"),
 (54,"16:30","Annen 2","Kierspe",KSH,"Gruppe"),
 (86,"17:15","2. Gr.A","2. Gr.B",KSH,"Platz 3"),(87,"17:45","Sieger A","Sieger B",FHH,"Finale")]:
    a(nr,"So",t,"C-Jugend w",h,g,hall,ph)

PH = lambda x: x.startswith(("2. Gr","3. Gr","Sieger"))
print("=" * 76)
print(f"WHC 2026 – {len(R)} Spiele, {len(DUR)} Altersklassen (Stand 1.7.0)")
print("=" * 76)

# 1. Hallen -----------------------------------------------------------------
print("\n1. HALLENBELEGUNG")
conf = 0
for day in ("Sa","So"):
    for hall in (KSH,FHH,F1,F2):
        ms = sorted([m for m in R if m["day"]==day and m["hall"]==hall], key=lambda x:x["start"])
        if not ms: continue
        for x,y in zip(ms, ms[1:]):
            if y["start"] < x["end"]:
                print(f"   !! {day} {hall}: #{x['nr']} und #{y['nr']} ueberlappen"); conf += 1
        busy = sum(m["end"]-m["start"] for m in ms); span = ms[-1]["end"]-ms[0]["start"]
        print(f"   {day} {hall:<16} {len(ms):2d} Spiele  {T(ms[0]['start'])}–{T(ms[-1]['end'])}"
              f"  Belegung {100*busy//span:3d}%  Leerlauf {span-busy:3d} min")
print("   keine Hallenueberschneidung" if conf==0 else f"   {conf} Ueberschneidungen")

# 2. Mindestpause vor der Endrunde ------------------------------------------
print("\n2. PAUSE ZWISCHEN GRUPPENPHASE UND ENDRUNDE")
for ac in ("B-Jugend m","E-Jugend m","C-Jugend m","C-Jugend w"):
    grp = [m for m in R if m["ac"]==ac and m["phase"]=="Gruppe"]
    ko  = sorted([m for m in R if m["ac"]==ac and m["phase"]!="Gruppe"], key=lambda x:x["start"])
    gend = max(m["end"] for m in grp)
    first = ko[0]
    print(f"   {ac:<12} Gruppe endet {T(gend)}  ->  {first['phase']:<8} {T(first['start'])}"
          f"   Pause {first['start']-gend:3d} min")

# 3. Teams ------------------------------------------------------------------
print("\n3. MANNSCHAFTSSICHT")
teams = defaultdict(list)
for m in R:
    for s in ("home","away"):
        if not PH(m[s]): teams[(m["ac"], m[s])].append(m)

rows, probs = [], []
for (ac,name), ms in sorted(teams.items()):
    ms.sort(key=lambda x:x["start"])
    gaps = [b["start"]-x["end"] for x,b in zip(ms, ms[1:])]
    span = ms[-1]["end"]-ms[0]["start"]; play = sum(m["end"]-m["start"] for m in ms)
    rows.append((ac,name,len(ms),T(ms[0]["start"]),T(ms[-1]["end"]),span,play,
                 min(gaps) if gaps else None, max(gaps) if gaps else None,
                 len({m["hall"] for m in ms})))
    if gaps and min(gaps) <= 0:
        probs.append(f"{ac} / {name}: Spiele ohne Pause ({min(gaps)} min)")

print(f"   {'Altersklasse':<12} {'Team':<13} {'Sp':>2} {'von':>5} {'bis':>6} {'Anwes':>6} "
      f"{'Spiel':>5} {'minP':>5} {'maxP':>5} {'Anteil':>7}")
for ac,name,n,v,b,span,play,mn,mx,nh in rows:
    flag = "  <<<" if (mx or 0) >= 90 or span >= 240 else ""
    print(f"   {ac:<12} {name:<13} {n:>2} {v:>5} {b:>6} {span:>5}m {play:>4}m "
          f"{str(mn)+'m':>5} {str(mx)+'m':>5} {100*play//span:>6}%{flag}")

print("\n4. HARTE VERSTOESSE")
# Team gleichzeitig in zwei Spielen?
for (ac,name), ms in teams.items():
    for i,x in enumerate(ms):
        for y in ms[i+1:]:
            if x["start"] < y["end"] and x["end"] > y["start"]:
                probs.append(f"{ac} / {name}: #{x['nr']} und #{y['nr']} gleichzeitig")
print("   keine" if not probs else "")
for p in probs: print("   !! " + p)

# 5. Leerlauf ---------------------------------------------------------------
print("\n5. GROESSTER LEERLAUF FUER MANNSCHAFTEN")
for ac,name,n,v,b,span,play,mn,mx,nh in sorted(rows, key=lambda r:-(r[5]-r[6]))[:5]:
    print(f"   {ac:<12} {name:<13} {v}–{b}  anwesend {span:3d} min, gespielt {play:2d} min "
          f"= {100*play//span:2d}%   laengste Pause {mx} min")

# 6. Spiele je Team ---------------------------------------------------------
print("\n6. SPIELE JE TEAM (Gruppenphase, ohne Endrunde)")
per_ac = defaultdict(set)
for (ac,name), ms in teams.items():
    per_ac[ac].add((name, len([m for m in ms if m["phase"]=="Gruppe"])))
for ac in DUR:
    cnts = sorted({c for _,c in per_ac[ac]})
    ko = sorted({m["phase"] for m in R if m["ac"]==ac and m["phase"]!="Gruppe"})
    print(f"   {ac:<12} {min(cnts)}–{max(cnts)} Gruppenspiele je Team"
          f"   Endrunde: {', '.join(ko) if ko else 'keine'}")
