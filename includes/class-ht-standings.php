<?php
defined('ABSPATH') || exit;

/**
 * Calculates standings for groups.
 * Scoring: Win = 2 pts, Draw = 1 pt, Loss = 0 pts.
 *
 * Points always come first. What separates teams on equal points is set per
 * tournament (`ht_tournaments.tiebreak`) and is either the direct comparison or
 * the goal difference — see break_tie().
 */
class HT_Standings {

    /** Punkte → direkter Vergleich → Tordifferenz (Regelfall im Handball). */
    public const TIEBREAK_HEAD = 'head_to_head';

    /** Punkte → Tordifferenz → direkter Vergleich. */
    public const TIEBREAK_DIFF = 'goal_diff';

    /**
     * Returns a sorted standings array for a group.
     *
     * @param int    $group_id
     * @param string $tiebreak  empty = take it from the group's tournament
     * @return array[] Each row: team_id, team_name, short_name, played, won, drawn, lost,
     *                 goals_for, goals_against, goal_diff, points
     */
    public static function get_group_standings(int $group_id, string $tiebreak = ''): array {
        global $wpdb;

        $teams = HT_Database::get_group_teams($group_id);
        if (empty($teams)) {
            return [];
        }

        if ($tiebreak === '') $tiebreak = self::tiebreak_of_group($group_id);

        $rows = [];
        foreach ($teams as $team) {
            $rows[$team['id']] = [
                'team_id'       => (int)$team['id'],
                'team_name'     => $team['name'],
                'short_name'    => $team['short_name'],
                'logo_id'       => !empty($team['logo_id']) ? (int)$team['logo_id'] : null,
                'played'        => 0,
                'won'           => 0,
                'drawn'         => 0,
                'lost'          => 0,
                'goals_for'     => 0,
                'goals_against' => 0,
                'goal_diff'     => 0,
                'points'        => 0,
            ];
        }

        $matches = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}ht_matches
             WHERE group_id = %d AND status = 'finished'
               AND home_score IS NOT NULL AND away_score IS NOT NULL",
            $group_id
        ), ARRAY_A) ?: [];

        foreach ($matches as $m) {
            $h = (int)$m['home_team_id'];
            $a = (int)$m['away_team_id'];
            $hs = (int)$m['home_score'];
            $as = (int)$m['away_score'];

            if (!isset($rows[$h]) || !isset($rows[$a])) continue;

            $rows[$h]['played']++;
            $rows[$a]['played']++;
            $rows[$h]['goals_for']     += $hs;
            $rows[$h]['goals_against'] += $as;
            $rows[$a]['goals_for']     += $as;
            $rows[$a]['goals_against'] += $hs;

            if ($hs > $as) {
                $rows[$h]['won']++;   $rows[$h]['points'] += 2;
                $rows[$a]['lost']++;
            } elseif ($hs < $as) {
                $rows[$a]['won']++;   $rows[$a]['points'] += 2;
                $rows[$h]['lost']++;
            } else {
                $rows[$h]['drawn']++; $rows[$h]['points']++;
                $rows[$a]['drawn']++; $rows[$a]['points']++;
            }
        }

        foreach ($rows as &$row) {
            $row['goal_diff'] = $row['goals_for'] - $row['goals_against'];
        }
        unset($row);

        return self::sort_rows(array_values($rows), $matches, $tiebreak);
    }

    /**
     * Points first, then whatever the tournament says.
     *
     * Teams on equal points form a block, and only within that block does the
     * chosen criterion decide. That is the whole point of the direct comparison:
     * it is a statement about *these* teams, so it may never reach across a block
     * boundary and reorder somebody who has more points.
     */
    private static function sort_rows(array $rows, array $matches, string $tiebreak): array {
        usort($rows, static function ($a, $b) {
            return ($b['points'] <=> $a['points']) ?: strcmp($a['team_name'], $b['team_name']);
        });

        $out = [];
        $n   = count($rows);
        for ($i = 0; $i < $n;) {
            $j = $i;
            while ($j + 1 < $n && $rows[$j + 1]['points'] === $rows[$i]['points']) $j++;

            $block = array_slice($rows, $i, $j - $i + 1);
            if (count($block) > 1) $block = self::break_tie($block, $matches, $tiebreak);

            foreach ($block as $row) $out[] = $row;
            $i = $j + 1;
        }
        return $out;
    }

    /** Orders one block of teams that are level on points. */
    private static function break_tie(array $block, array $matches, string $tiebreak): array {
        $mini  = self::mini_table(array_column($block, 'team_id'), $matches);
        $order = $tiebreak === self::TIEBREAK_DIFF ? ['diff', 'head'] : ['head', 'diff'];

        usort($block, static function ($a, $b) use ($order, $mini) {
            foreach ($order as $criterion) {
                if ($criterion === 'head') {
                    if ($mini === null) continue;   // not everybody has met yet
                    $cmp = [$mini[$b['team_id']]['points'], $mini[$b['team_id']]['diff'], $mini[$b['team_id']]['for']]
                       <=> [$mini[$a['team_id']]['points'], $mini[$a['team_id']]['diff'], $mini[$a['team_id']]['for']];
                } else {
                    $cmp = [$b['goal_diff'], $b['goals_for']] <=> [$a['goal_diff'], $a['goals_for']];
                }
                if ($cmp !== 0) return $cmp;
            }
            return strcmp($a['team_name'], $b['team_name']);
        });

        return $block;
    }

    /**
     * A table built from the matches **among the tied teams only**.
     *
     * With three or more teams level, "who beat whom" has no answer on its own —
     * A beats B, B beats C, C beats A is an ordinary group result. The rule that
     * resolves it is a table over those matches: points, then goal difference,
     * then goals scored, all counted within the block.
     *
     * Returns null while any pair in the block has not played yet. A direct
     * comparison over half the matches would order a live table by an argument
     * that does not exist yet; the next criterion is the honest answer until the
     * group is complete.
     */
    private static function mini_table(array $team_ids, array $matches): ?array {
        $ids  = array_flip($team_ids);
        $mini = [];
        foreach ($team_ids as $id) $mini[$id] = ['points' => 0, 'for' => 0, 'against' => 0, 'diff' => 0];

        $met = [];
        foreach ($matches as $m) {
            $h = (int)$m['home_team_id'];
            $a = (int)$m['away_team_id'];
            if (!isset($ids[$h]) || !isset($ids[$a])) continue;

            $hs = (int)$m['home_score'];
            $as = (int)$m['away_score'];

            $met[$h < $a ? "$h-$a" : "$a-$h"] = true;

            $mini[$h]['for'] += $hs; $mini[$h]['against'] += $as;
            $mini[$a]['for'] += $as; $mini[$a]['against'] += $hs;

            if ($hs > $as)      $mini[$h]['points'] += 2;
            elseif ($hs < $as)  $mini[$a]['points'] += 2;
            else              { $mini[$h]['points']++; $mini[$a]['points']++; }
        }

        $pairs = count($team_ids) * (count($team_ids) - 1) / 2;
        if (count($met) < $pairs) return null;

        foreach ($mini as &$row) $row['diff'] = $row['for'] - $row['against'];
        unset($row);

        return $mini;
    }

    /** The tournament's rule, resolved from a group. Cached per request. */
    private static function tiebreak_of_group(int $group_id): string {
        static $cache = [];
        if (isset($cache[$group_id])) return $cache[$group_id];

        $group      = HT_Database::get_group($group_id);
        $tournament = $group ? HT_Database::get_tournament((int)$group['tournament_id']) : null;

        return $cache[$group_id] = self::normalise($tournament['tiebreak'] ?? '');
    }

    /** Anything unknown falls back to the handball default. */
    public static function normalise(?string $value): string {
        return $value === self::TIEBREAK_DIFF ? self::TIEBREAK_DIFF : self::TIEBREAK_HEAD;
    }

    /** The sentence that belongs above every table, so nobody has to guess. */
    public static function tiebreak_note(?string $tiebreak): string {
        return self::normalise($tiebreak) === self::TIEBREAK_DIFF
            ? 'Bei Punktgleichheit entscheidet zuerst die Tordifferenz, dann der direkte Vergleich.'
            : 'Bei Punktgleichheit entscheidet zuerst der direkte Vergleich, dann die Tordifferenz.';
    }

    /**
     * Returns standings for all groups of an age category, keyed by group_id.
     */
    public static function get_age_category_standings(int $age_category_id, string $tiebreak = ''): array {
        $groups = HT_Database::get_groups_by_age_category($age_category_id);
        $result = [];
        foreach ($groups as $group) {
            $result[(int)$group['id']] = [
                'group'     => $group,
                'standings' => self::get_group_standings((int)$group['id'], $tiebreak),
            ];
        }
        return $result;
    }
}
