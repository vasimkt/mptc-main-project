<?php
/**
 * Shared Renderers & Exports for:
 *   - Teacher Real-Time Timetable (Daily, Weekly, Monthly, Current Period + Remaining Minutes)
 *   - HOD Complete Department Timetable Monitor (Individual Teacher + 3-Year Dept View + Filters + Live Status + Excel/CSV/PDF Export)
 *   - Student Published Timetable & Exam Seating Arrangement Views
 */

require_once __DIR__ . '/timetable_service.php';
require_once __DIR__ . '/exam_seating_service.php';

function portalCsvCell(string $val): string
{
    return ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) ? "'" . $val : $val;
}

function handleHODTimetableExport(string $tab, array $perms, string $deptCode, array $users): void
{
    if ($tab !== 'dept_timetable' || (!$perms['full_dept_access'] && !$perms['full_college_access'])) {
        return;
    }
    $exp = strtolower(trim((string) ($_GET['export'] ?? '')));
    if (!in_array($exp, ['dept_tt_csv', 'dept_tt_excel'], true)) {
        return;
    }
    $bundle = getHODDepartmentTimetableBundle($deptCode, $users, $_GET);
    $safeDept = preg_replace('/[^a-zA-Z0-9_-]/', '', $bundle['department']);

    if ($exp === 'dept_tt_excel') {
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"{$safeDept}_department_timetable.xls\"");
        echo "<html><head><meta charset='UTF-8'></head><body>";
        echo '<h3>' . htmlspecialchars($safeDept . ' Department Timetable (' . $bundle['academic_year'] . ')', ENT_QUOTES, 'UTF-8') . '</h3>';
        echo "<table border='1'><tr><th>Class</th><th>Day</th><th>Period</th><th>Timing</th><th>Subject Code</th><th>Subject</th><th>Teacher</th><th>Room</th><th>Batch</th><th>Status</th></tr>";
        foreach ($bundle['filtered_rows'] as $r) {
            echo '<tr>'
                . '<td>' . htmlspecialchars(portalCsvCell($r['class_label']), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars($r['day_name'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>P' . (int) $r['period'] . '</td>'
                . '<td>' . htmlspecialchars($r['time'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars(portalCsvCell($r['subject_code']), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars(portalCsvCell($r['subject_name']), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars(portalCsvCell($r['teacher_name'] . ' (' . $r['staff_id'] . ')'), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars(portalCsvCell($r['room_code']), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars(portalCsvCell($r['batch']), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td>' . htmlspecialchars(strtoupper($r['status']), ENT_QUOTES, 'UTF-8') . '</td>'
                . '</tr>';
        }
        echo '</table></body></html>';
        exit;
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header("Content-Disposition: attachment; filename=\"{$safeDept}_department_timetable.csv\"");
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Class', 'Day', 'Period', 'Timing', 'Subject Code', 'Subject Name', 'Staff ID', 'Teacher Name', 'Room', 'Batch', 'Status']);
    foreach ($bundle['filtered_rows'] as $r) {
        fputcsv($out, [
            portalCsvCell($r['class_label']),
            $r['day_name'],
            'P' . (int) $r['period'],
            $r['time'],
            portalCsvCell($r['subject_code']),
            portalCsvCell($r['subject_name']),
            portalCsvCell($r['staff_id']),
            portalCsvCell($r['teacher_name']),
            portalCsvCell($r['room_code']),
            portalCsvCell($r['batch']),
            strtoupper($r['status']),
        ]);
    }
    fclose($out);
    exit;
}

function renderMonthlyCalendarHtml(array $monthly, array $periods): void
{
    $headers = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    echo '<div class="cal-month-grid">';
    foreach ($headers as $h) {
        echo '<div class="cal-day-hdr">' . $h . '</div>';
    }
    $todayStr = date('Y-m-d');
    foreach ($monthly['cells'] as $cell) {
        if ($cell === null) {
            echo '<div class="cal-day-cell holiday" aria-hidden="true"></div>';
            continue;
        }
        $isToday = ($cell['date'] === $todayStr);
        $cls = 'cal-day-cell' . (!$cell['is_working_day'] ? ' holiday' : '') . ($isToday ? ' today' : '');
        echo '<div class="' . $cls . '">';
        echo '<div class="cal-day-num"><span>' . (int) $cell['day'] . '</span>' . ($isToday ? '<span class="badge badge-p" style="font-size:10px; padding:1px 6px;">Today</span>' : '') . '</div>';
        if (!$cell['is_working_day']) {
            echo '<small>Holiday</small>';
        } elseif (empty($cell['sessions'])) {
            echo '<small style="color:#7d8f86;">Free / Unscheduled</small>';
        } else {
            foreach ($cell['sessions'] as $pNum => $sess) {
                $code = (string) ($sess['subject_code'] ?? $sess['code'] ?? '');
                $clsLbl = (string) ($sess['class_label'] ?? $sess['room'] ?? '');
                echo '<div style="margin-bottom:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><strong>P' . (int) $pNum . ':</strong> ' . htmlspecialchars($code . ($clsLbl ? ' (' . $clsLbl . ')' : ''), ENT_QUOTES, 'UTF-8') . '</div>';
            }
        }
        echo '</div>';
    }
    echo '</div>';
}

function renderTeacherPersonalTimetableTab(array $teacher, string $baseTab = 'timetable'): void
{
    $staffId = (string) ($teacher['staff_id'] ?? '');
    $tName = (string) ($teacher['full_name'] ?? $teacher['name'] ?? $staffId);
    $tDept = normalizeDeptCode((string) ($teacher['department'] ?? ''));
    $ym = trim((string) ($_GET['ym'] ?? date('Y-m')));
    $view = in_array($_GET['tview'] ?? '', ['daily', 'weekly', 'monthly'], true) ? $_GET['tview'] : 'weekly';

    $b = getTeacherTimetableBundle($staffId, '', $ym, false);
    $clk = $b['clock'];
    $cur = $b['current_class'];
    $nxt = $b['next_class'];
    $dayNames = ttDayNames();
    ?>
    <h1 class="section-heading">My Timetable &amp; Live Class Monitor</h1>
    <p class="section-sub"><?= htmlspecialchars("{$tName} ({$staffId}) · {$tDept} · Academic Year {$b['academic_year']}", ENT_QUOTES, 'UTF-8') ?></p>

    <div class="live-status-banner <?= $cur ? '' : 'free' ?>">
        <div>
            <span class="live-pill"><?= htmlspecialchars($clk['date_label'] . ' · ' . $clk['time_label'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php if ($cur): ?>
                <h2 style="margin:8px 0 4px; font-size:22px;">Active Now — Period <?= (int) $cur['period'] ?>: <?= htmlspecialchars($cur['subject_code'] . ' · ' . $cur['subject_name'], ENT_QUOTES, 'UTF-8') ?></h2>
                <p style="margin:0; opacity:0.92;">Class: <strong><?= htmlspecialchars($cur['class_label'], ENT_QUOTES, 'UTF-8') ?></strong> · Room: <strong><?= htmlspecialchars($cur['room_code'], ENT_QUOTES, 'UTF-8') ?></strong> · Time left: <strong><?= (int) $clk['remaining_minutes'] ?> min</strong></p>
            <?php else: ?>
                <h2 style="margin:8px 0 4px; font-size:22px;">Currently Free</h2>
                <p style="margin:0; opacity:0.9;">
                    <?php if ($clk['current_period'] !== null): ?>
                        Period <?= (int) $clk['current_period'] ?> (<?= (int) $clk['remaining_minutes'] ?> min remaining) — no class scheduled for you right now.
                    <?php else: ?>
                        Outside active class period hours.
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </div>
        <div style="text-align:right; font-size:13.5px;">
            <div><strong>Next Class:</strong> <?= $nxt ? htmlspecialchars("P{$nxt['period']} ({$nxt['start']}) · {$nxt['subject_code']} · {$nxt['class_label']} · {$nxt['room_code']}", ENT_QUOTES, 'UTF-8') : 'None remaining today' ?></div>
            <div style="margin-top:6px;">
                <a class="btn btn-secondary btn-sm" href="?tab=<?= urlencode($baseTab) ?>&amp;tview=daily">Daily View</a>
                <a class="btn btn-secondary btn-sm" href="?tab=<?= urlencode($baseTab) ?>&amp;tview=weekly">Weekly View</a>
                <a class="btn btn-secondary btn-sm" href="?tab=<?= urlencode($baseTab) ?>&amp;tview=monthly&amp;ym=<?= urlencode($ym) ?>">Monthly View</a>
            </div>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card"><span class="stat-label">Assigned Subjects</span><span class="stat-value"><?= count($b['assigned_subjects']) ?></span></div>
        <div class="stat-card"><span class="stat-label">Assigned Classes</span><span class="stat-value"><?= count($b['assigned_classes']) ?></span></div>
        <div class="stat-card"><span class="stat-label">Completed Today</span><span class="stat-value"><?= count($b['completed_today']) ?></span></div>
        <div class="stat-card"><span class="stat-label">Free Periods Today</span><span class="stat-value"><?= count($b['free_periods_today']) ?></span></div>
    </div>

    <?php if (!empty($b['assigned_subjects'])): ?>
        <section class="panel" style="padding:14px 20px;">
            <strong>Assigned Subjects:</strong> <?= htmlspecialchars(implode('  |  ', $b['assigned_subjects']), ENT_QUOTES, 'UTF-8') ?>
            &nbsp;·&nbsp; <strong>Classes:</strong> <?= htmlspecialchars(implode(', ', $b['assigned_classes']), ENT_QUOTES, 'UTF-8') ?>
        </section>
    <?php endif; ?>

    <?php if ($view === 'daily'): ?>
        <section class="panel">
            <h2 class="panel-title">Today's Schedule (<?= htmlspecialchars($clk['date_label'], ENT_QUOTES, 'UTF-8') ?>)</h2>
            <div class="table-wrapper">
                <table class="portal-table">
                    <thead><tr><th>Period</th><th>Timing</th><th>Status</th><th>Subject</th><th>Class / Div</th><th>Room / Lab</th></tr></thead>
                    <tbody>
                        <?php foreach ($b['periods'] as $pStr => $slot):
                            $pNum = (int) $pStr;
                            $cls = $b['today_classes'][$pNum] ?? null;
                            $isNow = ($clk['current_period'] === $pNum);
                            $eMin = ttTimeToMinutes((string) ($slot['end'] ?? ''));
                            $stateBadge = $isNow ? '<span class="badge badge-p">Ongoing</span>' : (($eMin > 0 && $eMin <= $clk['now_min']) ? '<span class="badge badge-info">Completed</span>' : '<span class="badge badge-l">Upcoming</span>');
                        ?>
                            <tr>
                                <td><strong>P<?= $pNum ?></strong></td>
                                <td><?= htmlspecialchars(($slot['start'] ?? '') . ' – ' . ($slot['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= $stateBadge ?></td>
                                <td><?= $cls ? htmlspecialchars($cls['subject_code'] . ' — ' . $cls['subject_name'], ENT_QUOTES, 'UTF-8') : '<em style="color:var(--muted);">Free Period</em>' ?></td>
                                <td><?= $cls ? htmlspecialchars($cls['class_label'] . ($cls['batch'] !== 'ALL' ? ' · ' . $cls['batch'] : ''), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                <td><?= $cls ? htmlspecialchars($cls['room_code'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

    <?php elseif ($view === 'monthly'): ?>
        <section class="panel">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <h2 class="panel-title" style="margin:0;">Monthly Schedule — <?= htmlspecialchars($b['monthly']['month_label'], ENT_QUOTES, 'UTF-8') ?></h2>
                <form method="GET" action="" class="form-grid-inline" style="margin:0;">
                    <input type="hidden" name="tab" value="<?= htmlspecialchars($baseTab, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="tview" value="monthly">
                    <input type="month" name="ym" value="<?= htmlspecialchars($ym, ENT_QUOTES, 'UTF-8') ?>" class="tbl-input">
                    <button type="submit" class="btn btn-secondary btn-sm">Load Month</button>
                </form>
            </div>
            <?php renderMonthlyCalendarHtml($b['monthly'], $b['periods']); ?>
        </section>

    <?php else: ?>
        <section class="panel">
            <h2 class="panel-title">Weekly Timetable Grid</h2>
            <div class="table-wrapper" tabindex="0">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th>Day</th>
                            <?php foreach ($b['periods'] as $pStr => $slot): ?>
                                <th>P<?= (int) $pStr ?><br><small><?= htmlspecialchars(($slot['start'] ?? '') . '–' . ($slot['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($b['working_days'] as $d): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($dayNames[$d] ?? "Day {$d}", ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <?php foreach ($b['periods'] as $pStr => $slot):
                                    $pNum = (int) $pStr;
                                    $item = $b['weekly'][$d][$pNum] ?? null;
                                    $isNow = ($d === $clk['dow'] && $pNum === $clk['current_period']);
                                ?>
                                    <td>
                                        <?php if ($item): ?>
                                            <div class="tt-slot-card <?= $isNow ? 'active-now' : '' ?>">
                                                <span class="tt-sub"><?= htmlspecialchars($item['subject_code'] . ' ' . $item['subject_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                                <div class="tt-meta"><?= htmlspecialchars($item['class_label'] . ' · ' . $item['room_code'], ENT_QUOTES, 'UTF-8') ?></div>
                                            </div>
                                        <?php else: ?>
                                            <span style="color:#8da096;">Free</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif;
}

function renderHODDepartmentTimetableTab(string $deptCode, array $users, array $academics): void
{
    $bundle = getHODDepartmentTimetableBundle($deptCode, $users, $_GET);
    $clk = $bundle['clock'];
    $ttStore = loadTimetableStore();
    $dayNames = ttDayNames();
    $selTeacherId = strtoupper(trim((string) ($_GET['hod_tch'] ?? ($bundle['dept_teachers'][0]['staff_id'] ?? ''))));
    $ym = trim((string) ($_GET['ym'] ?? date('Y-m')));
    $teacherBundle = $selTeacherId !== '' ? getTeacherTimetableBundle($selTeacherId, $bundle['academic_year'], $ym, false) : null;
    $fQs = http_build_query(array_filter([
        'tab' => 'dept_timetable',
        'academic_year' => $_GET['academic_year'] ?? '',
        'semester' => $_GET['semester'] ?? '',
        'division' => $_GET['division'] ?? '',
        'teacher' => $_GET['teacher'] ?? '',
        'subject' => $_GET['subject'] ?? '',
        'day' => $_GET['day'] ?? '',
        'period' => $_GET['period'] ?? '',
    ]));
    ?>
    <h1 class="section-heading"><?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?> Department Timetable &amp; Live Monitor (HOD)</h1>
    <p class="section-sub">Strictly scoped to <?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?>: monitor active classes across all 3 years (S1–S6), teacher schedules, room occupancy, and export reports.</p>

    <div class="live-status-banner <?= !empty($bundle['live_running']) ? '' : 'free' ?>">
        <div>
            <span class="live-pill">Live Dept Monitor · <?= htmlspecialchars($clk['date_label'] . ' · ' . $clk['time_label'], ENT_QUOTES, 'UTF-8') ?></span>
            <h2 style="margin:8px 0 4px; font-size:21px;">
                <?= $clk['current_period'] !== null ? ('Active Period P' . (int) $clk['current_period'] . ' (' . (int) $clk['remaining_minutes'] . ' min left)') : 'No Active Period Right Now' ?>
            </h2>
            <p style="margin:0; opacity:0.9;">
                Running Classes: <strong><?= count($bundle['live_running']) ?></strong> ·
                Occupied Rooms: <strong><?= count($bundle['occupied_rooms']) ?></strong> ·
                Teachers Free Now: <strong><?= count($bundle['free_teachers']) ?></strong> ·
                Unscheduled Classes: <strong><?= count($bundle['unscheduled_classes']) ?></strong>
            </p>
        </div>
        <div class="no-print" style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" class="btn btn-secondary btn-sm btn-print-trigger">🖨 Print / PDF</button>
            <a class="btn btn-secondary btn-sm" href="?<?= htmlspecialchars($fQs, ENT_QUOTES, 'UTF-8') ?>&amp;export=dept_tt_excel">⬇ Export Excel</a>
            <a class="btn btn-secondary btn-sm" href="?<?= htmlspecialchars($fQs, ENT_QUOTES, 'UTF-8') ?>&amp;export=dept_tt_csv">⬇ Export CSV</a>
        </div>
    </div>

    <div class="grid-2">
        <section class="panel">
            <h2 class="panel-title">Live Classes &amp; Occupied Rooms Now</h2>
            <?php if (empty($bundle['live_running'])): ?>
                <p style="color:var(--muted);">No scheduled classes are active in <?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?> at this moment.</p>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="portal-table">
                        <thead><tr><th>Class</th><th>Subject</th><th>Teacher</th><th>Room</th></tr></thead>
                        <tbody>
                            <?php foreach ($bundle['live_running'] as $lr): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($lr['class_label'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($lr['subject_code'] . ' — ' . $lr['subject_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($lr['teacher_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="badge badge-p"><?= htmlspecialchars($lr['room_code'] ?: 'TBD', ENT_QUOTES, 'UTF-8') ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <h2 class="panel-title">Currently Free Teachers (<?= count($bundle['free_teachers']) ?>) &amp; Unscheduled Classes</h2>
            <p style="font-size:13px; margin-bottom:8px;"><strong>Free Teachers:</strong>
                <?= !empty($bundle['free_teachers']) ? htmlspecialchars(implode(', ', array_map(static fn($t) => ($t['full_name'] ?? $t['name']) . ' (' . $t['staff_id'] . ')', $bundle['free_teachers'])), ENT_QUOTES, 'UTF-8') : 'None free right now' ?>
            </p>
            <p style="font-size:13px; color:var(--muted); margin:0;"><strong>Classes Without Current Session:</strong>
                <?= !empty($bundle['unscheduled_classes']) ? htmlspecialchars(implode(', ', $bundle['unscheduled_classes']), ENT_QUOTES, 'UTF-8') : 'None' ?>
            </p>
        </section>
    </div>

    <section class="panel">
        <h2 class="panel-title">Section A: Individual Department Teacher Timetable</h2>
        <form method="GET" action="" class="form-grid-inline no-print" style="margin-bottom:14px;">
            <input type="hidden" name="tab" value="dept_timetable">
            <div class="field" style="margin:0;">
                <label for="hod-tch-sel">Select <?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?> Faculty Member</label>
                <select id="hod-tch-sel" name="hod_tch">
                    <?php foreach ($bundle['dept_teachers'] as $dt): ?>
                        <option value="<?= htmlspecialchars((string) $dt['staff_id'], ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string) $dt['staff_id'], $selTeacherId) === 0 ? 'selected' : '' ?>>
                            <?= htmlspecialchars(($dt['full_name'] ?? $dt['name']) . ' (' . $dt['staff_id'] . ' · ' . ($dt['designation'] ?? 'Faculty') . ')', ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin:0;"><label for="hod-ym">Month</label><input type="month" id="hod-ym" name="ym" value="<?= htmlspecialchars($ym, ENT_QUOTES, 'UTF-8') ?>"></div>
            <div><button type="submit" class="btn btn-primary btn-sm">Load Teacher Schedule</button></div>
        </form>

        <?php if ($teacherBundle): ?>
            <?php if (!empty($teacherBundle['overlaps'])): ?>
                <div class="alert alert-error">Conflict Warning: <?= htmlspecialchars(implode(' | ', $teacherBundle['overlaps']), ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <p style="font-size:13px;">
                <strong>Assigned Subjects:</strong> <?= !empty($teacherBundle['assigned_subjects']) ? htmlspecialchars(implode(' | ', $teacherBundle['assigned_subjects']), ENT_QUOTES, 'UTF-8') : 'None scheduled yet' ?>
                &nbsp;·&nbsp; <strong>Classes:</strong> <?= !empty($teacherBundle['assigned_classes']) ? htmlspecialchars(implode(', ', $teacherBundle['assigned_classes']), ENT_QUOTES, 'UTF-8') : 'None' ?>
            </p>
            <div class="table-wrapper" style="margin-bottom:16px;">
                <table class="portal-table">
                    <thead><tr><th>Day</th><?php foreach ($teacherBundle['periods'] as $ps => $sl): ?><th>P<?= (int) $ps ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                        <?php foreach ($teacherBundle['working_days'] as $d): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($dayNames[$d] ?? "Day {$d}", ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <?php foreach ($teacherBundle['periods'] as $ps => $sl):
                                    $item = $teacherBundle['weekly'][$d][(int) $ps] ?? null;
                                ?>
                                    <td><?= $item ? ('<strong>' . htmlspecialchars($item['subject_code'], ENT_QUOTES, 'UTF-8') . '</strong><br><small>' . htmlspecialchars($item['class_label'] . ' · ' . $item['room_code'], ENT_QUOTES, 'UTF-8') . '</small>') : '<span style="color:#8da096;">Free</span>' ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <details>
                <summary style="cursor:pointer; font-weight:700; color:var(--accent-dark);">Toggle Monthly Calendar View (<?= htmlspecialchars($teacherBundle['monthly']['month_label'], ENT_QUOTES, 'UTF-8') ?>)</summary>
                <div style="margin-top:12px;"><?php renderMonthlyCalendarHtml($teacherBundle['monthly'], $teacherBundle['periods']); ?></div>
            </details>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2 class="panel-title">Section B: Complete <?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?> Department Timetable (All 3 Years / S1–S6)</h2>
        <form method="GET" action="" class="form-grid-inline no-print" style="margin-bottom:14px;">
            <input type="hidden" name="tab" value="dept_timetable">
            <div class="field" style="margin:0;"><label>Year</label><select name="academic_year"><?php foreach ($ttStore['academic_years'] ?? ['2026-2027'] as $yr): ?><option value="<?= htmlspecialchars($yr, ENT_QUOTES, 'UTF-8') ?>" <?= ($bundle['academic_year'] === $yr) ? 'selected' : '' ?>><?= htmlspecialchars($yr, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field" style="margin:0;"><label>Semester</label><select name="semester"><option value="0">All S1–S6</option><?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>" <?= ((int) ($_GET['semester'] ?? 0) === $s) ? 'selected' : '' ?>>S<?= $s ?></option><?php endfor; ?></select></div>
            <div class="field" style="margin:0;"><label>Division</label><select name="division"><option value="">All Divs</option><?php foreach ($ttStore['divisions'] ?? ['A'] as $dv): ?><option value="<?= htmlspecialchars($dv, ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string) ($_GET['division'] ?? ''), $dv) === 0 ? 'selected' : '' ?>><?= htmlspecialchars($dv, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field" style="margin:0;"><label>Teacher</label><select name="teacher"><option value="">All Teachers</option><?php foreach ($bundle['dept_teachers'] as $dt): ?><option value="<?= htmlspecialchars((string) $dt['staff_id'], ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string) ($_GET['teacher'] ?? ''), $dt['staff_id']) === 0 ? 'selected' : '' ?>><?= htmlspecialchars((string) ($dt['full_name'] ?? $dt['name']), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field" style="margin:0;"><label>Subject Code</label><input type="text" name="subject" value="<?= htmlspecialchars((string) ($_GET['subject'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 5002"></div>
            <div class="field" style="margin:0;"><label>Day</label><select name="day"><option value="0">All Days</option><?php foreach ($dayNames as $dn => $dl): ?><option value="<?= $dn ?>" <?= ((int) ($_GET['day'] ?? 0) === $dn) ? 'selected' : '' ?>><?= htmlspecialchars($dl, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field" style="margin:0;"><label>Period</label><select name="period"><option value="0">All Periods</option><?php foreach ($bundle['periods'] as $ps => $sl): ?><option value="<?= (int) $ps ?>" <?= ((int) ($_GET['period'] ?? 0) === (int) $ps) ? 'selected' : '' ?>>P<?= (int) $ps ?></option><?php endforeach; ?></select></div>
            <div><button type="submit" class="btn btn-primary btn-sm">Apply Filters</button></div>
        </form>

        <div class="table-wrapper">
            <table class="portal-table">
                <thead><tr><th>Class</th><th>Day</th><th>Period &amp; Time</th><th>Subject</th><th>Teacher</th><th>Room / Batch</th><th>Status</th></tr></thead>
                <tbody>
                    <?php if (empty($bundle['filtered_rows'])): ?>
                        <tr><td colspan="7" style="color:var(--muted);">No department timetable entries match the selected filters.</td></tr>
                    <?php else: foreach ($bundle['filtered_rows'] as $row): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['class_label'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= htmlspecialchars($row['day_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><strong>P<?= (int) $row['period'] ?></strong> <small>(<?= htmlspecialchars($row['time'], ENT_QUOTES, 'UTF-8') ?>)</small></td>
                            <td><strong><?= htmlspecialchars($row['subject_code'], ENT_QUOTES, 'UTF-8') ?></strong> — <?= htmlspecialchars($row['subject_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($row['teacher_name'] . ' (' . $row['staff_id'] . ')', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(($row['room_code'] ?: 'TBD') . ($row['batch'] !== 'ALL' ? ' · ' . $row['batch'] : ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge <?= $row['status'] === 'published' ? 'badge-p' : 'badge-l' ?>"><?= strtoupper($row['status']) ?></span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
}

function renderStudentExamSeatingTab(array $student, string $deptCode, int $semNum): void
{
    $regNo = (string) ($student['reg_no'] ?? '');
    $stuName = (string) ($student['name'] ?? '');
    $data = getStudentPublishedExamSeating($regNo, $deptCode, $semNum);
    ?>
    <h1 class="section-heading">Examination Schedule &amp; My Seating Arrangement</h1>
    <p class="section-sub">View upcoming examinations and your verified room, row, and seat allocation once published by Examination Control.</p>

    <?php if (empty($data['published_seats'])): ?>
        <div class="panel">
            <h2 class="panel-title">My Examination Seat Allocation</h2>
            <p style="color:var(--muted);">No examination seating arrangements have been published for your register number (<strong><?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?></strong>) yet.</p>
        </div>
    <?php else: ?>
        <section class="panel">
            <div class="no-print" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <h2 class="panel-title" style="margin:0;">Published Examination Seating Slips</h2>
                <button type="button" class="btn btn-secondary btn-sm btn-print-student-slip">🖨 Print Exam Admit / Seating Slip</button>
            </div>
            <div class="slip-grid">
                <?php foreach ($data['published_seats'] as $item):
                    $ex = $item['exam'];
                    $st = $item['seat'];
                ?>
                    <article class="slip-card">
                        <div style="font-size:11px; color:#1a5c45; font-weight:800; letter-spacing:0.04em; text-transform:uppercase;">Model Polytechnic College, Vadakara · Official Seating Slip</div>
                        <h3 style="margin:6px 0 4px; font-size:17px;"><?= htmlspecialchars((string) $ex['exam_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                        <p style="margin:0 0 8px; font-size:13px; color:#355046;">
                            <strong><?= htmlspecialchars(($ex['exam_date'] ?? '') . ' · Session ' . ($ex['session'] ?? 'FN'), ENT_QUOTES, 'UTF-8') ?></strong>
                            (<?= htmlspecialchars(($ex['start_time'] ?? '') . ' – ' . ($ex['end_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)
                        </p>
                        <div style="font-size:13px; margin-bottom:8px;">
                            Candidate: <strong><?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?>)<br>
                            Subject: <strong><?= htmlspecialchars(($ex['subject_code'] ?? '') . ' ' . ($ex['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                        </div>
                        <div style="padding:10px 12px; border-radius:10px; background:#e8f4ee; border:1px solid #96c5b0; font-size:14px;">
                            Hall / Room: <strong><?= htmlspecialchars((string) $st['room_code'] . ' (' . ($st['room_name'] ?? '') . ')', ENT_QUOTES, 'UTF-8') ?></strong><br>
                            Location: <strong><?= htmlspecialchars(($st['building_name'] ?? '') . ' · ' . ($st['floor_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong><br>
                            Position: <strong>Row <?= (int) $st['row'] ?>, Column <?= (int) $st['col'] ?> — Seat <?= (int) $st['seat_no'] ?></strong>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="panel no-print">
        <h2 class="panel-title">Upcoming / Scheduled Examinations</h2>
        <div class="table-wrapper">
            <table class="portal-table">
                <thead><tr><th>Examination</th><th>Type</th><th>Date &amp; Session</th><th>Timing</th><th>Subject</th><th>Seating Status</th></tr></thead>
                <tbody>
                    <?php if (empty($data['schedules'])): ?>
                        <tr><td colspan="6" style="color:var(--muted);">No examinations scheduled for your class yet.</td></tr>
                    <?php else: foreach ($data['schedules'] as $ex): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars((string) $ex['exam_name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= htmlspecialchars((string) ($ex['exam_type'] ?? 'Internal'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(($ex['exam_date'] ?? '') . ' (' . ($ex['session'] ?? 'FN') . ')', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(($ex['start_time'] ?? '') . ' – ' . ($ex['end_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(($ex['subject_code'] ?? '') . ' ' . ($ex['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge <?= !empty($ex['published_version_id']) ? 'badge-p' : 'badge-l' ?>"><?= !empty($ex['published_version_id']) ? 'Seating Published' : 'Awaiting Seating' ?></span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
}
