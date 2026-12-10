<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/portal_timetable_exam_ui.php';
require_once __DIR__ . '/../includes/portal_components.php';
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

if (!$student || empty($student['active'])) {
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
$semLabel = trim((string) ($student['semester'] ?? ''));
$semNum = parseSemesterNumber($semLabel);
if ($semNum < 1) {
    $semNum = 1; // neutral fallback instead of silently pretending to be a final-year student
}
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
$periodCount = max(1, count($periodSlots));
$commsData = storeRead('communications', ['notes' => [], 'requests' => []]);
$classSubjects = getSubjectsForClass($deptCode, $semNum, $academics);
if (empty($classSubjects)) {
    $classSubjects = array_slice($academics['subjects'][$deptCode] ?? [], 0, 8);
}

function buildStudentClassTimetable(string $deptCode, int $semNum, array $subjects, array $periodSlots): array
{
    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    $pool = !empty($subjects) ? array_values($subjects) : [['code' => 'GEN101', 'name' => 'Core Lecture', 'type' => 'Theory']];
    $pCnt = max(1, count($periodSlots));
    $schedule = [];
    $idx = 0;
    foreach ($days as $dIdx => $dayName) {
        $schedule[$dayName] = [];
        for ($p = 1; $p <= $pCnt; $p++) {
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
    foreach ($periodSlots as $pNum => $slot) {
        if (preg_match('/^(\d{1,2}):(\d{2})/', (string) ($slot['start'] ?? ''), $sm)
            && preg_match('/^(\d{1,2}):(\d{2})/', (string) ($slot['end'] ?? ''), $em)) {
            $s = ((int) $sm[1] * 60) + (int) $sm[2];
            $e = ((int) $em[1] * 60) + (int) $em[2];
            if ($nowMin >= $s && $nowMin < $e) {
                return (int) $pNum;
            }
        }
    }
    return null;
}

$validTabs = ['overview', 'attendance', 'marks', 'reports', 'materials', 'timetable', 'exams', 'resume', 'profile'];
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $validTabs, true)) {
    $tab = 'overview';
}

$csrf = getCsrfToken();
$flashSuccess = '';
$flashError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'change_own_password') {
    $tab = 'profile';
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Security token mismatch. Please refresh and try again.';
    } else {
        $currentPw = (string) ($_POST['current_password'] ?? '');
        $newPw = (string) ($_POST['new_password'] ?? '');
        $confirmPw = (string) ($_POST['confirm_password'] ?? '');
        if ($currentPw === '' || strlen($newPw) < 8) {
            $flashError = 'Enter your current password and a new password (min 8 characters).';
        } elseif ($newPw !== $confirmPw) {
            $flashError = 'New password and confirmation do not match.';
        } else {
            $errMsg = '';
            $syncedStu = null;
            $newHash = password_hash($newPw, PASSWORD_DEFAULT);
            storeUpdate('users', static function (array $u) use ($regNo, $currentPw, $newHash, &$errMsg, &$syncedStu): array {
                foreach ($u['students'] ?? [] as &$s) {
                    if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) === 0) {
                        if (!password_verify($currentPw, (string) ($s['password_hash'] ?? ''))) {
                            $errMsg = 'Current password is incorrect.';
                            return $u;
                        }
                        $s['password_hash'] = $newHash;
                        $syncedStu = $s;
                        break;
                    }
                }
                unset($s);
                if (!$syncedStu && $errMsg === '') {
                    $errMsg = 'Student account record could not be verified.';
                }
                return $u;
            });
            if ($errMsg !== '') {
                $flashError = $errMsg;
            } else {
                dbRunSync(static function (PDO $pdo) use ($syncedStu, $newHash): void {
                    dbSyncStudent($pdo, $syncedStu);
                    dbUpdateStudentPassword($pdo, (string) ($syncedStu['reg_no'] ?? ''), $newHash);
                });
                if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                    rotateCsrfToken();
                }
                $csrf = getCsrfToken();
                $flashSuccess = 'Your password has been updated.';
            }
        }
    }
}

if (!function_exists('safeCsvCell')) {
    function safeCsvCell(string $val): string
    {
        if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $val;
        }
        return $val;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'save_resume') {
    $tab = 'resume';
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Security token mismatch. Please refresh and try again.';
    } else {
        $rFullName = substr(trim((string) ($_POST['full_name'] ?? $stuName)), 0, 120);
        $rHeadline = substr(trim((string) ($_POST['headline'] ?? '')), 0, 140);
        $rPhone = substr(trim((string) ($_POST['phone'] ?? '')), 0, 40);
        $rEmail = substr(trim((string) ($_POST['email'] ?? '')), 0, 120);
        $rLocation = substr(trim((string) ($_POST['location'] ?? '')), 0, 120);
        $rLinkedin = substr(trim((string) ($_POST['linkedin'] ?? '')), 0, 160);
        $rSummary = substr(trim((string) ($_POST['summary'] ?? '')), 0, 1500);
        $rEduTitle = substr(trim((string) ($_POST['edu_title'] ?? '')), 0, 160);
        $rEduInst = substr(trim((string) ($_POST['edu_inst'] ?? '')), 0, 180);
        $rEduDate = substr(trim((string) ($_POST['edu_date'] ?? '')), 0, 60);
        $rEduGpa = substr(trim((string) ($_POST['edu_gpa'] ?? '')), 0, 60);
        $rEdu2Title = substr(trim((string) ($_POST['edu2_title'] ?? '')), 0, 160);
        $rEdu2Inst = substr(trim((string) ($_POST['edu2_inst'] ?? '')), 0, 180);
        $rEdu2Date = substr(trim((string) ($_POST['edu2_date'] ?? '')), 0, 60);
        $rSkills = substr(trim((string) ($_POST['skills'] ?? '')), 0, 1000);
        $rExpRole = substr(trim((string) ($_POST['exp_role'] ?? '')), 0, 140);
        $rExpOrg = substr(trim((string) ($_POST['exp_org'] ?? '')), 0, 160);
        $rExpDate = substr(trim((string) ($_POST['exp_date'] ?? '')), 0, 60);
        $rExpBullets = substr(trim((string) ($_POST['exp_bullets'] ?? '')), 0, 2000);
        $rProj1Title = substr(trim((string) ($_POST['proj1_title'] ?? '')), 0, 160);
        $rProj1Stack = substr(trim((string) ($_POST['proj1_stack'] ?? '')), 0, 160);
        $rProj1Bullets = substr(trim((string) ($_POST['proj1_bullets'] ?? '')), 0, 1500);
        $rProj2Title = substr(trim((string) ($_POST['proj2_title'] ?? '')), 0, 160);
        $rProj2Stack = substr(trim((string) ($_POST['proj2_stack'] ?? '')), 0, 160);
        $rProj2Bullets = substr(trim((string) ($_POST['proj2_bullets'] ?? '')), 0, 1500);
        $rCerts = substr(trim((string) ($_POST['certifications'] ?? '')), 0, 1500);

        if (strlen($rFullName) < 2) {
            $flashError = 'Please enter your full name for the resume.';
        } else {
            storeUpdate('resumes', static function (array $all) use (
                $regNo, $rFullName, $rHeadline, $rPhone, $rEmail, $rLocation, $rLinkedin,
                $rSummary, $rEduTitle, $rEduInst, $rEduDate, $rEduGpa,
                $rEdu2Title, $rEdu2Inst, $rEdu2Date, $rSkills,
                $rExpRole, $rExpOrg, $rExpDate, $rExpBullets,
                $rProj1Title, $rProj1Stack, $rProj1Bullets,
                $rProj2Title, $rProj2Stack, $rProj2Bullets, $rCerts
            ): array {
                $all[$regNo] = [
                    'full_name' => $rFullName,
                    'headline' => $rHeadline,
                    'phone' => $rPhone,
                    'email' => $rEmail,
                    'location' => $rLocation,
                    'linkedin' => $rLinkedin,
                    'summary' => $rSummary,
                    'edu_title' => $rEduTitle,
                    'edu_inst' => $rEduInst,
                    'edu_date' => $rEduDate,
                    'edu_gpa' => $rEduGpa,
                    'edu2_title' => $rEdu2Title,
                    'edu2_inst' => $rEdu2Inst,
                    'edu2_date' => $rEdu2Date,
                    'skills' => $rSkills,
                    'exp_role' => $rExpRole,
                    'exp_org' => $rExpOrg,
                    'exp_date' => $rExpDate,
                    'exp_bullets' => $rExpBullets,
                    'proj1_title' => $rProj1Title,
                    'proj1_stack' => $rProj1Stack,
                    'proj1_bullets' => $rProj1Bullets,
                    'proj2_title' => $rProj2Title,
                    'proj2_stack' => $rProj2Stack,
                    'proj2_bullets' => $rProj2Bullets,
                    'certifications' => $rCerts,
                    'updated_at' => date('c'),
                ];
                return $all;
            });
            $flashSuccess = 'Your ATS-friendly resume has been saved.';
        }
    }
}

$analytics = buildStudentAttendanceAnalytics($student, $academics);

// Export own CSV report (view/download only for logged-in student)
if ($tab === 'reports' && (($_GET['export'] ?? '') === 'csv')) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="academic_report_' . $regNo . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Register No', 'Name', 'Department', 'Semester', 'Batch', 'Overall Attendance %', 'Eligibility']);
    fputcsv($out, [safeCsvCell($regNo), safeCsvCell($stuName), safeCsvCell($deptCode), safeCsvCell($semLabel), safeCsvCell($batchCode), number_format($analytics['overall_pct'], 1) . '%', $analytics['overall_pct'] >= 75 ? 'Eligible' : 'Shortage']);
    fputcsv($out, []);
    fputcsv($out, ['Subject Code', 'Subject Name', 'Test (/20)', 'Assignment (/10)', 'Schematic (/10)', 'Internal (/50)', 'Attendance %', 'Mode', 'Att Mark (/5)']);
    foreach ($classSubjects as $sub) {
        $asmt = computeStudentSubjectAssessment($student, (string) ($sub['code'] ?? ''), $academics, $analytics);
        fputcsv($out, [
            safeCsvCell((string) ($sub['code'] ?? '')),
            safeCsvCell((string) ($sub['name'] ?? '')),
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
    for ($p = 1; $p <= $periodCount; $p++) {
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
for ($p = 1; $p <= $periodCount; $p++) {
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
    <link rel="stylesheet" href="../assets/portal.css?v=<?= @filemtime(__DIR__ . '/../assets/portal.css') ?: '2' ?>">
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
            display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr));
            gap: 18px; margin-bottom: 20px;
        }
        .bar-list { display: flex; flex-direction: column; gap: 10px; margin-top: 12px; }
        .bar-row {
            display: grid; grid-template-columns: minmax(74px, 96px) 1fr 48px;
            align-items: center; gap: 10px; font-size: 12.5px;
        }
        .bar-track { height: 12px; border-radius: 999px; background: #e6eee9; overflow: hidden; }
        .bar-fill { height: 100%; border-radius: 999px; background: #2b6b4b; }
        .bar-fill-warn { background: #c84b31; }
        .profile-hero {
            display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
            gap: 20px; padding: clamp(16px, 3vw, 22px); border-radius: 14px;
            background: linear-gradient(135deg, #f2f7f4 0%, #ffffff 100%);
            border: 1px solid #c8d7cf; margin-bottom: 20px;
        }
        .profile-identity { display: flex; flex-wrap: wrap; align-items: center; gap: 16px; }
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
            display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr));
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
            <img src="../assets/college-logo.png" alt="MPTC Logo" width="38" height="38">
            <div>
                <strong>MPTC Student Portal</strong>
                <small><?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>) · <?= htmlspecialchars($semLabel, ENT_QUOTES, 'UTF-8') ?> · Batch <?= htmlspecialchars($batchCode, ENT_QUOTES, 'UTF-8') ?></small>
            </div>
        </a>
        <div class="portal-userbar">
            <button type="button" class="sidebar-toggle-btn" id="btn-sidebar-toggle" aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="portal-sidebar">☰ Menu</button>
            <a href="?tab=profile" class="user-chip" style="text-decoration:none; color:#fff;">🎓 <?= htmlspecialchars($stuName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?>)</a>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <div class="sidebar-backdrop" id="sidebar-backdrop" aria-hidden="true"></div>
    <div class="portal-layout">
        <aside class="portal-sidebar" id="portal-sidebar" aria-label="Student portal sections">
            <nav aria-label="Student navigation" style="display:flex; flex-direction:column; gap:4px;">
                <div class="sidebar-section-label">Academic Progress</div>
                <a class="tab-link" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>🏠 Overview</a>
                <a class="tab-link" href="?tab=attendance" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>📊 My Attendance</a>
                <a class="tab-link" href="?tab=marks" <?= $tab === 'marks' ? 'aria-current="page"' : '' ?>>📝 Internal, Assignment &amp; Test Marks</a>
                <a class="tab-link" href="?tab=reports" <?= $tab === 'reports' ? 'aria-current="page"' : '' ?>>📄 Reports</a>

                <div class="sidebar-section-label">Schedules &amp; Exams</div>
                <a class="tab-link" href="?tab=timetable" <?= $tab === 'timetable' ? 'aria-current="page"' : '' ?>>🕒 Timetable</a>
                <a class="tab-link" href="?tab=exams" <?= $tab === 'exams' ? 'aria-current="page"' : '' ?>>🪑 Exams &amp; Seating</a>
                <a class="tab-link" href="?tab=materials" <?= $tab === 'materials' ? 'aria-current="page"' : '' ?>>📚 Notes &amp; Question Banks</a>

                <div class="sidebar-section-label">Career &amp; Account</div>
                <a class="tab-link" href="?tab=resume" <?= $tab === 'resume' ? 'aria-current="page"' : '' ?>>📄 Resume Builder</a>
                <a class="tab-link" href="?tab=profile" <?= $tab === 'profile' ? 'aria-current="page"' : '' ?>>👤 Profile</a>
            </nav>
        </aside>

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
                                <?php for ($p = 1; $p <= $periodCount; $p++):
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
            <p class="section-sub">Monthly, period-wise (P1–P<?= $periodCount ?>), and daily attendance log for <?= htmlspecialchars($regNo, ENT_QUOTES, 'UTF-8') ?>.</p>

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
                    <h2 class="panel-title">Period-Wise Attendance (P1–P<?= $periodCount ?>)</h2>
                    <div class="bar-list">
                        <?php for ($p = 1; $p <= $periodCount; $p++):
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
                <h2 class="panel-title">Daily Period Log (P1–P<?= $periodCount ?>)</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Daily attendance log">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <?php for ($p = 1; $p <= $periodCount; $p++): ?><th scope="col">P<?= $p ?></th><?php endfor; ?>
                                <th scope="col">Day %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($attDaysMap)): ?>
                                <tr><td colspan="<?= $periodCount + 2 ?>" style="color:var(--muted);">No daily attendance records marked yet.</td></tr>
                            <?php else: foreach (array_reverse($attDaysMap, true) as $dKey => $pMap):
                                $attP = 0; $totP = 0;
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $dKey, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <?php for ($p = 1; $p <= $periodCount; $p++):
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
                                    <div style="font-size:12px; font-weight:600; color:var(--accent-dark); background:var(--accent-soft); border:1px solid #cce0d5; border-radius:8px; padding:6px 10px; margin:10px 0 4px;">
                                        👩‍🏫 <?= htmlspecialchars(formatStudyMaterialUploaderRemark($mat), ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                </div>
                                <a class="btn btn-primary btn-sm" href="<?= htmlspecialchars((string) ($mat['url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">View / Download ↗</a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

        <?php elseif ($tab === 'timetable'):
            $stuDiv = strtoupper(trim((string) ($student['division'] ?? 'A'))) ?: 'A';
            $sView = in_array($_GET['sview'] ?? '', ['daily', 'weekly', 'monthly'], true) ? $_GET['sview'] : 'weekly';
            $sYm = trim((string) ($_GET['ym'] ?? date('Y-m')));
            $pubTT = getStudentPublishedTimetable($deptCode, $semNum, $stuDiv, $sYm, $batchCode);
            $dayNames = ttDayNames();
            $clk = $pubTT['clock'];
        ?>
            <h1 class="section-heading">Class Timetable (<?= htmlspecialchars($deptCode . ' · ' . $semLabel . ' · Div ' . $stuDiv, ENT_QUOTES, 'UTF-8') ?>)</h1>
            <p class="section-sub">View your official Daily, Weekly, and Monthly schedule (<?= htmlspecialchars($pubTT['academic_year'], ENT_QUOTES, 'UTF-8') ?>).</p>

            <?php if (!$pubTT['published']): ?>
                <div class="alert alert-warning">Official timetable for <?= htmlspecialchars($deptCode . ' Semester ' . $semNum, ENT_QUOTES, 'UTF-8') ?> is awaiting Admin publication. Showing base curriculum preview below.</div>
            <?php endif; ?>

            <section class="panel">
                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
                    <strong><?= htmlspecialchars($clk['date_label'] . ' · ' . $clk['time_label'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <div style="display:flex; gap:8px;">
                        <a class="btn <?= $sView === 'daily' ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="?tab=timetable&amp;sview=daily">Daily</a>
                        <a class="btn <?= $sView === 'weekly' ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="?tab=timetable&amp;sview=weekly">Weekly</a>
                        <a class="btn <?= $sView === 'monthly' ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="?tab=timetable&amp;sview=monthly&amp;ym=<?= urlencode($sYm) ?>">Monthly</a>
                    </div>
                </div>

                <?php if ($pubTT['published']): ?>
                    <?php if ($sView === 'daily'): ?>
                        <div class="table-wrapper">
                            <table class="portal-table">
                                <thead><tr><th>Period</th><th>Timing</th><th>Subject</th><th>Teacher</th><th>Room / Lab</th></tr></thead>
                                <tbody>
                                    <?php foreach ($pubTT['timeline'] ?? [] as $row):
                                        if (($row['kind'] ?? '') === 'break'):
                                    ?>
                                        <tr class="tt-timeline-break">
                                            <td><strong>Break</strong></td>
                                            <td><?= htmlspecialchars(($row['start'] ?? '') . ' – ' . ($row['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                            <td colspan="3">☕ <?= htmlspecialchars((string) ($row['label'] ?? 'Break'), ENT_QUOTES, 'UTF-8') ?> (Non-Teaching Break)</td>
                                        </tr>
                                    <?php continue; endif;
                                        $pNum = (int) ($row['period'] ?? 1);
                                        $cell = $pubTT['today_classes'][$pNum] ?? null;
                                    ?>
                                        <tr>
                                            <td><strong>P<?= $pNum ?></strong> <?= ($clk['current_period'] === $pNum) ? '<span class="badge badge-p">Now</span>' : '' ?></td>
                                            <td><?= htmlspecialchars(($row['start'] ?? '') . ' – ' . ($row['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= $cell ? htmlspecialchars($cell['code'] . ' — ' . $cell['subject'], ENT_QUOTES, 'UTF-8') : '<span style="color:var(--muted);">Free / Study Hour</span>' ?></td>
                                            <td><?= $cell ? htmlspecialchars($cell['teacher'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                            <td><?= $cell ? htmlspecialchars($cell['room'], ENT_QUOTES, 'UTF-8') : '—' ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php elseif ($sView === 'monthly'): ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
                            <strong><?= htmlspecialchars($pubTT['monthly']['month_label'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <form method="GET" action="" class="form-grid-inline" style="margin:0;">
                                <input type="hidden" name="tab" value="timetable">
                                <input type="hidden" name="sview" value="monthly">
                                <input type="month" name="ym" value="<?= htmlspecialchars($sYm, ENT_QUOTES, 'UTF-8') ?>" class="tbl-input">
                                <button type="submit" class="btn btn-secondary btn-sm">Load</button>
                            </form>
                        </div>
                        <?php renderMonthlyCalendarHtml($pubTT['monthly'], $pubTT['periods']); ?>
                    <?php else: ?>
                        <div class="table-wrapper" tabindex="0" role="region" aria-label="Published weekly timetable">
                            <table class="portal-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Day</th>
                                        <?php foreach ($pubTT['periods'] as $ps => $sl): ?>
                                            <th scope="col">P<?= (int) $ps ?><br><small><?= htmlspecialchars(($sl['start'] ?? '') . '–' . ($sl['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pubTT['working_days'] as $d): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($dayNames[$d] ?? "Day {$d}", ENT_QUOTES, 'UTF-8') ?></strong></td>
                                            <?php foreach ($pubTT['periods'] as $ps => $sl):
                                                $pNum = (int) $ps;
                                                $cell = $pubTT['weekly'][$d][$pNum] ?? null;
                                                $isNow = ($d === $clk['dow'] && $pNum === $clk['current_period']);
                                            ?>
                                                <td>
                                                    <?php if ($cell): ?>
                                                        <div class="tt-slot-card <?= $isNow ? 'active-now' : '' ?>">
                                                            <span class="tt-sub"><?= htmlspecialchars($cell['code'] . ' ' . $cell['subject'], ENT_QUOTES, 'UTF-8') ?></span>
                                                            <div class="tt-meta"><?= htmlspecialchars($cell['teacher'] . ' · ' . $cell['room'], ENT_QUOTES, 'UTF-8') ?></div>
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
                    <?php endif; ?>
                <?php else: ?>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Curriculum fallback schedule">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Day</th>
                                    <?php for ($p = 1; $p <= $periodCount; $p++): ?>
                                        <th scope="col">P<?= $p ?><br><small><?= htmlspecialchars((string) ($periodSlots[$p]['start'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($timetable as $dName => $pRow): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <?php for ($p = 1; $p <= $periodCount; $p++):
                                            $cell = $pRow[$p];
                                        ?>
                                            <td>
                                                <strong><?= htmlspecialchars($cell['code'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                                <small><?= htmlspecialchars($cell['subject'], ENT_QUOTES, 'UTF-8') ?></small>
                                            </td>
                                        <?php endfor; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

        <?php elseif ($tab === 'exams'):
            renderStudentExamSeatingTab($student, $deptCode, $semNum);
        ?>

        <?php elseif ($tab === 'resume'):
            $allResumes = storeRead('resumes', []);
            $savedResume = is_array($allResumes[$regNo] ?? null) ? $allResumes[$regNo] : [];
            $defaultSkills = match ($deptCode) {
                'CT', 'CG' => 'C | Java | Python | HTML5 | CSS3 | JavaScript | SQL | Linux | Git',
                'BM' => 'Biomedical Instrumentation | Biosignal Analysis | Medical Imaging | Circuit Design | Lab Safety',
                'EL' => 'Analog & Digital Electronics | Embedded C | Microcontrollers | PCB Design | MATLAB',
                'EE' => 'Electrical Machines | Power Electronics | PLC & Automation | Electrical CAD | Wiring & Testing',
                default => 'Engineering Fundamentals | Technical Documentation | Problem Solving | Team Collaboration',
            };
            $resData = array_merge([
                'full_name' => $stuName,
                'headline' => "Diploma in {$deptName} Student",
                'phone' => (string) ($student['mobile'] ?? '+91 90000 00000'),
                'email' => (string) ($student['email'] ?? strtolower($regNo) . '@mptc.local'),
                'location' => 'Vadakara, Kozhikode, Kerala',
                'linkedin' => 'linkedin.com/in/' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $stuName)),
                'summary' => "Detail-oriented {$deptName} diploma student ({$semLabel}) at Model Polytechnic College, Vadakara. Strong foundation in core engineering coursework, hands-on laboratory practice, and collaborative technical projects.",
                'edu_title' => "Diploma in {$deptName}",
                'edu_inst' => 'Model Polytechnic College, Vadakara (BTE Kerala)',
                'edu_date' => '2024 – Present',
                'edu_gpa' => $semLabel . ' · Reg: ' . $regNo,
                'edu2_title' => 'SSLC / Higher Secondary Education',
                'edu2_inst' => 'Kerala Board of Public Examinations',
                'edu2_date' => '2024',
                'skills' => $defaultSkills,
                'exp_role' => 'Industrial Training / Lab Intern',
                'exp_org' => 'Department Laboratory & Mini-Project Team, Vadakara',
                'exp_date' => '2025 – Present',
                'exp_bullets' => "Completed hands-on practical lab sessions in {$deptName}.\nCollaborated with peers on testing, troubleshooting, and technical documentation.\nMaintained lab safety standards and structured project reports.",
                'proj1_title' => "{$deptName} Academic Mini Project",
                'proj1_stack' => ($deptCode === 'CT' || $deptCode === 'CG') ? 'PHP, MySQL, HTML/CSS, JavaScript' : 'Hardware Prototype & Lab Testing',
                'proj1_bullets' => "Designed and implemented a working academic module aligned with BTE Kerala syllabus.\nVerified functionality through structured test cases and faculty review.",
                'proj2_title' => '',
                'proj2_stack' => '',
                'proj2_bullets' => '',
                'certifications' => "Diploma Coursework — Model Polytechnic College, Vadakara\nActive Participation in Technical Workshops & Seminar",
            ], $savedResume);
            $splitLines = static fn(string $raw): array => array_values(array_filter(
                array_map('trim', preg_split('/\r\n|\r|\n/', $raw) ?: []),
                static fn(string $x): bool => $x !== ''
            ));
        ?>
            <div class="no-print">
                <h1 class="section-heading">ATS-Friendly Resume Builder</h1>
                <p class="section-sub">Edit your personal details below to generate a clean, single-column ATS resume in exact standard section order: Summary → Education → Skills → Experience → Projects → Certifications.</p>
                <?php if ($flashSuccess !== ''): ?><div class="alert alert-success"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <?php if ($flashError !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
            </div>

            <div class="resume-workspace">
                <section class="panel no-print resume-editor-panel">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
                        <h2 class="panel-title" style="margin:0;">Edit Resume Details</h2>
                        <button type="button" id="btn-print-resume" class="btn btn-secondary btn-sm">🖨 Print / Save PDF</button>
                    </div>
                    <form method="POST" action="?tab=resume" id="resume-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_resume">

                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="res-name">Full Name</label>
                                <input type="text" id="res-name" name="full_name" data-preview="pv-name" value="<?= htmlspecialchars($resData['full_name'], ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="field">
                                <label for="res-head">Role / Headline</label>
                                <input type="text" id="res-head" name="headline" data-preview="pv-headline" value="<?= htmlspecialchars($resData['headline'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>

                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="res-phone">Phone</label>
                                <input type="text" id="res-phone" name="phone" data-preview="pv-phone" value="<?= htmlspecialchars($resData['phone'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="res-email">Email</label>
                                <input type="email" id="res-email" name="email" data-preview="pv-email" value="<?= htmlspecialchars($resData['email'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>

                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="res-loc">Location</label>
                                <input type="text" id="res-loc" name="location" data-preview="pv-loc" value="<?= htmlspecialchars($resData['location'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="res-link">LinkedIn / GitHub</label>
                                <input type="text" id="res-link" name="linkedin" data-preview="pv-link" value="<?= htmlspecialchars($resData['linkedin'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>

                        <div class="field">
                            <label for="res-sum">1. Professional Summary</label>
                            <textarea id="res-sum" name="summary" rows="3" data-preview="pv-summary"><?= htmlspecialchars($resData['summary'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>

                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="res-edu1">2. Education (Diploma / Degree)</label>
                                <input type="text" id="res-edu1" name="edu_title" data-preview="pv-edu1-title" value="<?= htmlspecialchars($resData['edu_title'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="res-edu1-dt">Dates</label>
                                <input type="text" id="res-edu1-dt" name="edu_date" data-preview="pv-edu1-date" value="<?= htmlspecialchars($resData['edu_date'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="res-edu1-inst">College / Institution</label>
                                <input type="text" id="res-edu1-inst" name="edu_inst" data-preview="pv-edu1-inst" value="<?= htmlspecialchars($resData['edu_inst'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="res-edu1-gpa">Semester / GPA / Score</label>
                                <input type="text" id="res-edu1-gpa" name="edu_gpa" data-preview="pv-edu1-gpa" value="<?= htmlspecialchars($resData['edu_gpa'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>

                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="res-edu2">Previous Education (Optional)</label>
                                <input type="text" id="res-edu2" name="edu2_title" data-preview="pv-edu2-title" value="<?= htmlspecialchars($resData['edu2_title'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="res-edu2-inst">School / Board</label>
                                <input type="text" id="res-edu2-inst" name="edu2_inst" data-preview="pv-edu2-inst" value="<?= htmlspecialchars($resData['edu2_inst'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="res-edu2-dt">Year</label>
                                <input type="text" id="res-edu2-dt" name="edu2_date" data-preview="pv-edu2-date" value="<?= htmlspecialchars($resData['edu2_date'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>

                        <div class="field">
                            <label for="res-skills">3. Skills (separate with | )</label>
                            <textarea id="res-skills" name="skills" rows="2" data-preview="pv-skills"><?= htmlspecialchars($resData['skills'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>

                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="res-exp-role">4. Experience / Internship Role</label>
                                <input type="text" id="res-exp-role" name="exp_role" data-preview="pv-exp-role" value="<?= htmlspecialchars($resData['exp_role'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="res-exp-dt">Dates</label>
                                <input type="text" id="res-exp-dt" name="exp_date" data-preview="pv-exp-date" value="<?= htmlspecialchars($resData['exp_date'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                        <div class="field">
                            <label for="res-exp-org">Organization &amp; Location</label>
                            <input type="text" id="res-exp-org" name="exp_org" data-preview="pv-exp-org" value="<?= htmlspecialchars($resData['exp_org'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="field">
                            <label for="res-exp-bul">Experience Bullet Points (one per line)</label>
                            <textarea id="res-exp-bul" name="exp_bullets" rows="3" data-bullets="pv-exp-bullets"><?= htmlspecialchars($resData['exp_bullets'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>

                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="res-p1-t">5. Project 1 Title</label>
                                <input type="text" id="res-p1-t" name="proj1_title" data-preview="pv-p1-title" value="<?= htmlspecialchars($resData['proj1_title'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="res-p1-s">Tech Stack</label>
                                <input type="text" id="res-p1-s" name="proj1_stack" data-preview="pv-p1-stack" value="<?= htmlspecialchars($resData['proj1_stack'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                        <div class="field">
                            <label for="res-p1-b">Project 1 Bullet Points (one per line)</label>
                            <textarea id="res-p1-b" name="proj1_bullets" rows="2" data-bullets="pv-p1-bullets"><?= htmlspecialchars($resData['proj1_bullets'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>

                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="res-p2-t">Project 2 Title (Optional)</label>
                                <input type="text" id="res-p2-t" name="proj2_title" data-preview="pv-p2-title" value="<?= htmlspecialchars($resData['proj2_title'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="res-p2-s">Tech Stack</label>
                                <input type="text" id="res-p2-s" name="proj2_stack" data-preview="pv-p2-stack" value="<?= htmlspecialchars($resData['proj2_stack'], ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                        <div class="field">
                            <label for="res-p2-b">Project 2 Bullet Points (one per line)</label>
                            <textarea id="res-p2-b" name="proj2_bullets" rows="2" data-bullets="pv-p2-bullets"><?= htmlspecialchars($resData['proj2_bullets'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>

                        <div class="field">
                            <label for="res-certs">6. Certifications (one per line)</label>
                            <textarea id="res-certs" name="certifications" rows="3" data-bullets="pv-certs-bullets"><?= htmlspecialchars($resData['certifications'], ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary" style="width:100%;">Save My Resume</button>
                    </form>
                </section>

                <article class="ats-resume-sheet" aria-label="ATS-Friendly Resume Preview">
                    <div class="ats-bar-top"></div>
                    <div class="ats-sheet-inner">
                        <header class="ats-header">
                            <div class="ats-avatar">
                                <?php if ($photoPath !== ''): ?>
                                    <img src="<?= htmlspecialchars($photoPath, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($resData['full_name'], ENT_QUOTES, 'UTF-8') ?>">
                                <?php else: ?>
                                    <span><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h2 class="ats-name" id="pv-name"><?= htmlspecialchars($resData['full_name'], ENT_QUOTES, 'UTF-8') ?></h2>
                                <p class="ats-headline" id="pv-headline"><?= htmlspecialchars($resData['headline'], ENT_QUOTES, 'UTF-8') ?></p>
                                <div class="ats-contact-row">
                                    <span class="ats-contact-item">📞 <span id="pv-phone"><?= htmlspecialchars($resData['phone'], ENT_QUOTES, 'UTF-8') ?></span></span>
                                    <span class="ats-contact-item">✉ <span id="pv-email"><?= htmlspecialchars($resData['email'], ENT_QUOTES, 'UTF-8') ?></span></span>
                                    <span class="ats-contact-item">📍 <span id="pv-loc"><?= htmlspecialchars($resData['location'], ENT_QUOTES, 'UTF-8') ?></span></span>
                                    <span class="ats-contact-item">🔗 <span id="pv-link"><?= htmlspecialchars($resData['linkedin'], ENT_QUOTES, 'UTF-8') ?></span></span>
                                </div>
                            </div>
                        </header>

                        <section class="ats-section">
                            <div class="ats-sec-head">
                                <span class="ats-sec-icon" aria-hidden="true">👤</span>
                                <h3 class="ats-sec-title">Professional Summary</h3>
                            </div>
                            <p class="ats-summary-text" id="pv-summary"><?= htmlspecialchars($resData['summary'], ENT_QUOTES, 'UTF-8') ?></p>
                        </section>

                        <section class="ats-section">
                            <div class="ats-sec-head">
                                <span class="ats-sec-icon" aria-hidden="true">🎓</span>
                                <h3 class="ats-sec-title">Education</h3>
                            </div>
                            <div class="ats-entry">
                                <div class="ats-entry-top">
                                    <span class="ats-entry-title" id="pv-edu1-title"><?= htmlspecialchars($resData['edu_title'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="ats-entry-date" id="pv-edu1-date"><?= htmlspecialchars($resData['edu_date'], ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <div class="ats-entry-sub" id="pv-edu1-inst"><?= htmlspecialchars($resData['edu_inst'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="ats-entry-sub" id="pv-edu1-gpa"><?= htmlspecialchars($resData['edu_gpa'], ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                            <?php if ($resData['edu2_title'] !== ''): ?>
                                <div class="ats-entry">
                                    <div class="ats-entry-top">
                                        <span class="ats-entry-title" id="pv-edu2-title"><?= htmlspecialchars($resData['edu2_title'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="ats-entry-date" id="pv-edu2-date"><?= htmlspecialchars($resData['edu2_date'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <div class="ats-entry-sub" id="pv-edu2-inst"><?= htmlspecialchars($resData['edu2_inst'], ENT_QUOTES, 'UTF-8') ?></div>
                                </div>
                            <?php endif; ?>
                        </section>

                        <section class="ats-section">
                            <div class="ats-sec-head">
                                <span class="ats-sec-icon" aria-hidden="true">&lt;/&gt;</span>
                                <h3 class="ats-sec-title">Skills</h3>
                            </div>
                            <div class="ats-skills-line" id="pv-skills"><?= htmlspecialchars($resData['skills'], ENT_QUOTES, 'UTF-8') ?></div>
                        </section>

                        <section class="ats-section">
                            <div class="ats-sec-head">
                                <span class="ats-sec-icon" aria-hidden="true">💼</span>
                                <h3 class="ats-sec-title">Experience</h3>
                            </div>
                            <div class="ats-entry">
                                <div class="ats-entry-top">
                                    <span class="ats-entry-title" id="pv-exp-role"><?= htmlspecialchars($resData['exp_role'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="ats-entry-date" id="pv-exp-date"><?= htmlspecialchars($resData['exp_date'], ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <div class="ats-entry-sub" id="pv-exp-org"><?= htmlspecialchars($resData['exp_org'], ENT_QUOTES, 'UTF-8') ?></div>
                                <ul class="ats-bullets" id="pv-exp-bullets">
                                    <?php foreach ($splitLines($resData['exp_bullets']) as $b): ?>
                                        <li><?= htmlspecialchars($b, ENT_QUOTES, 'UTF-8') ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </section>

                        <section class="ats-section">
                            <div class="ats-sec-head">
                                <span class="ats-sec-icon" aria-hidden="true">🚀</span>
                                <h3 class="ats-sec-title">Projects</h3>
                            </div>
                            <div class="ats-entry">
                                <div class="ats-entry-top">
                                    <span class="ats-entry-title"><span id="pv-p1-title"><?= htmlspecialchars($resData['proj1_title'], ENT_QUOTES, 'UTF-8') ?></span> | <em style="font-weight:500;" id="pv-p1-stack"><?= htmlspecialchars($resData['proj1_stack'], ENT_QUOTES, 'UTF-8') ?></em></span>
                                </div>
                                <ul class="ats-bullets" id="pv-p1-bullets">
                                    <?php foreach ($splitLines($resData['proj1_bullets']) as $b): ?>
                                        <li><?= htmlspecialchars($b, ENT_QUOTES, 'UTF-8') ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                            <?php if ($resData['proj2_title'] !== ''): ?>
                                <div class="ats-entry">
                                    <div class="ats-entry-top">
                                        <span class="ats-entry-title"><span id="pv-p2-title"><?= htmlspecialchars($resData['proj2_title'], ENT_QUOTES, 'UTF-8') ?></span> | <em style="font-weight:500;" id="pv-p2-stack"><?= htmlspecialchars($resData['proj2_stack'], ENT_QUOTES, 'UTF-8') ?></em></span>
                                    </div>
                                    <ul class="ats-bullets" id="pv-p2-bullets">
                                        <?php foreach ($splitLines($resData['proj2_bullets']) as $b): ?>
                                            <li><?= htmlspecialchars($b, ENT_QUOTES, 'UTF-8') ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                        </section>

                        <section class="ats-section">
                            <div class="ats-sec-head">
                                <span class="ats-sec-icon" aria-hidden="true">🏅</span>
                                <h3 class="ats-sec-title">Certifications</h3>
                            </div>
                            <ul class="ats-bullets" id="pv-certs-bullets">
                                <?php foreach ($splitLines($resData['certifications']) as $b): ?>
                                    <li><?= htmlspecialchars($b, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    </div>
                    <div class="ats-bar-bottom"></div>
                </article>
            </div>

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

            <?php renderSelfChangePasswordPanel([
                'id_prefix' => 'stu-self-pw',
                'heading' => 'Change My Password',
                'form_action_url' => '?tab=profile',
                'action_name' => 'change_own_password',
                'csrf' => $csrf,
            ]); ?>
        <?php endif; ?>
        </main>
    </div>

    <script src="../assets/portal-ui.js?v=<?= @filemtime(__DIR__ . '/../assets/portal-ui.js') ?: '2' ?>" defer></script>
    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
    (() => {
        document.getElementById('btn-print-student-report')?.addEventListener('click', () => window.print());
        document.getElementById('btn-print-resume')?.addEventListener('click', () => window.print());
        document.querySelectorAll('.btn-print-student-slip').forEach((b) => b.addEventListener('click', () => window.print()));
        document.querySelectorAll('[data-preview]').forEach((el) => {
            el.addEventListener('input', () => {
                const target = document.getElementById(el.getAttribute('data-preview'));
                if (target) target.textContent = el.value;
            });
        });
        document.querySelectorAll('[data-bullets]').forEach((el) => {
            el.addEventListener('input', () => {
                const ul = document.getElementById(el.getAttribute('data-bullets'));
                if (!ul) return;
                ul.textContent = '';
                el.value.split(/\r?\n/).map(s => s.trim()).filter(Boolean).forEach((line) => {
                    const li = document.createElement('li');
                    li.textContent = line;
                    ul.appendChild(li);
                });
            });
        });
    })();
    </script>
</body>

</html>
