<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';

ensureSeedData();
$auth = requireAuth('student', '../login/student-login.php');
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$validTabs = ['overview', 'attendance', 'calendar', 'internals', 'surveys'];
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $validTabs, true)) {
    $tab = 'overview';
}

$users = storeRead('users', ['students' => []]);
$student = null;
foreach ($users['students'] ?? [] as $stu) {
    if ($stu['reg_no'] === $auth['identifier']) {
        $student = $stu;
        break;
    }
}

if (!$student) {
    destroyAuthSession();
    header('Location: ../login/student-login.php');
    exit;
}

$flashSuccess = '';
$flashError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Security token invalid. Please refresh and submit again.';
    } elseif (($_POST['action'] ?? '') === 'submit_survey') {
        $tab = 'surveys';
        $surveyId = trim((string) ($_POST['survey_id'] ?? ''));
        $rating = (int) ($_POST['rating'] ?? 0);
        $comment = trim((string) ($_POST['comment'] ?? ''));

        if ($surveyId === '' || $rating < 1 || $rating > 5) {
            $flashError = 'Please choose a rating between 1 and 5.';
        } elseif (strlen($comment) > 600) {
            $flashError = 'Feedback comment must be 600 characters or fewer.';
        } else {
            $alreadySubmitted = false;
            storeUpdate('surveys', static function (array $sData) use ($surveyId, $student, $rating, $comment, &$alreadySubmitted): array {
                foreach ($sData['responses'] ?? [] as $resp) {
                    if ($resp['survey_id'] === $surveyId && $resp['reg_no'] === $student['reg_no']) {
                        $alreadySubmitted = true;
                        return $sData;
                    }
                }
                $sData['responses'][] = [
                    'survey_id' => $surveyId,
                    'reg_no' => $student['reg_no'],
                    'rating' => $rating,
                    'comment' => $comment,
                    'submitted_at' => date('c'),
                ];
                return $sData;
            });

            if ($alreadySubmitted) {
                $flashError = 'You have already submitted a response for this survey.';
            } else {
                recordSecurityEvent('SURVEY_SUBMITTED', $student['reg_no'], "Submitted response for survey {$surveyId}.");
                $flashSuccess = 'Thank you! Your survey response has been recorded.';
            }
        }
    }
}

$academics = storeRead('academics', []);
$surveyData = storeRead('surveys', ['surveys' => [], 'responses' => []]);
$analytics = buildStudentAttendanceAnalytics($student, $academics);
$periodSlots = getPeriodSlots();
$depts = getDepartmentNames();
$deptName = $depts[$student['department']] ?? $student['department'];
$csrf = getCsrfToken();

// Determine "Now Periods" (today's 7-period timetable & live period highlight)
$nowTime = date('H:i');
$todayStr = date('Y-m-d');
$todayDow = (int) date('N'); // 1=Mon..7=Sun
$isWeekend = ($todayDow > 5);
$activeDow = $isWeekend ? 5 : $todayDow;
$timetable = $academics['timetables'][$student['department']][(string) $activeDow] ?? [];
$subjectsList = $academics['subjects'][$student['department']] ?? [];
$subjectMap = [];
foreach ($subjectsList as $sub) {
    $subjectMap[$sub['code']] = $sub;
}

// Use today's marked attendance if available, otherwise latest recorded day for reference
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

// Calendar month setup
$monthParam = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
    $monthParam = date('Y-m');
}
$monthStart = DateTimeImmutable::createFromFormat('Y-m-d', $monthParam . '-01') ?: new DateTimeImmutable('first day of this month');
$prevMonth = $monthStart->modify('-1 month')->format('Y-m');
$nextMonth = $monthStart->modify('+1 month')->format('Y-m');
$daysInMonth = (int) $monthStart->format('t');
$firstWeekday = (int) $monthStart->format('N'); // 1=Mon .. 7=Sun

// Internal marks & exams
$stuInternals = $academics['internals'][$student['reg_no']] ?? [];
$stuExams = $academics['exams'][$student['reg_no']] ?? [];
$attMarksInfo = $analytics['attendance_marks'];

// Donut SVG math (r=64, circumference = 2 * pi * 64 = 402.12)
$donutRadius = 64;
$donutCirc = 2 * M_PI * $donutRadius;
$overallPct = $analytics['overall_pct'];
$donutDash = round(($overallPct / 100) * $donutCirc, 2);

// Survey status lookup for current student
$mySurveyResponses = [];
foreach ($surveyData['responses'] ?? [] as $r) {
    if ($r['reg_no'] === $student['reg_no']) {
        $mySurveyResponses[$r['survey_id']] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Portal | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
</head>

<body>
    <header class="portal-topbar">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo">
            <div>
                <strong>MPTC Student Portal</strong>
                <small><?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($student['semester'], ENT_QUOTES, 'UTF-8') ?></small>
            </div>
        </a>
        <div class="portal-userbar">
            <span class="user-chip">🎓 <?= htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($student['reg_no'], ENT_QUOTES, 'UTF-8') ?>)</span>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <nav class="portal-tabs" aria-label="Student portal sections">
        <div class="portal-tabs-inner">
            <a class="tab-link" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>🏠 Overview &amp; Now Periods</a>
            <a class="tab-link" href="?tab=attendance" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>📊 Graphical &amp; 7-Period Attendance</a>
            <a class="tab-link" href="?tab=calendar" <?= $tab === 'calendar' ? 'aria-current="page"' : '' ?>>📅 Attendance Calendar</a>
            <a class="tab-link" href="?tab=internals" <?= $tab === 'internals' ? 'aria-current="page"' : '' ?>>📝 Internal Results &amp; Exams</a>
            <a class="tab-link" href="?tab=surveys" <?= $tab === 'surveys' ? 'aria-current="page"' : '' ?>>📋 Surveys</a>
        </div>
    </nav>

    <main class="portal-main">
        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success" role="status"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error" role="alert"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($tab === 'overview'): ?>
            <h1 class="section-heading">Welcome, <?= htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="section-sub">
                Register No: <strong><?= htmlspecialchars($student['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong> •
                <?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($student['semester'], ENT_QUOTES, 'UTF-8') ?>
            </p>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Overall Attendance</div>
                    <div class="kpi-val"><?= number_format($overallPct, 1) ?>%</div>
                    <div class="kpi-note"><?= $analytics['present_count'] + $analytics['late_count'] ?> of <?= $analytics['total_classes'] ?> periods attended</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Attendance Mark (7-Period)</div>
                    <div class="kpi-val"><?= $attMarksInfo['marks'] ?> / <?= $attMarksInfo['max'] ?></div>
                    <div class="kpi-note"><?= htmlspecialchars($attMarksInfo['label'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Now Period Status</div>
                    <div class="kpi-val"><?= $currentLivePeriod !== null ? 'P' . $currentLivePeriod : ($isWeekend ? 'Weekend' : 'After Hrs') ?></div>
                    <div class="kpi-note">IST Time: <?= htmlspecialchars($nowTime, ENT_QUOTES, 'UTF-8') ?> (7-Period Schedule)</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Pending Surveys</div>
                    <?php
                    $pendingSurveys = 0;
                    foreach ($surveyData['surveys'] ?? [] as $srv) {
                        if (!empty($srv['active']) && !isset($mySurveyResponses[$srv['id']])) {
                            $pendingSurveys++;
                        }
                    }
                    ?>
                    <div class="kpi-val"><?= $pendingSurveys ?></div>
                    <div class="kpi-note"><a href="?tab=surveys" style="color:var(--accent-dark); font-weight:600;">Open Surveys →</a></div>
                </div>
            </div>

            <section class="panel" aria-labelledby="now-periods-heading">
                <h2 class="panel-title" id="now-periods-heading">Now Periods — 7-Period Daily Schedule &amp; Status</h2>
                <p class="panel-sub">
                    Showing all 7 periods for <strong><?= htmlspecialchars($nowDisplayDate, ENT_QUOTES, 'UTF-8') ?></strong>
                    <?= $isWeekend ? '(Weekend — showing Friday timetable)' : '' ?>.
                </p>

                <div class="periods-strip">
                    <?php foreach ($nowPeriods as $np):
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

                <section class="panel" aria-label="Quick Links">
                    <h2 class="panel-title">7-Period Attendance Mark Slab</h2>
                    <p class="panel-sub">Internal attendance marks awarded out of 5 based on cumulative 7-period attendance.</p>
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

        <?php elseif ($tab === 'attendance'): ?>
            <h1 class="section-heading">Graphical &amp; 7-Period Attendance</h1>
            <p class="section-sub">Visual breakdown by Subject (with 75% eligibility line) and by Period (Period 1 to Period 7).</p>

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
                    <h2 class="panel-title" id="period-chart-heading">7-Period Attendance Chart (P1 – P7)</h2>
                    <p class="panel-sub">Compare attendance consistency across all 7 daily periods.</p>
                    <div class="period-vchart" role="img" aria-label="Period 1 to Period 7 attendance chart">
                        <?php for ($p = 1; $p <= 7; $p++):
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
                            <?php for ($p = 1; $p <= 7; $p++):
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

        <?php elseif ($tab === 'calendar'): ?>
            <h1 class="section-heading">7-Period Attendance Calendar</h1>
            <p class="section-sub">Click any highlighted working date to inspect all 7 periods (P1–P7) for that day.</p>

            <div class="calendar-wrap">
                <section class="panel" aria-label="Monthly attendance calendar">
                    <div class="cal-header">
                        <h2 class="panel-title" style="margin:0;"><?= htmlspecialchars($monthStart->format('F Y'), ENT_QUOTES, 'UTF-8') ?></h2>
                        <div style="display:flex; gap:8px;">
                            <a class="btn btn-secondary btn-sm" href="?tab=calendar&amp;month=<?= urlencode($prevMonth) ?>">← Prev</a>
                            <a class="btn btn-secondary btn-sm" href="?tab=calendar&amp;month=<?= urlencode(date('Y-m')) ?>">Today</a>
                            <a class="btn btn-secondary btn-sm" href="?tab=calendar&amp;month=<?= urlencode($nextMonth) ?>">Next →</a>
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
                                        <?php for ($p = 1; $p <= 7; $p++):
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
                    <h2 class="panel-title">Day 7-Period Breakdown</h2>
                    <p class="panel-sub" id="cal-detail-date">Date: <?= htmlspecialchars($latestRecordedDate, ENT_QUOTES, 'UTF-8') ?></p>
                    <div id="cal-detail-list" style="display:flex; flex-direction:column; gap:8px;">
                        <?php
                        $initPeriods = $analytics['calendar_days'][$latestRecordedDate]['periods'] ?? [];
                        for ($p = 1; $p <= 7; $p++):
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
                            for (let p = 1; p <= 7; p++) {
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

        <?php elseif ($tab === 'internals'): ?>
            <h1 class="section-heading">Full Internal Results &amp; Exam Schedule</h1>
            <p class="section-sub">Subject-wise Series 1, Series 2, Assignment, 7-Period Attendance Marks, and Exam Timetable/Results.</p>

            <section class="panel" aria-labelledby="internal-table-heading">
                <h2 class="panel-title" id="internal-table-heading">Internal Assessment Mark Sheet</h2>
                <p class="panel-sub">Total Internal = Series 1 (/20) + Series 2 (/20) + Assignment (/10) + Attendance Mark (/5) = out of 55.</p>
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
                                <th scope="col">Total (/55)</th>
                                <th scope="col">Eligibility</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjectsList as $sub):
                                $m = $stuInternals[$sub['code']] ?? ['series1' => 0, 'series2' => 0, 'assignment' => 0];
                                $subPct = 0.0;
                                foreach ($analytics['subject_stats'] as $ss) {
                                    if ($ss['code'] === $sub['code']) {
                                        $subPct = $ss['pct'];
                                        break;
                                    }
                                }
                                $subAttMark = calculateAttendanceMarks($subPct);
                                $total = (int) $m['series1'] + (int) $m['series2'] + (int) $m['assignment'] + $subAttMark['marks'];
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($sub['code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($sub['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= (int) $m['series1'] ?></td>
                                    <td><?= (int) $m['series2'] ?></td>
                                    <td><?= (int) $m['assignment'] ?></td>
                                    <td><?= $subAttMark['marks'] ?> (<?= number_format($subPct, 0) ?>%)</td>
                                    <td><strong><?= $total ?> / 55</strong></td>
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

        <?php elseif ($tab === 'surveys'): ?>
            <h1 class="section-heading">Campus &amp; Course Surveys</h1>
            <p class="section-sub">Submit feedback on academics, laboratories, and campus facilities.</p>

            <?php
            $activeSurveys = array_values(array_filter($surveyData['surveys'] ?? [], static fn($s) => !empty($s['active'])));
            ?>
            <?php if (empty($activeSurveys)): ?>
                <div class="panel">
                    <p style="color:var(--muted);">There are no active surveys at this time.</p>
                </div>
            <?php else: ?>
                <div class="grid-2">
                    <?php foreach ($activeSurveys as $srv):
                        $submitted = $mySurveyResponses[$srv['id']] ?? null;
                    ?>
                        <article class="panel">
                            <h2 class="panel-title"><?= htmlspecialchars($srv['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                            <p class="panel-sub"><?= htmlspecialchars($srv['description'], ENT_QUOTES, 'UTF-8') ?></p>

                            <?php if ($submitted): ?>
                                <div class="alert alert-success" role="status">
                                    <strong>Submitted:</strong> Rating <?= (int) $submitted['rating'] ?>/5
                                    <?php if (!empty($submitted['comment'])): ?>
                                        — "<?= htmlspecialchars($submitted['comment'], ENT_QUOTES, 'UTF-8') ?>"
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <form method="POST" action="?tab=surveys">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="submit_survey">
                                    <input type="hidden" name="survey_id" value="<?= htmlspecialchars($srv['id'], ENT_QUOTES, 'UTF-8') ?>">

                                    <div class="field">
                                        <label for="rating-<?= htmlspecialchars($srv['id'], ENT_QUOTES, 'UTF-8') ?>">Rating (1 = Needs Improvement, 5 = Excellent)</label>
                                        <select id="rating-<?= htmlspecialchars($srv['id'], ENT_QUOTES, 'UTF-8') ?>" name="rating" required>
                                            <option value="">-- Choose Rating --</option>
                                            <option value="5">5 — Excellent</option>
                                            <option value="4">4 — Very Good</option>
                                            <option value="3">3 — Good</option>
                                            <option value="2">2 — Fair</option>
                                            <option value="1">1 — Needs Improvement</option>
                                        </select>
                                    </div>

                                    <div class="field">
                                        <label for="comment-<?= htmlspecialchars($srv['id'], ENT_QUOTES, 'UTF-8') ?>">Suggestions / Comments (Optional)</label>
                                        <textarea id="comment-<?= htmlspecialchars($srv['id'], ENT_QUOTES, 'UTF-8') ?>" name="comment" rows="3" maxlength="600"></textarea>
                                    </div>

                                    <button type="submit" class="btn btn-primary">Submit Survey</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>

</html>
