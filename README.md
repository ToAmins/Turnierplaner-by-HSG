# Handball Turnierplaner

WordPress-Plugin für Handballturniere: Altersklassen, Hallen, Teams, Gruppen, ein
kollisionsfreier Gesamtspielplan über alle Hallen, Endrunden mit Platzierungsspielen,
Schiedsrichter-Einteilung, Ergebnisdienst ohne WordPress-Login und Sicherung.

Das Benutzerhandbuch liegt unter [`docs/handbuch.html`](docs/handbuch.html)
(als PDF: `docs/Turnierplaner-Handbuch.pdf`).

## Installation

Den Ordner nach `wp-content/plugins/handball-turnierplaner/` kopieren und im Backend
aktivieren. Die Datenbank wird beim ersten Aufruf nach jedem Versionssprung
automatisch nachgezogen.

## Plugin-Paket bauen

```bash
git archive -o handball-turnierplaner.zip --prefix=handball-turnierplaner/ HEAD
```

`.gitattributes` hält Entwicklungswerkzeuge, Handbuch und Repository-Dateien aus dem
Paket heraus – das Zip enthält genau das, was auf den Server gehört, und lässt sich
im Backend unter *Plugins → Installieren → Plugin hochladen* einspielen.

## Entwicklung

Es gibt keinen Build-Schritt und kein PHP auf dem Entwicklungsrechner. Geprüft wird mit:

```bash
python tools/phpcheck.py $(find . -name '*.php')    # Klammern und Zeichenketten
node --check admin/js/ht-admin.js                   # JavaScript-Syntax
```

`tools/sim/` enthält Python-Spiegel der Algorithmen – Planer, Schiedsrichter-Zuteilung,
Nummerierung, Einzellauf, Pausenwunsch, Tabellenwertung, Sicherung. Jede
`run_*.py` endet mit `ALLE PRUEFUNGEN BESTANDEN` oder nennt, was fehlschlägt:

```bash
cd tools/sim && for f in run_*.py; do python "$f" | tail -1; done
```

Das PDF-Handbuch entsteht aus der HTML-Fassung über die installierte Chrome-Instanz:

```bash
python tools/html2pdf.py docs/handbuch.html docs/Turnierplaner-Handbuch.pdf
```

Liegt Chrome nicht am Standardort, den Pfad per Umgebungsvariable `CHROME` angeben.

Architektur, Konventionen und die Entscheidungen hinter dem Planer stehen in
[`CLAUDE.md`](CLAUDE.md).

## Unterstützen

Das Plugin ist kostenlos und bleibt es. Wer die Weiterentwicklung unterstützen möchte:
[paypal.me/kaminskitom](https://paypal.me/kaminskitom).

## Lizenz

GPL v2 oder später – der vollständige Lizenztext liegt in [`LICENSE`](LICENSE).

© Tom Kaminski, HSG Annen-Rüdinghausen
