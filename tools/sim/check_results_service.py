# -*- coding: utf-8 -*-
"""Spiegel der Regeln des Ergebnisdienstes (1.15.2).

Drei Entscheidungen, die im Plugin auseinanderliegen und hier zusammen
geprueft werden, weil sie zusammen die Sicherheit des oeffentlichen Links
ausmachen:

  * HT_Results_Service::expires_on() / expired()
        Ein Link gilt bis VALID_DAYS_AFTER_END Tage nach dem letzten
        Turniertag. Ohne Datum laeuft er nicht ab - es gibt nichts zu rechnen.
  * HT_Results_Service::pin_problem()
        Mindestens PIN_MIN_LEN Ziffern. Buchstaben werden abgelehnt und nicht
        weggeschnitten, sonst entstuende aus "Hallo" eine PIN-lose Seite.
  * HT_Service_Page::score()
        Ein leeres Torfeld ist keine Null. (int)'' war 0, und damit wurde ein
        gar nicht eingetragenes Ergebnis als 0:0 bestaetigt.
"""
import datetime
import sys

VALID_DAYS_AFTER_END = 2
PIN_MIN_LEN = 6

fails = []


def check(label, ok, detail=''):
    print(('  OK   ' if ok else '  FEHL ') + label + (('  -> ' + detail) if detail and not ok else ''))
    if not ok:
        fails.append(label)


# ---------------------------------------------------------------------------
# Gueltigkeit
# ---------------------------------------------------------------------------
def expires_on(date_end, date_start):
    """Letzter Tag, an dem ein Link des Turniers noch funktioniert."""
    last = date_end or date_start or ''
    if not last:
        return None
    d = datetime.date.fromisoformat(last) + datetime.timedelta(days=VALID_DAYS_AFTER_END)
    return d.isoformat()


def expired(today, date_end, date_start):
    until = expires_on(date_end, date_start)
    return until is not None and today > until


print('=' * 78)
print('Gueltigkeit: Turnier 04.-06.09.2026, Karenz %d Tage' % VALID_DAYS_AFTER_END)
print('=' * 78)

END, START = '2026-09-06', '2026-09-04'
check('letzter gueltiger Tag ist der 08.09.',
      expires_on(END, START) == '2026-09-08', str(expires_on(END, START)))
check('waehrend des Turniers gueltig', not expired('2026-09-05', END, START))
check('am letzten Turniertag gueltig', not expired(END, END, START))
check('am Karenztag selbst noch gueltig', not expired('2026-09-08', END, START))
check('einen Tag spaeter abgelaufen', expired('2026-09-09', END, START))
check('Monate spaeter abgelaufen', expired('2026-12-22', END, START))
check('ein Jahr spaeter abgelaufen - der Dauerlink war genau der Befund',
      expired('2027-05-01', END, START))

print()
print('Sonderfaelle')
check('ohne Enddatum zaehlt der Turnierbeginn',
      expires_on('', START) == '2026-09-06', str(expires_on('', START)))
check('ohne jedes Datum laeuft nichts ab',
      expires_on('', '') is None and not expired('2099-01-01', '', ''))
check('eintaegiges Turnier: Datum gleich, Karenz zaehlt trotzdem',
      expires_on('2026-09-04', '2026-09-04') == '2026-09-06')
check('Monatswechsel wird korrekt gerechnet',
      expires_on('2026-09-30', '2026-09-30') == '2026-10-02',
      str(expires_on('2026-09-30', '2026-09-30')))
check('Jahreswechsel wird korrekt gerechnet',
      expires_on('2026-12-31', '2026-12-31') == '2027-01-02',
      str(expires_on('2026-12-31', '2026-12-31')))
check('Datumsvergleich als Text ist in ISO-Schreibweise korrekt',
      '2026-09-09' > '2026-09-08' and not ('2026-10-01' < '2026-09-30'))


# ---------------------------------------------------------------------------
# PIN
# ---------------------------------------------------------------------------
def pin_problem(pin):
    raw = pin.strip()
    digits = ''.join(c for c in raw if c.isdigit())
    if raw == '':
        return ''
    if digits == '':
        return 'nur Ziffern'
    if len(digits) < PIN_MIN_LEN:
        return 'zu kurz'
    return ''


print()
print('=' * 78)
print('PIN: mindestens %d Ziffern' % PIN_MIN_LEN)
print('=' * 78)

check('gar keine PIN bleibt erlaubt', pin_problem('') == '')
check('nur Leerzeichen gilt als keine PIN', pin_problem('   ') == '')
check('vierstellig wird abgelehnt', pin_problem('4711') == 'zu kurz')
check('fuenfstellig wird abgelehnt', pin_problem('47110') == 'zu kurz')
check('sechsstellig wird angenommen', pin_problem('418207') == '')
check('achtstellig wird angenommen', pin_problem('41820799') == '')
check('Trennzeichen zaehlen nicht mit', pin_problem('418 207') == '')
check('zu kurz bleibt zu kurz, auch mit Trennzeichen', pin_problem('47-11') == 'zu kurz')
check('Buchstaben werden abgelehnt statt weggeschnitten',
      pin_problem('Hallo') == 'nur Ziffern', pin_problem('Hallo'))
check('eine PIN aus Buchstaben wird nie zur PIN-losen Seite',
      pin_problem('Hallo') != '')

print()
print('Bestandsdaten')
check('eine gespeicherte vierstellige PIN gilt als zu kurz', pin_problem('4711') != '')
check('eine leere gespeicherte PIN ist nicht "zu kurz", sondern keine',
      pin_problem('') == '')


# ---------------------------------------------------------------------------
# Torzahlen aus dem Formular
# ---------------------------------------------------------------------------
def score(raw):
    # Wie ctype_digit(): nur ASCII-Ziffern. str.isdigit() waere laxer und
    # wuerde z.B. hochgestellte Ziffern durchlassen, die int() dann sprengen.
    raw = (raw or '').strip()
    if raw == '' or any(c not in '0123456789' for c in raw):
        return None
    return int(raw)


print()
print('=' * 78)
print('Torzahlen: ein leeres Feld ist keine Null')
print('=' * 78)

check('leeres Feld ergibt keine Zahl', score('') is None)
check('Leerzeichen ergeben keine Zahl', score('   ') is None)
check('fehlendes Feld ergibt keine Zahl', score(None) is None)
check('eine getippte Null bleibt eine Null', score('0') == 0)
check('0:0 bleibt eintragbar, wenn es wirklich getippt wurde',
      score('0') == 0 and score('0') is not None)
check('normale Zahl', score('23') == 23)
check('Leerzeichen rundherum stoeren nicht', score(' 7 ') == 7)
check('Buchstaben ergeben keine Zahl', score('x') is None)
check('negative Eingabe ergibt keine Zahl', score('-1') is None)
check('Komma ergibt keine Zahl', score('1,5') is None)

print()
print('=' * 78)
print('ALLE PRUEFUNGEN BESTANDEN' if not fails else 'FEHLGESCHLAGEN: ' + ' | '.join(fails))

if __name__ == '__main__':
    sys.exit(1 if fails else 0)
