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
    $view = in_array($_GET['tview'] ?? '', ['daily', 'weekly', 'monthly'], true) ? $_GET['tview'] : 'daily';

    $b = getTeacherTimetableBundle($staffId, '', $ym, true);
    $clk = $b['clock'];
    $cur = $b['current_class'];
    $nxt = $b['next_class'];
    $actBrk = $clk['active_break'] ?? null;
    $nxtBrk = $clk['next_break'] ?? null;
    $dayNames = ttDayNames();
    $timeline = $b['timeline'] ?? buildDailyTimelineWithBreaks($b['periods'] ?? [], $b['breaks'] ?? []);
    ?>
    <h1 class="section-heading">My Timetable &amp; Live Class Monitor</h1>
    <p class="section-sub"><?= htmlspecialchars("{$tName} ({$staffId}) · {$tDept} · Academic Session {$b['academic_year']}", ENT_QUOTES, 'UTF-8') ?></p>

    <?php if (!empty($b['draft_slot_count'])): ?>
        <div class="alert alert-warning">Note: You have <?= (int) $b['draft_slot_count'] ?> draft timetable period(s) awaiting Admin publication. Only published periods are shown here.</div>
    <?php endif; ?>

    <div class="live-split-grid">
        <section class="live-card <?= $cur ? 'live-card--active' : 'live-card--free' ?>" aria-label="Current class status">
            <span class="live-pill"><?= htmlspecialchars($clk['date_label'] . ' · ' . $clk['time_label'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php if ($cur): ?>
                <h2>CURRENTLY IN CLASS — P<?= (int) $cur['period'] ?></h2>
                <div style="font-size:15.5px; font-weight:700;"><?= htmlspecialchars($cur['subject_code'] . ' — ' . $cur['subject_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="live-card-meta">
                    <span>Academic Year: <strong><?= htmlspecialchars((string) ($cur['study_year_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Class: <strong><?= htmlspecialchars($cur['class_label'], ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Room: <strong><?= htmlspecialchars($cur['room_code'] ?: 'TBD', ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Time left: <strong data-countdown-hhmm="<?= htmlspecialchars((string) ($cur['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-countdown-done="Ending"><?= (int) ($cur['remaining_minutes'] ?? $clk['remaining_minutes']) ?> min</strong></span>
                </div>
            <?php elseif ($actBrk): ?>
                <h2>ON BREAK — <?= htmlspecialchars((string) $actBrk['label'], ENT_QUOTES, 'UTF-8') ?></h2>
                <div class="live-card-meta">
                    <span>Timing: <strong><?= htmlspecialchars($actBrk['start'] . '–' . $actBrk['end'], ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Break ends in: <strong data-countdown-hhmm="<?= htmlspecialchars((string) $actBrk['end'], ENT_QUOTES, 'UTF-8') ?>" data-countdown-done="Resuming"><?= (int) $actBrk['remaining_minutes'] ?> min</strong></span>
                </div>
            <?php else: ?>
                <h2>Currently Free</h2>
                <p style="margin:4px 0 0; opacity:0.92; font-size:13.5px;">
                    <?php if ($clk['current_period'] !== null): ?>
                        Period <?= (int) $clk['current_period'] ?> (<?= (int) $clk['remaining_minutes'] ?> min remaining) — no teaching session scheduled for you right now.
                    <?php else: ?>
                        Outside active class period hours.
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </section>

        <section class="live-card live-card--upcoming" aria-label="Upcoming class details">
            <span class="badge badge-info" style="text-transform:uppercase; letter-spacing:0.04em;">UPCOMING CLASS</span>
            <?php if ($nxt): ?>
                <h2 style="color:var(--accent-dark);">Period <?= (int) $nxt['period'] ?> · <?= htmlspecialchars($nxt['subject_code'] . ' — ' . $nxt['subject_name'], ENT_QUOTES, 'UTF-8') ?></h2>
                <div class="live-card-meta" style="color:var(--ink);">
                    <span>Time: <strong><?= htmlspecialchars(($nxt['start'] ?? '') . '–' . ($nxt['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Academic Year: <strong><?= htmlspecialchars((string) ($nxt['study_year_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Class: <strong><?= htmlspecialchars($nxt['class_label'], ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Room: <strong><?= htmlspecialchars($nxt['room_code'] ?: 'TBD', ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Starts in: <strong data-countdown-hhmm="<?= htmlspecialchars((string) ($nxt['start'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-countdown-done="Starting now"><?= (int) ($b['next_class_minutes_until'] ?? 0) ?> min</strong></span>
                </div>
            <?php else: ?>
                <h2 style="color:var(--accent-dark);">No Remaining Classes Today</h2>
                <p style="margin:4px 0 0; font-size:13.5px; color:var(--muted);">All scheduled classes for today have completed or none are scheduled.</p>
            <?php endif; ?>
            <div style="margin-top:12px; display:flex; gap:8px; flex-wrap:wrap;" class="no-print">
                <a class="btn <?= $view === 'daily' ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="?tab=<?= urlencode($baseTab) ?>&amp;tview=daily">Daily View</a>
                <a class="btn <?= $view === 'weekly' ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="?tab=<?= urlencode($baseTab) ?>&amp;tview=weekly">Weekly View</a>
                <a class="btn <?= $view === 'monthly' ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="?tab=<?= urlencode($baseTab) ?>&amp;tview=monthly&amp;ym=<?= urlencode($ym) ?>">Monthly View</a>
            </div>
        </section>
    </div>

    <?php if ($actBrk || $nxtBrk || !empty($b['breaks'])): ?>
        <div class="live-break-strip">
            <div>
                <strong>☕ Break Schedule:</strong>
                <?php if ($actBrk): ?>
                    Currently in <strong><?= htmlspecialchars($actBrk['label'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($actBrk['start'] . '–' . $actBrk['end'], ENT_QUOTES, 'UTF-8') ?>) · <?= (int) $actBrk['remaining_minutes'] ?> min remaining.
                <?php elseif ($nxtBrk): ?>
                    Upcoming Break: <strong><?= htmlspecialchars($nxtBrk['label'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($nxtBrk['start'] . '–' . $nxtBrk['end'], ENT_QUOTES, 'UTF-8') ?>) · Starts in <strong data-countdown-hhmm="<?= htmlspecialchars((string) $nxtBrk['start'], ENT_QUOTES, 'UTF-8') ?>"><?= (int) $nxtBrk['minutes_until'] ?> min</strong>.
                <?php else: ?>
                    All scheduled breaks for today have concluded.
                <?php endif; ?>
            </div>
            <?php if (!empty($clk['next_period'])): ?>
                <div>Next Period (P<?= (int) $clk['next_period'] ?>) in: <strong><?= (int) ($clk['minutes_to_next_period'] ?? 0) ?> min</strong></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="stat-grid">
        <div class="stat-card"><span class="stat-label">Total Weekly Periods</span><span class="stat-value"><?= (int) ($b['total_weekly_periods'] ?? 0) ?></span></div>
        <div class="stat-card"><span class="stat-label">Assigned Subjects</span><span class="stat-value"><?= count($b['assigned_subjects']) ?></span></div>
        <div class="stat-card"><span class="stat-label">Classes Handled</span><span class="stat-value"><?= count($b['assigned_classes']) ?></span></div>
        <div class="stat-card"><span class="stat-label">Completed / Free Today</span><span class="stat-value"><?= count($b['completed_today']) ?> / <?= count($b['free_periods_today']) ?></span></div>
    </div>

    <?php if (!empty($b['assigned_subjects'])): ?>
        <section class="panel" style="padding:14px 20px;">
            <strong>Assigned Subjects:</strong> <?= htmlspecialchars(implode('  |  ', $b['assigned_subjects']), ENT_QUOTES, 'UTF-8') ?>
            &nbsp;·&nbsp; <strong>Classes:</strong> <?= htmlspecialchars(implode(', ', $b['assigned_classes']), ENT_QUOTES, 'UTF-8') ?>
            <?php if (!empty($b['academic_years_taught'])): ?>
                &nbsp;·&nbsp; <strong>Years:</strong> <?= htmlspecialchars(implode(', ', $b['academic_years_taught']), ENT_QUOTES, 'UTF-8') ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($view === 'daily'): ?>
        <section class="panel">
            <h2 class="panel-title">Today's Daily Timetable &amp; Breaks (<?= htmlspecialchars($clk['date_label'], ENT_QUOTES, 'UTF-8') ?>)</h2>
            <div class="table-wrapper" tabindex="0" role="region" aria-label="Teacher daily timetable">
                <table class="portal-table">
                    <thead><tr><th scope="col">Period / Break</th><th scope="col">Timing</th><th scope="col">Academic Year</th><th scope="col">Semester</th><th scope="col">Class / Div</th><th scope="col">Subject</th><th scope="col">Classroom / Lab</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($timeline as $node):
                            if (($node['kind'] ?? '') === 'break'):
                                $bS = ttTimeToMinutes((string) ($node['start'] ?? ''));
                                $bE = ttTimeToMinutes((string) ($node['end'] ?? ''));
                                $bNow = ($clk['is_working_day'] && $bS >= 0 && $bE > $bS && $clk['now_min'] >= $bS && $clk['now_min'] < $bE);
                        ?>
                            <tr class="tt-timeline-break">
                                <td><strong>☕ BREAK</strong></td>
                                <td><?= htmlspecialchars(($node['start'] ?? '') . ' – ' . ($node['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>—</td>
                                <td>—</td>
                                <td>Non-Teaching</td>
                                <td colspan="2"><?= htmlspecialchars((string) ($node['label'] ?? 'Break'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="badge badge-l"><?= $bNow ? 'Ongoing Break' : 'Scheduled Break' ?></span></td>
                            </tr>
                        <?php continue; endif;
                            $pNum = (int) ($node['period'] ?? 1);
                            $cls = $b['today_classes'][$pNum] ?? null;
                            $isNow = ($cur && (int) $cur['period'] === $pNum);
                            $eMin = ttTimeToMinutes((string) ($cls['end'] ?? $node['end'] ?? ''));
                            $stateBadge = $isNow ? '<span class="badge badge-p">Ongoing</span>' : (($eMin > 0 && $eMin <= $clk['now_min']) ? '<span class="badge badge-info">Completed</span>' : '<span class="badge badge-l">Upcoming</span>');
                            $yrNum = $cls ? (int) ($cls['study_year'] ?? formatStudyYearNumber((int) ($cls['semester'] ?? 1))) : 0;
                        ?>
                            <tr>
                                <td><strong>P<?= $pNum ?></strong></td>
                                <td><?= htmlspecialchars(($cls['start'] ?? $node['start'] ?? '') . ' – ' . ($cls['end'] ?? $node['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= $cls ? ('<span class="tt-year-pill tt-yr-' . $yrNum . '">' . htmlspecialchars((string) ($cls['study_year_label'] ?? ''), ENT_QUOTES, 'UTF-8') . '</span>') : '—' ?></td>
                                <td><?= $cls ? ('S' . (int) $cls['semester']) : '—' ?></td>
                                <td><?= $cls ? htmlspecialchars($cls['class_label'] . ($cls['batch'] !== 'ALL' ? ' · ' . $cls['batch'] : ''), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                <td><?= $cls ? htmlspecialchars($cls['subject_code'] . ' — ' . $cls['subject_name'], ENT_QUOTES, 'UTF-8') : '<em style="color:var(--muted);">Free Period</em>' ?></td>
                                <td><?= $cls ? htmlspecialchars($cls['room_code'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                <td><?= $stateBadge ?></td>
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
                            <?php foreach ($timeline as $tNode):
                                if (($tNode['kind'] ?? '') === 'break'):
                            ?>
                                <th class="tt-timeline-break"><?= htmlspecialchars((string) ($tNode['label'] ?? 'Break'), ENT_QUOTES, 'UTF-8') ?><br><small><?= htmlspecialchars(($tNode['start'] ?? '') . '–' . ($tNode['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></th>
                            <?php else: ?>
                                <th>P<?= (int) ($tNode['period'] ?? 1) ?><br><small><?= htmlspecialchars(($tNode['start'] ?? '') . '–' . ($tNode['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></th>
                            <?php endif; endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($b['working_days'] as $d): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($dayNames[$d] ?? "Day {$d}", ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <?php foreach ($timeline as $tNode):
                                    if (($tNode['kind'] ?? '') === 'break'):
                                ?>
                                    <td class="tt-timeline-break" style="text-align:center; font-size:11.5px;">Break</td>
                                <?php continue; endif;
                                    $pNum = (int) ($tNode['period'] ?? 1);
                                    $item = $b['weekly'][$d][$pNum] ?? null;
                                    $isNow = ($d === $clk['dow'] && $cur && (int) $cur['period'] === $pNum);
                                    $yrNum = $item ? (int) ($item['study_year'] ?? 1) : 1;
                                ?>
                                    <td>
                                        <?php if ($item): ?>
                                            <div class="tt-slot-card <?= $isNow ? 'active-now' : '' ?>">
                                                <span class="tt-year-pill tt-yr-<?= $yrNum ?>"><?= htmlspecialchars((string) ($item['study_year_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                                <span class="tt-sub" style="margin-top:2px;"><?= htmlspecialchars($item['subject_code'] . ' ' . $item['subject_name'], ENT_QUOTES, 'UTF-8') ?></span>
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

function renderHODDepartmentTimetableTab(string $deptCode, array $users, array $academics, string $csrf = ''): void
{
    if ($csrf === '' && function_exists('getCsrfToken')) {
        $csrf = getCsrfToken();
    }
    $bundle = getHODDepartmentTimetableBundle($deptCode, $users, $_GET);
    $clk = $bundle['clock'];
    $ttStore = loadTimetableStore();
    $dayNames = ttDayNames();
    $classrooms = getClassrooms(false);
    $effPeriods = !empty($bundle['periods']) ? $bundle['periods'] : ttDefaultPeriodSlots();
    $deptSubs = $academics['subjects'][$bundle['department']] ?? [];
    usort($deptSubs, static fn($a, $b) => [(int) ($a['semester'] ?? 2), (string) ($a['code'] ?? '')] <=> [(int) ($b['semester'] ?? 2), (string) ($b['code'] ?? '')]);
    $allowedTeacherIds = array_map(static fn($t) => strtoupper((string) ($t['staff_id'] ?? '')), $bundle['dept_teachers']);
    $rawReqTch = strtoupper(trim((string) ($_GET['hod_tch'] ?? '')));
    $hodScopeError = '';
    if ($rawReqTch !== '' && !in_array($rawReqTch, $allowedTeacherIds, true)) {
        recordSecurityEvent('HOD_IDOR_BLOCKED', $deptCode . '_HOD', "Blocked cross-department teacher timetable view request ({$rawReqTch}).");
        $hodScopeError = "Access denied: Teacher {$rawReqTch} does not belong to {$bundle['department']} department.";
        $selTeacherId = $allowedTeacherIds[0] ?? '';
    } else {
        $selTeacherId = $rawReqTch !== '' ? $rawReqTch : ($allowedTeacherIds[0] ?? '');
    }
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
    <?php if ($hodScopeError !== ''): ?>
        <div class="alert alert-error" role="alert"><?= htmlspecialchars($hodScopeError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <div class="print-official-header">
        <img src="../assets/college-logo.png" alt="MPTC Vadakara Logo" width="44" height="44" class="report-logo">
        <div class="report-meta">
            <strong>Model Polytechnic College, Vadakara (IHRD)</strong>
            <div><?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?> Department Timetable &amp; Live Monitor · Session <?= htmlspecialchars($bundle['academic_year'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>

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

    <div class="stat-grid" style="margin-bottom:18px;">
        <?php foreach ($bundle['year_summary'] ?? [] as $ysRow): ?>
            <div class="stat-card">
                <span class="stat-label"><?= htmlspecialchars((string) $ysRow['label'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="stat-value" style="font-size:20px;"><?= (int) $ysRow['classes'] ?> Class(es) · <?= (int) $ysRow['periods'] ?> Slots</span>
            </div>
        <?php endforeach; ?>
    </div>

    <section class="panel">
        <h2 class="panel-title">Live Department Faculty Overview (All <?= count($bundle['teacher_live_status'] ?? []) ?> Active Teachers)</h2>
        <p class="panel-sub">Real-time view of every <?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?> faculty member's current running class, academic year, room allocation, and next scheduled period.</p>
        <div class="table-wrapper" tabindex="0" role="region" aria-label="Live department teacher roster">
            <table class="portal-table">
                <thead><tr><th scope="col">Teacher</th><th scope="col">Current Class</th><th scope="col">Year</th><th scope="col">Subject</th><th scope="col">Period</th><th scope="col">Room</th><th scope="col">Upcoming Period</th></tr></thead>
                <tbody>
                    <?php if (empty($bundle['teacher_live_status'])): ?>
                        <tr><td colspan="7" style="color:var(--muted);">No active faculty registered in <?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?>.</td></tr>
                    <?php else: foreach ($bundle['teacher_live_status'] as $tls):
                        $dt = $tls['teacher'];
                        $curCls = $tls['current_class'];
                        $nxtCls = $tls['next_class'];
                        $yrNum = $curCls ? (int) ($curCls['study_year'] ?? 1) : 0;
                    ?>
                        <tr>
                            <td><strong><?= htmlspecialchars((string) ($dt['full_name'] ?? $dt['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong><br><small style="color:var(--muted);"><?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                            <td><?= $curCls ? ('<span class="badge badge-p">' . htmlspecialchars($curCls['class_label'], ENT_QUOTES, 'UTF-8') . '</span>') : '<span class="badge badge-muted">Free Now</span>' ?></td>
                            <td><?= $curCls ? ('<span class="tt-year-pill tt-yr-' . $yrNum . '">' . htmlspecialchars((string) ($curCls['study_year_label'] ?? ''), ENT_QUOTES, 'UTF-8') . '</span>') : '—' ?></td>
                            <td><?= $curCls ? htmlspecialchars($curCls['subject_code'] . ' — ' . $curCls['subject_name'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                            <td><?= $curCls ? ('<strong>P' . (int) $curCls['period'] . '</strong> <small>(' . htmlspecialchars(($curCls['start'] ?? '') . '–' . ($curCls['end'] ?? ''), ENT_QUOTES, 'UTF-8') . ')</small>') : '—' ?></td>
                            <td><?= $curCls ? htmlspecialchars((string) ($curCls['room_code'] ?: 'TBD'), ENT_QUOTES, 'UTF-8') : '—' ?></td>
                            <td><?= $nxtCls ? htmlspecialchars('P' . (int) $nxtCls['period'] . ' (' . ($nxtCls['start'] ?? '') . ') · ' . $nxtCls['subject_code'] . ' · ' . $nxtCls['class_label'], ENT_QUOTES, 'UTF-8') : '<span style="color:var(--muted);">None today</span>' ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel no-print">
        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:10px; margin-bottom:14px;">
            <div>
                <h2 class="panel-title" style="margin:0;">HOD Period &amp; Schedule Builder (<?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?>)</h2>
                <small style="color:var(--muted);">Assign faculty (Lecturers, Class Tutors, Lab Assistants, Sub HOD) to ongoing S2, S4, S6 &amp; other semester periods (9:30 AM – 4:30 PM, 6 periods + 3 breaks) with live clash checks.</small>
            </div>
        </div>
        <form method="POST" action="?tab=dept_timetable" class="form-grid-inline" style="margin-bottom:16px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="hod_tt_save_slot">
            <input type="hidden" name="department" value="<?= htmlspecialchars($bundle['department'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="academic_year" value="<?= htmlspecialchars($bundle['academic_year'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="field" style="margin:0;">
                <label for="htt-sem">Class Semester</label>
                <select id="htt-sem" name="semester">
                    <?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?>
                        <option value="<?= $s ?>" <?= $s === 2 ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="htt-day">Day</label>
                <select id="htt-day" name="day">
                    <?php foreach ($ttStore['working_days'] ?? [1, 2, 3, 4, 5] as $wd): ?>
                        <option value="<?= (int) $wd ?>"><?= htmlspecialchars($dayNames[(int) $wd] ?? ('Day ' . $wd), ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="htt-per">Period (Time)</label>
                <select id="htt-per" name="period">
                    <?php foreach ($effPeriods as $pNum => $pInfo): ?>
                        <option value="<?= (int) $pNum ?>">P<?= (int) $pNum ?> (<?= htmlspecialchars((string) ($pInfo['label'] ?? (($pInfo['start'] ?? '') . '–' . ($pInfo['end'] ?? ''))), ENT_QUOTES, 'UTF-8') ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="htt-tch">Faculty / Lab Assistant</label>
                <select id="htt-tch" name="staff_id" required>
                    <?php foreach ($bundle['dept_teachers'] as $dt): ?>
                        <option value="<?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string) ($dt['staff_id'] ?? ''), $selTeacherId) === 0 ? 'selected' : '' ?>>
                            <?= htmlspecialchars(($dt['full_name'] ?? $dt['name'] ?? '') . ' (' . ($dt['staff_id'] ?? '') . ' · ' . normalizeFacultyRole((string) ($dt['role'] ?? 'Teacher')) . ')', ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="htt-sub">Subject / Lab</label>
                <select id="htt-sub" name="subject_code" required>
                    <?php foreach ($deptSubs as $sub): ?>
                        <option value="<?= htmlspecialchars((string) ($sub['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            S<?= (int) ($sub['semester'] ?? 0) ?> · <?= htmlspecialchars((string) ($sub['code'] ?? '') . ' — ' . ($sub['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="htt-room">Room / Lab</label>
                <select id="htt-room" name="room_code">
                    <option value="">TBD / Dept Room</option>
                    <?php foreach ($classrooms as $rm): ?>
                        <option value="<?= htmlspecialchars((string) ($rm['room_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars((string) ($rm['room_code'] ?? '') . ' (' . ($rm['room_type'] ?? 'Classroom') . ')', ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="htt-batch">Batch</label>
                <select id="htt-batch" name="batch">
                    <option value="ALL">Whole Class (ALL)</option>
                    <option value="B1">Batch B1</option>
                    <option value="B2">Batch B2</option>
                    <option value="B3">Batch B3</option>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="htt-type">Type</label>
                <select id="htt-type" name="slot_type">
                    <option value="Lecture">Lecture</option>
                    <option value="Lab">Lab / Practical</option>
                    <option value="Project">Project / Seminar</option>
                </select>
            </div>
            <input type="hidden" name="division" value="A">
            <div style="display:flex; align-items:flex-end;">
                <button type="submit" class="btn btn-primary btn-sm">Assign Period</button>
            </div>
        </form>

        <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; padding-top:10px; border-top:1px solid var(--line);">
            <strong style="font-size:12.5px; color:var(--muted);">Quick Publish Class Timetables:</strong>
            <?php foreach ([2, 4, 6, 1, 3, 5] as $s):
                $cKey = makeTimetableKey($bundle['academic_year'], $bundle['department'], $s, 'A');
                $cObj = $ttStore['timetables'][$cKey] ?? [];
                $isPub = ($cObj['status'] ?? 'draft') === 'published';
                $slotCnt = 0;
                foreach ($cObj['slots'] ?? [] as $pMap) {
                    foreach ($pMap as $ents) {
                        $slotCnt += count($ents);
                    }
                }
            ?>
                <form method="POST" action="?tab=dept_timetable" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="hod_tt_publish_class">
                    <input type="hidden" name="tt_key" value="<?= htmlspecialchars($cKey, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="publish_state" value="<?= $isPub ? '0' : '1' ?>">
                    <button type="submit" class="btn <?= $isPub ? 'btn-primary' : 'btn-secondary' ?> btn-sm" title="<?= $slotCnt ?> period(s) assigned">
                        S<?= $s ?><?= isOngoingSemester($s) ? ' ★' : '' ?> (<?= $slotCnt ?>) · <?= $isPub ? 'Published ✓' : 'Publish' ?>
                    </button>
                </form>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="panel">
        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:10px; margin-bottom:12px;">
            <h2 class="panel-title" style="margin:0;">Section A: Individual Department Teacher Timetable</h2>
            <?php if ($selTeacherId !== ''): ?>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <form method="POST" action="?tab=dept_timetable&amp;hod_tch=<?= urlencode($selTeacherId) ?>" style="display:inline;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="hod_tt_publish_teacher">
                        <input type="hidden" name="staff_id" value="<?= htmlspecialchars($selTeacherId, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="academic_year" value="<?= htmlspecialchars($bundle['academic_year'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="publish_state" value="1">
                        <button type="submit" class="btn btn-primary btn-sm">✅ Publish Teacher Classes</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
        <form method="GET" action="" class="form-grid-inline no-print" style="margin-bottom:14px;">
            <input type="hidden" name="tab" value="dept_timetable">
            <input type="hidden" name="academic_year" value="<?= htmlspecialchars($bundle['academic_year'], ENT_QUOTES, 'UTF-8') ?>">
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
                    <thead><tr><th>Day</th><?php foreach ($teacherBundle['timeline'] ?? [] as $tn): if (($tn['kind'] ?? '') === 'break'): ?><th class="tt-timeline-break"><?= htmlspecialchars((string) ($tn['label'] ?? 'Break'), ENT_QUOTES, 'UTF-8') ?></th><?php else: ?><th>P<?= (int) ($tn['period'] ?? 1) ?><br><small><?= htmlspecialchars(($tn['start'] ?? '') . '–' . ($tn['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></th><?php endif; endforeach; ?></tr></thead>
                    <tbody>
                        <?php foreach ($teacherBundle['working_days'] as $d): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($dayNames[$d] ?? "Day {$d}", ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <?php foreach ($teacherBundle['timeline'] ?? [] as $tn):
                                    if (($tn['kind'] ?? '') === 'break'):
                                ?>
                                    <td class="tt-timeline-break" style="text-align:center; font-size:11px;">Break</td>
                                <?php continue; endif;
                                    $item = $teacherBundle['weekly'][$d][(int) ($tn['period'] ?? 1)] ?? null;
                                    $yrNum = $item ? (int) ($item['study_year'] ?? 1) : 1;
                                ?>
                                    <td><?= $item ? ('<span class="tt-year-pill tt-yr-' . $yrNum . '">' . htmlspecialchars((string) ($item['study_year_label'] ?? ''), ENT_QUOTES, 'UTF-8') . '</span><br><strong>' . htmlspecialchars($item['subject_code'], ENT_QUOTES, 'UTF-8') . '</strong><br><small>' . htmlspecialchars($item['class_label'] . ' · ' . $item['room_code'], ENT_QUOTES, 'UTF-8') . '</small>') : '<span style="color:#8da096;">Free</span>' ?></td>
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
            <input type="hidden" name="academic_year" value="<?= htmlspecialchars($bundle['academic_year'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="field" style="margin:0;"><label>Year</label><select name="academic_year"><?php foreach ($ttStore['academic_years'] ?? ['2026-2027'] as $yr): ?><option value="<?= htmlspecialchars($yr, ENT_QUOTES, 'UTF-8') ?>" <?= ($bundle['academic_year'] === $yr) ? 'selected' : '' ?>><?= htmlspecialchars($yr, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field" style="margin:0;"><label>Semester</label><select name="semester"><option value="0">All S1–S6</option><?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?><option value="<?= $s ?>" <?= ((int) ($_GET['semester'] ?? 0) === $s) ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, false), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field" style="margin:0;"><label>Division</label><select name="division"><option value="">All Divs</option><?php foreach ($ttStore['divisions'] ?? ['A'] as $dv): ?><option value="<?= htmlspecialchars($dv, ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string) ($_GET['division'] ?? ''), $dv) === 0 ? 'selected' : '' ?>><?= htmlspecialchars($dv, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field" style="margin:0;"><label>Teacher</label><select name="teacher"><option value="">All Teachers</option><?php foreach ($bundle['dept_teachers'] as $dt): ?><option value="<?= htmlspecialchars((string) $dt['staff_id'], ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string) ($_GET['teacher'] ?? ''), $dt['staff_id']) === 0 ? 'selected' : '' ?>><?= htmlspecialchars((string) ($dt['full_name'] ?? $dt['name']), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field" style="margin:0;"><label>Subject Code</label><input type="text" name="subject" value="<?= htmlspecialchars((string) ($_GET['subject'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 5002"></div>
            <div class="field" style="margin:0;"><label>Day</label><select name="day"><option value="0">All Days</option><?php foreach ($dayNames as $dn => $dl): ?><option value="<?= $dn ?>" <?= ((int) ($_GET['day'] ?? 0) === $dn) ? 'selected' : '' ?>><?= htmlspecialchars($dl, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div class="field" style="margin:0;"><label>Period</label><select name="period"><option value="0">All Periods</option><?php foreach ($bundle['periods'] as $ps => $sl): ?><option value="<?= (int) $ps ?>" <?= ((int) ($_GET['period'] ?? 0) === (int) $ps) ? 'selected' : '' ?>>P<?= (int) $ps ?></option><?php endforeach; ?></select></div>
            <div><button type="submit" class="btn btn-primary btn-sm">Apply Filters</button></div>
        </form>

        <div class="table-wrapper">
            <table class="portal-table">
                <thead><tr><th>Class</th><th>Year</th><th>Day</th><th>Period &amp; Time</th><th>Subject</th><th>Teacher</th><th>Room / Batch</th><th>Status</th><th class="col-actions no-print">Action</th></tr></thead>
                <tbody>
                    <?php if (empty($bundle['filtered_rows'])): ?>
                        <tr><td colspan="9" style="color:var(--muted);">No department timetable entries match the selected filters.</td></tr>
                    <?php else: foreach ($bundle['filtered_rows'] as $row): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['class_label'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= htmlspecialchars((string) ($row['study_year_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($row['day_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><strong>P<?= (int) $row['period'] ?></strong> <small>(<?= htmlspecialchars($row['time'], ENT_QUOTES, 'UTF-8') ?>)</small></td>
                            <td><strong><?= htmlspecialchars($row['subject_code'], ENT_QUOTES, 'UTF-8') ?></strong> — <?= htmlspecialchars($row['subject_name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($row['teacher_name'] . ' (' . $row['staff_id'] . ')', ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(($row['room_code'] ?: 'TBD') . ($row['batch'] !== 'ALL' ? ' · ' . $row['batch'] : ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge <?= $row['status'] === 'published' ? 'badge-p' : 'badge-l' ?>"><?= strtoupper($row['status']) ?></span></td>
                            <td class="col-actions no-print">
                                <form method="POST" action="?tab=dept_timetable&amp;<?= htmlspecialchars($fQs, ENT_QUOTES, 'UTF-8') ?>" onsubmit="return confirm('Remove this period slot?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="hod_tt_remove_slot">
                                    <input type="hidden" name="tt_key" value="<?= htmlspecialchars((string) ($row['timetable_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="day" value="<?= (int) $row['day'] ?>">
                                    <input type="hidden" name="period" value="<?= (int) $row['period'] ?>">
                                    <input type="hidden" name="batch" value="<?= htmlspecialchars((string) ($row['batch'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                </form>
                            </td>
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
                        <div style="display:flex; align-items:center; gap:8px; margin-bottom:4px;">
                            <img src="../assets/college-logo.png" alt="MPTC Logo" width="28" height="28">
                            <div style="font-size:11px; color:#1a5c45; font-weight:800; letter-spacing:0.04em; text-transform:uppercase;">Model Polytechnic College, Vadakara · Official Seating Slip</div>
                        </div>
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
