<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/db_sync.php';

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
$deptCode = strtoupper(trim((string) ($student['department'] ?? 'CT')));
$depts = getDepartmentNames();
$deptName = $depts[$deptCode] ?? $deptCode;
$semLabel = trim((string) ($student['semester'] ?? 'Semester 4'));
$semNum = preg_match('/(\d+)/', $semLabel, $m) ? max(1, min(6, (int) $m[1])) : 4;

$periodSlots = getPeriodSlots();
$academics = storeRead('academics', []);
$commsData = storeRead('communications', ['notes' => [], 'requests' => []]);
$resumeStore = storeRead('resumes', []);

$allDeptSubjects = $academics['subjects'][$deptCode] ?? [];
$classSubjects = array_values(array_filter(
    $allDeptSubjects,
    static fn($s) => (int) ($s['semester'] ?? 0) === $semNum
));
if (empty($classSubjects)) {
    $classSubjects = array_slice($allDeptSubjects, 0, 8);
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

$flashSuccess = '';
$flashError = '';

$validTabs = ['overview', 'timetable', 'attendance', 'marks', 'requests', 'notices', 'resume', 'profile'];
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $validTabs, true)) {
    $tab = 'overview';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Security token mismatch. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'submit_request') {
            $tab = 'requests';
            $reqType = trim((string) ($_POST['req_type'] ?? 'Leave Request'));
            $fromDate = trim((string) ($_POST['from_date'] ?? date('Y-m-d')));
            $toDate = trim((string) ($_POST['to_date'] ?? date('Y-m-d')));
            $reason = trim((string) ($_POST['reason'] ?? ''));

            if (strlen($reason) < 5 || strlen($reason) > 500) {
                $flashError = 'Please enter a request reason (5–500 characters).';
            } else {
                $reqEntry = [
                    'id' => 'req-' . bin2hex(random_bytes(4)),
                    'reg_no' => $regNo,
                    'student_name' => $stuName,
                    'department' => $deptCode,
                    'semester' => $semLabel,
                    'type' => in_array($reqType, ['Leave Request', 'Bonafide / Certificate', 'Attendance Review', 'Lab / Exam Query'], true) ? $reqType : 'Leave Request',
                    'from_date' => $fromDate,
                    'to_date' => $toDate,
                    'reason' => $reason,
                    'status' => 'Pending',
                    'created_at' => date('c'),
                ];
                storeUpdate('communications', static function (array $cData) use ($reqEntry): array {
                    $reqs = $cData['requests'] ?? [];
                    array_unshift($reqs, $reqEntry);
                    $cData['requests'] = array_slice($reqs, 0, 200);
                    return $cData;
                }, ['notes' => [], 'requests' => []]);
                dbRunSync(static function (PDO $pdo) use ($reqEntry): void {
                    dbSyncLeaveRequest($pdo, $reqEntry);
                });
                recordSecurityEvent('STUDENT_REQUEST_SUBMITTED', $regNo, "Submitted {$reqType} ({$fromDate} to {$toDate}).");
                $flashSuccess = 'Your request has been submitted.';
            }
        } elseif ($action === 'save_resume') {
            $tab = 'resume';
            $headline = trim((string) ($_POST['headline'] ?? 'Diploma Engineering Student'));
            $email = trim((string) ($_POST['email'] ?? ($student['email'] ?? '')));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $location = trim((string) ($_POST['location'] ?? 'Vadakara, Kerala, India'));
            $summary = trim((string) ($_POST['summary'] ?? ''));
            $skillsRaw = trim((string) ($_POST['skills'] ?? ''));
            $projectsRaw = trim((string) ($_POST['projects'] ?? ''));
            $certsRaw = trim((string) ($_POST['certifications'] ?? ''));

            $skills = array_values(array_unique(array_filter(
                array_map(static fn($s) => trim($s), explode(',', $skillsRaw)),
                static fn($s) => $s !== ''
            )));
            $projects = array_values(array_filter(
                array_map(static fn($p) => trim($p), preg_split('/\r?\n/', $projectsRaw) ?: []),
                static fn($p) => $p !== ''
            ));
            $certs = array_values(array_filter(
                array_map(static fn($c) => trim($c), preg_split('/\r?\n/', $certsRaw) ?: []),
                static fn($c) => $c !== ''
            ));

            storeUpdate('resumes', static function (array $rData) use ($regNo, $headline, $email, $phone, $location, $summary, $skills, $projects, $certs): array {
                $rData[$regNo] = [
                    'headline' => $headline,
                    'email' => $email,
                    'phone' => $phone,
                    'location' => $location,
                    'summary' => $summary,
                    'skills' => $skills,
                    'projects' => $projects,
                    'certifications' => $certs,
                    'updated_at' => date('c'),
                ];
                return $rData;
            }, []);
            recordSecurityEvent('STUDENT_RESUME_UPDATED', $regNo, 'Updated ATS resume profile.');
            $flashSuccess = 'ATS-friendly resume saved. Use Print / Save PDF below for a clean document.';
        }
    }
}

$academics = storeRead('academics', []);
$commsData = storeRead('communications', ['notes' => [], 'requests' => []]);
$resumeStore = storeRead('resumes', []);
$csrf = getCsrfToken();

$analytics = buildStudentAttendanceAnalytics($student, $academics);
$attDaysMap = is_array($academics['attendance'][$regNo] ?? null) ? $academics['attendance'][$regNo] : [];
ksort($attDaysMap);

// Per-day attendance series (last 14 recorded days)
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

// Monthly attendance series (up to last 6 months)
$monthlyBuckets = [];
foreach ($perDaySeries as $dayRow) {
    $ym = substr($dayRow['date'], 0, 7);
    if (!isset($monthlyBuckets[$ym])) {
        $monthlyBuckets[$ym] = ['month' => $ym, 'attended' => 0, 'total' => 0, 'days' => 0];
    }
    $monthlyBuckets[$ym]['attended'] += $dayRow['attended'];
    $monthlyBuckets[$ym]['total'] += $dayRow['total'];
    $monthlyBuckets[$ym]['days']++;
}
ksort($monthlyBuckets);
$monthlySeries = [];
foreach (array_slice($monthlyBuckets, -6) as $b) {
    $b['pct'] = $b['total'] > 0 ? round(($b['attended'] / $b['total']) * 100, 1) : 0.0;
    $monthlySeries[] = $b;
}

// Class-wise / period-wise attendance breakdown (P1..P7)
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

$myInternals = $academics['internals'][$regNo] ?? [];
$myExams = $academics['exams'][$regNo] ?? [];
$myNotes = array_values(array_filter(
    $commsData['notes'] ?? [],
    static fn($n) => strcasecmp((string) ($n['reg_no'] ?? ''), $regNo) === 0
));
$myRequests = array_values(array_filter(
    $commsData['requests'] ?? [],
    static fn($r) => strcasecmp((string) ($r['reg_no'] ?? ''), $regNo) === 0
));

$savedResume = $resumeStore[$regNo] ?? [
    'headline' => "{$deptName} Diploma Student ({$semLabel})",
    'email' => (string) ($student['email'] ?? (strtolower($regNo) . '@mptc.local')),
    'phone' => '',
    'location' => 'Vadakara, Kozhikode, Kerala, India',
    'summary' => "Motivated {$deptName} ({$deptCode}) student at Model Polytechnic College, Vadakara with {$analytics['overall_pct']}% attendance and strong academic foundation in core engineering theory and laboratory practice.",
    'skills' => ['Problem Solving', 'Laboratory Practice', 'Technical Documentation', 'Team Collaboration'],
    'projects' => ["Academic Coursework & Lab Portfolio — {$deptCode} ({$semLabel})"],
    'certifications' => ["Diploma in {$deptName} — Model Polytechnic College, Vadakara"],
];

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
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 18px;
            border-radius: 12px;
            background: #edf6f1;
            border: 1px solid #b5cfc0;
            margin-bottom: 18px;
        }
        .live-dot {
            display: inline-block;
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #1b8754;
            margin-right: 6px;
        }
        .tt-active-cell {
            background: #e3f3ea !important;
            outline: 2px solid #26734d;
        }
        .chart-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 18px;
            margin-bottom: 20px;
        }
        .bar-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 12px;
        }
        .bar-row {
            display: grid;
            grid-template-columns: 96px 1fr 56px;
            align-items: center;
            gap: 10px;
            font-size: 12.5px;
        }
        .bar-track {
            height: 12px;
            border-radius: 999px;
            background: #e6eee9;
            overflow: hidden;
        }
        .bar-fill {
            height: 100%;
            border-radius: 999px;
            background: #2b6b4b;
        }
        .bar-fill-warn {
            background: #c84b31;
        }
        .ats-sheet {
            background: #ffffff;
            color: #18221d;
            border: 1px solid #c7d4cd;
            border-radius: 12px;
            padding: 28px;
            line-height: 1.5;
        }
        .ats-header {
            border-bottom: 2px solid #234736;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .ats-section-title {
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #234736;
            border-bottom: 1px solid #dce5e0;
            padding-bottom: 4px;
            margin: 16px 0 8px;
            font-weight: 700;
        }
        .profile-hero {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding: 22px;
            border-radius: 14px;
            background: linear-gradient(135deg, #f2f7f4 0%, #ffffff 100%);
            border: 1px solid #c8d7cf;
            margin-bottom: 20px;
        }
        .profile-identity {
            display: flex;
            align-items: center;
            gap: 18px;
        }
        .profile-avatar-lg {
            width: 78px;
            height: 78px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #2d5a43;
            background: #e7efe9;
            flex-shrink: 0;
        }
        .profile-avatar-fallback {
            width: 78px;
            height: 78px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 700;
            color: #1f4634;
            background: #dcebe2;
            border: 2px solid #2d5a43;
            flex-shrink: 0;
        }
        .profile-meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 14px;
            margin-top: 14px;
        }
        .profile-meta-item {
            padding: 14px 16px;
            border-radius: 10px;
            background: #f8faf9;
            border: 1px solid #dce5e0;
        }
        .profile-meta-label {
            display: block;
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #5b6e64;
            margin-bottom: 4px;
            font-weight: 600;
        }
        .profile-meta-value {
            font-size: 14.5px;
            font-weight: 600;
            color: #1c2b24;
            word-break: break-word;
        }
        @media print {
            .portal-topbar, .portal-tabs, .live-banner, .no-print {
                display: none !important;
            }
            .portal-main {
                padding: 0 !important;
            }
            .ats-sheet {
                border: none !important;
                padding: 0 !important;
            }
        }
    </style>
</head>

<body>
    <header class="portal-topbar">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo">
            <div>
                <strong>MPTC Student Portal</strong>
                <small><?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>) · <?= htmlspecialchars($semLabel, ENT_QUOTES, 'UTF-8') ?></small>
            </div>
        </a>
        <div class="portal-userbar">
            <a href="?tab=profile" class="user-chip" style="text-decoration:none;">🎓 <?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?>)</a>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <nav class="portal-tabs" aria-label="Student portal sections">
        <div class="portal-tabs-inner">
            <a class="tab-link" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>🏠 Overview</a>
            <a class="tab-link" href="?tab=timetable" <?= $tab === 'timetable' ? 'aria-current="page"' : '' ?>>🕒 Timetable</a>
            <a class="tab-link" href="?tab=attendance" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>📊 Graphical Attendance</a>
            <a class="tab-link" href="?tab=marks" <?= $tab === 'marks' ? 'aria-current="page"' : '' ?>>📝 Marks &amp; Exams</a>
            <a class="tab-link" href="?tab=requests" <?= $tab === 'requests' ? 'aria-current="page"' : '' ?>>📩 Requests</a>
            <a class="tab-link" href="?tab=notices" <?= $tab === 'notices' ? 'aria-current="page"' : '' ?>>📢 Notices</a>
            <a class="tab-link" href="?tab=resume" <?= $tab === 'resume' ? 'aria-current="page"' : '' ?>>📄 ATS Resume</a>
            <a class="tab-link" href="?tab=profile" <?= $tab === 'profile' ? 'aria-current="page"' : '' ?>>👤 Profile</a>
        </div>
    </nav>

    <main class="portal-main">
        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success" role="status"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error" role="alert"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="live-banner">
            <div>
                <?php if ($ongoingPeriod !== null && isset($todaySchedule[$ongoingPeriod])):
                    $curSlot = $todaySchedule[$ongoingPeriod];
                ?>
                    <strong><span class="live-dot"></span>Now Going: Period <?= $ongoingPeriod ?> · <?= htmlspecialchars($curSlot['code'] . ' — ' . $curSlot['subject'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <span style="color:var(--muted); margin-left:8px;">(<?= htmlspecialchars($curSlot['time'] . ' · ' . $curSlot['room'], ENT_QUOTES, 'UTF-8') ?>)</span>
                <?php else: ?>
                    <strong>🕒 No Ongoing Period Right Now</strong>
                    <span style="color:var(--muted); margin-left:8px;">Check your class timetable for upcoming slots.</span>
                <?php endif; ?>
            </div>
            <a class="btn btn-secondary btn-sm" href="?tab=timetable">Full Class Timetable →</a>
        </div>

        <?php if ($tab === 'overview'): ?>
            <h1 class="section-heading">Hello, <?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="section-sub"><?= htmlspecialchars($deptName . ' (' . $deptCode . ') · ' . $semLabel . ' · Reg. No: ' . $regNo, ENT_QUOTES, 'UTF-8') ?></p>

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
                    <div class="kpi-val"><?= $analytics['attendance_marks']['marks'] ?> / <?= $analytics['attendance_marks']['max'] ?></div>
                    <div class="kpi-note"><?= ($analytics['present_count'] + $analytics['late_count']) ?> / <?= $analytics['total_classes'] ?> periods</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Submitted Requests</div>
                    <div class="kpi-val"><?= count($myRequests) ?></div>
                    <div class="kpi-note"><a href="?tab=requests" style="color:var(--accent-dark); font-weight:600;">Manage Requests →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Notices &amp; Remarks</div>
                    <div class="kpi-val"><?= count($myNotes) ?></div>
                    <div class="kpi-note"><a href="?tab=notices" style="color:var(--accent-dark); font-weight:600;">View Notices →</a></div>
                </div>
            </div>

            <section class="panel">
                <h2 class="panel-title">Today's Class Schedule (<?= htmlspecialchars($todayDayName, ENT_QUOTES, 'UTF-8') ?>)</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Today schedule">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Period</th>
                                <th scope="col">Time</th>
                                <th scope="col">Code</th>
                                <th scope="col">Subject / Lab</th>
                                <th scope="col">Room</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php for ($p = 1; $p <= 7; $p++):
                                $row = $todaySchedule[$p] ?? ['time' => '', 'code' => '', 'subject' => '', 'room' => ''];
                                $isNow = ($ongoingPeriod === $p);
                            ?>
                                <tr class="<?= $isNow ? 'tt-active-cell' : '' ?>">
                                    <td><strong>P<?= $p ?></strong> <?= $isNow ? '<span class="badge badge-p">NOW GOING</span>' : '' ?></td>
                                    <td><?= htmlspecialchars((string) $row['time'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><strong><?= htmlspecialchars((string) $row['code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) $row['subject'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $row['room'], ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($tab === 'timetable'): ?>
            <h1 class="section-heading">Weekly Class Timetable (<?= htmlspecialchars($deptCode . ' · ' . $semLabel, ENT_QUOTES, 'UTF-8') ?>)</h1>
            <p class="section-sub">7-period weekly schedule with ongoing period highlight.</p>

            <div class="panel">
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Weekly class timetable">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Day</th>
                                <?php for ($p = 1; $p <= 7; $p++): ?>
                                    <th scope="col" class="<?= $ongoingPeriod === $p ? 'tt-active-cell' : '' ?>">
                                        P<?= $p ?><br><small><?= htmlspecialchars((string) ($periodSlots[$p]['start'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                    </th>
                                <?php endfor; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($timetable as $dName => $pRow): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <?php for ($p = 1; $p <= 7; $p++):
                                        $cell = $pRow[$p];
                                        $isNow = ($ongoingPeriod === $p);
                                    ?>
                                        <td class="<?= $isNow ? 'tt-active-cell' : '' ?>">
                                            <strong><?= htmlspecialchars($cell['code'], ENT_QUOTES, 'UTF-8') ?></strong>
                                            <?= $isNow ? '<span class="badge badge-p">NOW</span>' : '' ?><br>
                                            <small><?= htmlspecialchars($cell['subject'], ENT_QUOTES, 'UTF-8') ?></small><br>
                                            <small style="color:var(--muted);"><?= htmlspecialchars($cell['room'], ENT_QUOTES, 'UTF-8') ?></small>
                                        </td>
                                    <?php endfor; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'attendance'): ?>
            <h1 class="section-heading">Graphical Attendance — Monthly, Per-Day &amp; Class-Wise</h1>
            <p class="section-sub">Visual breakdown of your monthly attendance, recent per-day attendance, and period/class-wise attendance.</p>

            <div class="chart-grid">
                <div class="panel">
                    <h2 class="panel-title">Monthly Attendance (%)</h2>
                    <?php if (empty($monthlySeries)): ?>
                        <p style="color:var(--muted);">No monthly attendance records yet.</p>
                    <?php else: ?>
                        <div class="bar-list">
                            <?php foreach ($monthlySeries as $mRow):
                                $pct = (float) $mRow['pct'];
                                $warn = $pct < 75.0;
                            ?>
                                <div class="bar-row">
                                    <strong><?= htmlspecialchars($mRow['month'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <div class="bar-track">
                                        <div class="bar-fill <?= $warn ? 'bar-fill-warn' : '' ?>" style="width:<?= min(100, max(0, $pct)) ?>%;"></div>
                                    </div>
                                    <span><?= number_format($pct, 1) ?>%</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Class-Wise / Period-Wise Attendance (P1–P7)</h2>
                    <div class="bar-list">
                        <?php for ($p = 1; $p <= 7; $p++):
                            $pInfo = $periodBreakdown[$p];
                            $pct = (float) $pInfo['pct'];
                            $warn = ($pInfo['total'] > 0 && $pct < 75.0);
                        ?>
                            <div class="bar-row">
                                <strong>Period <?= $p ?></strong>
                                <div class="bar-track">
                                    <div class="bar-fill <?= $warn ? 'bar-fill-warn' : '' ?>" style="width:<?= min(100, max(0, $pct)) ?>%;"></div>
                                </div>
                                <span><?= number_format($pct, 1) ?>%</span>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>

            <div class="panel" style="margin-bottom:20px;">
                <h2 class="panel-title">Per-Day Attendance Graph (Last <?= count($recentPerDay) ?> Recorded Days)</h2>
                <?php if (empty($recentPerDay)): ?>
                    <p style="color:var(--muted);">No daily attendance entries available yet.</p>
                <?php else: ?>
                    <svg viewBox="0 0 700 220" width="100%" height="220" role="img" aria-label="Per day attendance chart" style="background:#f8fbf9; border:1px solid #dce5e0; border-radius:10px; padding:8px;">
                        <line x1="40" y1="175" x2="680" y2="175" stroke="#8fa399" stroke-width="1.2" />
                        <line x1="40" y1="25" x2="40" y2="175" stroke="#8fa399" stroke-width="1.2" />
                        <?php
                        $countDays = count($recentPerDay);
                        $slotW = max(24, (int) floor(620 / max(1, $countDays)));
                        $barW = max(10, min(34, $slotW - 10));
                        foreach ($recentPerDay as $i => $dRow):
                            $pct = (float) $dRow['pct'];
                            $barH = (int) round(($pct / 100) * 135);
                            $x = 52 + ($i * $slotW);
                            $y = 175 - $barH;
                            $fill = $pct >= 75.0 ? '#2b6b4b' : '#c84b31';
                        ?>
                            <rect x="<?= $x ?>" y="<?= $y ?>" width="<?= $barW ?>" height="<?= max(2, $barH) ?>" rx="4" fill="<?= $fill ?>" />
                            <text x="<?= $x + ($barW / 2) ?>" y="192" text-anchor="middle" font-size="9.5" fill="#46584f">
                                <?= htmlspecialchars(substr($dRow['date'], 5), ENT_QUOTES, 'UTF-8') ?>
                            </text>
                            <text x="<?= $x + ($barW / 2) ?>" y="<?= max(14, $y - 4) ?>" text-anchor="middle" font-size="9" fill="#1d2b24">
                                <?= (int) round($pct) ?>%
                            </text>
                        <?php endforeach; ?>
                    </svg>
                <?php endif; ?>
            </div>

            <div class="panel">
                <h2 class="panel-title">Daily Period Log (P1–P7)</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Daily period attendance log">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <?php for ($p = 1; $p <= 7; $p++): ?>
                                    <th scope="col">P<?= $p ?></th>
                                <?php endfor; ?>
                                <th scope="col">Day %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_reverse($attDaysMap, true) as $dKey => $pMap):
                                $attP = 0;
                                $totP = 0;
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $dKey, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <?php for ($p = 1; $p <= 7; $p++):
                                        $v = strtoupper((string) ($pMap[(string) $p] ?? $pMap[$p] ?? '-'));
                                        if (in_array($v, ['P', 'L', 'A'], true)) {
                                            $totP++;
                                            if ($v === 'P' || $v === 'L') {
                                                $attP++;
                                            }
                                        }
                                        $badgeCls = $v === 'P' ? 'badge-p' : ($v === 'L' ? 'badge-l' : ($v === 'A' ? 'badge-a' : 'badge-info'));
                                    ?>
                                        <td><span class="badge <?= $badgeCls ?>"><?= htmlspecialchars($v, ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <?php endfor; ?>
                                    <td><?= $totP > 0 ? number_format(($attP / $totP) * 100, 1) . '%' : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'marks'): ?>
            <h1 class="section-heading">Internal Marks &amp; Exam Records</h1>
            <p class="section-sub">Your series tests, lab/assignment marks, and semester exam entries.</p>

            <div class="panel" style="margin-bottom:20px;">
                <h2 class="panel-title">Internal Marks</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Internal marks">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Code</th>
                                <th scope="col">Subject / Lab</th>
                                <th scope="col">Series 1 (/20)</th>
                                <th scope="col">Series 2 (/20)</th>
                                <th scope="col">Assign / Lab (/10)</th>
                                <th scope="col">Total (/50)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($classSubjects as $sub):
                                $code = (string) ($sub['code'] ?? '');
                                $m = $myInternals[$code] ?? ['series1' => 0, 'series2' => 0, 'assignment' => 0];
                                $s1 = (int) ($m['series1'] ?? 0);
                                $s2 = (int) ($m['series2'] ?? 0);
                                $asg = (int) ($m['assignment'] ?? 0);
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) ($sub['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= $s1 ?></td>
                                    <td><?= $s2 ?></td>
                                    <td><?= $asg ?></td>
                                    <td><strong><?= ($s1 + $s2 + $asg) ?> / 50</strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel">
                <h2 class="panel-title">Exam Schedule &amp; Results</h2>
                <?php if (empty($myExams)): ?>
                    <p style="color:var(--muted);">No exam entries published yet.</p>
                <?php else: ?>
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
                <?php endif; ?>
            </div>

        <?php elseif ($tab === 'requests'): ?>
            <h1 class="section-heading">Leave &amp; Academic Requests</h1>
            <p class="section-sub">Apply for leave or submit academic requests and track their status.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Submit New Request</h2>
                    <form method="POST" action="?tab=requests">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="submit_request">
                        <div class="field">
                            <label for="req-type">Request Type</label>
                            <select id="req-type" name="req_type">
                                <option value="Leave Request">Leave Request</option>
                                <option value="Bonafide / Certificate">Bonafide / Certificate</option>
                                <option value="Attendance Review">Attendance Review</option>
                                <option value="Lab / Exam Query">Lab / Exam Query</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="req-from">From Date</label>
                            <input type="date" id="req-from" name="from_date" value="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="field">
                            <label for="req-to">To Date</label>
                            <input type="date" id="req-to" name="to_date" value="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="field">
                            <label for="req-reason">Reason / Details</label>
                            <textarea id="req-reason" name="reason" rows="4" minlength="5" maxlength="500" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Submit Request</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">My Requests</h2>
                    <?php if (empty($myRequests)): ?>
                        <p style="color:var(--muted);">No requests submitted yet.</p>
                    <?php else: ?>
                        <div style="display:flex; flex-direction:column; gap:10px;">
                            <?php foreach ($myRequests as $req): ?>
                                <div style="padding:12px 14px; border:1px solid var(--line); border-radius:10px; background:var(--bg);">
                                    <div style="display:flex; justify-content:space-between; gap:8px; margin-bottom:4px;">
                                        <strong><?= htmlspecialchars((string) ($req['type'] ?? 'Request'), ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span class="badge badge-info"><?= htmlspecialchars((string) ($req['status'] ?? 'Pending'), ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <small style="color:var(--muted);"><?= htmlspecialchars((string) ($req['from_date'] ?? '') . ' to ' . ($req['to_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                    <p style="font-size:13.5px; margin-top:4px;"><?= htmlspecialchars((string) ($req['reason'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($tab === 'notices'): ?>
            <h1 class="section-heading">Faculty Notices &amp; Remarks</h1>
            <p class="section-sub">Academic updates, attendance alerts, and lab notices sent to you.</p>

            <div class="panel">
                <?php if (empty($myNotes)): ?>
                    <p style="color:var(--muted);">No notices or remarks posted yet.</p>
                <?php else: ?>
                    <div style="display:flex; flex-direction:column; gap:10px;">
                        <?php foreach ($myNotes as $n): ?>
                            <div style="padding:12px 14px; border:1px solid var(--line); border-radius:10px; background:var(--bg);">
                                <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                                    <strong><?= htmlspecialchars((string) ($n['sender_name'] ?? 'Faculty'), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span class="badge badge-info"><?= htmlspecialchars((string) ($n['category'] ?? 'Notice'), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <p style="font-size:13.5px;"><?= htmlspecialchars((string) ($n['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        <?php elseif ($tab === 'resume'): ?>
            <h1 class="section-heading">ATS-Friendly Resume Builder</h1>
            <p class="section-sub">Create a clean, single-column ATS-compatible resume and print or save as PDF.</p>

            <div class="grid-2">
                <div class="panel no-print">
                    <h2 class="panel-title">Edit Resume Details</h2>
                    <form method="POST" action="?tab=resume">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_resume">
                        <div class="field">
                            <label for="res-head">Target Role / Headline</label>
                            <input type="text" id="res-head" name="headline" value="<?= htmlspecialchars((string) ($savedResume['headline'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="field">
                            <label for="res-email">Email</label>
                            <input type="email" id="res-email" name="email" value="<?= htmlspecialchars((string) ($savedResume['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="field">
                            <label for="res-phone">Phone</label>
                            <input type="text" id="res-phone" name="phone" value="<?= htmlspecialchars((string) ($savedResume['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="field">
                            <label for="res-loc">Location</label>
                            <input type="text" id="res-loc" name="location" value="<?= htmlspecialchars((string) ($savedResume['location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="field">
                            <label for="res-sum">Professional Summary</label>
                            <textarea id="res-sum" name="summary" rows="3" required><?= htmlspecialchars((string) ($savedResume['summary'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                        <div class="field">
                            <label for="res-skills">Technical &amp; Core Skills (comma-separated)</label>
                            <input type="text" id="res-skills" name="skills" value="<?= htmlspecialchars(implode(', ', (array) ($savedResume['skills'] ?? [])), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="field">
                            <label for="res-proj">Projects &amp; Lab Work (one per line)</label>
                            <textarea id="res-proj" name="projects" rows="3"><?= htmlspecialchars(implode("\n", (array) ($savedResume['projects'] ?? [])), ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                        <div class="field">
                            <label for="res-cert">Certifications &amp; Highlights (one per line)</label>
                            <textarea id="res-cert" name="certifications" rows="2"><?= htmlspecialchars(implode("\n", (array) ($savedResume['certifications'] ?? [])), ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <button type="submit" class="btn btn-primary">Save Resume</button>
                            <button type="button" class="btn btn-secondary" id="btn-print-resume">Print / Save PDF</button>
                        </div>
                    </form>
                </div>

                <div class="panel">
                    <div class="ats-sheet" id="ats-preview">
                        <div class="ats-header">
                            <h2 style="margin:0 0 4px; font-size:24px;"><?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?></h2>
                            <div style="font-weight:600; color:#234736;"><?= htmlspecialchars((string) ($savedResume['headline'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                            <div style="font-size:12.5px; color:#495b52; margin-top:4px;">
                                <?= htmlspecialchars((string) ($savedResume['location'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                <?php if (!empty($savedResume['phone'])): ?> · <?= htmlspecialchars((string) $savedResume['phone'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
                                <?php if (!empty($savedResume['email'])): ?> · <?= htmlspecialchars((string) $savedResume['email'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
                            </div>
                        </div>

                        <div class="ats-section-title">Summary</div>
                        <p style="margin:0; font-size:13.5px;"><?= htmlspecialchars((string) ($savedResume['summary'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>

                        <div class="ats-section-title">Education</div>
                        <p style="margin:0; font-size:13.5px;">
                            <strong>Diploma in <?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>)</strong> — Model Polytechnic College, Vadakara<br>
                            Current Standing: <?= htmlspecialchars($semLabel, ENT_QUOTES, 'UTF-8') ?> · Register No: <?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?> · Attendance: <?= number_format((float) $analytics['overall_pct'], 1) ?>%
                        </p>

                        <div class="ats-section-title">Skills</div>
                        <p style="margin:0; font-size:13.5px;">
                            <?= htmlspecialchars(implode(' · ', (array) ($savedResume['skills'] ?? [])), ENT_QUOTES, 'UTF-8') ?>
                        </p>

                        <div class="ats-section-title">Projects &amp; Practical Experience</div>
                        <ul style="margin:4px 0 0; padding-inline-start:18px; font-size:13.5px;">
                            <?php foreach ((array) ($savedResume['projects'] ?? []) as $projLine): ?>
                                <li><?= htmlspecialchars((string) $projLine, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>

                        <div class="ats-section-title">Certifications &amp; Activities</div>
                        <ul style="margin:4px 0 0; padding-inline-start:18px; font-size:13.5px;">
                            <?php foreach ((array) ($savedResume['certifications'] ?? []) as $certLine): ?>
                                <li><?= htmlspecialchars((string) $certLine, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'profile'): ?>
            <h1 class="section-heading">Student Profile</h1>
            <p class="section-sub">Registration details, photo, department enrollment, and session controls.</p>

            <div class="panel">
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
                                <span class="badge badge-p"><?= htmlspecialchars($deptCode . ' · ' . $semLabel, ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        </div>
                    </div>

                    <form action="logout.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn btn-danger">Sign Out of Portal</button>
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
                        <span class="profile-meta-label">Semester</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($semLabel, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Email</span>
                        <span class="profile-meta-value"><?= htmlspecialchars((string) ($student['email'] ?? (strtolower($regNo) . '@mptc.local')), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
    (() => {
        const printBtn = document.getElementById('btn-print-resume');
        printBtn?.addEventListener('click', () => {
            window.print();
        });
    })();
    </script>
</body>

</html>