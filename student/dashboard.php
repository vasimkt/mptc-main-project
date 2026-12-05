<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';

ensureSeedData();
$auth = requireAuth('student', '../login/student-login.php');
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$users = storeRead('users', ['students' => [], 'teachers' => [], 'parents' => [], 'admins' => []]);
$student = null;
foreach ($users['students'] ?? [] as $stu) {
    if (strcasecmp((string) ($stu['reg_no'] ?? ''), (string) $auth['identifier']) === 0) {
        $student = $stu;
        break;
    }
}

if (!$student) {
    destroyAuthSession();
    header('Location: ../login/student-login.php');
    exit;
}

$regNo = (string) ($student['reg_no'] ?? '');
$stuName = (string) ($student['name'] ?? 'Student');
$deptCode = normalizeDeptCode((string) ($student['department'] ?? 'CT'));
$academics = storeRead('academics', []);
$depts = getDepartmentNames($academics);
$deptName = $depts[$deptCode] ?? $deptCode;
$semLabel = trim((string) ($student['semester'] ?? 'Semester 4'));
$semNum = parseSemesterNumber($semLabel) ?: 4;
$batchCode = strtoupper(trim((string) ($student['batch'] ?? 'B1'))) ?: 'B1';
$classId = makeClassId($deptCode, $semNum);

$allTeachers = $users['teachers'] ?? [];
$tutorStaffId = getClassTutorStaffId($deptCode, $semNum, $academics, $allTeachers);
$tutorName = 'Assigned by Dept';
foreach ($allTeachers as $t) {
    if ($tutorStaffId !== '' && strcasecmp((string) ($t['staff_id'] ?? ''), $tutorStaffId) === 0) {
        $tutorName = (string) ($t['full_name'] ?? $t['name'] ?? $tutorStaffId);
        break;
    }
}

$periodSlots = getPeriodSlots();
$commsData = storeRead('communications', ['notes' => [], 'requests' => []]);
$classSubjects = getSubjectsForClass($deptCode, $semNum, $academics);
if (empty($classSubjects)) {
    $classSubjects = array_slice($academics['subjects'][$deptCode] ?? [], 0, 8);
}

function buildStudentClassTimetable(string $deptCode, int $semNum, array $subjects, array $periodSlots): array
{
    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    $pool = !empty($subjects) ? array_values($subjects) : [['code' => 'GEN101', 'name' => 'Core Lecture', 'type' => 'Theory']];
    $schedule = [];
    $idx = 0;
    foreach ($days as $dIdx => $dayName) {
        $schedule[$dayName] = [];
        for ($p = 1; $p <= 7; $p++) {
            $sub = $pool[($idx + $dIdx) % count($pool)];
            $idx++;
            $type = (string) ($sub['type'] ?? 'Theory');
            $room = in_array($type, ['Lab', 'Practical'], true)
                ? ($deptCode . ' Lab ' . ((($p + $dIdx) % 3) + 1))
                : ($deptCode . ' Room ' . ((($semNum + $dIdx) % 4) + 101));
            $schedule[$dayName][$p] = [
                'period' => $p,
                'time' => (string) ($periodSlots[$p]['start'] ?? ''),
                'code' => (string) ($sub['code'] ?? 'SUB'),
                'subject' => (string) ($sub['name'] ?? 'Subject'),
                'type' => $type,
                'room' => $room,
            ];
        }
    }
    return $schedule;
}

function getStudentOngoingPeriod(array $periodSlots): ?int
{
    $dayOfWeek = (int) date('N');
    if ($dayOfWeek >= 6) {
        return null;
    }
    $nowMin = ((int) date('H') * 60) + (int) date('i');
    $starts = [];
    for ($p = 1; $p <= 7; $p++) {
        if (preg_match('/^(\d{1,2}):(\d{2})/', (string) ($periodSlots[$p]['start'] ?? ''), $m)) {
            $starts[$p] = ((int) $m[1] * 60) + (int) $m[2];
        }
    }
    $keys = array_keys($starts);
    foreach ($keys as $i => $pNum) {
        $s = $starts[$pNum];
        $nextS = isset($keys[$i + 1]) ? $starts[$keys[$i + 1]] : ($s + 50);
        $e = min($s + 55, $nextS);
        if ($nowMin >= $s && $nowMin < $e) {
            return $pNum;
        }
    }
    return null;
}

$validTabs = ['overview', 'attendance', 'marks', 'reports', 'materials', 'timetable', 'profile'];
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $validTabs, true)) {
    $tab = 'overview';
}

$csrf = getCsrfToken();
$analytics = buildStudentAttendanceAnalytics($student, $academics);

// Export own CSV report (view/download only for logged-in student)
if ($tab === 'reports' && (($_GET['export'] ?? '') === 'csv')) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="academic_report_' . $regNo . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Register No', 'Name', 'Department', 'Semester', 'Batch', 'Overall Attendance %', 'Eligibility']);
    fputcsv($out, [$regNo, $stuName, $deptCode, $semLabel, $batchCode, number_format($analytics['overall_pct'], 1) . '%', $analytics['overall_pct'] >= 75 ? 'Eligible' : 'Shortage']);
    fputcsv($out, []);
    fputcsv($out, ['Subject Code', 'Subject Name', 'Test (/20)', 'Assignment (/10)', 'Schematic (/10)', 'Internal (/50)', 'Attendance %', 'Mode', 'Att Mark (/5)']);
    foreach ($classSubjects as $sub) {
        $asmt = computeStudentSubjectAssessment($student, (string) ($sub['code'] ?? ''), $academics, $analytics);
        fputcsv($out, [
            (string) ($sub['code'] ?? ''),
            (string) ($sub['name'] ?? ''),
            $asmt['test'],
            $asmt['assignment'],
            $asmt['schematic'],
            $asmt['internal'],
            $asmt['attendance_pct'] . '%',
            ucfirst($asmt['attendance_mode']),
            $asmt['attendance_mark'] . '/5',
        ]);
    }
    fclose($out);
    exit;
}

$attDaysMap = is_array($academics['attendance'][$regNo] ?? null) ? $academics['attendance'][$regNo] : [];
ksort($attDaysMap);

$perDaySeries = [];
foreach ($attDaysMap as $dKey => $pMap) {
    if (!is_array($pMap)) {
        continue;
    }
    $pCnt = 0;
    $lCnt = 0;
    $aCnt = 0;
    for ($p = 1; $p <= 7; $p++) {
        $v = strtoupper((string) ($pMap[(string) $p] ?? $pMap[$p] ?? ''));
        if ($v === 'P') {
            $pCnt++;
        } elseif ($v === 'L') {
            $lCnt++;
        } elseif ($v === 'A') {
            $aCnt++;
        }
    }
    $tot = $pCnt + $lCnt + $aCnt;
    $attP = $pCnt + $lCnt;
    $pct = $tot > 0 ? round(($attP / $tot) * 100, 1) : 0.0;
    $perDaySeries[] = [
        'date' => (string) $dKey,
        'attended' => $attP,
        'total' => $tot,
        'pct' => $pct,
    ];
}
$recentPerDay = array_slice($perDaySeries, -14);

$monthlyBuckets = [];
foreach ($perDaySeries as $dayRow) {
    $ym = substr($dayRow['date'], 0, 7);
    if (!isset($monthlyBuckets[$ym])) {
        $monthlyBuckets[$ym] = ['month' => $ym, 'attended' => 0, 'total' => 0];
    }
    $monthlyBuckets[$ym]['attended'] += $dayRow['attended'];
    $monthlyBuckets[$ym]['total'] += $dayRow['total'];
}
ksort($monthlyBuckets);
$monthlySeries = [];
foreach (array_slice($monthlyBuckets, -6) as $b) {
    $b['pct'] = $b['total'] > 0 ? round(($b['attended'] / $b['total']) * 100, 1) : 0.0;
    $monthlySeries[] = $b;
}

$periodBreakdown = [];
for ($p = 1; $p <= 7; $p++) {
    $pAtt = 0;
    $pTot = 0;
    foreach ($attDaysMap as $pMap) {
        if (!is_array($pMap)) {
            continue;
        }
        $v = strtoupper((string) ($pMap[(string) $p] ?? $pMap[$p] ?? ''));
        if (in_array($v, ['P', 'L', 'A'], true)) {
            $pTot++;
            if ($v === 'P' || $v === 'L') {
                $pAtt++;
            }
        }
    }
    $periodBreakdown[$p] = [
        'attended' => $pAtt,
        'total' => $pTot,
        'pct' => $pTot > 0 ? round(($pAtt / $pTot) * 100, 1) : 0.0,
    ];
}

$timetable = buildStudentClassTimetable($deptCode, $semNum, $classSubjects, $periodSlots);
$ongoingPeriod = getStudentOngoingPeriod($periodSlots);
$todayDayName = date('N') >= 1 && date('N') <= 5 ? date('l') : 'Monday';
$todaySchedule = $timetable[$todayDayName] ?? [];

$myExams = $academics['exams'][$regNo] ?? [];
$myNotes = array_values(array_filter(
    $commsData['notes'] ?? [],
    static fn($n) => strcasecmp((string) ($n['reg_no'] ?? ''), $regNo) === 0
));

$matTypeFilter = trim((string) ($_GET['mtype'] ?? ''));
$matQuery = trim((string) ($_GET['mq'] ?? ''));
$deptMaterials = getStudyMaterials([
    'department' => $deptCode,
    'type' => $matTypeFilter,
    'q' => $matQuery,
]);
$driveLinks = getDriveHubLinks();

$photoPath = trim((string) ($student['photo_path'] ?? ''));
$initials = strtoupper(substr($stuName, 0, 1)) ?: 'S';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Portal | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
    <style nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
        .live-banner {
            display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
            gap: 12px; padding: 14px 18px; border-radius: 12px;
            background: #edf6f1; border: 1px solid #b5cfc0; margin-bottom: 18px;
        }
        .live-dot {
            display: inline-block; width: 9px; height: 9px; border-radius: 50%;
            background: #1b8754; margin-right: 6px;
        }
        .tt-active-cell { background: #e3f3ea !important; outline: 2px solid #26734d; }
        .chart-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 18px; margin-bottom: 20px;
        }
        .bar-list { display: flex; flex-direction: column; gap: 10px; margin-top: 12px; }
        .bar-row {
            display: grid; grid-template-columns: 96px 1fr 56px;
            align-items: center; gap: 10px; font-size: 12.5px;
        }
        .bar-track { height: 12px; border-radius: 999px; background: #e6eee9; overflow: hidden; }
        .bar-fill { height: 100%; border-radius: 999px; background: #2b6b4b; }
        .bar-fill-warn { background: #c84b31; }
        .profile-hero {
            display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
            gap: 20px; padding: 22px; border-radius: 14px;
            background: linear-gradient(135deg, #f2f7f4 0%, #ffffff 100%);
            border: 1px solid #c8d7cf; margin-bottom: 20px;
        }
        .profile-identity { display: flex; align-items: center; gap: 18px; }
        .profile-avatar-lg {
            width: 78px; height: 78px; border-radius: 50%; object-fit: cover;
            border: 2px solid #2d5a43; background: #e7efe9; flex-shrink: 0;
        }
        .profile-avatar-fallback {
            width: 78px; height: 78px; border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 28px; font-weight: 700; color: #1f4634;
            background: #dcebe2; border: 2px solid #2d5a43; flex-shrink: 0;
        }
        .profile-meta-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 14px; margin-top: 14px;
        }
        .profile-meta-item {
            padding: 14px 16px; border-radius: 10px;
            background: #f8faf9; border: 1px solid #dce5e0;
        }
        .profile-meta-label {
            display: block; font-size: 11.5px; text-transform: uppercase;
            letter-spacing: 0.04em; color: #5b6e64; margin-bottom: 4px; font-weight: 600;
        }
        .profile-meta-value { font-size: 14.5px; font-weight: 600; color: #1c2b24; }
    </style>
</head>

<body>
    <header class="portal-topbar">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo">
            <div>
                <strong>MPTC Student Portal</strong>
                <small><?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>) · <?= htmlspecialchars($semLabel, ENT_QUOTES, 'UTF-8') ?> · Batch <?= htmlspecialchars($batchCode, ENT_QUOTES, 'UTF-8') ?></small>
            </div>
        </a>
        <div class="portal-userbar">
            <a href="?tab=profile" class="user-chip" style="text-decoration:none; color:#fff;">🎓 <?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?>)</a>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <nav class="portal-tabs" aria-label="Student portal sections">
        <div class="portal-tabs-inner">
            <a class="tab-link" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>🏠 Overview</a>
            <a class="tab-link" href="?tab=attendance" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>📊 My Attendance</a>
            <a class="tab-link" href="?tab=marks" <?= $tab === 'marks' ? 'aria-current="page"' : '' ?>>📝 Internal, Assignment &amp; Test Marks</a>
            <a class="tab-link" href="?tab=reports" <?= $tab === 'reports' ? 'aria-current="page"' : '' ?>>📄 Reports</a>
            <a class="tab-link" href="?tab=materials" <?= $tab === 'materials' ? 'aria-current="page"' : '' ?>>📚 Notes &amp; Question Banks</a>
            <a class="tab-link" href="?tab=timetable" <?= $tab === 'timetable' ? 'aria-current="page"' : '' ?>>🕒 Timetable</a>
            <a class="tab-link" href="?tab=profile" <?= $tab === 'profile' ? 'aria-current="page"' : '' ?>>👤 Profile</a>
        </div>
    </nav>

    <main class="portal-main">
        <div class="hierarchy-trail" aria-label="Academic enrollment path">
            <span>🏛 <?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sep">→</span>
            <span>🏫 <?= htmlspecialchars($classId, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sep">→</span>
            <span>🧩 Batch <?= htmlspecialchars($batchCode, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sep">→</span>
            <span>👩‍🏫 Tutor: <?= htmlspecialchars($tutorName, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sep">→</span>
            <span>🎓 <?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?> (View Only)</span>
        </div>

        <div class="live-banner no-print">
            <div>
                <?php if ($ongoingPeriod !== null && isset($todaySchedule[$ongoingPeriod])):
                    $curSlot = $todaySchedule[$ongoingPeriod];
                ?>
                    <strong><span class="live-dot"></span>Now Going: Period <?= $ongoingPeriod ?> · <?= htmlspecialchars($curSlot['code'] . ' — ' . $curSlot['subject'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <span style="color:var(--muted); margin-left:8px;">(<?= htmlspecialchars($curSlot['time'] . ' · ' . $curSlot['room'], ENT_QUOTES, 'UTF-8') ?>)</span>
                <?php else: ?>
                    <strong>🕒 No Ongoing Period Right Now</strong>
                    <span style="color:var(--muted); margin-left:8px;">Check your class timetable or download Question Banks &amp; Notes.</span>
                <?php endif; ?>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a class="btn btn-secondary btn-sm" href="?tab=materials">Question Banks &amp; Notes →</a>
                <a class="btn btn-secondary btn-sm" href="?tab=reports">Academic Report →</a>
            </div>
        </div>

        <?php if ($tab === 'overview'): ?>
            <h1 class="section-heading">Hello, <?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="section-sub"><?= htmlspecialchars($deptName . ' (' . $deptCode . ') · ' . $semLabel . ' · Batch ' . $batchCode . ' · Reg. No: ' . $regNo, ENT_QUOTES, 'UTF-8') ?></p>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Overall Attendance</div>
                    <div class="kpi-val"><?= number_format((float) $analytics['overall_pct'], 1) ?>%</div>
                    <div class="kpi-note">
                        <span class="badge <?= $analytics['overall_pct'] >= 75 ? 'badge-p' : 'badge-a' ?>">
                            <?= $analytics['overall_pct'] >= 75 ? 'Eligible (≥75%)' : 'Shortage (<75%)' ?>
                        </span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Attendance Mark</div>
                    <div class="kpi-val"><?= $analytics['attendance_marks']['marks'] ?> / 5</div>
                    <div class="kpi-note"><?= ($analytics['present_count'] + $analytics['late_count']) ?> / <?= $analytics['total_classes'] ?> periods</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Class Subjects</div>
                    <div class="kpi-val"><?= count($classSubjects) ?></div>
                    <div class="kpi-note"><a href="?tab=marks" style="color:var(--accent-dark); font-weight:600;">View All Marks →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Notes &amp; Q-Banks</div>
                    <div class="kpi-val"><?= count($deptMaterials) ?></div>
                    <div class="kpi-note"><a href="?tab=materials" style="color:var(--accent-dark); font-weight:600;">View &amp; Download →</a></div>
                </div>
            </div>

            <div class="grid-2">
                <section class="panel">
                    <h2 class="panel-title">Today's Class Schedule (<?= htmlspecialchars($todayDayName, ENT_QUOTES, 'UTF-8') ?>)</h2>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Today schedule">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Period</th>
                                    <th scope="col">Time</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col">Room</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php for ($p = 1; $p <= 7; $p++):
                                    $row = $todaySchedule[$p] ?? ['time' => '', 'code' => '', 'subject' => '', 'room' => ''];
                                    $isNow = ($ongoingPeriod === $p);
                                ?>
                                    <tr class="<?= $isNow ? 'tt-active-cell' : '' ?>">
                                        <td><strong>P<?= $p ?></strong></td>
                                        <td><?= htmlspecialchars((string) $row['time'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><strong><?= htmlspecialchars((string) $row['code'], ENT_QUOTES, 'UTF-8') ?></strong> — <?= htmlspecialchars((string) $row['subject'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) $row['room'], ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="panel">
                    <h2 class="panel-title">Faculty Remarks &amp; Notices</h2>
                    <?php if (empty($myNotes)): ?>
                        <p style="color:var(--muted);">No remarks or notices posted for your register number yet.</p>
                    <?php else: ?>
                        <div style="display:flex; flex-direction:column; gap:10px;">
                            <?php foreach (array_slice($myNotes, 0, 5) as $n): ?>
                                <div style="padding:12px 14px; border:1px solid var(--line); border-radius:10px; background:var(--bg);">
                                    <div style="display:flex; justify-content:space-between; gap:8px; margin-bottom:4px;">
                                        <strong><?= htmlspecialchars((string) ($n['sender_name'] ?? 'Faculty'), ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span class="badge badge-info"><?= htmlspecialchars((string) ($n['category'] ?? 'Notice'), ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <p style="font-size:13.5px;"><?= htmlspecialchars((string) ($n['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

        <?php elseif ($tab === 'attendance'): ?>
            <h1 class="section-heading">My Attendance Summary</h1>
            <p class="section-sub">Monthly, period-wise (P1–P7), and daily attendance log for <?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?>.</p>

            <div class="chart-grid">
                <section class="panel">
                    <h2 class="panel-title">Monthly Attendance (%)</h2>
                    <?php if (empty($monthlySeries)): ?>
                        <p style="color:var(--muted);">No monthly attendance records yet.</p>
                    <?php else: ?>
                        <div class="bar-list">
                            <?php foreach ($monthlySeries as $mRow):
                                $pct = (float) $mRow['pct'];
                            ?>
                                <div class="bar-row">
                                    <strong><?= htmlspecialchars($mRow['month'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <div class="bar-track">
                                        <div class="bar-fill <?= $pct < 75.0 ? 'bar-fill-warn' : '' ?>" style="width:<?= min(100, max(0, $pct)) ?>%;"></div>
                                    </div>
                                    <span><?= number_format($pct, 1) ?>%</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="panel">
                    <h2 class="panel-title">Period-Wise Attendance (P1–P7)</h2>
                    <div class="bar-list">
                        <?php for ($p = 1; $p <= 7; $p++):
                            $pInfo = $periodBreakdown[$p];
                            $pct = (float) $pInfo['pct'];
                        ?>
                            <div class="bar-row">
                                <strong>Period <?= $p ?></strong>
                                <div class="bar-track">
                                    <div class="bar-fill <?= ($pInfo['total'] > 0 && $pct < 75.0) ? 'bar-fill-warn' : '' ?>" style="width:<?= min(100, max(0, $pct)) ?>%;"></div>
                                </div>
                                <span><?= number_format($pct, 1) ?>%</span>
                            </div>
                        <?php endfor; ?>
                    </div>
                </section>
            </div>

            <section class="panel">
                <h2 class="panel-title">Daily Period Log (P1–P7)</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Daily attendance log">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <?php for ($p = 1; $p <= 7; $p++): ?><th scope="col">P<?= $p ?></th><?php endfor; ?>
                                <th scope="col">Day %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($attDaysMap)): ?>
                                <tr><td colspan="9" style="color:var(--muted);">No daily attendance records marked yet.</td></tr>
                            <?php else: foreach (array_reverse($attDaysMap, true) as $dKey => $pMap):
                                $attP = 0; $totP = 0;
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $dKey, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <?php for ($p = 1; $p <= 7; $p++):
                                        $v = strtoupper((string) ($pMap[(string) $p] ?? $pMap[$p] ?? '-'));
                                        if (in_array($v, ['P', 'L', 'A'], true)) {
                                            $totP++;
                                            if ($v === 'P' || $v === 'L') $attP++;
                                        }
                                        $badgeCls = $v === 'P' ? 'badge-p' : ($v === 'L' ? 'badge-l' : ($v === 'A' ? 'badge-a' : 'badge-muted'));
                                    ?>
                                        <td><span class="badge <?= $badgeCls ?>"><?= htmlspecialchars($v, ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <?php endfor; ?>
                                    <td><?= $totP > 0 ? number_format(($attP / $totP) * 100, 1) . '%' : '—' ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($tab === 'marks'): ?>
            <h1 class="section-heading">Internal, Assignment, Test &amp; Schematic Marks</h1>
            <p class="section-sub">View-only assessment marks and attendance eligibility for <?= htmlspecialchars($stuName . ' (' . $regNo . ')', ENT_QUOTES, 'UTF-8') ?>.</p>

            <section class="panel">
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Assessment marks table">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Code</th>
                                <th scope="col">Subject / Lab</th>
                                <th scope="col">Test (/20)</th>
                                <th scope="col">Assignment (/10)</th>
                                <th scope="col">Schematic (/10)</th>
                                <th scope="col">Internal (/50)</th>
                                <th scope="col">Attendance %</th>
                                <th scope="col">Att. Mark (/5)</th>
                                <th scope="col">Eligibility</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($classSubjects as $sub):
                                $code = (string) ($sub['code'] ?? '');
                                $asmt = computeStudentSubjectAssessment($student, $code, $academics, $analytics);
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) ($sub['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= $asmt['test'] ?></td>
                                    <td><?= $asmt['assignment'] ?></td>
                                    <td><?= $asmt['schematic'] ?></td>
                                    <td><strong><?= $asmt['internal'] ?> / 50</strong></td>
                                    <td><?= number_format($asmt['attendance_pct'], 1) ?>% <small style="color:var(--muted);">(<?= htmlspecialchars($asmt['attendance_mode'], ENT_QUOTES, 'UTF-8') ?>)</small></td>
                                    <td><?= $asmt['attendance_mark'] ?> / 5</td>
                                    <td><span class="badge <?= $asmt['eligible'] ? 'badge-p' : 'badge-a' ?>"><?= $asmt['eligible'] ? 'Eligible' : 'Shortage' ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <?php if (!empty($myExams)): ?>
                <section class="panel">
                    <h2 class="panel-title">Exam Schedule &amp; Published Results</h2>
                    <div class="table-wrapper">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Code</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Grade / Mark</th>
                                    <th scope="col">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myExams as $ex): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) ($ex['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) ($ex['subject'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($ex['exam_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($ex['previous_sem_grade'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="badge badge-info"><?= htmlspecialchars((string) ($ex['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>

        <?php elseif ($tab === 'reports'): ?>
            <h1 class="section-heading">Consolidated Academic Report</h1>
            <p class="section-sub">Official view-only attendance and internal assessment report for <?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?>.</p>

            <section class="panel">
                <div class="no-print" style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:18px;">
                    <button type="button" class="btn btn-primary btn-sm" id="btn-print-student-report">Print / Save PDF</button>
                    <a class="btn btn-secondary btn-sm" href="?tab=reports&amp;export=csv">Download CSV Report</a>
                </div>

                <div style="padding:18px; border:1px solid var(--line); border-radius:12px; background:var(--bg); margin-bottom:18px;">
                    <strong>Model Polytechnic College, Vadakara (IHRD)</strong><br>
                    Student: <strong><?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?>) ·
                    <?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($semLabel, ENT_QUOTES, 'UTF-8') ?> · Batch <?= htmlspecialchars($batchCode, ENT_QUOTES, 'UTF-8') ?><br>
                    Class Tutor: <?= htmlspecialchars($tutorName, ENT_QUOTES, 'UTF-8') ?> · Overall Attendance: <strong><?= number_format($analytics['overall_pct'], 1) ?>%</strong>
                    (<?= $analytics['present_count'] ?> Present, <?= $analytics['late_count'] ?> Late, <?= $analytics['absent_count'] ?> Absent)
                </div>

                <div class="table-wrapper">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Code</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Test</th>
                                <th scope="col">Assignment</th>
                                <th scope="col">Schematic</th>
                                <th scope="col">Internal</th>
                                <th scope="col">Att %</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($classSubjects as $sub):
                                $asmt = computeStudentSubjectAssessment($student, (string) ($sub['code'] ?? ''), $academics, $analytics);
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) ($sub['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) ($sub['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= $asmt['test'] ?>/20</td>
                                    <td><?= $asmt['assignment'] ?>/10</td>
                                    <td><?= $asmt['schematic'] ?>/10</td>
                                    <td><strong><?= $asmt['internal'] ?>/50</strong></td>
                                    <td><?= number_format($asmt['attendance_pct'], 1) ?>%</td>
                                    <td><span class="badge <?= $asmt['eligible'] ? 'badge-p' : 'badge-a' ?>"><?= $asmt['eligible'] ? 'Eligible' : 'Shortage' ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($tab === 'materials'): ?>
            <h1 class="section-heading">Notes &amp; Question Banks (<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>)</h1>
            <p class="section-sub">View and download lecture notes, question banks, and lab manuals uploaded by faculty via Google Drive and OneDrive.</p>

            <section class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:18px;">
                    <input type="hidden" name="tab" value="materials">
                    <div class="field" style="margin:0;">
                        <label for="stu-mq">Search</label>
                        <input type="search" id="stu-mq" name="mq" value="<?= htmlspecialchars($matQuery, ENT_QUOTES, 'UTF-8') ?>" placeholder="Subject code or title...">
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="stu-mtype">Category</label>
                        <select id="stu-mtype" name="mtype">
                            <option value="">All Categories</option>
                            <?php foreach (['Question Bank', 'Study Notes', 'Lab Manual', 'Solved Paper'] as $tOpt): ?>
                                <option value="<?= $tOpt ?>" <?= $matTypeFilter === $tOpt ? 'selected' : '' ?>><?= $tOpt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="display:flex; gap:8px;">
                        <button type="submit" class="btn btn-secondary">Filter</button>
                        <a class="btn btn-secondary" href="<?= htmlspecialchars($driveLinks['google_drive'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">Google Drive ↗</a>
                        <a class="btn btn-secondary" href="<?= htmlspecialchars($driveLinks['onedrive'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">OneDrive ↗</a>
                    </div>
                </form>

                <?php if (empty($deptMaterials)): ?>
                    <p style="color:var(--muted);">No materials uploaded for <?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?> matching your filter yet. Check the main <a href="../resources.php">Question Banks &amp; Notes Hub</a>.</p>
                <?php else: ?>
                    <div class="resource-grid">
                        <?php foreach ($deptMaterials as $mat): ?>
                            <article class="resource-card">
                                <div>
                                    <div style="display:flex; justify-content:space-between; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                                        <span class="badge badge-info"><?= htmlspecialchars((string) ($mat['type'] ?? 'Notes'), ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="badge badge-muted"><?= htmlspecialchars((string) ($mat['provider'] ?? 'Drive'), ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <h3 style="font-size:16px; color:var(--accent-dark); margin-bottom:6px;"><?= htmlspecialchars((string) ($mat['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h3>
                                    <p style="font-size:12.5px; color:var(--muted); margin-bottom:6px;">
                                        <strong><?= htmlspecialchars(($mat['subject_code'] ?? '') . ' · Semester ' . ($mat['semester'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                                    </p>
                                    <p style="font-size:13px; color:var(--ink);"><?= htmlspecialchars((string) ($mat['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                                <a class="btn btn-primary btn-sm" href="<?= htmlspecialchars((string) ($mat['url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">View / Download ↗</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

        <?php elseif ($tab === 'timetable'): ?>
            <h1 class="section-heading">Weekly Class Timetable (<?= htmlspecialchars($deptCode . ' · ' . $semLabel, ENT_QUOTES, 'UTF-8') ?>)</h1>
            <p class="section-sub">7-period weekly class schedule.</p>
            <section class="panel">
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Weekly timetable">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Day</th>
                                <?php for ($p = 1; $p <= 7; $p++): ?>
                                    <th scope="col">P<?= $p ?><br><small><?= htmlspecialchars((string) ($periodSlots[$p]['start'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></th>
                                <?php endfor; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($timetable as $dName => $pRow): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <?php for ($p = 1; $p <= 7; $p++):
                                        $cell = $pRow[$p];
                                    ?>
                                        <td>
                                            <strong><?= htmlspecialchars($cell['code'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                            <small><?= htmlspecialchars($cell['subject'], ENT_QUOTES, 'UTF-8') ?></small><br>
                                            <small style="color:var(--muted);"><?= htmlspecialchars($cell['room'], ENT_QUOTES, 'UTF-8') ?></small>
                                        </td>
                                    <?php endfor; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($tab === 'profile'): ?>
            <h1 class="section-heading">Student Profile</h1>
            <p class="section-sub">Your academic enrollment, internal batch, class tutor, and account details.</p>
            <section class="panel">
                <div class="profile-hero">
                    <div class="profile-identity">
                        <?php if ($photoPath !== ''): ?>
                            <img class="profile-avatar-lg" src="<?= htmlspecialchars($photoPath, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?>">
                        <?php else: ?>
                            <span class="profile-avatar-fallback"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                        <div>
                            <h2 style="margin:0 0 6px; font-size:22px;"><?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?></h2>
                            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
                                <span class="badge badge-info"><?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="badge badge-p"><?= htmlspecialchars($deptCode . ' · ' . $semLabel . ' · Batch ' . $batchCode, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        </div>
                    </div>
                    <form action="logout.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn btn-danger">Sign Out</button>
                    </form>
                </div>

                <div class="profile-meta-grid">
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Register Number</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Department</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($deptName . ' (' . $deptCode . ')', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Class &amp; Internal Batch</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($semLabel . ' · Batch ' . $batchCode, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Class Tutor</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($tutorName, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
    (() => {
        document.getElementById('btn-print-student-report')?.addEventListener('click', () => window.print());
    })();
    </script>
</body>

</html>
