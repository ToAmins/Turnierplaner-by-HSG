<?php defined('ABSPATH') || exit; ?>
    <?php if ($tab === 'backup'): ?>
    <?php
    $ht_counts = [
        'Altersklassen' => count($age_categories),
        'Hallen'        => count($venues),
        'Teams'         => count($teams),
        'Gruppen'       => count($groups),
        'Spiele'        => count($matches),
        'Schiedsrichter'=> count($referees),
    ];
    $ht_done = count(array_filter($matches, fn($m) => ($m['status'] ?? '') === 'finished'));
    ?>
    <div class="ht-tab-content">
        <h2>Sicherung</h2>
        <p class="description">
            Eine Sicherung ist eine einzelne <code>.json</code>-Datei mit dem <strong>kompletten
            Stand</strong> dieses Turniers – Altersklassen, Hallen, Teams, Gruppen, Spielplan,
            Ergebnisse und Schiedsrichter. Eingespielt wird sie immer als <strong>neues</strong>
            Turnier, nie über ein bestehendes. Der Stand von vorhin steht damit neben dem kaputten,
            nicht an seiner Stelle.
        </p>

        <div class="ht-plan-panel">
            <div class="ht-plan-head">
                <strong>Dieses Turnier sichern</strong>
                <span class="ht-plan-sub">
                    <?php
                    $parts = [];
                    foreach ($ht_counts as $label => $n) if ($n > 0) $parts[] = "$n $label";
                    echo esc_html(implode(' · ', $parts) ?: 'noch nichts angelegt');
                    if ($ht_done > 0) echo esc_html(sprintf(' · davon %d mit Ergebnis', $ht_done));
                    ?>
                </span>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ht-plan-body">
                <?php wp_nonce_field('ht_export_tournament'); ?>
                <input type="hidden" name="action" value="ht_export_tournament">
                <input type="hidden" name="tournament_id" value="<?php echo $tid; ?>">
                <button type="submit" class="button button-primary">Sicherung herunterladen</button>
            </form>
            <p class="description" style="margin:6px 0 0">
                Die Datei landet in Ihrem Download-Ordner. Nehmen Sie sie am Turniertag auf einen
                USB-Stick oder in die Cloud mit &ndash; sie nützt nur, wo Sie im Ernstfall drankommen.
            </p>
        </div>

        <h3>Wieder einspielen</h3>
        <p>
            Das Formular dafür steht unter
            <a href="<?php echo esc_url(admin_url('admin.php?page=ht-tournaments')); ?>"><strong>Turnierplaner → Turniere</strong></a>
            unterhalb der Liste. Dort ist es auch dann erreichbar, wenn hier gerade gar kein Turnier
            mehr steht.
        </p>

        <h3>Was drin ist – und was nicht</h3>
        <div class="ht-two-col">
            <div>
                <p><strong>Gesichert</strong></p>
                <ul class="ht-list">
                    <li>Turnier-Grunddaten, Zeiten, Umstellungspause</li>
                    <li>Altersklassen samt Hallen- und Endrundenzuweisung</li>
                    <li>Hallen, Teams (inkl. Logo-Zuordnung), Gruppen</li>
                    <li>Kompletter Spielplan mit Platzhaltern der Endrunde</li>
                    <li><strong>Eingetragene Ergebnisse</strong></li>
                    <li>Schiedsrichter, Gespanne, Freigaben, Verfügbarkeiten und Einteilungen</li>
                </ul>
            </div>
            <div>
                <p><strong>Nicht gesichert</strong></p>
                <ul class="ht-list">
                    <li><strong>Links des Ergebnisdienstes.</strong> Ein Link ist ein Zugang mit PIN –
                        in einer Datei im Download-Ordner hätte er nichts verloren. Nach dem
                        Einspielen im Reiter <em>Ergebnisdienst</em> neu erzeugen.</li>
                    <li><strong>Protokoll des Ergebnisdienstes.</strong> Es gehört zum Original;
                        in einer Kopie wäre es eine Behauptung.</li>
                    <li><strong>Bilddateien.</strong> Team-Logos bleiben in der WordPress-Mediathek;
                        die Kopie verweist auf dieselben Bilder.</li>
                </ul>
            </div>
        </div>

        <div class="notice notice-info inline" style="margin:14px 0">
            <p>
                <strong>Vor dem Turniertag:</strong> einmal sichern, wenn der Spielplan steht und
                geprüft ist. <strong>Am Turniertag:</strong> vor jedem größeren Eingriff
                (Neuplanung, Schiri-Zuteilung, Löschen einer Altersklasse) noch einmal &ndash; das
                dauert einen Klick und erspart im Zweifel den Nachmittag.
            </p>
        </div>

        <h3>Nach dem Einspielen</h3>
        <ol class="ht-list">
            <li>Die Kopie trägt einen eigenen Namen und eine <strong>eigene ID</strong>.</li>
            <li>Die Shortcodes auf Ihren Seiten zeigen weiter auf das alte Turnier. Soll die Kopie
                übernehmen, tauschen Sie dort die <code>id</code> &ndash; oder benennen Sie um und
                arbeiten mit der Kopie weiter.</li>
            <li>Links des Ergebnisdienstes neu erzeugen und die Aushänge tauschen.</li>
        </ol>
    </div>
    <?php endif; ?>
