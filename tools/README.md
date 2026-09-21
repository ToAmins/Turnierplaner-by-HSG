# Werkzeuge

Nichts hiervon landet im Plugin-Paket (`.gitattributes` schließt `tools/` aus). Alles läuft mit
Python 3 ohne zusätzliche Pakete – außer `html2pdf.py`, das `websocket-client` braucht.

## Prüfungen – laufen bei jedem Push in GitHub Actions

| Befehl | Was es prüft |
|---|---|
| `php -l <datei>` | PHP-Syntax, in der CI gegen PHP 8.0 bis 8.4 |
| `python tools/phpcheck.py $(git ls-files '*.php')` | Klammern und Zeichenketten – für Rechner ohne PHP |
| `python tools/ctrlcheck.py` | unsichtbare Steuerzeichen in PHP/JS/CSS/HTML/Markdown |
| `node --check admin/js/ht-admin.js` | JavaScript-Syntax |
| `python tools/sim/run_all.py` | die Algorithmus-Prüfungen unten |

## `sim/` – Algorithmus-Prüfungen

Die Planungslogik (Spielplan, Schiri-Zuteilung, Tabellen, Sicherung) ist in Python nachgebildet.
Jede `check_*.py` rechnet Szenarien durch und endet mit Exit-Code 0 oder 1;
`run_all.py` führt alle aus. Die Nachbildungen müssen mit dem PHP-Code Schritt halten – wer
`find_slot()`, `book()` oder `earliest_fit()` ändert, ändert die passende Nachbildung mit.

| Datei | Prüft |
|---|---|
| `sim_scheduler.py` | Nachbildung des Planers (`HT_Scheduler`) |
| `sim_referees.py` | Nachbildung der Schiri-Zuteilung (`HT_Referees`) |
| `check_placement.py` | kollisionsfreie Platzierung, Mindestpause, Hallenrotation |
| `check_capacity_ko.py` | Kapazitätsgrenzen, KO-Spiele erst nach ihren Vorgängern |
| `check_backfill.py` | Regression: frühe Hallenzeiten werden nachträglich gefüllt |
| `check_grid_group_ko.py` | Anwurfraster und Endrunde nach Gruppenplätzen |
| `check_numbering.py` | chronologische Spielnummern |
| `check_replan.py` | eine Altersklasse neu planen, Rest bleibt stehen |
| `check_rest_wish.py`, `check_rest_spread.py` | Pausenwunsch der Mannschaften und seine Kosten |
| `check_referees.py`, `check_referees_edge.py` | Schiri-Zuteilung über einen Turniertag und Randfälle |
| `check_tiebreak.py` | Tabellenwertung bei Punktgleichheit |
| `check_backup.py` | Sicherung und Wiederherstellung |

## `analysis/` – Auswertungen, keine Tests

Skripte, mit denen Entscheidungen getroffen wurden. Sie bleiben, weil `CLAUDE.md` auf ihre
Ergebnisse verweist, prüfen aber nichts.

| Datei | Wozu |
|---|---|
| `rest_wish_strategies.py`, `rest_wish_floor.py` | Vergleich der Varianten für den Pausenwunsch (1.13.x) |
| `parallel_capacity.py` | wie viele Spiele bei gegebener Teamzahl überhaupt parallel laufen können |
| `audit_whc2026.py` | Auswertung eines echten Ablaufplans (Hallenbelegung, Pausen, Hallenwechsel) |

## Sonstiges

`html2pdf.py` erzeugt `docs/Turnierplaner-Handbuch.pdf` aus `docs/handbuch.html` über ein
installiertes Chrome (Pfad notfalls per Umgebungsvariable `CHROME`).
