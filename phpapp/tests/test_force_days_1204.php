<?php
// ============================================================================
//  Owner, 4 Dec 2026: "once we selected the Sunday or public holiday it updates the
//  dates but then there is no option to remove it or deselect it."
//  A Sunday / holiday ticked to be worked must stay listed — ticked — so it can be
//  unticked; it must survive every refresh of the date panel and reach the Save; and
//  a Save before the panel loaded must keep what was saved rather than wipe it.
// ============================================================================
t_section('Sundays & holidays ticked to be worked — stay listed, can be unticked, survive Save');
$root = dirname(__DIR__);
$src = fn($rel) => (string) file_get_contents($root . '/' . $rel);

//  Mon 4 Jan 2027, 20 working days: Sundays 10, 17 and 24 Jan sit inside the run.
$row = ['engagement_type' => 'CONTINUOUS', 'days_count' => 20, 'scheduled_date' => '2027-01-04', 'force_dates' => ''];
$r0 = sched_resolve($row, null);
t_eq([$r0['start'], $r0['end'], $r0['count']], ['2027-01-04', '2027-01-26', 20], 'nothing ticked: 4 Jan to 26 Jan, 20 days');
t_eq(array_column($r0['skipped'], 'date'), ['2027-01-10', '2027-01-17', '2027-01-24'], 'the three Sundays are offered');
t_eq(array_column($r0['skipped'], 'forced'), [false, false, false], 'none of them ticked');

$r1 = sched_resolve(array_merge($row, ['force_dates' => '2027-01-10']), null);
t_eq([$r1['end'], $r1['count'], in_array('2027-01-10', $r1['dates'], true)], ['2027-01-25', 20, true], 'Sun 10 Jan ticked: worked, and the run ends a day sooner (25 Jan)');
t_eq(array_column($r1['skipped'], 'date'), ['2027-01-10', '2027-01-17', '2027-01-24'], 'the ticked Sunday is STILL listed — so it can be unticked (it used to vanish)');
t_eq(array_column($r1['skipped'], 'forced'), [true, false, false], '… and listed as ticked');
t_ok(strpos($r1['note'], 'including 1 Sunday / holiday you ticked') !== false, 'the line under the dates says one Sunday / holiday was ticked');

$r2 = sched_resolve(array_merge($row, ['force_dates' => '']), null);
t_eq([$r2['end'], in_array('2027-01-10', $r2['dates'], true)], ['2027-01-26', false], 'unticked again: back to 4 Jan to 26 Jan, the Sunday stepped over');

//  The screen keeps the ticks between refreshes and posts them; the forms seed the saved ones.
$js = $src('assets/js/app.js');
t_ok(strpos($js, "var forcedSet = {};") !== false && strpos($js, "Object.keys(forcedSet).forEach(function (f) { body.append('force_dates[]', f); });") !== false,
     'the date panel remembers the ticked days across every refresh');
t_ok(strpos($js, "(x.forced ? ' checked' : '')") !== false && strpos($js, 'name="force_dates_seen"') !== false, 'a ticked day is drawn ticked, and the panel marks that it spoke for the ticks');
t_ok(strpos($src('views/ops/job_form.php'), 'id="sched_out" style="display:none;margin:0" data-forced=') !== false
     && strpos($src('views/ops/call_form.php'), 'id="sched_out" style="display:none;margin:8px 0" data-forced=') !== false,
     'the allocation and call forms open with the saved ticks');
$ops = $src('lib/ops.php');
t_eq(substr_count($ops, "if (empty(\$b['force_dates_seen'])"), 2, 'call save and deputation save keep the saved ticks when the panel never loaded');
t_ok(strpos($src('../docs/04-flows/coordinator.md'), 'untick it to step over it again') !== false, 'Docs and code agree (coordinator flow)');
