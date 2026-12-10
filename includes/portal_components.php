<?php
/**
 * Shared portal UI components and helpers reused across Login, Student, Parent, and Teacher portals.
 */

function renderPortalLoginPage(array $cfg): void
{
    $title = $cfg['title'] ?? 'Portal Login';
    $heading = $cfg['heading'] ?? 'Portal';
    $pill = $cfg['pill'] ?? '🔒 Protected Login';
    $idLabel = $cfg['id_label'] ?? 'User ID';
    $idName = $cfg['id_name'] ?? 'identifier';
    $idPlaceholder = $cfg['id_placeholder'] ?? '';
    $idValue = $cfg['id_value'] ?? '';
    $submitText = $cfg['submit_text'] ?? 'Sign In';
    $error = $cfg['error'] ?? '';
    $csrf = $cfg['csrf'] ?? '';
    $nonce = $cfg['nonce'] ?? '';
    $demoHtml = $cfg['demo_html'] ?? '';
    $otherLinkHref = $cfg['other_href'] ?? '../admin/login.php';
    $otherLinkText = $cfg['other_text'] ?? 'Admin Portal →';
    $capitalize = $cfg['autocapitalize'] ?? 'characters';
    ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css?v=<?= @filemtime(__DIR__ . '/../assets/portal.css') ?: '2' ?>">
</head>

<body>
    <main class="auth-shell">
        <section class="auth-card" aria-labelledby="login-heading">
            <div class="auth-header">
                <img src="../assets/college-logo.png" alt="MPTC Vadakara Logo" width="48" height="48">
                <div>
                    <h1 id="login-heading"><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h1>
                    <p>Model Polytechnic College, Vadakara</p>
                </div>
            </div>

            <div class="security-pill"><?= htmlspecialchars($pill, ENT_QUOTES, 'UTF-8') ?></div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form action="" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">

                <div class="field">
                    <label for="<?= htmlspecialchars($idName, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($idLabel, ENT_QUOTES, 'UTF-8') ?></label>
                    <input
                        type="text"
                        id="<?= htmlspecialchars($idName, ENT_QUOTES, 'UTF-8') ?>"
                        name="<?= htmlspecialchars($idName, ENT_QUOTES, 'UTF-8') ?>"
                        value="<?= htmlspecialchars($idValue, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="<?= htmlspecialchars($idPlaceholder, ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="username"
                        autocorrect="off"
                        autocapitalize="<?= htmlspecialchars($capitalize, ENT_QUOTES, 'UTF-8') ?>"
                        spellcheck="false"
                        required>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <input type="password" id="password" name="password" autocomplete="current-password" required>
                        <button type="button" class="pw-toggle" id="toggle-pw" aria-pressed="false" aria-label="Show password">Show</button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-full"><?= htmlspecialchars($submitText, ENT_QUOTES, 'UTF-8') ?></button>
            </form>

            <?php if ($demoHtml !== ''): ?>
                <div class="demo-box"><?= $demoHtml ?></div>
            <?php endif; ?>

            <div class="auth-links">
                <a href="../index.html">← Back to College Home</a>
                <a href="<?= htmlspecialchars($otherLinkHref, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($otherLinkText, ENT_QUOTES, 'UTF-8') ?></a>
            </div>
        </section>
    </main>

    <script nonce="<?= htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') ?>">
        (function () {
            const btn = document.getElementById('toggle-pw');
            const input = document.getElementById('password');
            if (!btn || !input) return;
            btn.addEventListener('click', () => {
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.setAttribute('aria-pressed', String(show));
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                btn.textContent = show ? 'Hide' : 'Show';
            });
        })();
    </script>
</body>

</html>
    <?php
}

function buildStudentNowPeriods(array $student, array $analytics, array $academics, array $periodSlots): array
{
    $nowTime = date('H:i');
    $todayStr = date('Y-m-d');
    $todayDow = (int) date('N');
    $isWeekend = ($todayDow > 5);
    $activeDow = $isWeekend ? 5 : $todayDow;
    $timetable = $academics['timetables'][$student['department']][(string) $activeDow] ?? [];
    $subjectsList = $academics['subjects'][$student['department']] ?? [];
    $subjectMap = [];
    foreach ($subjectsList as $sub) {
        $subjectMap[$sub['code']] = $sub;
    }

    $allDates = array_keys($analytics['calendar_days']);
    $latestRecordedDate = !empty($allDates) ? end($allDates) : $todayStr;
    $nowDisplayDate = isset($analytics['calendar_days'][$todayStr]) ? $todayStr : $latestRecordedDate;
    $nowDayRecord = $analytics['calendar_days'][$nowDisplayDate]['periods'] ?? [];

    $nowPeriods = [];
    $currentLivePeriod = null;
    foreach ($periodSlots as $pNum => $slot) {
        $subCode = $timetable[$pNum - 1] ?? '';
        $subName = $subjectMap[$subCode]['name'] ?? 'General Period';
        $faculty = $subjectMap[$subCode]['faculty'] ?? 'Department Faculty';
        $attStatus = $nowDayRecord[$pNum]['status'] ?? '-';

        $timingState = 'Scheduled';
        if (!$isWeekend && $nowDisplayDate === $todayStr) {
            if ($nowTime >= $slot['start'] && $nowTime <= $slot['end']) {
                $timingState = 'Live Now';
                $currentLivePeriod = $pNum;
            } elseif ($nowTime > $slot['end']) {
                $timingState = 'Completed';
            } else {
                $timingState = 'Upcoming';
            }
        }

        $nowPeriods[] = [
            'period' => $pNum,
            'short' => $slot['short'],
            'start' => $slot['start'],
            'end' => $slot['end'],
            'subject_code' => $subCode,
            'subject_name' => $subName,
            'faculty' => $faculty,
            'att_status' => $attStatus,
            'timing_state' => $timingState,
        ];
    }

    return [
        'nowTime' => $nowTime,
        'todayStr' => $todayStr,
        'isWeekend' => $isWeekend,
        'currentLivePeriod' => $currentLivePeriod,
        'latestRecordedDate' => $latestRecordedDate,
        'nowDisplayDate' => $nowDisplayDate,
        'nowPeriods' => $nowPeriods,
    ];
}

function renderNowPeriodsPanel(array $nowCtx): void
{
    $pCount = count($nowCtx['nowPeriods'] ?? []);
    ?>
    <section class="panel" aria-labelledby="now-periods-heading">
        <h2 class="panel-title" id="now-periods-heading">Now Periods — <?= $pCount ?>-Period Daily Schedule &amp; Status</h2>
        <p class="panel-sub">
            Showing all <?= $pCount ?> periods (9:30 AM – 4:30 PM closing) for <strong><?= htmlspecialchars($nowCtx['nowDisplayDate'], ENT_QUOTES, 'UTF-8') ?></strong>
            <?= $nowCtx['isWeekend'] ? '(Weekend — showing Friday timetable)' : '' ?>.
        </p>

        <div class="periods-strip">
            <?php foreach ($nowCtx['nowPeriods'] as $np):
                $badgeClass = $np['att_status'] === 'P' ? 'badge-p' : ($np['att_status'] === 'L' ? 'badge-l' : ($np['att_status'] === 'A' ? 'badge-a' : 'badge-muted'));
                $badgeText = $np['att_status'] === 'P' ? 'Present' : ($np['att_status'] === 'L' ? 'Late' : ($np['att_status'] === 'A' ? 'Absent' : 'Pending'));
            ?>
                <article class="period-tile <?= $np['timing_state'] === 'Live Now' ? 'is-now' : '' ?>">
                    <div class="period-top">
                        <span><?= htmlspecialchars($np['short'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if ($np['timing_state'] === 'Live Now'): ?>
                            <span class="badge badge-info">LIVE NOW</span>
                        <?php else: ?>
                            <span class="period-time"><?= htmlspecialchars($np['timing_state'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="period-time"><?= htmlspecialchars($np['start'] . ' – ' . $np['end'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="period-sub"><?= htmlspecialchars($np['subject_name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div><span class="badge <?= $badgeClass ?>"><?= $badgeText ?></span></div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
}
function renderAttendanceDonutAndSlab(array $analytics): void
{
    $donutRadius = 64;
    $donutCirc = 2 * M_PI * $donutRadius;
    $overallPct = $analytics['overall_pct'];
    $donutDash = round(($overallPct / 100) * $donutCirc, 2);
    $attMarksInfo = $analytics['attendance_marks'];
    ?>
    <div class="grid-2">
        <section class="panel" aria-label="Attendance Graphical Summary">
            <h2 class="panel-title">Attendance Graphical Summary</h2>
            <p class="panel-sub">Overall attendance percentage &amp; 75% exam eligibility indicator.</p>
            <div class="chart-donut-wrap">
                <svg class="donut-svg" viewBox="0 0 160 160" role="img" aria-label="Overall attendance <?= number_format($overallPct, 1) ?> percent">
                    <circle cx="80" cy="80" r="<?= $donutRadius ?>" fill="none" stroke="#e6ece9" stroke-width="16"></circle>
                    <circle
                        cx="80"
                        cy="80"
                        r="<?= $donutRadius ?>"
                        fill="none"
                        stroke="<?= $overallPct >= 75 ? '#1a5c45' : '#dc2626' ?>"
                        stroke-width="16"
                        stroke-linecap="round"
                        stroke-dasharray="<?= $donutDash ?> <?= round($donutCirc, 2) ?>"
                        transform="rotate(-90 80 80)"></circle>
                    <text x="80" y="76" text-anchor="middle" font-size="26" font-weight="700" fill="#0f3d2e"><?= number_format($overallPct, 1) ?>%</text>
                    <text x="80" y="98" text-anchor="middle" font-size="11" font-weight="600" fill="#5c6b64">ATTENDANCE</text>
                </svg>
                <div style="display:flex; flex-direction:column; gap:8px; font-size:14px;">
                    <div><span class="badge badge-p">Present: <?= $analytics['present_count'] ?> periods</span></div>
                    <div><span class="badge badge-l">Late: <?= $analytics['late_count'] ?> periods</span></div>
                    <div><span class="badge badge-a">Absent: <?= $analytics['absent_count'] ?> periods</span></div>
                    <div style="margin-top:4px; color:var(--muted);">
                        Attendance Mark: <strong><?= $attMarksInfo['marks'] ?> / <?= $attMarksInfo['max'] ?></strong>
                    </div>
                </div>
            </div>
        </section>

        <section class="panel" aria-label="6-Period Attendance Mark Slab">
            <h2 class="panel-title">6-Period Attendance Mark Slab</h2>
            <p class="panel-sub">Internal attendance marks awarded out of 5 based on cumulative 6-period attendance.</p>
            <div class="table-wrapper" tabindex="0" role="region" aria-label="Attendance mark slab">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th scope="col">Attendance %</th>
                            <th scope="col">Internal Mark</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>90% and above</td><td><strong>5 / 5</strong></td><td><span class="badge badge-p">Eligible</span></td></tr>
                        <tr><td>85% – 89.9%</td><td><strong>4 / 5</strong></td><td><span class="badge badge-p">Eligible</span></td></tr>
                        <tr><td>80% – 84.9%</td><td><strong>3 / 5</strong></td><td><span class="badge badge-p">Eligible</span></td></tr>
                        <tr><td>75% – 79.9%</td><td><strong>2 / 5</strong></td><td><span class="badge badge-l">Minimum</span></td></tr>
                        <tr><td>Below 75%</td><td><strong>0 / 5</strong></td><td><span class="badge badge-a">Shortage</span></td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    <?php
}

function renderAttendanceGraphicalPanels(array $analytics, array $periodSlots): void
{
    $pCount = max(1, count($periodSlots));
    ?>
    <div class="grid-2">
        <section class="panel" aria-labelledby="subj-chart-heading">
            <h2 class="panel-title" id="subj-chart-heading">Subject-Wise Attendance (%)</h2>
            <p class="panel-sub">Vertical line indicates the mandatory 75% threshold.</p>
            <div class="bar-chart">
                <?php foreach ($analytics['subject_stats'] as $sub):
                    $barCls = $sub['pct'] >= 80 ? '' : ($sub['pct'] >= 75 ? 'warn' : 'low');
                ?>
                    <div class="bar-row">
                        <div class="bar-label" title="<?= htmlspecialchars($sub['name'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($sub['code'] . ' · ' . $sub['name'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div class="bar-track" role="img" aria-label="<?= htmlspecialchars($sub['name'], ENT_QUOTES, 'UTF-8') ?> <?= $sub['pct'] ?>%">
                            <div class="bar-fill <?= $barCls ?>" style="width:<?= min(100, $sub['pct']) ?>%;"></div>
                            <div class="bar-threshold" title="75% Threshold"></div>
                        </div>
                        <div class="bar-val"><?= number_format($sub['pct'], 1) ?>%</div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="panel" aria-labelledby="period-chart-heading">
            <h2 class="panel-title" id="period-chart-heading"><?= $pCount ?>-Period Attendance Chart (P1 – P<?= $pCount ?>)</h2>
            <p class="panel-sub">Compare attendance consistency across all <?= $pCount ?> daily periods.</p>
            <div class="period-vchart" role="img" aria-label="Period 1 to Period <?= $pCount ?> attendance chart">
                <?php for ($p = 1; $p <= $pCount; $p++):
                    $ps = $analytics['period_stats'][$p];
                ?>
                    <div class="vbar-col">
                        <div class="vbar-pct"><?= number_format($ps['pct'], 0) ?>%</div>
                        <div class="vbar-track">
                            <div class="vbar-fill <?= $ps['pct'] < 75 ? 'low' : '' ?>" style="height:<?= min(100, $ps['pct']) ?>%;"></div>
                        </div>
                        <div class="vbar-lbl">P<?= $p ?></div>
                    </div>
                <?php endfor; ?>
            </div>
        </section>
    </div>

    <section class="panel" aria-labelledby="period-table-heading">
        <h2 class="panel-title" id="period-table-heading">Period-Wise Attendance &amp; Marks Breakdown</h2>
        <div class="table-wrapper" tabindex="0" role="region" aria-label="Period wise attendance table">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th scope="col">Period</th>
                        <th scope="col">Time Slot</th>
                        <th scope="col">Present</th>
                        <th scope="col">Late</th>
                        <th scope="col">Absent</th>
                        <th scope="col">Total Classes</th>
                        <th scope="col">Attendance %</th>
                        <th scope="col">Period Mark Slab</th>
                    </tr>
                </thead>
                <tbody>
                    <?php for ($p = 1; $p <= $pCount; $p++):
                        $ps = $analytics['period_stats'][$p];
                        $slot = $periodSlots[$p];
                        $pm = calculateAttendanceMarks($ps['pct']);
                    ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($slot['label'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= htmlspecialchars($slot['start'] . ' – ' . $slot['end'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge badge-p"><?= $ps['present'] ?></span></td>
                            <td><span class="badge badge-l"><?= $ps['late'] ?></span></td>
                            <td><span class="badge badge-a"><?= $ps['absent'] ?></span></td>
                            <td><?= $ps['total'] ?></td>
                            <td><strong><?= number_format($ps['pct'], 1) ?>%</strong></td>
                            <td><?= $pm['marks'] ?> / <?= $pm['max'] ?></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
}
function renderAttendanceCalendarPanel(array $analytics, array $periodSlots, string $monthParam, string $latestRecordedDate, string $cspNonce, string $extraQuery = ''): void
{
    if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
        $monthParam = date('Y-m');
    }
    $monthStart = DateTimeImmutable::createFromFormat('Y-m-d', $monthParam . '-01') ?: new DateTimeImmutable('first day of this month');
    $prevMonth = $monthStart->modify('-1 month')->format('Y-m');
    $nextMonth = $monthStart->modify('+1 month')->format('Y-m');
    $daysInMonth = (int) $monthStart->format('t');
    $firstWeekday = (int) $monthStart->format('N');
    $qSuffix = $extraQuery !== '' ? '&amp;' . $extraQuery : '';
    ?>
    <div class="calendar-wrap">
        <section class="panel" aria-label="Monthly attendance calendar">
            <div class="cal-header">
                <h2 class="panel-title" style="margin:0;"><?= htmlspecialchars($monthStart->format('F Y'), ENT_QUOTES, 'UTF-8') ?></h2>
                <div style="display:flex; gap:8px;">
                    <a class="btn btn-secondary btn-sm" href="?tab=calendar&amp;month=<?= urlencode($prevMonth) . $qSuffix ?>">← Prev</a>
                    <a class="btn btn-secondary btn-sm" href="?tab=calendar&amp;month=<?= urlencode(date('Y-m')) . $qSuffix ?>">Today</a>
                    <a class="btn btn-secondary btn-sm" href="?tab=calendar&amp;month=<?= urlencode($nextMonth) . $qSuffix ?>">Next →</a>
                </div>
            </div>

            <div class="cal-grid" style="margin-bottom:8px;">
                <div class="cal-dow">Mon</div>
                <div class="cal-dow">Tue</div>
                <div class="cal-dow">Wed</div>
                <div class="cal-dow">Thu</div>
                <div class="cal-dow">Fri</div>
                <div class="cal-dow">Sat</div>
                <div class="cal-dow">Sun</div>

                <?php for ($blank = 1; $blank < $firstWeekday; $blank++): ?>
                    <div class="cal-cell is-empty" aria-hidden="true"></div>
                <?php endfor; ?>

                <?php for ($day = 1; $day <= $daysInMonth; $day++):
                    $dateKey = sprintf('%s-%02d', $monthStart->format('Y-m'), $day);
                    $dow = (int) (new DateTimeImmutable($dateKey))->format('N');
                    $dayData = $analytics['calendar_days'][$dateKey] ?? null;
                    $classes = ['cal-cell'];
                    if ($dow >= 6) $classes[] = 'is-weekend';
                    if ($dayData) $classes[] = 'has-data';
                    if ($dateKey === $latestRecordedDate) $classes[] = 'is-selected';
                ?>
                    <button
                        type="button"
                        class="<?= implode(' ', $classes) ?>"
                        data-cal-date="<?= htmlspecialchars($dateKey, ENT_QUOTES, 'UTF-8') ?>"
                        <?= $dayData ? '' : 'disabled' ?>>
                        <span class="cal-day-num"><?= $day ?></span>
                        <?php if ($dayData): ?>
                            <div class="cal-dots" aria-label="<?= $dayData['present_count'] ?> of <?= $dayData['total_count'] ?> periods attended">
                                <?php $pCalCount = max(1, count($periodSlots)); for ($p = 1; $p <= $pCalCount; $p++):
                                    $st = $dayData['periods'][$p]['status'] ?? '-';
                                ?>
                                    <span class="dot dot-<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>" title="P<?= $p ?>: <?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>"></span>
                                <?php endfor; ?>
                            </div>
                            <small style="font-size:11px; color:var(--muted);"><?= $dayData['present_count'] ?>/<?= $dayData['total_count'] ?></small>
                        <?php endif; ?>
                    </button>
                <?php endfor; ?>
            </div>

            <div style="display:flex; gap:14px; flex-wrap:wrap; font-size:12.5px; color:var(--muted); margin-top:12px;">
                <span><span class="dot dot-P" style="display:inline-block;"></span> Present (P)</span>
                <span><span class="dot dot-L" style="display:inline-block;"></span> Late (L)</span>
                <span><span class="dot dot-A" style="display:inline-block;"></span> Absent (A)</span>
            </div>
        </section>

        <aside class="panel" aria-live="polite">
            <h2 class="panel-title">Day <?= count($periodSlots) ?>-Period Breakdown</h2>
            <p class="panel-sub" id="cal-detail-date">Date: <?= htmlspecialchars($latestRecordedDate, ENT_QUOTES, 'UTF-8') ?></p>
            <div id="cal-detail-list" style="display:flex; flex-direction:column; gap:8px;">
                <?php
                $initPeriods = $analytics['calendar_days'][$latestRecordedDate]['periods'] ?? [];
                $pBreakCount = max(1, count($periodSlots));
                for ($p = 1; $p <= $pBreakCount; $p++):
                    $item = $initPeriods[$p] ?? ['subject_name' => 'No record', 'status' => '-'];
                    $st = $item['status'];
                    $bCls = $st === 'P' ? 'badge-p' : ($st === 'L' ? 'badge-l' : ($st === 'A' ? 'badge-a' : 'badge-muted'));
                    $bLbl = $st === 'P' ? 'Present' : ($st === 'L' ? 'Late' : ($st === 'A' ? 'Absent' : 'N/A'));
                ?>
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; padding:9px 12px; border:1px solid var(--line); border-radius:10px; background:var(--bg);">
                        <div>
                            <strong style="font-size:13px;">P<?= $p ?> (<?= htmlspecialchars($periodSlots[$p]['start'], ENT_QUOTES, 'UTF-8') ?>)</strong><br>
                            <small style="color:var(--muted);"><?= htmlspecialchars($item['subject_name'], ENT_QUOTES, 'UTF-8') ?></small>
                        </div>
                        <span class="badge <?= $bCls ?>"><?= $bLbl ?></span>
                    </div>
                <?php endfor; ?>
            </div>
        </aside>
    </div>

    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
        (function () {
            const calendarData = <?= json_encode((object) $analytics['calendar_days'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const slotStarts = <?= json_encode(array_map(static fn($s) => $s['start'], $periodSlots), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
            const periodCount = <?= max(1, count($periodSlots)) ?>;
            const dateLabel = document.getElementById('cal-detail-date');
            const listEl = document.getElementById('cal-detail-list');
            const buttons = document.querySelectorAll('[data-cal-date]');
            if (!dateLabel || !listEl) return;

            const badgeMap = {
                P: ['badge-p', 'Present'],
                L: ['badge-l', 'Late'],
                A: ['badge-a', 'Absent']
            };

            buttons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    const d = btn.getAttribute('data-cal-date');
                    const dayObj = calendarData[d];
                    if (!dayObj) return;

                    buttons.forEach((b) => b.classList.remove('is-selected'));
                    btn.classList.add('is-selected');
                    dateLabel.textContent = 'Date: ' + d + ' (' + dayObj.present_count + '/' + dayObj.total_count + ' periods)';

                    listEl.replaceChildren();
                    for (let p = 1; p <= periodCount; p++) {
                        const info = dayObj.periods[p] || { subject_name: 'General Period', status: '-' };
                        const [cls, lbl] = badgeMap[info.status] || ['badge-muted', 'N/A'];

                        const row = document.createElement('div');
                        row.style.cssText = 'display:flex; justify-content:space-between; align-items:center; gap:8px; padding:9px 12px; border:1px solid var(--line); border-radius:10px; background:var(--bg);';

                        const left = document.createElement('div');
                        const strong = document.createElement('strong');
                        strong.style.fontSize = '13px';
                        strong.textContent = 'P' + p + ' (' + (slotStarts[p] || '') + ')';
                        const br = document.createElement('br');
                        const small = document.createElement('small');
                        small.style.color = 'var(--muted)';
                        small.textContent = info.subject_name;
                        left.append(strong, br, small);

                        const badge = document.createElement('span');
                        badge.className = 'badge ' + cls;
                        badge.textContent = lbl;

                        row.append(left, badge);
                        listEl.appendChild(row);
                    }
                });
            });
        })();
    </script>
    <?php
}

function renderInternalsAndExamsPanels(array $student, array $analytics, array $academics): void
{
    $subjectsList = $academics['subjects'][$student['department']] ?? [];
    $stuInternals = $academics['internals'][$student['reg_no']] ?? [];
    $stuExams = $academics['exams'][$student['reg_no']] ?? [];
    ?>
    <section class="panel" aria-labelledby="internal-table-heading">
        <h2 class="panel-title" id="internal-table-heading">Internal Assessment Mark Sheet</h2>
        <p class="panel-sub">Total Internal = Test (/20) + Assignment (/10) + Schematic (/10) + Attendance Mark (/5) = out of 50.</p>
        <div class="table-wrapper" tabindex="0" role="region" aria-label="Internal assessment results">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Subject</th>
                        <th scope="col">Series 1 (/20)</th>
                        <th scope="col">Series 2 (/20)</th>
                        <th scope="col">Assignment (/10)</th>
                        <th scope="col">Attendance (/5)</th>
                        <th scope="col">Total (/50)</th>
                        <th scope="col">Eligibility</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjectsList as $sub):
                        $m = $stuInternals[$sub['code']] ?? ['series1' => 0, 'series2' => 0, 'assignment' => 0];
                        // Single source of truth: same calculation the faculty marks-entry screen uses.
                        $asmt = computeStudentSubjectAssessment($student, (string) $sub['code'], $academics, $analytics);
                        $subPct = (float) $asmt['attendance_pct'];
                        $total = (float) $asmt['internal'];
                    ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($sub['code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= htmlspecialchars($sub['name'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($m['series1'] ?? 0), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($m['series2'] ?? 0), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) ($m['assignment'] ?? 0), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) $asmt['attendance_mark'], ENT_QUOTES, 'UTF-8') ?> (<?= number_format($subPct, 0) ?>%)</td>
                            <td><strong><?= number_format($total, 1) ?> / 50</strong></td>
                            <td>
                                <span class="badge <?= $subPct >= 75 ? 'badge-p' : 'badge-a' ?>">
                                    <?= $subPct >= 75 ? 'Eligible' : 'Att. Shortage' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel" aria-labelledby="exams-heading">
        <h2 class="panel-title" id="exams-heading">Exam Schedule &amp; Published Results</h2>
        <div class="table-wrapper" tabindex="0" role="region" aria-label="Exam timetable and results">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Subject</th>
                        <th scope="col">Exam Date</th>
                        <th scope="col">Session</th>
                        <th scope="col">Result / Grade</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($stuExams)): ?>
                        <tr>
                            <td colspan="6" style="color:var(--muted);">No exam schedules or published results recorded yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($stuExams as $ex): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($ex['code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td><?= htmlspecialchars($ex['subject'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($ex['exam_date'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($ex['session'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($ex['previous_sem_grade'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <span class="badge <?= $ex['status'] === 'Passed' ? 'badge-p' : 'badge-info' ?>">
                                        <?= htmlspecialchars($ex['status'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
}

/**
 * Shared Department + Register No. / Staff ID Autofill + Priority-Scoped Password Reset Panel.
 * Used across Admin Portal (Students & Teachers) and Faculty Portal (HOD, Sub HOD, Class Tutor).
 */
function renderPasswordResetAutofillPanel(array $cfg): void
{
    $idPrefix = (string) ($cfg['id_prefix'] ?? 'pw-rst');
    $heading = (string) ($cfg['heading'] ?? 'Reset Password');
    $formActionUrl = (string) ($cfg['form_action_url'] ?? '?tab=profile');
    $actionName = (string) ($cfg['action_name'] ?? 'reset_student_password');
    $targetType = (string) ($cfg['target_type'] ?? 'student'); // 'student' | 'teacher'
    $fieldName = (string) ($cfg['field_name'] ?? ($targetType === 'teacher' ? 'staff_id' : 'reg_no'));
    $csrf = (string) ($cfg['csrf'] ?? '');
    $submitLabel = (string) ($cfg['submit_label'] ?? 'Reset Password');
    $scopeSummary = (string) ($cfg['scope_summary'] ?? '');
    $actorPriority = (int) ($cfg['actor_priority'] ?? 0);
    $departments = $cfg['departments'] ?? []; // ['BM' => 'Biomedical Engineering', ...]
    $allowAllDepts = !empty($cfg['allow_all_depts']);
    $selectedDept = (string) ($cfg['selected_dept'] ?? '');
    $candidates = $cfg['candidates'] ?? [];
    $showPriorityFilter = ($targetType === 'teacher');
    $maxPriority = (int) ($cfg['max_priority'] ?? 4);
    $showSemesterFilter = ($targetType === 'student');
    $embedded = !empty($cfg['embedded']);
    $wrapTag = $embedded ? 'div' : 'section';
    $wrapClass = $embedded ? 'pw-reset-widget' : 'panel pw-reset-widget';

    $idLabel = $targetType === 'teacher' ? 'Staff ID (Autofill or Select)' : 'Register Number (Autofill or Select)';
    $idPlaceholder = $targetType === 'teacher' ? 'Type e.g. CT02 or select below...' : 'Type e.g. 240113... or select below...';
    $selectLabel = $targetType === 'teacher' ? 'Faculty Directory (Filtered by Dept & Priority)' : 'Students Directory (Filtered by Dept & Semester)';
    $fallbackSelectName = $fieldName . '_select';

    $semOptions = [];
    $priorityTiersPresent = [];
    foreach ($candidates as $c) {
        if ($showSemesterFilter && (int) ($c['sem'] ?? 0) > 0) {
            $semOptions[(int) $c['sem']] = true;
        }
        if ($showPriorityFilter && (int) ($c['priority'] ?? 0) > 0) {
            $priorityTiersPresent[(int) $c['priority']] = true;
        }
    }
    ksort($semOptions);
    krsort($priorityTiersPresent);

    $headingId = $idPrefix . '-heading';
    $deptSelectId = $idPrefix . '-dept';
    $subSelectId = $idPrefix . '-subfilter';
    $idInputId = $idPrefix . '-id';
    $datalistId = $idPrefix . '-datalist';
    $syncSelectId = $idPrefix . '-select';
    $masterSelectId = $idPrefix . '-master';
    $pwInputId = $idPrefix . '-pw';
    $pwErrId = $idPrefix . '-pw-err';
    ?>
    <<?= $wrapTag ?> class="<?= $wrapClass ?>" data-pw-reset-widget data-target-type="<?= htmlspecialchars($targetType, ENT_QUOTES, 'UTF-8') ?>" aria-labelledby="<?= htmlspecialchars($headingId, ENT_QUOTES, 'UTF-8') ?>">
        <div class="pw-widget-head">
            <div>
                <h2 class="panel-title" id="<?= htmlspecialchars($headingId, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h2>
                <?php if ($scopeSummary !== ''): ?>
                    <p class="pw-scope-banner">
                        <span class="badge badge-info">Priority <?= $actorPriority ?></span>
                        <span><?= htmlspecialchars($scopeSummary, ENT_QUOTES, 'UTF-8') ?></span>
                    </p>
                <?php endif; ?>
            </div>
            <span class="badge badge-muted" data-pw-count-badge><?= count($candidates) ?> allowed</span>
        </div>

        <?php if (empty($candidates)): ?>
            <p class="hint" style="margin-top:8px;">No target accounts fall inside your current role priority or department/class assignment.</p>
        <?php else: ?>
            <form method="POST" action="<?= htmlspecialchars($formActionUrl, ENT_QUOTES, 'UTF-8') ?>" aria-labelledby="<?= htmlspecialchars($headingId, ENT_QUOTES, 'UTF-8') ?>" data-pw-reset-form>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="<?= htmlspecialchars($actionName, ENT_QUOTES, 'UTF-8') ?>">

                <div class="form-grid-inline">
                    <div class="field">
                        <label for="<?= htmlspecialchars($deptSelectId, ENT_QUOTES, 'UTF-8') ?>">1. Department</label>
                        <select id="<?= htmlspecialchars($deptSelectId, ENT_QUOTES, 'UTF-8') ?>" name="reset_dept" data-pw-dept-select>
                            <?php if ($allowAllDepts): ?>
                                <option value="">All 5 Departments (BM, CT, CG, EL, EE<?= $targetType === 'teacher' ? ' + Staff' : '' ?>)</option>
                            <?php endif; ?>
                            <?php foreach ($departments as $dCode => $dLabel): ?>
                                <option value="<?= htmlspecialchars((string) $dCode, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedDept === (string) $dCode ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $dCode . ' — ' . (string) $dLabel, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <?php if ($showPriorityFilter): ?>
                        <div class="field">
                            <label for="<?= htmlspecialchars($subSelectId, ENT_QUOTES, 'UTF-8') ?>">2. Filter by User Priority</label>
                            <select id="<?= htmlspecialchars($subSelectId, ENT_QUOTES, 'UTF-8') ?>" name="reset_priority" data-pw-subfilter-select>
                                <option value="">All Allowed Priorities (Highest First)</option>
                                <?php if ($maxPriority >= 4 && isset($priorityTiersPresent[4])): ?>
                                    <option value="4">Priority 4 — HOD (Dept Head)</option>
                                <?php endif; ?>
                                <?php if ($maxPriority >= 3 && isset($priorityTiersPresent[3])): ?>
                                    <option value="3">Priority 3 — Sub HOD</option>
                                <?php endif; ?>
                                <?php if ($maxPriority >= 2 && isset($priorityTiersPresent[2])): ?>
                                    <option value="2">Priority 2 — Class Tutor</option>
                                <?php endif; ?>
                                <?php if ($maxPriority >= 1 && isset($priorityTiersPresent[1])): ?>
                                    <option value="1">Priority 1 — Teacher / Lab Assistant</option>
                                <?php endif; ?>
                            </select>
                        </div>
                    <?php elseif ($showSemesterFilter): ?>
                        <div class="field">
                            <label for="<?= htmlspecialchars($subSelectId, ENT_QUOTES, 'UTF-8') ?>">2. Semester Filter</label>
                            <select id="<?= htmlspecialchars($subSelectId, ENT_QUOTES, 'UTF-8') ?>" name="reset_sem" data-pw-subfilter-select>
                                <option value="">All Semesters</option>
                                <?php foreach ([2, 4, 6, 1, 3, 5] as $s): if (!isset($semOptions[$s])) continue; ?>
                                    <option value="<?= $s ?>"><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="<?= htmlspecialchars($idInputId, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($idLabel, ENT_QUOTES, 'UTF-8') ?> <span aria-hidden="true">*</span></label>
                    <span class="hint" id="<?= htmlspecialchars($idInputId, ENT_QUOTES, 'UTF-8') ?>-hint">
                        Type a <?= $targetType === 'teacher' ? 'Staff ID (e.g. CT02)' : 'Register Number (e.g. 2401130101)' ?> or name keyword for instant autofill, or pick from the filtered list below.
                    </span>
                    <input
                        type="text"
                        id="<?= htmlspecialchars($idInputId, ENT_QUOTES, 'UTF-8') ?>"
                        name="<?= htmlspecialchars($fieldName, ENT_QUOTES, 'UTF-8') ?>"
                        list="<?= htmlspecialchars($datalistId, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="<?= htmlspecialchars($idPlaceholder, ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="off"
                        autocorrect="off"
                        autocapitalize="characters"
                        spellcheck="false"
                        enterkeyhint="next"
                        aria-describedby="<?= htmlspecialchars($idInputId, ENT_QUOTES, 'UTF-8') ?>-hint"
                        data-pw-id-input
                        required>
                    <datalist id="<?= htmlspecialchars($datalistId, ENT_QUOTES, 'UTF-8') ?>" data-pw-datalist></datalist>
                </div>

                <div class="field">
                    <label for="<?= htmlspecialchars($syncSelectId, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($selectLabel, ENT_QUOTES, 'UTF-8') ?></label>
                    <select id="<?= htmlspecialchars($syncSelectId, ENT_QUOTES, 'UTF-8') ?>" name="<?= htmlspecialchars($fallbackSelectName, ENT_QUOTES, 'UTF-8') ?>" data-pw-sync-select>
                        <option value="">-- Choose <?= $targetType === 'teacher' ? 'Faculty' : 'Student' ?> (or type ID above) --</option>
                    </select>
                </div>

                <!-- Hidden master option bank used cleanly by JS to keep both <datalist> and visible <select> synchronized -->
                <select id="<?= htmlspecialchars($masterSelectId, ENT_QUOTES, 'UTF-8') ?>" class="visually-hidden" aria-hidden="true" tabindex="-1" data-pw-master-select>
                    <?php foreach ($candidates as $cand):
                        $cId = (string) ($cand['id'] ?? '');
                        $cName = (string) ($cand['name'] ?? '');
                        $cDept = (string) ($cand['dept'] ?? '');
                        $cSub = $showPriorityFilter ? (string) ($cand['priority'] ?? 1) : (string) ($cand['sem'] ?? '');
                        $cMeta = (string) ($cand['meta'] ?? '');
                    ?>
                        <option
                            value="<?= htmlspecialchars($cId, ENT_QUOTES, 'UTF-8') ?>"
                            data-dept="<?= htmlspecialchars($cDept, ENT_QUOTES, 'UTF-8') ?>"
                            data-sub="<?= htmlspecialchars($cSub, ENT_QUOTES, 'UTF-8') ?>"
                            data-name="<?= htmlspecialchars($cName, ENT_QUOTES, 'UTF-8') ?>"
                            data-meta="<?= htmlspecialchars($cMeta, ENT_QUOTES, 'UTF-8') ?>"
                            data-role="<?= htmlspecialchars((string) ($cand['role'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                            data-priority="<?= (int) ($cand['priority'] ?? 0) ?>">
                            <?= htmlspecialchars("{$cId} — {$cName} ({$cMeta})", ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <div class="pw-match-card is-empty" role="status" aria-live="polite" data-pw-preview>
                    No account selected yet — choose a department and enter or pick an ID above.
                </div>

                <div class="field">
                    <label for="<?= htmlspecialchars($pwInputId, ENT_QUOTES, 'UTF-8') ?>">New Password (min 8 characters) <span aria-hidden="true">*</span></label>
                    <span class="hint" id="<?= htmlspecialchars($pwInputId, ENT_QUOTES, 'UTF-8') ?>-hint">At least 8 characters. Update syncs immediately to JSON store and MySQL database.</span>
                    <div class="input-wrap">
                        <input
                            type="password"
                            id="<?= htmlspecialchars($pwInputId, ENT_QUOTES, 'UTF-8') ?>"
                            name="new_password"
                            minlength="8"
                            autocomplete="new-password"
                            enterkeyhint="done"
                            aria-describedby="<?= htmlspecialchars($pwInputId, ENT_QUOTES, 'UTF-8') ?>-hint"
                            data-error="<?= htmlspecialchars($pwErrId, ENT_QUOTES, 'UTF-8') ?>"
                            required>
                        <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Show password">Show</button>
                    </div>
                    <div id="<?= htmlspecialchars($pwErrId, ENT_QUOTES, 'UTF-8') ?>" class="error-msg">
                        <span role="img" aria-label="Error">❌</span> Please enter a password with at least 8 characters.
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><?= htmlspecialchars($submitLabel, ENT_QUOTES, 'UTF-8') ?></button>
            </form>
        <?php endif; ?>
    </<?= $wrapTag ?>>
    <?php
}

/**
 * Shared self-service "Change My Password" form for Students and Faculty.
 */
function renderSelfChangePasswordPanel(array $cfg): void
{
    $idPrefix = (string) ($cfg['id_prefix'] ?? 'self-pw');
    $heading = (string) ($cfg['heading'] ?? 'Change My Password');
    $formActionUrl = (string) ($cfg['form_action_url'] ?? '?tab=profile');
    $actionName = (string) ($cfg['action_name'] ?? 'change_own_password');
    $csrf = (string) ($cfg['csrf'] ?? '');
    $minLen = max(8, (int) ($cfg['min_length'] ?? 8));
    ?>
    <section class="panel" aria-labelledby="<?= htmlspecialchars($idPrefix, ENT_QUOTES, 'UTF-8') ?>-heading">
        <h2 class="panel-title" id="<?= htmlspecialchars($idPrefix, ENT_QUOTES, 'UTF-8') ?>-heading"><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="panel-sub" style="margin-bottom:14px;">Update your personal login password (requires your current password, minimum <?= $minLen ?> characters).</p>
        <form method="POST" action="<?= htmlspecialchars($formActionUrl, ENT_QUOTES, 'UTF-8') ?>" aria-labelledby="<?= htmlspecialchars($idPrefix, ENT_QUOTES, 'UTF-8') ?>-heading">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="<?= htmlspecialchars($actionName, ENT_QUOTES, 'UTF-8') ?>">

            <div class="field">
                <label for="<?= htmlspecialchars($idPrefix, ENT_QUOTES, 'UTF-8') ?>-cur">Current Password <span aria-hidden="true">*</span></label>
                <div class="input-wrap">
                    <input type="password" id="<?= htmlspecialchars($idPrefix, ENT_QUOTES, 'UTF-8') ?>-cur" name="current_password" autocomplete="current-password" enterkeyhint="next" required>
                    <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Show password">Show</button>
                </div>
            </div>

            <div class="form-grid-inline">
                <div class="field">
                    <label for="<?= htmlspecialchars($idPrefix, ENT_QUOTES, 'UTF-8') ?>-new">New Password (min <?= $minLen ?> chars) <span aria-hidden="true">*</span></label>
                    <div class="input-wrap">
                        <input type="password" id="<?= htmlspecialchars($idPrefix, ENT_QUOTES, 'UTF-8') ?>-new" name="new_password" minlength="<?= $minLen ?>" autocomplete="new-password" enterkeyhint="next" required>
                        <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Show password">Show</button>
                    </div>
                </div>
                <div class="field">
                    <label for="<?= htmlspecialchars($idPrefix, ENT_QUOTES, 'UTF-8') ?>-conf">Confirm New Password <span aria-hidden="true">*</span></label>
                    <div class="input-wrap">
                        <input type="password" id="<?= htmlspecialchars($idPrefix, ENT_QUOTES, 'UTF-8') ?>-conf" name="confirm_password" minlength="<?= $minLen ?>" autocomplete="new-password" enterkeyhint="done" required>
                        <button type="button" class="pw-toggle" data-pw-toggle aria-pressed="false" aria-label="Show password">Show</button>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Update My Password</button>
        </form>
    </section>
    <?php
}
