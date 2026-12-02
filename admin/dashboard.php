<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';

ensureSeedData();
$auth = requireAuth('admin', 'login.php');
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$validTabs = ['overview', 'attendance', 'marks', 'students', 'surveys', 'security'];
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $validTabs, true)) {
    $tab = 'overview';
}

$flashSuccess = '';
$flashError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'mark_attendance') {
            $tab = 'attendance';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $date = trim((string) ($_POST['att_date'] ?? ''));
            $periodsInput = $_POST['periods'] ?? [];

            if ($regNo === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $flashError = 'Please select a valid student and date.';
            } else {
                $cleanPeriods = [];
                for ($p = 1; $p <= 7; $p++) {
                    $val = $periodsInput[(string) $p] ?? 'P';
                    $cleanPeriods[(string) $p] = in_array($val, ['P', 'A', 'L'], true) ? $val : 'P';
                }
                storeUpdate('academics', static function (array $acad) use ($regNo, $date, $cleanPeriods): array {
                    $acad['attendance'][$regNo][$date] = $cleanPeriods;
                    return $acad;
                });
                recordSecurityEvent('ATTENDANCE_UPDATED', $auth['identifier'], "Updated 7-period attendance for {$regNo} on {$date}.");
                $flashSuccess = "Saved 7-period attendance for {$regNo} on {$date}.";
            }
        } elseif ($action === 'save_internal') {
            $tab = 'marks';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $subCode = trim((string) ($_POST['subject_code'] ?? ''));
            $s1 = max(0, min(20, (int) ($_POST['series1'] ?? 0)));
            $s2 = max(0, min(20, (int) ($_POST['series2'] ?? 0)));
            $assign = max(0, min(10, (int) ($_POST['assignment'] ?? 0)));

            if ($regNo === '' || $subCode === '') {
                $flashError = 'Student and subject code are required.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($regNo, $subCode, $s1, $s2, $assign): array {
                    $acad['internals'][$regNo][$subCode] = [
                        'series1' => $s1,
                        'series2' => $s2,
                        'assignment' => $assign,
                    ];
                    return $acad;
                });
                recordSecurityEvent('INTERNALS_UPDATED', $auth['identifier'], "Updated internal marks ({$subCode}) for {$regNo}.");
                $flashSuccess = "Updated internal marks for {$regNo} ({$subCode}).";
            }
        } elseif ($action === 'add_exam') {
            $tab = 'marks';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $subject = trim((string) ($_POST['subject'] ?? ''));
            $examDate = trim((string) ($_POST['exam_date'] ?? ''));
            $session = trim((string) ($_POST['session'] ?? 'FN (09:30 AM)'));
            $grade = trim((string) ($_POST['grade'] ?? 'Pending'));
            $status = trim((string) ($_POST['status'] ?? 'Scheduled'));

            if ($regNo === '' || $code === '' || $subject === '' || $examDate === '') {
                $flashError = 'Please complete all exam fields.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($regNo, $code, $subject, $examDate, $session, $grade, $status): array {
                    $acad['exams'][$regNo][] = [
                        'code' => $code,
                        'subject' => $subject,
                        'exam_date' => $examDate,
                        'session' => $session,
                        'previous_sem_grade' => $grade,
                        'status' => in_array($status, ['Scheduled', 'Passed', 'Published'], true) ? $status : 'Scheduled',
                    ];
                    return $acad;
                });
                recordSecurityEvent('EXAM_ADDED', $auth['identifier'], "Added exam/result {$code} for {$regNo}.");
                $flashSuccess = "Added exam record {$code} for {$regNo}.";
            }
        } elseif ($action === 'add_student') {
            $tab = 'students';
            $regNo = strtoupper(trim((string) ($_POST['reg_no'] ?? '')));
            $name = trim((string) ($_POST['name'] ?? ''));
            $dept = trim((string) ($_POST['department'] ?? 'CE'));
            $sem = trim((string) ($_POST['semester'] ?? 'Semester 4'));
            $pw = (string) ($_POST['password'] ?? '');
            $depts = getDepartmentNames();

            if (!preg_match('/^[A-Z0-9]{4,16}$/', $regNo)) {
                $flashError = 'Register number must be 4–16 alphanumeric characters.';
            } elseif (strlen($name) < 2) {
                $flashError = 'Please enter the student\'s full name.';
            } elseif (!array_key_exists($dept, $depts)) {
                $flashError = 'Invalid department selected.';
            } elseif (strlen($pw) < 8) {
                $flashError = 'Initial password must be at least 8 characters.';
            } else {
                $duplicate = false;
                storeUpdate('users', static function (array $users) use ($regNo, $name, $dept, $sem, $pw, &$duplicate): array {
                    foreach ($users['students'] ?? [] as $stu) {
                        if (strcasecmp($stu['reg_no'], $regNo) === 0) {
                            $duplicate = true;
                            return $users;
                        }
                    }
                    $users['students'][] = [
                        'id' => 'stu-' . bin2hex(random_bytes(4)),
                        'reg_no' => $regNo,
                        'name' => $name,
                        'department' => $dept,
                        'semester' => $sem,
                        'email' => strtolower($regNo) . '@mptc.local',
                        'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
                        'active' => true,
                        'created_at' => date('c'),
                    ];
                    return $users;
                });

                if ($duplicate) {
                    $flashError = "A student with register number {$regNo} already exists.";
                } else {
                    recordSecurityEvent('STUDENT_CREATED', $auth['identifier'], "Added student {$regNo} ({$dept}).");
                    $flashSuccess = "Student {$name} ({$regNo}) added successfully.";
                }
            }
        } elseif ($action === 'reset_student_password') {
            $tab = 'students';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $newPw = (string) ($_POST['new_password'] ?? '');
            if ($regNo === '' || strlen($newPw) < 8) {
                $flashError = 'Select a student and provide a new password (min 8 characters).';
            } else {
                storeUpdate('users', static function (array $users) use ($regNo, $newPw): array {
                    foreach ($users['students'] as &$stu) {
                        if ($stu['reg_no'] === $regNo) {
                            $stu['password_hash'] = password_hash($newPw, PASSWORD_DEFAULT);
                        }
                    }
                    return $users;
                });
                recordSecurityEvent('STUDENT_PASSWORD_RESET', $auth['identifier'], "Reset password for {$regNo}.");
                $flashSuccess = "Password reset for {$regNo}.";
            }
        } elseif ($action === 'toggle_student') {
            $tab = 'students';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            storeUpdate('users', static function (array $users) use ($regNo): array {
                foreach ($users['students'] as &$stu) {
                    if ($stu['reg_no'] === $regNo) {
                        $stu['active'] = empty($stu['active']);
                    }
                }
                return $users;
            });
            recordSecurityEvent('STUDENT_STATUS_TOGGLED', $auth['identifier'], "Toggled active status for {$regNo}.");
            $flashSuccess = "Updated account status for {$regNo}.";
        } elseif ($action === 'create_survey') {
            $tab = 'surveys';
            $title = trim((string) ($_POST['title'] ?? ''));
            $desc = trim((string) ($_POST['description'] ?? ''));
            if (strlen($title) < 4 || strlen($desc) < 8) {
                $flashError = 'Please provide a descriptive survey title and description.';
            } else {
                storeUpdate('surveys', static function (array $sData) use ($title, $desc): array {
                    $sData['surveys'][] = [
                        'id' => 'srv-' . bin2hex(random_bytes(3)),
                        'title' => $title,
                        'description' => $desc,
                        'active' => true,
                        'created_at' => date('c'),
                    ];
                    return $sData;
                });
                recordSecurityEvent('SURVEY_CREATED', $auth['identifier'], "Published survey: {$title}");
                $flashSuccess = 'New student survey published.';
            }
        } elseif ($action === 'toggle_survey') {
            $tab = 'surveys';
            $surveyId = trim((string) ($_POST['survey_id'] ?? ''));
            storeUpdate('surveys', static function (array $sData) use ($surveyId): array {
                foreach ($sData['surveys'] as &$srv) {
                    if ($srv['id'] === $surveyId) {
                        $srv['active'] = empty($srv['active']);
                    }
                }
                return $sData;
            });
            $flashSuccess = 'Survey status updated.';
        } elseif ($action === 'change_admin_password') {
            $tab = 'security';
            $currentPw = (string) ($_POST['current_password'] ?? '');
            $newPw = (string) ($_POST['new_password'] ?? '');
            $confirmPw = (string) ($_POST['confirm_password'] ?? '');

            $usersData = storeRead('users', ['admins' => []]);
            $adminRow = null;
            foreach ($usersData['admins'] as $adm) {
                if ($adm['username'] === $auth['identifier']) {
                    $adminRow = $adm;
                    break;
                }
            }

            if (!$adminRow || !password_verify($currentPw, $adminRow['password_hash'])) {
                $flashError = 'Current admin password is incorrect.';
            } elseif (strlen($newPw) < 10) {
                $flashError = 'New admin password must be at least 10 characters.';
            } elseif ($newPw !== $confirmPw) {
                $flashError = 'New password and confirmation do not match.';
            } else {
                storeUpdate('users', static function (array $users) use ($auth, $newPw): array {
                    foreach ($users['admins'] as &$adm) {
                        if ($adm['username'] === $auth['identifier']) {
                            $adm['password_hash'] = password_hash($newPw, PASSWORD_DEFAULT);
                            $adm['must_change_password'] = false;
                        }
                    }
                    return $users;
                });
                session_regenerate_id(true);
                rotateCsrfToken();
                recordSecurityEvent('ADMIN_PASSWORD_CHANGED', $auth['identifier'], 'Admin password updated securely.');
                $flashSuccess = 'Admin password updated and session ID rotated.';
            }
        } elseif ($action === 'clear_lockouts') {
            $tab = 'security';
            storeWrite('rate_limits', ['buckets' => []]);
            recordSecurityEvent('LOCKOUTS_CLEARED', $auth['identifier'], 'Cleared all login rate-limit lockouts.');
            $flashSuccess = 'All temporary login lockouts have been cleared.';
        }
    }
}

$users = storeRead('users', ['admins' => [], 'students' => []]);
$academics = storeRead('academics', []);
$surveyData = storeRead('surveys', ['surveys' => [], 'responses' => []]);
$auditData = storeRead('audit_log', ['events' => []]);
$rateLimits = storeRead('rate_limits', ['buckets' => []]);
$students = $users['students'] ?? [];
$depts = getDepartmentNames();
$periodSlots = getPeriodSlots();
$csrf = getCsrfToken();

$currentAdmin = null;
foreach ($users['admins'] ?? [] as $adm) {
    if ($adm['username'] === $auth['identifier']) {
        $currentAdmin = $adm;
        break;
    }
}

$studentSummaries = [];
$shortageCount = 0;
foreach ($students as $stu) {
    $analytics = buildStudentAttendanceAnalytics($stu, $academics);
    if ($analytics['overall_pct'] < 75.0) {
        $shortageCount++;
    }
    $studentSummaries[$stu['reg_no']] = $analytics;
}

$selectedStu = $_GET['student'] ?? ($students[0]['reg_no'] ?? '');
$selectedDate = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}
$existingDayPeriods = $academics['attendance'][$selectedStu][$selectedDate] ?? [];

$selectedStuDept = 'CE';
foreach ($students as $stu) {
    if ($stu['reg_no'] === $selectedStu) {
        $selectedStuDept = $stu['department'];
        break;
    }
}
$selectedStuSubjects = $academics['subjects'][$selectedStuDept] ?? [];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
</head>

<body>
    <header class="portal-topbar">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo">
            <div>
                <strong>MPTC Admin Control Panel</strong>
                <small>Model Polytechnic College, Vadakara</small>
            </div>
        </a>
        <div class="portal-userbar">
            <span class="user-chip">🛡 <?= htmlspecialchars($auth['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($auth['identifier'], ENT_QUOTES, 'UTF-8') ?>)</span>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <nav class="portal-tabs" aria-label="Admin dashboard sections">
        <div class="portal-tabs-inner">
            <a class="tab-link" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>📊 Overview</a>
            <a class="tab-link" href="?tab=attendance" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>🗓 7-Period Attendance</a>
            <a class="tab-link" href="?tab=marks" <?= $tab === 'marks' ? 'aria-current="page"' : '' ?>>📝 Internals &amp; Exams</a>
            <a class="tab-link" href="?tab=students" <?= $tab === 'students' ? 'aria-current="page"' : '' ?>>🎓 Students</a>
            <a class="tab-link" href="?tab=surveys" <?= $tab === 'surveys' ? 'aria-current="page"' : '' ?>>📋 Surveys</a>
            <a class="tab-link" href="?tab=security" <?= $tab === 'security' ? 'aria-current="page"' : '' ?>>🔒 Security &amp; Audit</a>
        </div>
    </nav>

    <main class="portal-main">
        <?php if (!empty($currentAdmin['must_change_password'])): ?>
            <div class="alert alert-warning" role="status">
                <strong>Security Reminder:</strong> You are still using the default starter password. Please update it in the
                <a href="?tab=security" style="color:inherit; font-weight:700;">Security &amp; Audit</a> tab.
            </div>
        <?php endif; ?>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success" role="status"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error" role="alert"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($tab === 'overview'): ?>
            <h1 class="section-heading">Administration Overview</h1>
            <p class="section-sub">Real-time academic records, 7-period attendance monitoring, survey responses, and security telemetry.</p>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Registered Students</div>
                    <div class="kpi-val"><?= count($students) ?></div>
                    <div class="kpi-note">Active academic portal accounts</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Attendance Shortage (&lt;75%)</div>
                    <div class="kpi-val"><?= $shortageCount ?></div>
                    <div class="kpi-note">Students requiring attendance review</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Survey Responses</div>
                    <div class="kpi-val"><?= count($surveyData['responses'] ?? []) ?></div>
                    <div class="kpi-note">Across <?= count($surveyData['surveys'] ?? []) ?> published surveys</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Audit Events Logged</div>
                    <div class="kpi-val"><?= count($auditData['events'] ?? []) ?></div>
                    <div class="kpi-note">Auth, lockouts &amp; admin updates</div>
                </div>
            </div>

            <div class="panel">
                <h2 class="panel-title">Student Attendance &amp; Internal Marks Snapshot</h2>
                <p class="panel-sub">Computed across 7 periods/day with BTE-style attendance mark slab (out of 5).</p>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Student attendance summary">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Reg. No</th>
                                <th scope="col">Name</th>
                                <th scope="col">Department</th>
                                <th scope="col">Attended / Total Periods</th>
                                <th scope="col">Overall %</th>
                                <th scope="col">Attendance Mark</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $stu):
                                $sum = $studentSummaries[$stu['reg_no']];
                                $att = $sum['present_count'] + $sum['late_count'];
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($stu['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($stu['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($stu['department'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($stu['semester'], ENT_QUOTES, 'UTF-8') ?>)</td>
                                    <td><?= $att ?> / <?= $sum['total_classes'] ?></td>
                                    <td>
                                        <span class="badge <?= $sum['overall_pct'] >= 75 ? 'badge-p' : 'badge-a' ?>">
                                            <?= number_format($sum['overall_pct'], 1) ?>%
                                        </span>
                                    </td>
                                    <td><?= $sum['attendance_marks']['marks'] ?> / <?= $sum['attendance_marks']['max'] ?></td>
                                    <td>
                                        <a class="btn btn-secondary btn-sm" href="?tab=attendance&amp;student=<?= urlencode($stu['reg_no']) ?>">Mark 7 Periods</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'attendance'): ?>
            <h1 class="section-heading">7-Period Attendance Manager</h1>
            <p class="section-sub">Mark or update Period 1 to Period 7 attendance (Present, Late, Absent) for any student and date.</p>

            <div class="panel">
                <h2 class="panel-title">Load Student &amp; Date</h2>
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:20px;">
                    <input type="hidden" name="tab" value="attendance">
                    <div class="field" style="margin:0;">
                        <label for="sel-stu">Student</label>
                        <select id="sel-stu" name="student">
                            <?php foreach ($students as $stu): ?>
                                <option value="<?= htmlspecialchars($stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>" <?= $selectedStu === $stu['reg_no'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($stu['reg_no'] . ' — ' . $stu['name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="sel-date">Date</label>
                        <input type="date" id="sel-date" name="date" value="<?= htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Day</button>
                    </div>
                </form>

                <form method="POST" action="?tab=attendance&amp;student=<?= urlencode($selectedStu) ?>&amp;date=<?= urlencode($selectedDate) ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="mark_attendance">
                    <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="att_date" value="<?= htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="period-mark-grid" style="margin-bottom:18px;">
                        <?php foreach ($periodSlots as $pNum => $slot):
                            $curVal = $existingDayPeriods[(string) $pNum] ?? 'P';
                        ?>
                            <div class="period-mark-box">
                                <label for="p-<?= $pNum ?>"><?= htmlspecialchars($slot['short'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($slot['start'], ENT_QUOTES, 'UTF-8') ?>)</label>
                                <select id="p-<?= $pNum ?>" name="periods[<?= $pNum ?>]">
                                    <option value="P" <?= $curVal === 'P' ? 'selected' : '' ?>>Present (P)</option>
                                    <option value="L" <?= $curVal === 'L' ? 'selected' : '' ?>>Late (L)</option>
                                    <option value="A" <?= $curVal === 'A' ? 'selected' : '' ?>>Absent (A)</option>
                                </select>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button type="submit" class="btn btn-primary">Save 7-Period Attendance</button>
                </form>
            </div>

        <?php elseif ($tab === 'marks'): ?>
            <h1 class="section-heading">Internal Marks &amp; Exam Control</h1>
            <p class="section-sub">Update Series 1 (20), Series 2 (20), Assignment/Lab (10), and Exam Schedules/Results.</p>

            <div class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:20px;">
                    <input type="hidden" name="tab" value="marks">
                    <div class="field" style="margin:0;">
                        <label for="marks-stu">Select Student</label>
                        <select id="marks-stu" name="student">
                            <?php foreach ($students as $stu): ?>
                                <option value="<?= htmlspecialchars($stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>" <?= $selectedStu === $stu['reg_no'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($stu['reg_no'] . ' — ' . $stu['name'] . ' (' . $stu['department'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Marks</button>
                    </div>
                </form>

                <div class="table-wrapper" tabindex="0" role="region" aria-label="Internal marks editor">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Code</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Series 1 (/20)</th>
                                <th scope="col">Series 2 (/20)</th>
                                <th scope="col">Assignment (/10)</th>
                                <th scope="col">Save</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($selectedStuSubjects as $sub):
                                $m = $academics['internals'][$selectedStu][$sub['code']] ?? ['series1' => 0, 'series2' => 0, 'assignment' => 0];
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($sub['code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($sub['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td colspan="4">
                                        <form method="POST" action="?tab=marks&amp;student=<?= urlencode($selectedStu) ?>" class="form-grid-inline">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="save_internal">
                                            <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="subject_code" value="<?= htmlspecialchars($sub['code'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="number" name="series1" min="0" max="20" value="<?= (int) $m['series1'] ?>" aria-label="Series 1 mark for <?= htmlspecialchars($sub['code'], ENT_QUOTES, 'UTF-8') ?>" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                            <input type="number" name="series2" min="0" max="20" value="<?= (int) $m['series2'] ?>" aria-label="Series 2 mark for <?= htmlspecialchars($sub['code'], ENT_QUOTES, 'UTF-8') ?>" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                            <input type="number" name="assignment" min="0" max="10" value="<?= (int) $m['assignment'] ?>" aria-label="Assignment mark for <?= htmlspecialchars($sub['code'], ENT_QUOTES, 'UTF-8') ?>" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                            <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel">
                <h2 class="panel-title">Add Exam Schedule / Result Entry (<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>)</h2>
                <form method="POST" action="?tab=marks&amp;student=<?= urlencode($selectedStu) ?>" class="form-grid-inline">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="add_exam">
                    <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="field" style="margin:0;">
                        <label for="ex-code">Subject Code</label>
                        <input type="text" id="ex-code" name="code" placeholder="4131" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-sub">Subject Name</label>
                        <input type="text" id="ex-sub" name="subject" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-date">Exam Date</label>
                        <input type="text" id="ex-date" name="exam_date" placeholder="2026-12-15 or Completed" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-sess">Session</label>
                        <input type="text" id="ex-sess" name="session" value="FN (09:30 AM)" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-grade">Result / Grade</label>
                        <input type="text" id="ex-grade" name="grade" value="Pending" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-stat">Status</label>
                        <select id="ex-stat" name="status">
                            <option value="Scheduled">Scheduled</option>
                            <option value="Passed">Passed</option>
                            <option value="Published">Published</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary">Add Exam Record</button>
                    </div>
                </form>
            </div>

        <?php elseif ($tab === 'students'): ?>
            <h1 class="section-heading">Student Accounts</h1>
            <p class="section-sub">Create student portal credentials, reset passwords, or enable/disable existing accounts.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Add New Student</h2>
                    <form method="POST" action="?tab=students">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="add_student">

                        <div class="field">
                            <label for="stu-reg">Register Number</label>
                            <input type="text" id="stu-reg" name="reg_no" placeholder="e.g. 24CE015" required>
                        </div>
                        <div class="field">
                            <label for="stu-name">Full Name</label>
                            <input type="text" id="stu-name" name="name" required>
                        </div>
                        <div class="field">
                            <label for="stu-dept">Department</label>
                            <select id="stu-dept" name="department">
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="stu-sem">Semester</label>
                            <select id="stu-sem" name="semester">
                                <?php for ($s = 1; $s <= 6; $s++): ?>
                                    <option value="Semester <?= $s ?>" <?= $s === 4 ? 'selected' : '' ?>>Semester <?= $s ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="stu-pw">Initial Password (min 8 chars)</label>
                            <input type="password" id="stu-pw" name="password" minlength="8" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Create Student Account</button>
                    </form>

                    <hr style="border:0; border-top:1px solid var(--line); margin:22px 0;">
                    <h2 class="panel-title">Reset Student Password</h2>
                    <form method="POST" action="?tab=students">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="reset_student_password">
                        <div class="field">
                            <label for="rst-stu">Student</label>
                            <select id="rst-stu" name="reg_no">
                                <?php foreach ($students as $stu): ?>
                                    <option value="<?= htmlspecialchars($stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($stu['reg_no'] . ' — ' . $stu['name'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="rst-pw">New Password (min 8 chars)</label>
                            <input type="password" id="rst-pw" name="new_password" minlength="8" required>
                        </div>
                        <button type="submit" class="btn btn-secondary">Reset Password</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Directory</h2>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Student accounts table">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Reg. No</th>
                                    <th scope="col">Name</th>
                                    <th scope="col">Dept</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $stu): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($stu['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars($stu['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($stu['department'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <span class="badge <?= !empty($stu['active']) ? 'badge-p' : 'badge-a' ?>">
                                                <?= !empty($stu['active']) ? 'Active' : 'Disabled' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" action="?tab=students" style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="toggle_student">
                                                <input type="hidden" name="reg_no" value="<?= htmlspecialchars($stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm">
                                                    <?= !empty($stu['active']) ? 'Disable' : 'Enable' ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'surveys'): ?>
            <h1 class="section-heading">Student Surveys &amp; Feedback</h1>
            <p class="section-sub">Publish campus or academic surveys and review student responses.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Create New Survey</h2>
                    <form method="POST" action="?tab=surveys">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="create_survey">
                        <div class="field">
                            <label for="srv-title">Survey Title</label>
                            <input type="text" id="srv-title" name="title" required>
                        </div>
                        <div class="field">
                            <label for="srv-desc">Description / Prompt</label>
                            <textarea id="srv-desc" name="description" rows="4" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Publish Survey</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Active &amp; Published Surveys</h2>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Surveys list">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Survey</th>
                                    <th scope="col">Responses</th>
                                    <th scope="col">Avg Rating</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($surveyData['surveys'] ?? [] as $srv):
                                    $srvResponses = array_values(array_filter($surveyData['responses'] ?? [], static fn($r) => $r['survey_id'] === $srv['id']));
                                    $cnt = count($srvResponses);
                                    $avg = $cnt > 0 ? round(array_sum(array_column($srvResponses, 'rating')) / $cnt, 1) : 0;
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($srv['title'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                            <small style="color:var(--muted);"><?= htmlspecialchars($srv['description'], ENT_QUOTES, 'UTF-8') ?></small>
                                        </td>
                                        <td><?= $cnt ?></td>
                                        <td><?= $cnt > 0 ? "{$avg} / 5" : '—' ?></td>
                                        <td>
                                            <form method="POST" action="?tab=surveys" style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="toggle_survey">
                                                <input type="hidden" name="survey_id" value="<?= htmlspecialchars($srv['id'], ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm">
                                                    <?= !empty($srv['active']) ? 'Close' : 'Reopen' ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'security'): ?>
            <h1 class="section-heading">Security Controls &amp; Audit Log</h1>
            <p class="section-sub">Password rotation, brute-force lockout controls, and live security event history.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Change Admin Password</h2>
                    <form method="POST" action="?tab=security">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="change_admin_password">
                        <div class="field">
                            <label for="cur-pw">Current Password</label>
                            <input type="password" id="cur-pw" name="current_password" autocomplete="current-password" required>
                        </div>
                        <div class="field">
                            <label for="new-pw">New Password (min 10 chars)</label>
                            <input type="password" id="new-pw" name="new_password" autocomplete="new-password" minlength="10" required>
                        </div>
                        <div class="field">
                            <label for="conf-pw">Confirm New Password</label>
                            <input type="password" id="conf-pw" name="confirm_password" autocomplete="new-password" minlength="10" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Update Admin Password</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Hardening Status &amp; Lockouts</h2>
                    <ul style="padding-inline-start:18px; color:var(--muted); font-size:13.5px; display:flex; flex-direction:column; gap:8px; margin-bottom:18px;">
                        <li><strong>Password Hashing:</strong> <code>PASSWORD_DEFAULT</code> (bcrypt/argon2)</li>
                        <li><strong>Session Protection:</strong> HttpOnly + SameSite=Lax + UA binding + 30m idle timeout + periodic ID rotation</li>
                        <li><strong>HTTP Security Headers:</strong> CSP with nonce, <code>X-Frame-Options: DENY</code>, <code>nosniff</code>, <code>no-store</code></li>
                        <li><strong>Brute-Force Defense:</strong> 5 failed attempts triggers 15-minute lockout</li>
                        <li><strong>Active Lockout Buckets:</strong> <?= count($rateLimits['buckets'] ?? []) ?></li>
                    </ul>
                    <form method="POST" action="?tab=security">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="clear_lockouts">
                        <button type="submit" class="btn btn-danger btn-sm">Clear All Lockout Buckets</button>
                    </form>
                </div>
            </div>

            <div class="panel">
                <h2 class="panel-title">Recent Security &amp; Audit Events</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Audit log">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Time</th>
                                <th scope="col">Event</th>
                                <th scope="col">Actor</th>
                                <th scope="col">IP</th>
                                <th scope="col">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($auditData['events'] ?? [], 0, 25) as $ev): ?>
                                <tr>
                                    <td style="white-space:nowrap;"><?= htmlspecialchars($ev['time'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="badge badge-info"><?= htmlspecialchars($ev['event'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><strong><?= htmlspecialchars($ev['actor'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($ev['ip'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($ev['details'], ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </main>
</body>

</html>

