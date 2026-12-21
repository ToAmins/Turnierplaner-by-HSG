# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**Handball Turnierplaner** is a WordPress plugin (current version: 1.15.2) for organizing handball tournaments: teams, halls, age categories, groups, schedules, results, and frontend display via shortcodes.

No build step. PHP is served by WordPress; JS/CSS are plain files with no bundler. To install, copy or symlink the plugin folder into `wp-content/plugins/` and activate it.

**There is no PHP binary on the dev machine** — syntax is checked by GitHub Actions (`.github/workflows/ci.yml`, `php -l` on 8.0–8.4) on every push. The plugin folder is a git repository (branch `main`, history starts at 1.15.0); `_backup/` next to it holds the snapshots from before version control. Verify with the tooling in `tools/`, described under *Verification*.

**The repository is public** at <https://github.com/ToAmins/Turnierplaner-by-HSG>. Keep machine names, share paths, tokens and anything else internal out of every tracked file, this one included - the dev environment is described in general terms on purpose.

**The repository may sit on a network share.** Its owner then differs from the local Windows account and git refuses to work there with *detected dubious ownership*. The lasting fix is a `safe.directory` entry in the user's global git config - that is the user's decision, not one to make on their behalf. Until it exists, pass the exception per call, using the UNC form of the working directory rather than the mapped drive letter: `git -c safe.directory='%(prefix)//server/share/path/to/handball-turnierplaner' ...`

## Architecture

### Entry Point & Boot

`handball-turnierplaner.php` defines constants and bootstraps on `plugins_loaded`. It triggers `HT_Database::install()` on every version bump by comparing `get_option('ht_db_version')` against `HT_VERSION` — **bumping `HT_VERSION` is the migration mechanism**. There is no separate migration runner.

### Class Responsibilities

| Class | File | Role |
|---|---|---|
| `HT_Database` | `includes/class-ht-database.php` | Schema, CRUD, pairing builders, per-group generation, collisions, KO/group advancement |
| `HT_Scheduler` | `includes/class-ht-scheduler.php` | Tournament-wide planning across all halls and age categories |
| `HT_Referees` | `includes/class-ht-referees.php` | Referee assignment onto a finished schedule, plus display names |
| `HT_Backup` | `includes/class-ht-backup.php` | Tournament export/import as a single JSON file |
| `HT_Admin` | `admin/class-ht-admin.php` | Menu, assets, AJAX handlers, `admin_post_*` form handlers |
| `HT_Shortcodes` | `public/class-ht-shortcodes.php` | Five frontend shortcodes |
| `HT_Results_Service` | `includes/class-ht-results-service.php` | Tokens, scoped match list, logged score writes |
| `HT_Service_Page` | `public/class-ht-service-page.php` | Public entry page `[ht_ergebnisdienst]` |
| `HT_Standings` | `includes/class-ht-standings.php` | In-memory standings (Win=2, Draw=1, Loss=0) and the tiebreak rules |

`HT_Database`, `HT_Standings`, `HT_Scheduler`, `HT_Referees` and `HT_Backup` load on every request; `HT_Shortcodes` and `HT_Admin` load conditionally in `plugins_loaded`.

### Database Schema (14 tables, all prefixed `ht_`)

Core: `ht_tournaments`, `ht_age_categories`, `ht_venues`, `ht_teams`, `ht_groups`, `ht_group_teams`, `ht_matches`.

Added in 1.3.x – 1.5.x:
- `ht_age_category_venues` — which halls an age category may use. **No rows = all halls allowed.**
- `ht_age_category_phase_venues` — hall overrides per phase (`phase_key` ∈ {ko, final, 3rd_place, 5th_place, 7th_place}), so the final can use the big hall and the placement matches a smaller one.
- `ht_referee_crews`, `ht_referees`, `ht_referee_age_categories`, `ht_referee_availability` — referees (1.10.0). `ht_referees` carries `first_name`/`last_name` **and** a `name` kept in sync with them, so the joins in `get_matches()` still work for rows written before the split.
- `ht_result_tokens`, `ht_result_log` — the results service (1.8.0).

### Results service — the security model

A token is **not** protected by staying secret; a printed QR at the scorer's table never is. It is protected by what it can reach: `HT_Results_Service::matches_for()` is the single gate, and `save_score()` re-runs it via `get_match_for()` so a forged `match_id` in the POST cannot cross into another hall, another tournament, a placeholder match, or a match more than 30 minutes before throw-off. **Any new entry point must go through `get_match_for()`** — never trust the posted id.

The page is deliberately JavaScript-free: sports halls have poor coverage, and a plain form either posts or shows an error. The PIN is carried in an HttpOnly cookie holding `hash_hmac(token|pin, wp_salt('auth'))`, so it never ends up in a URL or in browser history. No IP is logged — the token label already identifies the hall, and storing IPs would make this personal data for no operational gain.

**A link is not valid forever** (1.15.2). `expires_on()` puts the last usable day at the tournament's `date_end` (or `date_start` when there is none) plus `VALID_DAYS_AFTER_END` (2); `expired()` compares that to today, and `find_token()` refuses an expired token like an unknown one. A tournament with no dates never expires — there is nothing to count from, and silently killing such a link would be worse than leaving it. `find_token()` reports *why* through a by-ref `$reason` (`unknown` / `blocked` / `expired`) so the public page can say "Turnier beendet" instead of "Link ungültig" without a second query; every caller that ignores `$reason` is still safe, because an unusable token is null either way. The old behaviour was found in a review: a link from a 2025 tournament still overwrote that tournament's scores in 2026.

**The PIN must have at least `PIN_MIN_LEN` (6) digits** — `pin_problem()` is the single rule, used by `create_token()`, `set_pin()` and the admin form, and `create_token()` writes nothing when it complains. The length is what makes the attempt limit below actually hold: that limit reads a transient and writes it back as two steps, so simultaneous requests can slip past it, and a six-digit PIN makes that irrelevant instead of locking the counter. `pin_problem()` judges the **raw** input before digits are stripped, because stripping turns "Hallo" into no PIN at all and the link would go out looking protected. `set_pin()` changes the PIN without touching the token, which logs every device out by construction — the cookie proves `token|pin`.

Two limits, both counted **per token in fixed windows** (the window is part of the transient key, so a count starts fresh instead of a re-set transient pushing its own expiry forward — the pre-1.15.1 rate limit did exactly that and promised "one minute" while locking for an hour): at most `RATE_LIMIT` (120) score writes per clock hour, and `PIN_MAX_FAILS` (10) wrong PINs per `PIN_WINDOW_MIN` (15) minutes via `check_pin()`. Per token rather than per device because no IP is stored; the accepted cost is that someone holding a link can block *new* PIN logins for one window, while devices that already carry the PIN cookie keep working. Both messages name the wall-clock time the window ends (`window_end()`). The PIN is stored in plain text on purpose — the printed sheet shows it next to the link.

`HT_Database::venue_levels_for_phase()` returns the chain as **preference levels**, most specific first: phase override → knockout override → age category → every hall (duplicate levels collapsed). `find_slot()` walks them and stops at the first level that yields a slot, reporting a warning when it had to widen. **The chain ends at the age category's hall list** — that is a deliberate restriction, not a preference; an earlier version appended an "any hall" level and spilled group matches into a hall the organiser never assigned. This matters: a hall assigned to the final is a wish, not a reason to drop the match — an earlier version returned one flat list and silently lost a third-place match whose designated hall was fully booked.

Venue selection is therefore per *job*, not per age category — do not hoist it back into `$common` in `collect_jobs()`.

**Changeover is per age category** (`HT_Database::changeover_for()`), the tournament value being the default. Each venue booking stores its own changeover as a third interval element, and `clashes()` takes `max()` of both — two categories sharing a hall get the longer gap. **Prerequisite gap = `max(changeover, min_rest)`, not the changeover alone.** Whoever qualifies out of a prerequisite match has just played, and because the participants of a knockout match are still placeholders they never appear in `team_busy` — so nothing else enforces their rest. An earlier version used the changeover only and gave every third-place match a 10-minute turnaround after the group phase.

Two ordering guarantees the scheduler must keep:
- **`not_before`** — each placement match may throw off together with the next one down the chain (`7th_place → 5th_place → 3rd_place → final`) but never earlier. Build order alone is not enough once the two sit in different halls.
- **`sync_finals`** — age categories flagged for a joint award ceremony have their final round held back and replanned from a common floor (`apply_sync_floor()`), so the block does not scatter across the afternoon. Within the block the halls decide the order; forcing all third-place matches ahead of all finals was tried and reverted, because it leaves a hall idle for a whole round — steering that belongs in the per-age-category hall assignment instead. The floor is keyed on **date *and* time window**, never date alone: a tournament day is routinely split into a morning and an afternoon block with separate ceremonies, and a date-only key drags the morning finals past their own window end, where they become unplaceable and vanish.

Key columns beyond the obvious:
- `ht_age_categories`: `mode` ∈ {group, ko, group_ko}, `window_start/end`, `play_date`, `min_rest_minutes` (hard), `rest_target_minutes` (soft wish, 0 = off), `sync_start` (throw-off grid), `sync_finals` (joint ceremony block), `ko_format` ∈ {cross, final, none}, `referee_count`, `has_third_place`, `has_fifth_place`, `has_seventh_place`, `changeover_duration` (NULL = inherit from the tournament)
- `ht_tournaments`: `tiebreak`, `revision_active` / `revision_note` (the public "schedule under revision" notice)
- `ht_venues`: `time_start/end` (opening window), `sort_order`
- `ht_matches`: `phase` ∈ {group, ko, quarterfinal, semifinal, final, 3rd_place, 5th_place, 7th_place}, `match_label` (free text), `home_placeholder`/`away_placeholder` (display), `home_source`/`away_source` (machine-readable), `referee_1_id`/`referee_2_id`, `is_manual` (added by hand — see *Running-tournament edits*)

**Migrations are additive only** (`dbDelta`). Never drop or rename columns.

### Placeholder sources — important

Progression uses `home_source`/`away_source`, not the display label:
- `match:<match_number>:winner|loser` — progression inside a KO bracket
- `group:<group_id>:<rank>` — a place in a group table

This survives an organiser renaming a `match_label`. `advance_ko_winner()` keeps a **label-matching fallback** for matches generated before 1.3.1 — do not remove it.

`reset_match_result()` is the mirror image and must stay symmetric: clearing a score also withdraws whatever was derived from it — the winner/loser that advanced, and, via `advance_group_positions()`, every finals slot filled from a group table that is no longer complete. `advance_group_positions()` therefore both fills *and* clears; an early version only filled and left stale teams in the final.

### Pairing builders vs. placement

Pairing and time assignment are deliberately separate:
- `build_round_robin_pairs(group_id)` — rotating round-robin, byes skipped
- `build_ko_structure(group_id)` — bracket incl. later rounds; references siblings by `seq`, not match number (numbers only exist at persist time)
- `build_group_ko_finals(ac_id)` — final round for `group_ko` mode, referencing group table positions. The placement matches are built **low place first** (7 → 5 → 3 → final); that build order is the `seq` tiebreak that keeps them in sequence when they throw off simultaneously. Each is skipped when the groups are too small rather than emitting an unfillable placeholder. With all three enabled an eight-team field plays out every placing.

Both `HT_Database::persist_jobs_sequentially()` (per-group button) and `HT_Scheduler` consume these. Never duplicate bracket logic.

### HT_Scheduler

Greedy list scheduling. `generate_tournament()` and `generate_age_category()` are both thin wrappers over `run($tid, $only_ac, $opts)`; `$only_ac` of 0 is the whole tournament, anything else restricts **both the clearing and the planning** to that category.

1. Collect all jobs (group phase + `group_ko` finals) with duration, allowed halls, day, window, grid — filtered to `$only_ac` when set.
2. Sort **round-major** (`round`, `ac_sort`, `ac_id`, `seq`) so every age category advances through the day together.
3. `seed_state()` fills the occupancy from the matches that survived the clearing.
4. For each job, find the earliest feasible hall/time; book it — collecting placements, not writing them.
5. `number_jobs()` numbers the new matches, `persist()` writes them, `renumber()` pulls the whole tournament back into one contiguous run.

**`seed_state()` is what makes a partial re-plan possible**, and it closes an older hole on the full one: with "keep finished matches" the state used to start empty, so a new match could be booked on top of a hall a played match still occupied.

**`renumber($tid)`** re-sorts every match of the tournament by the clock and renumbers from 1. It rewrites `match:<no>:winner` sources in the same pass and **regenerates the display text from the source** rather than patching it — `match:47:loser` is the authority, "Verlierer Sp. 47" only its rendering. Matches generated before 1.3.1 carry the reference in the text alone; those get the number patched in place (with `\b` boundaries, or "Sp. 5" would also hit "Sp. 51") so `advance_ko_winner()`'s label fallback keeps working. An unknown number is left alone — rewriting it would turn a visibly broken reference into an invisibly wrong one.

**Match numbers are assigned last, ordered by the clock** (`slot start`, `ac_sort`, `ac_id`, `seq`). Numbering by job order was tried and was wrong: the planner backfills morning gaps with jobs it reaches late, so round-major numbering jumps around the day — and across days as soon as one age category plays Friday and its next round Saturday (a live tournament showed 1, 20, 39 on day one). Numbering later is safe because nothing in placement reads a number: `find_slot()` keys on `$job['key']`, and `$numbers` is used only by `persist()`, which builds `match_number` **and** the `match:<no>:winner` sources from the same map, so both stay consistent by construction. Unplaced jobs are numbered after the placed ones — never written, but a placeholder pointing at one still resolves, and the persisted range stays gap-free.

Chronological numbering keeps the invariants the old order gave for free: a prerequisite ends before its dependent starts, so it gets the lower number; a placement chain that throws off simultaneously falls back to `seq`, which is built low-place-first.

**Occupancy is tracked as interval lists (`venue_busy`, `team_busy`), not a "next free" pointer.** A pointer can only move forward, which made a hall unusable in the morning once any age category booked it for the afternoon — that bug stranded whole age categories. `earliest_fit()` tests the window start plus each blocking interval's release time, so gaps get backfilled.

**The team rest wish** (`rest_target_minutes`, per age category, 0 = off) is the soft counterpart to the hard `min_rest_minutes`. `find_slot_in()` **tries it as if it were a hard rest first** — the earliest slot where both teams actually get the break — and only falls back to the hard minimum when no such slot exists. Four things were learned the expensive way here:

- **Scoring alone is too weak.** The first version only added a shortfall term to the candidate score and capped the deferral at one turn of the field. On the live seven-team field it changed nothing: a run of four back-to-back matches survived it. What breaks such a run is the *first* pass: when a match moves off a slot, the pairing that fills it is one whose teams have rested.
- **Score the worse-off team, not the sum.** Summing the two teams' shortfalls lets a slot win that gives one team a long break and the other none — exactly the complaint the wish answers. `rest_shortfall()` returns the `max`.
- **A team never gets less than the changeover.** `find_slot_in()` uses `max(min_rest, changeover)` as the hard floor; with a minimum rest of 0 a team could otherwise walk straight off one field onto the other.
- **The wish may neither cost a match nor make the plan denser.** `run()` always plans a second time with the targets zeroed and keeps that when the wish run has more unplaced matches *or* the same number but more team gaps at or below the changeover (`place_all()` counts those as `back`). Both failure modes were observed in simulation. That is why the placement loop lives in `place_all()` — it must be runnable twice from the same seeded state.

The candidate instants are the window start and each blocking interval's release. **Those alone are not enough** for the fallback's alternatives: once a field is free for the rest of the day there are no further releases, so `feasible_starts()` additionally offers `first + k × (duration + changeover)`.

There is a hard structural limit worth knowing before chasing a scheduling bug: on `F` fields `2F` teams are busy at once, so a category of `n` teams has `n - 2F` free for the next slot. At `n = 7, F = 2` that is 3 — one match — and the schedule alternates 2/1/2/1 by necessity. More fields do not help there. The levers are the time window, the game length and the group size; `tools/sim/check_rest_spread.py` computes this, `tools/analysis/parallel_capacity.py` explains it.

`sync_start` snaps candidate times up to a grid (duration + changeover) anchored at the age category's window start, so parallel fields throw off together.

Returns `['placed', 'unplaced', 'warnings']`. Unplaceable matches are **named per age category**, never dropped silently.

### HT_Referees

A separate pass that runs **after** the schedule stands and never moves a throw-off — an organiser adjusts single rows all day, and re-running the assignment must stay safe. Same greedy shape as the scheduler: order the matches, place each one, report honestly.

**Occupancy is per person, never per unit.** The same referee officiates in a crew in one age category and alone in another; only a per-person view catches the clash that creates. `crew_id` is the fixed partnership, and `units_for()` drops a whole crew when only one member is cleared for the category — splitting a fixed crew is exactly what the organiser ruled out by naming a partner.

Three hard rules (eligibility, availability, no overlap) and everything else is scoring. **The rest period is deliberately soft**: if it cannot be met the match still gets referees and `rest_complaints()` names who is short. Weights are `W_LOAD 100 > W_TEAM 40 > W_HALL 8`, plus a flat `W_REST 250` (+3/min) that doubles when the short break also means changing halls — among bad options, prefer the one who at least stays put. Matches are ordered chronologically but **scarcest age category first** within a minute, so a category with one cleared crew is served before one with four.

`short_names()` is the single source of referee labels (surname only; first name added — for *all* of them — when a surname repeats in the tournament). Everything that prints a referee goes through it: frontend, schedule tab, inline editor.

**The public page shows the label and nothing else.** Until 1.15.2 `render_schedule_table()` wrapped it in a `title` attribute carrying both full names, which published every referee's first name — youth referees included — on a page anyone can read. Do not add a tooltip, `aria-label` or data attribute with the full name back; the backend is where full names belong.

**Availability semantics:** no rows at all = available throughout (the legacy and new-referee default); once any row exists the list is exhaustive and a day without a row is a day off. `handle_save_referee()` therefore *refuses* a submission with no day ticked instead of writing an empty list, which would silently mean the opposite.

### HT_Backup

Export writes one JSON file with every row belonging to a tournament; import writes it back as a **new** tournament. Restoring never overwrites the running one — on a tournament day you want the old state *next to* the broken one.

Rows are copied at **table level** (`SELECT *`), not through the CRUD methods. That is the one deliberate exception to "all data goes through HT_Database", and the reason is durability: a column added in a later version rides along by itself, where a hand-written field list would quietly drop it. `insert()` intersects each row with `SHOW COLUMNS`, so a file from a newer install still restores everything this schema can hold.

`PLAN` is the whole thing: per table a `scope` (how export finds the rows), an `fk` map (which table each foreign key points at, so import can renumber) and `req` (keys that must resolve — a row whose required parent is missing is **skipped, never written with a dangling id**; an optional one becomes NULL rather than pointing at a stranger's row). Order in `PLAN` is load order; parents come first.

Two things travel inside strings and are handled explicitly: `group:<id>:<rank>` sources are renumbered against the group map, while `match:<no>:winner` is left alone because `match_number` is preserved verbatim — printed schedules stay valid across a restore.

**`ht_result_tokens` and `ht_result_log` are deliberately not exported.** A token is a live credential with the PIN beside it, and a backup file in a download folder is the wrong place for it; two tournaments sharing a token string would collide anyway. The log belongs to the original.

### HT_Standings — tiebreaks

Points always come first; what follows on equal points is per tournament (`ht_tournaments.tiebreak` ∈ {`head_to_head`, `goal_diff`}, **default `head_to_head`** — that is the handball rule, and the goal-difference-only sort that shipped before 1.14.0 was reported as a bug from a live tournament).

Three properties the sort must keep:

- **The direct comparison only ever orders within a block of equal points.** `sort_rows()` therefore splits the table into equal-points blocks first and calls `break_tie()` per block. Comparing head-to-head across blocks would let a team with fewer points overtake one with more.
- **Three or more tied teams need a mini-table, not a duel.** A beats B, B beats C, C beats A is an ordinary result; `mini_table()` builds points/difference/goals *from the matches among the tied teams only* and that resolves it.
- **`mini_table()` returns null until every pair in the block has played.** Sorting a live table by a comparison that does not exist yet makes it jump around as results come in; the next criterion is the honest answer until the group is complete.

`tiebreak_note()` is the single source of the sentence printed above every frontend table. `advance_group_positions()` uses the same sort, so who reaches the final follows the same rule — but it only rewrites the finals placeholders when a result in that age category is saved, so switching the rule on an already-finished group needs one result re-saved to take effect downstream.

### Running-tournament edits

**Manual matches carry `is_manual`.** Until 1.15.0 a hand-made match was recognised by `group_id IS NULL AND phase = 'group'`; now it may be given a group so it counts in the table, and that test would call it generated. The flag is set by `handle_save_match()`, backfilled once in `install()`, and `save_match()` only touches it when the key is present — every update path passes a full row via `array_merge($match, …)`, but a partial array must never quietly clear it. `clear_matches()` counts manual matches by the flag.

A group is only accepted when the match can actually count in it: `HT_Database::group_mismatch()` refuses a group of another category, a missing or identical team, and a team that is not a member — `HT_Standings` would silently skip such a match, which is exactly the problem the group was meant to solve. The inline editor checks it **only when group or teams change**, so a plain time shift is never blocked by a team that has since left the group. Manual matches get `next_match_number()`; renumbering mid-tournament would invalidate every printed sheet.

**Played pairings are not planned twice.** With "keep finished matches", `collect_jobs()` skips round-robin pairings that already have a result in that group (`played_pairs()`, keyed order-independently by `pair_key()`), and `generate_group_schedule()` does the same. Before 1.15.0 every kept result came back as a second, unplayed copy of itself. Knockout brackets are deliberately **not** filtered: they reference siblings by position, and dropping a played semifinal would cut the final's placeholder source. Kept KO matches can therefore still repeat, and the report says so.

**The revision notice** lives on the tournament (`revision_active`, `revision_note`) and is switched by its own handler, `handle_set_revision()` — never by the Grunddaten form, where an unticked box would switch it off on every save. The frontend prints `revision_banner()` above the overview, schedule and running order, and `row_open()` flags **unfinished** matches only: played ones cannot move any more, and marking them too would dilute the warning until nobody reads it. While it is on, every tournament tab shows a notice with an *Überarbeitung beenden* button, because the realistic failure is forgetting to switch it off.

Admin messages that carry text go through `flash()` — a per-user transient — rather than the query string, so no link can be crafted to put arbitrary text into the backend.

### Collision detection

`get_collisions()` returns `['venue', 'team', 'referee', 'all']`. The venue check deliberately does **not** require teams to be set, so KO matches still carrying placeholders are covered. `get_collision_ids()` is a flat wrapper.

### Admin UI

`admin/views/tournament-edit.php` is a thin shell (~57 lines) that includes a partial per tab from `admin/views/tabs/`. Tab name maps via `str_replace('_', '-', $tab)`; `$tab` is `sanitize_key()`-ed in `page_tournament_edit()`, so no path traversal.

Partials share the variables prepared by `HT_Admin::page_tournament_edit()` (`$tournament`, `$tid`, `$age_categories`, `$venues`, `$teams`, `$groups`, `$matches`, `$modes`, `$referees`, `$referee_acs`, `$referee_avail`, `$tournament_days`).

**Form values are set with `.val()`, never spliced into an HTML string.** The inline schedule editor built its label input as `value="' + $('<div>').text(v).html() + '"`, and that escapes `<` and `&` but not the quote that ends the attribute — a `"` in *Bezeichnung* broke out of it. Build the element, then `.val()`.

**Checkbox gotcha:** unchecked boxes submit nothing. The age-category venue list carries a hidden `venue_ids[]` with an empty value so clearing every hall actually clears the assignment.

### Shortcodes

| Shortcode | Output |
|---|---|
| `[ht_turnier id="N"]` | Standings + schedule per age category |
| `[ht_spielplan id="N"]` | Schedule only |
| `[ht_ergebnisse id="N"]` | Finished matches only |
| `[ht_tabelle id="N"]` | Standings only |
| `[ht_ablaufplan id="N"]` | Every match of the tournament in one chronological list, age category per row |

Attributes: `altersklasse="Name"` (case-insensitive) or `ac_id="N"` on the first four; `sortierung="ab"` on schedule, results and running order for descending order; `datum="Y-m-d"` and `halle="Name"` (or `venue_id="N"`) on the running order.

The running order groups by day only when the tournament spans more than one, and puts matches without a date in their own block at the end rather than letting them sort to the front. The referee column appears in both the schedule and the running order **only when at least one match is assigned**, so a tournament that plans no referees looks exactly as it did before 1.10.0.

## Key Conventions

- **Version bump = migration trigger.** Change `HT_VERSION` whenever a column is added; it also cache-busts the enqueued CSS/JS.
- **Nonces**: forms use `check_admin_referer()`; AJAX uses `check_ajax_referer('ht_admin_nonce', 'nonce')`.
- **Empty date/time columns must be `null`, not `''`** — MySQL strict mode rejects `''` for DATE/TIME.
- **All data goes through `HT_Database`.** Two documented exceptions: an inline UNION query in the groups tab, and `HT_Backup`, which works at table level on purpose.
- **Manual vs. generated matches** are told apart by `is_manual`, never by a missing group — manual matches may sit in a group since 1.15.0. Generated finals still carry no group, so they never affect a group table.
- **Form actions** route through `admin_post_ht_*` (redirect-after-post); AJAX through `wp_ajax_ht_*`. No REST endpoints.
- **CSS prefix** `ht-` throughout.
- **PHP 8.x**: arrow functions and `match` expressions are used freely.
- Comments and UI strings are German; code identifiers are English.

## Verification

No PHP binary locally and no PHP test framework. GitHub Actions runs everything below plus `php -l` against PHP 8.0–8.4 on every push; a red badge in the README means one of them failed. Everything lives in `tools/` (overview in `tools/README.md`), which `.gitattributes` keeps out of the plugin zip together with `.github/`:

```bash
python tools/phpcheck.py $(git ls-files '*.php')    # bracket balance, unterminated strings
python tools/ctrlcheck.py                           # stray control characters
node --check admin/js/ht-admin.js
python tools/sim/run_all.py                         # every check_*.py, exit 1 on any failure
```

Every `tools/sim/check_*.py` must end with `sys.exit(1 if fails else 0)` under `if __name__ == '__main__'` — the runner and CI read the exit code, not the printed verdict. Scripts that explain or compare rather than assert belong in `tools/analysis/`, not in `tools/sim/`.

`phpcheck.py` catches what splicing and hand-editing actually break. `ctrlcheck.py` exists because a patch applied through a shell heredoc once wrote a regex `\b` into PHP as a literal backspace byte — invisible in every editor and in `sed` output, found only by scanning for bytes below 0x20.

**These tools used to live in the session scratchpad and were lost when the temp directory was cleaned.** They were recovered from the session transcripts (the last `Write` of each file, plus one in-place patch to `sim_scheduler.py` that had gone through a Bash heredoc). New tools belong in `tools/` from the start.

`tools/sim/` holds **Python mirrors of the algorithms**, each validating a property before anything is tried in WordPress:

| Mirror | What it checks |
|---|---|
| `sim_scheduler.py`, `check_placement.py`, `check_capacity_ko.py`, `check_backfill.py`, `check_grid_group_ko.py` | placement: collision freedom, minimum rest, hall rotation, KO prerequisites, grid alignment, backfilling. `check_backfill` is the regression test for the forward-only hall pointer |
| `sim_referees.py`, `check_referees.py`, `check_referees_edge.py` | referee assignment over a full day; edge cases (no crew cleared, partial availability, scarcity ordering, soft rest, one person for two parallel matches) |
| `check_numbering.py` | chronological numbering against the old round-major order |
| `check_replan.py` | `seed_state()`, per-category re-plan and `renumber()` |
| `check_rest_wish.py`, `check_rest_spread.py` | the team rest wish (1.13.1); the bake-off that chose it over pure scoring is in `tools/analysis/rest_wish_strategies.py` and `rest_wish_floor.py` |
| `check_tiebreak.py` | standings on real results: block boundary, circular tie, incomplete block |
| `check_backup.py` | the backup round trip and its edge cases |
| `check_results_service.py` | the results service's three rules: link expiry (boundaries, no-date case, month and year rollover), PIN minimum length, and "an empty goal field is not a zero" |

Mirror any change to `find_slot` / `book` / `earliest_fit` in the relevant script and re-run. Two lessons are baked into these: build fixtures **with the same greedy placement** (hand-timed ones are invalid — with four teams on one court no ordering avoids back-to-back appearances), and measure **what the algorithm optimises** (`check_rest_spread.py` counts minutes below the wish, not "longest run", which never moves when every team plays every slot). When a run reports unplaced matches, **check capacity first** (`matches × (duration + changeover)` against `window × halls`); most "failures" have been over-subscribed test scenarios, not bugs.

End-to-end verification is manual in a WordPress install: copy the folder in, load the backend (migration runs automatically), confirm the existing test tournament is unchanged, and enable `WP_DEBUG`.

## Documentation

`docs/handbuch.html` is the German user manual (21 chapters), also published as a Claude artifact. `docs/Turnierplaner-Handbuch.pdf` is rendered from it via `tools/html2pdf.py` (set `CHROME` if Chrome is not in its default place), which drives the installed Chrome over the DevTools Protocol to get real page numbers. Two things that script handles and must not regress: it suppresses the `Origin` header (Chrome rejects the WebSocket handshake otherwise) and it explicitly loads every webfont face before printing, because `document.fonts.ready` alone resolves too early and silently falls back to system fonts.

## Roadmap

- **Stage 1 (done)** — multi-hall planning, hall/age-category windows, interval-based occupancy, throw-off grid, `group_ko` finals, three-way collision detection, view split.
- **Results service (done, 1.8.0)** — token-secured public entry page so nobody has to leave a WordPress session open in the hall. Open item: the printed sheet has a placeholder box instead of a generated QR code; a vetted encoder library would close that.
- **Stage 2 (done, 1.10.0)** — referee tab, fixed crews, per-age-category eligibility, per-day availability, `HT_Referees::auto_assign()`, referee column in the schedule tab (inline editable) and in the frontend.
- **Backup (done, 1.11.0)** — `HT_Backup`, Sicherung tab, import form under the tournament list.
- **Per-age-category re-plan (done, 1.12.0)** — `HT_Scheduler::generate_age_category()` plus tournament-wide `renumber()`.
- **Team rest wish (done, 1.13.0, reworked 1.13.1)** — `rest_target_minutes`, wish-as-hard-rest first pass, changeover floor, two-pass guard on count *and* density.
- **Tiebreaks (done, 1.14.0)** — `ht_tournaments.tiebreak`, head-to-head mini-table, note above every frontend table.
- **Running-tournament edits (done, 1.15.0)** — manual matches with a group, revision notice, played pairings skipped on re-plan; tools moved into the repository.
- **Hardening (done, 1.15.1)** — PIN attempt limit, fixed-window rate limit, CI (`php -l` 8.0–8.4 plus `tools/`), `tools/sim` split into asserting checks and `tools/analysis`.
- **Hardening (done, 1.15.2)** — links expire two days after the tournament, six-digit PIN minimum with `set_pin()`, no full referee names in the frontend, empty goal fields no longer save as 0:0, label input built with `.val()`. All from a code review; see the results-service section.
- **Next** — tests against the PHP itself (PHPUnit with the WordPress test suite), starting with `HT_Standings` and `HT_Results_Service`, which have the fewest WordPress dependencies.
- **Stage 3** — `[ht_ablaufplan]` ships the **list** view (1.11.0); the time-grid view (rows = time, columns = halls) is still open.

## Scheduling decisions already tried and rejected

Do not re-introduce these without new information:

- **Phase-ordered sync block** (all third-place matches, then all finals). Correct in principle, but it idles a hall for an entire round; the organiser steers this through the per-age-category hall assignment instead.
- **An "any hall" level below the age category** in the venue chain. It silently moved group matches into halls nobody assigned.
- **Changeover-only prerequisite gap.** Gave every knockout match a 10-minute turnaround after the group phase.

## Auditing a live schedule

`tools/analysis/audit_whc2026.py` parses a schedule copied from the frontend and reports hall occupancy, per-team attendance vs. playing time, rest gaps, hall changes and matches per team. It found the changeover-only bug above. When a team shows a suspiciously short gap, check the age category's `min_rest_minutes` first — the scheduler cannot undercut it, so a short gap always means the setting is low, not that the planner failed.
