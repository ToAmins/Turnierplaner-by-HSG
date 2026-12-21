/* global htAdmin, wp, jQuery */
(function ($) {
    'use strict';

    var teams  = htAdmin.teams  || [];
    var venues = htAdmin.venues || [];
    var refs   = htAdmin.referees || [];
    var groups = htAdmin.groups   || [];
    var i18n   = htAdmin.i18n   || {};

    // =========================================================================
    // Result saving (Ergebnisse-Tab) – AJAX, no reload
    // =========================================================================

    $(document).on('click', '.ht-save-result', function () {
        var $btn  = $(this);
        var $row  = $btn.closest('tr');
        var id    = $btn.data('match-id');
        var homeS = $row.find('.ht-home-score').val();
        var awayS = $row.find('.ht-away-score').val();
        var $st   = $row.find('.ht-save-status');

        if (homeS === '' || awayS === '') {
            alert('Bitte beide Tore eingeben.');
            return;
        }

        $btn.prop('disabled', true);
        $st.text('…').css('color', '');

        $.post(htAdmin.ajaxurl, {
            action:     'ht_save_result',
            nonce:      htAdmin.nonce,
            match_id:   id,
            home_score: homeS,
            away_score: awayS,
        })
        .done(function (res) {
            if (res.success) {
                $st.text('✓').css('color', '#2e7d32');
                $row.addClass('ht-finished');
            } else {
                $st.text(i18n.error).css('color', '#b32d2e');
            }
        })
        .fail(function () { $st.text(i18n.error).css('color', '#b32d2e'); })
        .always(function () { $btn.prop('disabled', false); });
    });

    $(document).on('click', '.ht-reset-result', function () {
        var $btn = $(this);
        var $row = $btn.closest('tr');
        var $st  = $row.find('.ht-save-status');

        if (!window.confirm('Ergebnis zurücksetzen? Das Spiel steht danach wieder auf ungespielt. '
                          + 'Teams, die daraus in die Endrunde gerückt sind, werden ebenfalls entfernt.')) {
            return;
        }

        $btn.prop('disabled', true);
        $st.text('…').css('color', '');

        $.post(htAdmin.ajaxurl, {
            action:   'ht_reset_result',
            nonce:    htAdmin.nonce,
            match_id: $btn.data('match-id')
        })
        .done(function (res) {
            if (res.success) {
                $row.find('.ht-home-score, .ht-away-score').val('');
                $row.removeClass('ht-finished');
                $st.text('✓ zurückgesetzt').css('color', '#2e7d32');
                // Reload so downstream placeholders show their cleared state.
                setTimeout(function () { location.reload(); }, 800);
            } else {
                $st.text(i18n.error).css('color', '#b32d2e');
                $btn.prop('disabled', false);
            }
        })
        .fail(function () {
            $st.text(i18n.error).css('color', '#b32d2e');
            $btn.prop('disabled', false);
        });
    });

    // =========================================================================
    // Inline schedule editing (Spielplan-Tab)
    // =========================================================================

    function buildTeamSelect(acId, selectedId) {
        var opts = '<option value="">' + (i18n.selectTeam || '– Team wählen –') + '</option>';
        $.each(teams, function (_, t) {
            if (t.ac_id === acId || acId === 0) {
                opts += '<option value="' + t.id + '"' +
                        (t.id === selectedId ? ' selected' : '') + '>' +
                        $('<div>').text(t.name).html() + '</option>';
            }
        });
        return '<select class="ht-e-field ht-e-home-team" style="max-width:140px">' + opts + '</select>';
    }

    function buildAwaySelect(acId, selectedId) {
        var opts = '<option value="">' + (i18n.selectTeam || '– Team wählen –') + '</option>';
        $.each(teams, function (_, t) {
            if (t.ac_id === acId || acId === 0) {
                opts += '<option value="' + t.id + '"' +
                        (t.id === selectedId ? ' selected' : '') + '>' +
                        $('<div>').text(t.name).html() + '</option>';
            }
        });
        return '<select class="ht-e-field ht-e-away-team" style="max-width:140px">' + opts + '</select>';
    }

    /** Only referees cleared for this age category are offered. */
    function buildRefereeSelect(acId, selectedId, cls) {
        var opts = '<option value="">' + (i18n.selectRef || '– Schiri –') + '</option>';
        $.each(refs, function (_, r) {
            if ($.inArray(acId, r.acs) === -1) return;
            opts += '<option value="' + r.id + '"' +
                    (r.id === selectedId ? ' selected' : '') + '>' +
                    $('<div>').text(r.name).html() + '</option>';
        });
        return '<select class="ht-e-field ' + cls + '" style="max-width:104px">' + opts + '</select>';
    }

    /** Groups of the row's age category; a match may also stay without one. */
    function buildGroupSelect(acId, selectedId) {
        var opts = '<option value="">– ohne Gruppe –</option>';
        $.each(groups, function (_, g) {
            if (g.ac_id !== acId) return;
            opts += '<option value="' + g.id + '"' + (g.id === selectedId ? ' selected' : '') + '>' +
                    $('<div>').text(g.name).html() + '</option>';
        });
        return '<select class="ht-e-field ht-e-group" style="max-width:110px">' + opts + '</select>';
    }

    function buildVenueSelect(selectedId) {
        var opts = '<option value="">' + (i18n.selectVenue || '– Halle –') + '</option>';
        $.each(venues, function (_, v) {
            opts += '<option value="' + v.id + '"' +
                    (v.id === selectedId ? ' selected' : '') + '>' +
                    $('<div>').text(v.name).html() + '</option>';
        });
        return '<select class="ht-e-field ht-e-venue" style="max-width:130px">' + opts + '</select>';
    }

    // Store original cell HTML so cancel can restore it
    var origCells = {};

    $(document).on('click', '.ht-edit-match-btn', function () {
        var $row    = $(this).closest('tr');
        var mid     = $row.data('match-id');
        var acId    = parseInt($row.data('ac-id'), 10) || 0;
        var homeId  = parseInt($row.data('home-id'), 10) || 0;
        var awayId  = parseInt($row.data('away-id'), 10) || 0;
        var venueId = parseInt($row.data('venue-id'), 10) || 0;
        var date    = $row.data('date')  || '';
        var time    = $row.data('time')  || '';
        var label   = $row.data('label') || '';
        var refNeed = parseInt($row.data('ref-need'), 10) || 0;
        var ref1    = parseInt($row.data('ref1-id'), 10) || 0;
        var ref2    = parseInt($row.data('ref2-id'), 10) || 0;
        var groupId = parseInt($row.data('group-id'), 10) || 0;
        var phase   = String($row.data('phase') || '');

        origCells[mid] = {
            date:  $row.find('.ht-d-date').html(),
            time:  $row.find('.ht-d-time').html(),
            home:  $row.find('.ht-d-home').html(),
            away:  $row.find('.ht-d-away').html(),
            venue: $row.find('.ht-d-venue').html(),
            label: $row.find('.ht-d-label').html(),
            ref:   $row.find('.ht-d-ref').html(),
            group: $row.find('.ht-d-group').html(),
        };

        $row.find('.ht-d-date').html('<input type="date" class="ht-e-field ht-e-date" value="' + date + '" style="width:120px">');
        $row.find('.ht-d-time').html('<input type="time" class="ht-e-field ht-e-time" value="' + time + '" style="width:80px">');
        $row.find('.ht-d-home').html(buildTeamSelect(acId, homeId));
        $row.find('.ht-d-away').html(buildAwaySelect(acId, awayId));
        $row.find('.ht-d-venue').html(buildVenueSelect(venueId));
        // Value via .val(), never spliced into the HTML: .text().html() escapes
        // < and &, but not the quote that ends a value attribute.
        $row.find('.ht-d-label').empty().append(
            $('<input>', { type: 'text', 'class': 'ht-e-field ht-e-label', placeholder: 'z.B. Finale' })
                .css('width', '100px')
                .val(label)
        );

        if (refNeed > 0) {
            var refHtml = buildRefereeSelect(acId, ref1, 'ht-e-ref1');
            if (refNeed > 1) refHtml += ' ' + buildRefereeSelect(acId, ref2, 'ht-e-ref2');
            $row.find('.ht-d-ref').html(refHtml);
        }

        // Only group-phase matches can move between groups; a final belongs to none.
        if (phase === 'group') {
            $row.find('.ht-d-group').html(buildGroupSelect(acId, groupId));
        }

        $row.find('.ht-display-mode').hide();
        $row.find('.ht-edit-mode').show();
        $row.addClass('ht-editing');
    });

    $(document).on('click', '.ht-cancel-edit-btn', function () {
        var $row = $(this).closest('tr');
        var mid  = $row.data('match-id');
        var orig = origCells[mid];
        if (!orig) return;

        $row.find('.ht-d-date').html(orig.date);
        $row.find('.ht-d-time').html(orig.time);
        $row.find('.ht-d-home').html(orig.home);
        $row.find('.ht-d-away').html(orig.away);
        $row.find('.ht-d-venue').html(orig.venue);
        $row.find('.ht-d-label').html(orig.label);
        $row.find('.ht-d-ref').html(orig.ref);
        $row.find('.ht-d-group').html(orig.group);

        $row.find('.ht-display-mode').show();
        $row.find('.ht-edit-mode').hide();
        $row.find('.ht-save-status').text('');
        $row.removeClass('ht-editing');
    });

    $(document).on('click', '.ht-save-match-inline', function () {
        var $btn     = $(this);
        var $row     = $btn.closest('tr');
        var mid      = $row.data('match-id');
        var cascade  = $row.find('.ht-cascade-chk').is(':checked');
        var $st      = $row.find('.ht-save-status');

        $btn.prop('disabled', true);
        $st.text('…').css('color', '');

        $.post(htAdmin.ajaxurl, {
            action:          'ht_save_match_inline',
            nonce:           htAdmin.nonce,
            match_id:        mid,
            scheduled_date:  $row.find('.ht-e-date').val(),
            scheduled_time:  $row.find('.ht-e-time').val(),
            home_team_id:    $row.find('.ht-e-home-team').val(),
            away_team_id:    $row.find('.ht-e-away-team').val(),
            venue_id:        $row.find('.ht-e-venue').val(),
            match_label:     $row.find('.ht-e-label').val(),
            referee_1_id:    $row.find('.ht-e-ref1').val() || '',
            referee_2_id:    $row.find('.ht-e-ref2').val() || '',
            group_edit:      $row.find('.ht-e-group').length ? 1 : 0,
            group_id:        $row.find('.ht-e-group').val() || '',
            cascade:         cascade ? 1 : 0,
        })
        .done(function (res) {
            if (res.success) {
                $st.text('✓').css('color', '#2e7d32');
                // Update collision highlights before reloading
                if (res.data.collision_ids && res.data.collision_ids.length > 0) {
                    $st.text('✓ – ⚠ Terminkonflikt!').css('color', '#c0392b');
                }
                setTimeout(function () { location.reload(); }, 900);
            } else {
                $st.text(typeof res.data === 'string' && res.data ? res.data : i18n.error)
                   .css('color', '#b32d2e');
                $btn.prop('disabled', false);
            }
        })
        .fail(function () {
            $st.text(i18n.error).css('color', '#b32d2e');
            $btn.prop('disabled', false);
        });
    });

    // =========================================================================
    // Schedule generation
    // =========================================================================

    $(document).on('click', '.ht-gen-schedule', function () {
        var $btn    = $(this);
        var $wrap   = $btn.closest('.ht-schedule-gen');
        var $result = $wrap.find('.ht-gen-result');

        $btn.prop('disabled', true);
        $result.text('…').css('color', '');

        $.post(htAdmin.ajaxurl, {
            action:     'ht_generate_schedule',
            nonce:      htAdmin.nonce,
            group_id:   $btn.data('group-id'),
            date:       $wrap.find('.ht-gen-date').val(),
            start_time: $wrap.find('.ht-gen-time').val() || '09:00',
            venue_id:   $wrap.find('.ht-gen-venue').val() || 0,
        })
        .done(function (res) {
            if (res.success) {
                $result.text(res.data.message).css('color', '#2e7d32');
                setTimeout(function () { location.reload(); }, 1000);
            } else {
                $result.text(i18n.error + ': ' + (res.data || '')).css('color', '#b32d2e');
                $btn.prop('disabled', false);
            }
        })
        .fail(function () {
            $result.text(i18n.error).css('color', '#b32d2e');
            $btn.prop('disabled', false);
        });
    });

    // =========================================================================
    // Tournament-wide planning (Spielplan-Tab)
    // =========================================================================

    $(document).on('click', '.ht-plan-tournament', function () {
        var $btn    = $(this);
        var $panel  = $btn.closest('.ht-plan-panel');
        var $status = $panel.find('.ht-plan-status');
        var $report = $panel.find('.ht-plan-report');
        var keep    = $panel.find('.ht-plan-keep').is(':checked');

        var warning = keep
            ? 'Der komplette Spielplan wird neu geplant. Bereits gespielte Spiele bleiben erhalten. Fortfahren?'
            : 'ACHTUNG: Der komplette Spielplan wird gelöscht und neu geplant – INKLUSIVE aller bereits eingetragenen Ergebnisse. Fortfahren?';
        if (!window.confirm(warning)) return;

        $btn.prop('disabled', true);
        $status.text('Plane …').css('color', '');
        $report.hide().empty();

        $.post(htAdmin.ajaxurl, {
            action:        'ht_plan_tournament',
            nonce:         htAdmin.nonce,
            tournament_id: $btn.data('tournament-id'),
            keep_results:  keep ? 1 : 0
        })
        .done(function (res) {
            if (!res.success) {
                $status.text(i18n.error + ': ' + (res.data || '')).css('color', '#b32d2e');
                $btn.prop('disabled', false);
                return;
            }

            var d = res.data;
            $status.text(d.message).css('color', d.unplaced > 0 ? '#b26a00' : '#2e7d32');

            var html = '';
            if (d.unplaced > 0) {
                html += '<p class="ht-plan-line ht-plan-warn"><strong>' + d.unplaced +
                        ' Spiel(e) konnten nicht platziert werden.</strong></p>';
            }
            if (d.collisions > 0) {
                html += '<p class="ht-plan-line ht-plan-bad"><strong>' + d.collisions +
                        ' Spiel(e) kollidieren weiterhin</strong> – bitte die rot markierten Zeilen prüfen.</p>';
            }
            $.each(d.warnings || [], function (_, w) {
                html += '<p class="ht-plan-line">' + $('<div>').text(w).html() + '</p>';
            });

            if (html) {
                // Keep the report visible long enough to read before reloading.
                $report.html(html).show();
                setTimeout(function () { location.reload(); }, 6000);
            } else {
                setTimeout(function () { location.reload(); }, 900);
            }
        })
        .fail(function () {
            $status.text(i18n.error).css('color', '#b32d2e');
            $btn.prop('disabled', false);
        });
    });

    // =========================================================================
    // Logo uploader (Teams-Tab)
    // =========================================================================

    var mediaFrame;

    $(document).on('click', '#ht-upload-logo', function (e) {
        e.preventDefault();

        if (mediaFrame) { mediaFrame.open(); return; }

        mediaFrame = wp.media({
            title:    i18n.logoSelect || 'Logo auswählen',
            button:   { text: i18n.logoUse || 'Dieses Logo verwenden' },
            multiple: false,
            library:  { type: 'image' },
        });

        mediaFrame.on('select', function () {
            var attachment = mediaFrame.state().get('selection').first().toJSON();
            $('#ht-team-logo-id').val(attachment.id);
            var url = (attachment.sizes && attachment.sizes.thumbnail)
                ? attachment.sizes.thumbnail.url
                : attachment.url;
            $('#ht-team-logo-preview').attr('src', url).show();
            $('#ht-remove-logo').show();
        });

        mediaFrame.open();
    });

    $(document).on('click', '#ht-remove-logo', function (e) {
        e.preventDefault();
        $('#ht-team-logo-id').val('');
        $('#ht-team-logo-preview').attr('src', '').hide();
        $(this).hide();
    });

    // =========================================================================
    // Inline editing: Age Categories
    // =========================================================================

    $(document).on('click', '.ht-edit-ac', function () {
        var $b = $(this);
        $('#ht-ac-id').val($b.data('id'));
        $('#ht-ac-name').val($b.data('name'));
        $('#ht-ac-mode').val($b.data('mode'));
        $('#ht-ac-halves').val($b.data('halves'));
        $('#ht-ac-game').val($b.data('game'));
        $('#ht-ac-break').val($b.data('break'));
        $('#ht-ac-sort').val($b.data('sort'));
        $('#ht-ac-third-place').prop('checked', parseInt($b.data('third-place'), 10) === 1);
        $('#ht-ac-fifth-place').prop('checked', parseInt($b.data('fifth-place'), 10) === 1);
        $('#ht-ac-seventh-place').prop('checked', parseInt($b.data('seventh-place'), 10) === 1);
        $('#ht-ac-referees').val(parseInt($b.data('referees'), 10) || 0);
        $('#ht-ac-rest').val(parseInt($b.data('rest'), 10) || 0);
        $('#ht-ac-rest-target').val(parseInt($b.data('rest-target'), 10) || 0);
        $('#ht-ac-changeover').val($b.data('changeover') === '' ? '' : $b.data('changeover'));
        $('#ht-ac-window-start').val($b.data('window-start') || '');
        $('#ht-ac-window-end').val($b.data('window-end') || '');
        $('#ht-ac-play-date').val($b.data('play-date') || '');
        $('#ht-ac-sync').prop('checked', parseInt($b.data('sync'), 10) === 1);
        $('#ht-ac-sync-finals').prop('checked', parseInt($b.data('sync-finals'), 10) === 1);
        $('#ht-ac-ko-format').val($b.data('ko-format') || 'cross');

        // data-venues* are comma-separated id lists; "" means no restriction.
        var pick = function ($scope, raw) {
            var ids = String(raw || '').split(',').filter(Boolean);
            $scope.find('input[type=checkbox]').each(function () {
                $(this).prop('checked', ids.indexOf($(this).val()) !== -1);
            });
        };
        pick($('#ht-ac-venues'), $b.data('venues'));
        pick($('.ht-ac-phase-venues[data-phase="ko"]'),        $b.data('venues-ko'));
        pick($('.ht-ac-phase-venues[data-phase="final"]'),     $b.data('venues-final'));
        pick($('.ht-ac-phase-venues[data-phase="3rd_place"]'), $b.data('venues-third'));
        pick($('.ht-ac-phase-venues[data-phase="5th_place"]'), $b.data('venues-fifth'));
        pick($('.ht-ac-phase-venues[data-phase="7th_place"]'), $b.data('venues-seventh'));

        $('#ht-ac-form-title').text('Altersklasse bearbeiten');
        $('html, body').animate({ scrollTop: $('#ht-ac-form').offset().top - 80 }, 300);
    });

    $('#ht-ac-reset').on('click', function () {
        $('#ht-ac-id').val('');
        $('#ht-ac-name').val('');
        $('#ht-ac-game').val(20);
        $('#ht-ac-break').val(5);
        $('#ht-ac-sort').val(0);
        $('#ht-ac-rest').val(0);
        $('#ht-ac-rest-target').val(0);
        $('#ht-ac-changeover').val('');
        $('#ht-ac-referees').val(0);
        $('#ht-ac-window-start, #ht-ac-window-end, #ht-ac-play-date').val('');
        $('#ht-ac-third-place').prop('checked', false);
        $('#ht-ac-fifth-place').prop('checked', false);
        $('#ht-ac-seventh-place').prop('checked', false);
        $('#ht-ac-venues input[type=checkbox]').prop('checked', false);
        $('.ht-ac-phase-venues input[type=checkbox]').prop('checked', false);
        $('#ht-ac-form-title').text('Neue Altersklasse');
    });

    // =========================================================================
    // Inline editing: Venues
    // =========================================================================

    $(document).on('click', '.ht-edit-venue', function () {
        var $b = $(this);
        $('#ht-venue-id').val($b.data('id'));
        $('#ht-venue-name').val($b.data('name'));
        $('#ht-venue-address').val($b.data('address'));
        $('#ht-venue-start').val($b.data('start') || '');
        $('#ht-venue-end').val($b.data('end') || '');
        $('#ht-venue-sort').val(parseInt($b.data('sort'), 10) || 0);
        $('#ht-venue-form-title').text('Halle bearbeiten');
        $('html, body').animate({ scrollTop: $('#ht-venue-form').offset().top - 80 }, 300);
    });

    $('#ht-venue-reset').on('click', function () {
        $('#ht-venue-id').val('');
        $('#ht-venue-name').val('');
        $('#ht-venue-address').val('');
        $('#ht-venue-start, #ht-venue-end').val('');
        $('#ht-venue-sort').val(0);
        $('#ht-venue-form-title').text('Neue Halle');
    });

    // =========================================================================
    // Inline editing: Teams
    // =========================================================================

    $(document).on('click', '.ht-edit-team', function () {
        var $b = $(this);
        $('#ht-team-id').val($b.data('id'));
        $('#ht-team-name').val($b.data('name'));
        $('#ht-team-acid').val($b.data('acid'));
        $('#ht-team-logo-id').val($b.data('logo-id') || '');

        var logoUrl = $b.data('logo-url') || '';
        if (logoUrl) {
            $('#ht-team-logo-preview').attr('src', logoUrl).show();
            $('#ht-remove-logo').show();
        } else {
            $('#ht-team-logo-preview').attr('src', '').hide();
            $('#ht-remove-logo').hide();
        }

        $('#ht-team-form-title').text('Team bearbeiten');
        $('html, body').animate({ scrollTop: $('#ht-team-form').offset().top - 80 }, 300);
    });

    $('#ht-team-reset').on('click', function () {
        $('#ht-team-id').val('');
        $('#ht-team-name').val('');
        $('#ht-team-acid').val('');
        $('#ht-team-logo-id').val('');
        $('#ht-team-logo-preview').attr('src', '').hide();
        $('#ht-remove-logo').hide();
        $('#ht-team-form-title').text('Neues Team');
    });

    // =========================================================================
    // Manual match form: offer only what can actually count
    // =========================================================================

    function manualFilter() {
        var ac  = String($('#ht-man-ac').val() || '');
        var grp = String($('#ht-man-group').val() || '');

        $('#ht-man-group option[data-ac]').each(function () {
            var ok = ac !== '' && String($(this).data('ac')) === ac;
            $(this).prop('disabled', !ok).toggle(ok);
        });
        if (grp !== '' && $('#ht-man-group option:selected').prop('disabled')) {
            $('#ht-man-group').val('');
            grp = '';
        }

        // With a group chosen, only its members – anyone else would not count.
        $('.ht-man-team option[data-ac]').each(function () {
            var inGroups = String($(this).data('groups') || '').split(',');
            var ok = (ac === '' || String($(this).data('ac')) === ac)
                  && (grp === '' || $.inArray(grp, inGroups) !== -1);
            $(this).prop('disabled', !ok).toggle(ok);
        });
        $('.ht-man-team').each(function () {
            if ($(this).find('option:selected').prop('disabled')) $(this).val('');
        });
    }

    $(document).on('change', '#ht-man-ac, #ht-man-group', manualFilter);
    if ($('#ht-man-ac').length) manualFilter();

    // =========================================================================
    // Re-planning a single age category
    // =========================================================================

    $(document).on('click', '.ht-replan-ac', function () {
        var $btn    = $(this);
        var $wrap   = $btn.closest('.ht-ac-actions');
        var $status = $wrap.find('.ht-replan-status');
        var name    = $btn.data('ac-name');
        var keep    = $wrap.find('.ht-replan-keep').is(':checked');

        var warning = 'Alle Spiele von «' + name + '» werden neu gebildet und neu terminiert.'
                    + (keep ? ' Bereits gespielte Spiele bleiben erhalten.'
                            : ' ACHTUNG: auch die bereits eingetragenen ERGEBNISSE dieser Altersklasse gehen verloren.')
                    + '\n\nDie anderen Altersklassen bleiben auf ihren Zeiten. Die Spielnummern des '
                    + 'gesamten Turniers werden anschließend neu vergeben.\n\nFortfahren?';
        if (!window.confirm(warning)) return;

        $btn.prop('disabled', true);
        $status.text('Plane …').css('color', '');

        $.post(htAdmin.ajaxurl, {
            action:          'ht_replan_age_category',
            nonce:           htAdmin.nonce,
            tournament_id:   $btn.data('tournament-id'),
            age_category_id: $btn.data('ac-id'),
            keep_results:    keep ? 1 : 0
        })
        .done(function (res) {
            if (!res.success) {
                $status.text(i18n.error + ': ' + (res.data || '')).css('color', '#b32d2e');
                $btn.prop('disabled', false);
                return;
            }
            var d = res.data;
            $status.text(d.message).css('color', d.unplaced > 0 ? '#b26a00' : '#2e7d32');
            // The report lands in the panel at the top, and every number may have
            // changed – reloading is the honest way to show that.
            setTimeout(function () { location.reload(); }, 1100);
        })
        .fail(function () {
            $status.text(i18n.error).css('color', '#b32d2e');
            $btn.prop('disabled', false);
        });
    });

    // =========================================================================
    // Referee assignment (Schiedsrichter-Tab)
    // =========================================================================

    $(document).on('click', '.ht-assign-referees', function () {
        var $btn    = $(this);
        var $panel  = $btn.closest('.ht-plan-panel');
        var $status = $panel.find('.ht-plan-status');
        var $report = $panel.find('.ht-plan-report').not('.ht-plan-report-stored');
        var keep    = $panel.find('.ht-ref-keep').is(':checked');

        if (!keep && !window.confirm('Alle bestehenden Schiri-Einteilungen werden verworfen und neu vergeben. Fortfahren?')) {
            return;
        }

        $btn.prop('disabled', true);
        $status.text('Teile ein …').css('color', '');
        $report.hide().empty();

        $.post(htAdmin.ajaxurl, {
            action:        'ht_assign_referees',
            nonce:         htAdmin.nonce,
            tournament_id: $btn.data('tournament-id'),
            keep_existing: keep ? 1 : 0
        })
        .done(function (res) {
            if (!res.success) {
                $status.text(i18n.error + ': ' + (res.data || '')).css('color', '#b32d2e');
                $btn.prop('disabled', false);
                return;
            }

            var d = res.data;
            $status.text(d.message).css('color', d.unassigned > 0 ? '#b26a00' : '#2e7d32');

            var html = '';
            if (d.unassigned > 0) {
                html += '<p class="ht-plan-line ht-plan-warn"><strong>' + d.unassigned +
                        ' Spiel(e) konnten nicht besetzt werden.</strong></p>';
            }
            $.each(d.warnings || [], function (_, w) {
                html += '<p class="ht-plan-line ht-plan-warn">' + $('<div>').text(w).html() + '</p>';
            });
            $.each(d.notes || [], function (_, n) {
                html += '<p class="ht-plan-line">' + $('<div>').text(n).html() + '</p>';
            });
            if (html) $report.html(html).show();

            setTimeout(function () { location.reload(); }, d.warnings && d.warnings.length ? 2500 : 900);
        })
        .fail(function () {
            $status.text(i18n.error).css('color', '#b32d2e');
            $btn.prop('disabled', false);
        });
    });

    // =========================================================================
    // Inline editing: Referees
    // =========================================================================

    function refFormReset() {
        $('#ht-ref-id').val('');
        $('#ht-ref-first, #ht-ref-last, #ht-ref-club, #ht-ref-note').val('');
        $('#ht-ref-partner').val('0');
        $('#ht-ref-partner option').show().prop('disabled', false);
        $('.ht-ref-ac').prop('checked', false);
        // A fresh referee is available on every day of the tournament.
        $('.ht-avail-day').prop('checked', true);
        $('.ht-avail-from, .ht-avail-to').val('');
        $('#ht-referee-form-title').text('Neuer Schiedsrichter');
    }

    $(document).on('click', '.ht-edit-referee', function () {
        var $b  = $(this);
        var id  = parseInt($b.data('id'), 10) || 0;

        refFormReset();

        $('#ht-ref-id').val(id);
        $('#ht-ref-first').val($b.data('first') || '');
        $('#ht-ref-last').val($b.data('last') || '');
        $('#ht-ref-club').val($b.data('club') || '');
        $('#ht-ref-note').val($b.data('note') || '');

        // Nobody is their own partner.
        $('#ht-ref-partner option[data-id="' + id + '"]').hide().prop('disabled', true);
        $('#ht-ref-partner').val(String(parseInt($b.data('partner'), 10) || 0));

        var acs = String($b.data('acs') || '').split(',');
        $.each(acs, function (_, v) {
            if (v !== '') $('.ht-ref-ac[value="' + v + '"]').prop('checked', true);
        });

        // No stored window at all means "available throughout" – that is what the
        // all-days default already shows, so only a non-empty map overrides it.
        var avail = $b.data('avail');
        if (typeof avail === 'string' && avail !== '') {
            try { avail = JSON.parse(avail); } catch (e) { avail = null; }
        }
        if (avail && !$.isEmptyObject(avail)) {
            $('.ht-avail-day').prop('checked', false);
            $.each(avail, function (day, win) {
                $('.ht-avail-day[data-day="' + day + '"]').prop('checked', true);
                $('.ht-avail-from[data-day="' + day + '"]').val(win.from || '');
                $('.ht-avail-to[data-day="' + day + '"]').val(win.to || '');
            });
        }

        $('#ht-referee-form-title').text('Schiedsrichter bearbeiten');
        $('html, body').animate({ scrollTop: $('#ht-referee-form').offset().top - 80 }, 300);
    });

    $(document).on('click', '#ht-referee-reset', refFormReset);

    // Times without the day ticked would be silently dropped, so tie them together.
    $(document).on('change', '.ht-avail-from, .ht-avail-to', function () {
        if ($(this).val() !== '') {
            $('.ht-avail-day[data-day="' + $(this).data('day') + '"]').prop('checked', true);
        }
    });

    // =========================================================================
    // Shortcode copy hint
    // =========================================================================

    $(document).on('click', '.ht-shortcode-box code', function () {
        var text = $(this).text();
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text);
            var $el = $(this);
            var orig = $el.text();
            $el.text('✓ Kopiert!');
            setTimeout(function () { $el.text(orig); }, 1500);
        }
    });

}(jQuery));
