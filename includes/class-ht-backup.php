<?php
defined('ABSPATH') || exit;

/**
 * Tournament backup and restore.
 *
 * Export writes one JSON file holding every row that belongs to a tournament;
 * import reads it back as a **new** tournament, so a restore never touches the
 * one that is currently running. That is the whole point: on a tournament day
 * you want the old state next to the broken one, not instead of it.
 *
 * Rows are copied at **table level** (`SELECT *`), not field by field through
 * the CRUD methods. A column added in a later version is then carried along by
 * itself, where a hand-written field list would quietly drop it — and a backup
 * that loses a column is worse than no backup. The import discards columns the
 * installed schema does not know, so a file from a newer version still restores
 * what it can.
 *
 * **The results-service tokens are deliberately not exported.** A token is a
 * live credential and the PIN is stored next to it, so a backup file lying in a
 * download folder would hand out write access to the scoreboard. Two tournaments
 * sharing one token string would collide anyway. After a restore the links are
 * created fresh in the Ergebnisdienst tab.
 */
class HT_Backup {

    /** Bumped only when the file layout itself changes, not with every release. */
    public const FORMAT = 1;

    /**
     * Every table that belongs to a tournament, in the order it must be written.
     *
     * `scope` is how export finds the rows: `[column, table]`, where a null
     * table compares the column against the tournament id and anything else
     * against the ids already exported from that table.
     * `fk`  maps each foreign key to the table it points at — all the import
     *       needs in order to renumber.
     * `req` lists the keys that must resolve; a row referencing something the
     *       file does not contain is skipped instead of being written with a
     *       dangling id.
     */
    private const PLAN = [
        'ht_venues' => [
            'scope' => ['tournament_id', null],
            'fk'    => ['tournament_id' => 'ht_tournaments'],
            'req'   => ['tournament_id'],
        ],
        'ht_age_categories' => [
            'scope' => ['tournament_id', null],
            'fk'    => ['tournament_id' => 'ht_tournaments'],
            'req'   => ['tournament_id'],
        ],
        'ht_teams' => [
            'scope' => ['tournament_id', null],
            'fk'    => ['tournament_id' => 'ht_tournaments', 'age_category_id' => 'ht_age_categories'],
            'req'   => ['tournament_id', 'age_category_id'],
        ],
        'ht_groups' => [
            'scope' => ['tournament_id', null],
            'fk'    => ['tournament_id' => 'ht_tournaments', 'age_category_id' => 'ht_age_categories'],
            'req'   => ['tournament_id', 'age_category_id'],
        ],
        'ht_group_teams' => [
            'scope' => ['group_id', 'ht_groups'],
            'fk'    => ['group_id' => 'ht_groups', 'team_id' => 'ht_teams'],
            'req'   => ['group_id', 'team_id'],
        ],
        'ht_age_category_venues' => [
            'scope' => ['age_category_id', 'ht_age_categories'],
            'fk'    => ['age_category_id' => 'ht_age_categories', 'venue_id' => 'ht_venues'],
            'req'   => ['age_category_id', 'venue_id'],
        ],
        'ht_age_category_phase_venues' => [
            'scope' => ['age_category_id', 'ht_age_categories'],
            'fk'    => ['age_category_id' => 'ht_age_categories', 'venue_id' => 'ht_venues'],
            'req'   => ['age_category_id', 'venue_id'],
        ],
        'ht_referee_crews' => [
            'scope' => ['tournament_id', null],
            'fk'    => ['tournament_id' => 'ht_tournaments'],
            'req'   => ['tournament_id'],
        ],
        'ht_referees' => [
            'scope' => ['tournament_id', null],
            'fk'    => ['tournament_id' => 'ht_tournaments', 'crew_id' => 'ht_referee_crews'],
            'req'   => ['tournament_id'],
        ],
        'ht_referee_age_categories' => [
            'scope' => ['referee_id', 'ht_referees'],
            'fk'    => ['referee_id' => 'ht_referees', 'age_category_id' => 'ht_age_categories'],
            'req'   => ['referee_id', 'age_category_id'],
        ],
        'ht_referee_availability' => [
            'scope' => ['referee_id', 'ht_referees'],
            'fk'    => ['referee_id' => 'ht_referees'],
            'req'   => ['referee_id'],
        ],
        'ht_matches' => [
            'scope' => ['tournament_id', null],
            'fk'    => [
                'tournament_id'   => 'ht_tournaments',
                'age_category_id' => 'ht_age_categories',
                'group_id'        => 'ht_groups',
                'home_team_id'    => 'ht_teams',
                'away_team_id'    => 'ht_teams',
                'venue_id'        => 'ht_venues',
                'referee_1_id'    => 'ht_referees',
                'referee_2_id'    => 'ht_referees',
            ],
            'req'   => ['tournament_id', 'age_category_id'],
        ],
    ];

    // -------------------------------------------------------------------------
    // Export
    // -------------------------------------------------------------------------

    /** The complete tournament as a nested array, or null if it does not exist. */
    public static function export(int $tournament_id): ?array {
        global $wpdb;

        $tournament = HT_Database::get_tournament($tournament_id);
        if (!$tournament) return null;

        $tables = ['ht_tournaments' => [$tournament]];
        $ids    = ['ht_tournaments' => [(int)$tournament['id']]];

        foreach (self::PLAN as $table => $spec) {
            [$col, $src] = $spec['scope'];

            if ($src === null) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}$table WHERE `$col` = %d ORDER BY id", $tournament_id
                ), ARRAY_A);
            } else {
                $parent = $ids[$src] ?? [];
                $rows = $parent
                    ? $wpdb->get_results(
                        "SELECT * FROM {$wpdb->prefix}$table
                         WHERE `$col` IN (" . implode(',', array_map('intval', $parent)) . ") ORDER BY id", ARRAY_A)
                    : [];
            }

            $rows           = $rows ?: [];
            $tables[$table] = $rows;
            $ids[$table]    = array_map(fn($r) => (int)$r['id'], $rows);
        }

        return [
            'format'  => self::FORMAT,
            'plugin'  => HT_VERSION,
            'created' => current_time('mysql'),
            'site'    => home_url(),
            'name'    => $tournament['name'],
            'tables'  => $tables,
        ];
    }

    /** Filename for the download — readable, sortable, safe. */
    public static function filename(array $data): string {
        $slug = sanitize_title($data['name'] ?? 'turnier') ?: 'turnier';
        return sprintf('turnierplaner-%s-%s.json', $slug, date_i18n('Y-m-d-Hi'));
    }

    // -------------------------------------------------------------------------
    // Import
    // -------------------------------------------------------------------------

    /**
     * Writes a backup back as a new tournament.
     *
     * @return array ['tournament_id' => int, 'counts' => [...], 'skipped' => int]
     *               or ['error' => string]
     */
    public static function import(array $data, string $new_name = ''): array {
        if ((int)($data['format'] ?? 0) !== self::FORMAT) {
            return ['error' => sprintf(
                'Die Datei hat das Format %s, erwartet wird %d. Sie stammt vermutlich aus einer anderen Plugin-Generation.',
                isset($data['format']) ? (string)$data['format'] : '–', self::FORMAT
            )];
        }

        $tables     = is_array($data['tables'] ?? null) ? $data['tables'] : [];
        $tournament = $tables['ht_tournaments'][0] ?? null;
        if (!is_array($tournament)) {
            return ['error' => 'Die Datei enthält kein Turnier.'];
        }

        $old_tid = (int)($tournament['id'] ?? 0);
        $row     = $tournament;
        unset($row['id']);
        $row['name']       = $new_name !== '' ? $new_name : self::restore_name((string)($row['name'] ?? 'Turnier'));
        $row['created_at'] = current_time('mysql');

        $new_tid = self::insert('ht_tournaments', $row);
        if (!$new_tid) {
            return ['error' => 'Das Turnier konnte nicht angelegt werden.'];
        }

        $map     = ['ht_tournaments' => [$old_tid => $new_tid]];
        $counts  = ['ht_tournaments' => 1];
        $skipped = 0;

        try {
            foreach (self::PLAN as $table => $spec) {
                foreach ((array)($tables[$table] ?? []) as $r) {
                    if (!is_array($r)) { $skipped++; continue; }

                    $old = (int)($r['id'] ?? 0);
                    unset($r['id']);

                    $drop = false;
                    foreach ($spec['fk'] as $col => $src) {
                        if (!array_key_exists($col, $r)) continue;
                        $r[$col] = self::remap($r[$col], $map[$src] ?? []);
                        if ($r[$col] === null && in_array($col, $spec['req'], true)) $drop = true;
                    }
                    if ($drop) { $skipped++; continue; }

                    // Group references live inside a string and are renumbered too.
                    if ($table === 'ht_matches') {
                        foreach (['home_source', 'away_source'] as $c) {
                            if (isset($r[$c])) $r[$c] = self::remap_source((string)$r[$c], $map['ht_groups'] ?? []);
                        }
                    }

                    $new = self::insert($table, $r);
                    if ($new) {
                        if ($old) $map[$table][$old] = $new;
                        $counts[$table] = ($counts[$table] ?? 0) + 1;
                    } else {
                        $skipped++;
                    }
                }
            }
        } catch (Throwable $e) {
            // Half a tournament is worse than none — take the fragment with it.
            HT_Database::delete_tournament($new_tid);
            return ['error' => 'Beim Einspielen ist ein Fehler aufgetreten. Es wurde nichts angelegt.'];
        }

        return [
            'tournament_id' => $new_tid,
            'name'          => $row['name'],
            'counts'        => $counts,
            'skipped'       => $skipped,
        ];
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private static function restore_name(string $name): string {
        return sprintf('%s (Sicherung %s)', $name, date_i18n('d.m.Y H:i'));
    }

    /** Old id to new id. An empty or unknown reference becomes NULL, never a stranger's row. */
    private static function remap($value, array $map): ?int {
        $old = (int)$value;
        if ($old <= 0) return null;
        return isset($map[$old]) ? (int)$map[$old] : null;
    }

    /** `group:<id>:<rank>` carries a group id; `match:<no>:winner` carries a match number, which is preserved. */
    private static function remap_source(string $source, array $groups): string {
        if (strpos($source, 'group:') !== 0) return $source;

        $parts = explode(':', $source);
        if (count($parts) !== 3) return $source;

        $new = self::remap($parts[1], $groups);
        return $new === null ? '' : 'group:' . $new . ':' . (int)$parts[2];
    }

    /**
     * Inserts one row, dropping anything the installed schema does not have.
     * That is what lets a file from a newer version restore everything the
     * current install can actually store.
     */
    private static function insert(string $table, array $row): int {
        global $wpdb;

        $known = self::columns($table);
        $clean = [];
        foreach ($row as $col => $value) {
            if (!in_array($col, $known, true)) continue;
            $clean[$col] = ($value === null || is_scalar($value)) ? $value : null;
        }
        if (empty($clean)) return 0;

        return $wpdb->insert("{$wpdb->prefix}$table", $clean) ? (int)$wpdb->insert_id : 0;
    }

    private static function columns(string $table): array {
        static $cache = [];
        global $wpdb;
        if (!isset($cache[$table])) {
            $cache[$table] = $wpdb->get_col("SHOW COLUMNS FROM {$wpdb->prefix}$table", 0) ?: [];
        }
        return $cache[$table];
    }
}
