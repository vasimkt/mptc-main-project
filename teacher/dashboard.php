<?php
require_once __DIR__ . '/../includes/faculty_service.php';
require_once __DIR__ . '/../includes/portal_timetable_exam_ui.php';

ensureSeedData();
$auth = requireAuth('teacher', '../login/teacher-login.php');
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$users = storeRead('users', ['teachers' => [], 'students' => [], 'parents' => [], 'admins' => []]);
$teacher = null;
foreach ($users['teachers'] ?? [] as $tch) {
    $staffId = (string) ($tch['staff_id'] ?? '');
    if ($staffId !== '' && strcasecmp($staffId, (string) $auth['identifier']) === 0) {
        $teacher = $tch;
        if (empty($teacher['name']) && !empty($teacher['full_name'])) {
            $teacher['name'] = (string) $teacher['full_name'];
        }
        if (empty($teacher['full_name']) && !empty($teacher['name'])) {
            $teacher['full_name'] = (string) $teacher['name'];
        }
        break;
    }
}

if (!$teacher) {
    destroyAuthSession();
    header('Location: ../login/teacher-login.php');
    exit;
}

$academics = storeRead('academics', []);
$perms = getFacultyRolePermissions($teacher, $academics);
$roleName = $perms['role'];
$teacherStaffId = (string) ($teacher['staff_id'] ?? '');
$displayName = (string) ($teacher['full_name'] ?? $teacher['name'] ?? 'Faculty');
$teacherDept = normalizeDeptCode((string) ($teacher['department'] ?? 'CT'));
$depts = getDepartmentNames($academics);
$deptName = $depts[$teacherDept] ?? $teacherDept;
$periodSlots = getPeriodSlots();

$allowedTabs = ['overview', 'timetable', 'attendance', 'marks', 'lessons', 'materials', 'my_attendance'];
if ($roleName === 'HOD') {
    $allowedTabs[] = 'dept_timetable';
}
if ($perms['can_view_class_reports'] || $perms['can_view_all_reports'] || $perms['full_dept_access']) {
    $allowedTabs[] = 'reports';
}
if ($perms['can_manage_subjects'] || $perms['can_assign_subjects'] || $perms['can_manage_batches'] || $perms['can_manage_labs'] || $perms['can_assign_class_tutors'] || $perms['can_manage_departments']) {
    $allowedTabs[] = 'structure';
}
$allowedTabs[] = 'profile';

$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'overview';
}

handleHODTimetableExport($tab, $perms, $teacherDept, $users);

$flashSuccess = '';
$flashError = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $res = handleFacultyPostAction($teacher, $perms, $tab);
    $flashSuccess = $res['success'];
    $flashError = $res['error'];
    // Reload fresh stores after mutation
    $users = storeRead('users', ['teachers' => [], 'students' => [], 'parents' => [], 'admins' => []]);
    $academics = storeRead('academics', []);
    $depts = getDepartmentNames($academics);
    foreach ($users['teachers'] ?? [] as $tch) {
        if (strcasecmp((string) ($tch['staff_id'] ?? ''), $teacherStaffId) === 0) {
            $teacher = $tch;
            break;
        }
    }
    $perms = getFacultyRolePermissions($teacher, $academics);
}

$csrf = getCsrfToken();
$allStudents = $users['students'] ?? [];
$allTeachers = $users['teachers'] ?? [];
$accessibleClasses = getAccessibleClassesForTeacher($teacher, $perms, $academics);
$teacherAssignments = getTeacherAssignedAssignments($teacher, $academics);

// Resolve selected class (dept + sem)
$selectedClassId = trim((string) ($_GET['class_id'] ?? ''));
$selectedClass = null;
foreach ($accessibleClasses as $c) {
    if ($c['class_id'] === $selectedClassId) {
        $selectedClass = $c;
        break;
    }
}
if (!$selectedClass && !empty($accessibleClasses)) {
    $selectedClass = $accessibleClasses[0];
}
$selDept = $selectedClass ? $selectedClass['department'] : $teacherDept;
$selSem = $selectedClass ? (int) $selectedClass['semester'] : 6;
$selClassId = makeClassId($selDept, $selSem);

$classSubjects = getAccessibleSubjectsForClass($teacher, $perms, $selDept, $selSem, $academics);
$selSubjectCode = strtoupper(trim((string) ($_GET['subject'] ?? '')));
$validSubCodes = array_map(static fn($s) => strtoupper((string) ($s['code'] ?? '')), $classSubjects);
if ($selSubjectCode === '' || !in_array($selSubjectCode, $validSubCodes, true)) {
    $selSubjectCode = $validSubCodes[0] ?? '';
}

$classBatches = getClassBatches($selDept, $selSem, $academics);
$selBatch = strtoupper(trim((string) ($_GET['batch'] ?? 'ALL'))) ?: 'ALL';
$attDate = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
    $attDate = date('Y-m-d');
}
$selPeriod = max(1, min(7, (int) ($_GET['period'] ?? 1)));

$classStudents = resolveTeacherStudentsForScope($allStudents, $selDept, $selSem, $selBatch);
$allClassStudents = resolveTeacherStudentsForScope($allStudents, $selDept, $selSem, 'ALL');

// CSV Export for Reports tab
if ($tab === 'reports' && in_array('reports', $allowedTabs, true) && (($_GET['export'] ?? '') === 'csv')) {
    $repDept = $perms['full_college_access']
        ? normalizeDeptCode((string) ($_GET['rep_dept'] ?? $selDept))
        : ($perms['full_dept_access'] ? $teacherDept : $selDept);
    $repSem = (int) ($_GET['rep_sem'] ?? $selSem);
    if (!$perms['full_dept_access'] && !$perms['full_college_access'] && !empty($perms['tutor_classes'])) {
        $tc0 = $perms['tutor_classes'][0];
        $repDept = normalizeDeptCode((string) $tc0['department']);
        $repSem = (int) $tc0['semester'];
    }
    $repStudents = resolveTeacherStudentsForScope($allStudents, $repDept, $repSem, 'ALL');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="class_report_' . $repDept . '_S' . $repSem . '.csv"');
    $safeCsv = static function (string $v): string {
        return ($v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) ? "'" . $v : $v;
    };
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Reg No', 'Student Name', 'Department', 'Semester', 'Batch', 'Present', 'Late', 'Absent', 'Total Periods', 'Attendance %', 'Att Mark (/5)', 'Eligibility']);
    foreach ($repStudents as $stu) {
        $an = buildStudentAttendanceAnalytics($stu, $academics);
        fputcsv($out, [
            $safeCsv((string) $stu['reg_no']),
            $safeCsv((string) ($stu['name'] ?? '')),
            $safeCsv($repDept),
            'Semester ' . $repSem,
            $safeCsv((string) ($stu['batch'] ?? 'B1')),
            $an['present_count'],
            $an['late_count'],
            $an['absent_count'],
            $an['total_classes'],
            number_format($an['overall_pct'], 1) . '%',
            $an['attendance_marks']['marks'] . '/5',
            $an['overall_pct'] >= 75 ? 'Eligible' : 'Shortage',
        ]);
    }
    fclose($out);
    exit;
}

$materialsList = getStudyMaterials();
$driveLinks = getDriveHubLinks();
$myLessonPlans = $perms['full_dept_access'] || $perms['full_college_access']
    ? getLessonPlans(['department' => $perms['full_college_access'] ? '' : $teacherDept])
    : getLessonPlans(['staff_id' => $teacherStaffId]);
$mySelfAttendance = getTeacherSelfAttendance($teacherStaffId);
krsort($mySelfAttendance);
$allTeacherAttendance = getTeacherSelfAttendance();
$commsData = storeRead('communications', ['notes' => []]);

$photoPath = trim((string) ($teacher['photo_path'] ?? ''));
$initials = strtoupper(substr($displayName, 0, 1)) ?: 'F';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Portal (<?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?>) | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
    <style nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
        .role-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            background: var(--accent-soft);
            color: var(--accent-dark);
            font-weight: 700;
            font-size: 12.5px;
            border: 1px solid #b8cec2;
        }
        .scope-banner {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 18px;
            border-radius: 14px;
            background: #edf6f1;
            border: 1px solid #b5cfc0;
            margin-bottom: 20px;
        }
        .att-counter-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 14px;
            border-radius: 999px;
            background: #fff;
            border: 1px solid #96a89f;
            font-size: 13px;
            font-weight: 700;
            color: var(--accent-dark);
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
                <strong>MPTC Faculty Portal</strong>
                <small><?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?>) · <?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?></small>
            </div>
        </a>
        <div class="portal-userbar">
            <a href="../resources.php" class="btn btn-secondary btn-sm">📚 Notes &amp; Q-Banks</a>
            <a href="?tab=profile" class="user-chip" style="text-decoration:none; color:#fff;">👩‍🏫 <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?>)</a>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <nav class="portal-tabs" aria-label="Faculty portal sections">
        <div class="portal-tabs-inner">
            <a class="tab-link" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>🏠 Overview</a>
            <a class="tab-link" href="?tab=timetable" <?= $tab === 'timetable' ? 'aria-current="page"' : '' ?>>🕒 My Timetable</a>
            <?php if (in_array('dept_timetable', $allowedTabs, true)): ?>
                <a class="tab-link" href="?tab=dept_timetable" <?= $tab === 'dept_timetable' ? 'aria-current="page"' : '' ?>>📅 Dept Timetables</a>
            <?php endif; ?>
            <a class="tab-link" href="?tab=attendance" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>☑ Period Attendance</a>
            <a class="tab-link" href="?tab=marks" <?= $tab === 'marks' ? 'aria-current="page"' : '' ?>>📝 Marks &amp; Assessments</a>
            <a class="tab-link" href="?tab=lessons" <?= $tab === 'lessons' ? 'aria-current="page"' : '' ?>>📖 Lesson Plans</a>
            <a class="tab-link" href="?tab=materials" <?= $tab === 'materials' ? 'aria-current="page"' : '' ?>>📁 Notes &amp; Question Banks</a>
            <a class="tab-link" href="?tab=my_attendance" <?= $tab === 'my_attendance' ? 'aria-current="page"' : '' ?>>🕒 My Attendance</a>
            <?php if (in_array('reports', $allowedTabs, true)): ?>
                <a class="tab-link" href="?tab=reports" <?= $tab === 'reports' ? 'aria-current="page"' : '' ?>>📊 Reports <?= $roleName === 'Class Tutor' ? '(Tutor Class)' : '' ?></a>
            <?php endif; ?>
            <?php if (in_array('structure', $allowedTabs, true)): ?>
                <a class="tab-link" href="?tab=structure" <?= $tab === 'structure' ? 'aria-current="page"' : '' ?>>🏛 Structure &amp; Assignments</a>
            <?php endif; ?>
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

        <div class="hierarchy-trail" aria-label="Academic relationship chain">
            <span>🏛 <?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sep">→</span>
            <span>🏫 <?= htmlspecialchars($selClassId, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="sep">→</span>
            <span>🧩 <?= count($classBatches) ?> Internal Batches</span>
            <span class="sep">→</span>
            <span>📚 <?= count($teacherAssignments) ?> Assigned Subject(s)</span>
            <span class="sep">→</span>
            <span>🎓 <?= count($allClassStudents) ?> Class Student(s)</span>
        </div>

        <?php if ($tab === 'overview'):
            $liveTch = getTeacherTimetableBundle($teacherStaffId, '', '', false);
            $liveCur = $liveTch['current_class'];
            $liveClk = $liveTch['clock'];
        ?>
            <h1 class="section-heading">Welcome, <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="section-sub">
                <span class="role-pill"><?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?></span>
                <span style="margin-left:8px;"><?= htmlspecialchars($perms['label'], ENT_QUOTES, 'UTF-8') ?></span>
            </p>

            <div class="live-status-banner <?= $liveCur ? '' : 'free' ?>">
                <div>
                    <span class="live-pill"><?= htmlspecialchars($liveClk['date_label'] . ' · ' . $liveClk['time_label'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($liveCur): ?>
                        <div style="font-size:18px; font-weight:700; margin-top:6px;">
                            Ongoing Period P<?= (int) $liveCur['period'] ?>: <?= htmlspecialchars($liveCur['subject_code'] . ' — ' . $liveCur['subject_name'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div style="font-size:13.5px; opacity:0.9;">Class: <?= htmlspecialchars($liveCur['class_label'] . ' · Room: ' . $liveCur['room_code'], ENT_QUOTES, 'UTF-8') ?> · <?= (int) $liveClk['remaining_minutes'] ?> min remaining</div>
                    <?php else: ?>
                        <div style="font-size:18px; font-weight:700; margin-top:6px;">Currently Free</div>
                        <div style="font-size:13.5px; opacity:0.9;">
                            <?= $liveTch['next_class'] ? htmlspecialchars('Next Class: P' . $liveTch['next_class']['period'] . ' (' . $liveTch['next_class']['start'] . ') — ' . $liveTch['next_class']['subject_code'] . ' · ' . $liveTch['next_class']['class_label'], ENT_QUOTES, 'UTF-8') : 'No remaining classes scheduled today.' ?>
                        </div>
                    <?php endif; ?>
                </div>
                <a class="btn btn-secondary btn-sm" href="?tab=timetable">Open My Timetable →</a>
            </div>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Assigned Subjects</div>
                    <div class="kpi-val"><?= count($teacherAssignments) ?></div>
                    <div class="kpi-note"><a href="?tab=attendance" style="color:var(--accent-dark); font-weight:600;">Take Attendance →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Accessible Classes</div>
                    <div class="kpi-val"><?= count($accessibleClasses) ?></div>
                    <div class="kpi-note"><?= !empty($perms['tutor_classes']) ? 'Class Tutor for ' . count($perms['tutor_classes']) . ' class(es)' : 'Teaching Scope' ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Lesson Plans</div>
                    <div class="kpi-val"><?= count($myLessonPlans) ?></div>
                    <div class="kpi-note"><a href="?tab=lessons" style="color:var(--accent-dark); font-weight:600;">Open Lesson Plans →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">My Attendance Logs</div>
                    <div class="kpi-val"><?= count($mySelfAttendance) ?></div>
                    <div class="kpi-note"><a href="?tab=my_attendance" style="color:var(--accent-dark); font-weight:600;">Mark Today →</a></div>
                </div>
            </div>

            <div class="grid-2">
                <section class="panel">
                    <h2 class="panel-title">My Assigned Classes &amp; Subjects</h2>
                    <p class="panel-sub">Only assigned teachers can mark period-wise attendance and enter marks for these subjects.</p>
                    <?php if (empty($teacherAssignments)): ?>
                        <p style="color:var(--muted);">No subjects explicitly assigned yet. <?= $perms['can_assign_subjects'] ? 'Use Structure & Assignments to assign subjects.' : 'Contact your HOD / Sub HOD for subject assignment.' ?></p>
                    <?php else: ?>
                        <div class="table-wrapper" tabindex="0" role="region" aria-label="Assigned subjects">
                            <table class="portal-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Class</th>
                                        <th scope="col">Batch</th>
                                        <th scope="col">Subject</th>
                                        <th scope="col">Quick Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($teacherAssignments as $asg): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($asg['class_id'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                            <td><span class="badge badge-info"><?= htmlspecialchars($asg['batch'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                            <td><strong><?= htmlspecialchars($asg['subject_code'], ENT_QUOTES, 'UTF-8') ?></strong> — <?= htmlspecialchars($asg['subject_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td>
                                                <a class="btn btn-secondary btn-sm" href="?tab=attendance&amp;class_id=<?= urlencode($asg['class_id']) ?>&amp;subject=<?= urlencode($asg['subject_code']) ?>&amp;batch=<?= urlencode($asg['batch']) ?>">Attendance</a>
                                                <a class="btn btn-secondary btn-sm" href="?tab=marks&amp;class_id=<?= urlencode($asg['class_id']) ?>&amp;subject=<?= urlencode($asg['subject_code']) ?>">Marks</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="panel">
                    <h2 class="panel-title">Role Permissions &amp; Quick Access</h2>
                    <p class="panel-sub">Active capabilities for <strong><?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?></strong>.</p>
                    <ul style="padding-inline-start:18px; display:flex; flex-direction:column; gap:8px; font-size:13.5px; color:var(--ink);">
                        <li>Period-wise Student Attendance (checkboxes, class/batch-scoped): <strong>Enabled</strong></li>
                        <li>Marks &amp; Assessments (Internal, Assignment, Test, Schematic, Auto/Manual Att %): <strong>Enabled</strong></li>
                        <li>Lesson Planning &amp; Google Drive / OneDrive Notes Upload: <strong>Enabled</strong></li>
                        <li>Teacher Self-Attendance Check-in: <strong>Enabled</strong></li>
                        <li>Class Tutor Full Class Reports: <strong><?= $perms['can_view_class_reports'] ? 'Enabled' : 'Tutor Assignment Required' ?></strong></li>
                        <li>Add Subjects, Assign Teachers, Manage Batches &amp; Labs, Assign Tutors: <strong><?= $perms['can_assign_subjects'] ? 'Enabled (' . ($perms['full_college_access'] ? 'All Depts' : $teacherDept . ' Only') . ')' : 'HOD / Sub HOD Only' ?></strong></li>
                        <li>Create New Departments &amp; View All College Reports: <strong><?= $perms['can_manage_departments'] ? 'Enabled (HOD Full Control)' : 'HOD Only' ?></strong></li>
                    </ul>
                </section>
            </div>

        <?php elseif ($tab === 'attendance'): ?>
            <h1 class="section-heading">Period-Wise Student Attendance</h1>
            <p class="section-sub">Select an assigned class, subject, and optional internal batch (B1, B2, B3...). Only students of that class/batch are shown. Check the box for present students.</p>

            <section class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:20px;">
                    <input type="hidden" name="tab" value="attendance">
                    <div class="field" style="margin:0;">
                        <label for="att-class">Class (Dept · Sem)</label>
                        <select id="att-class" name="class_id">
                            <?php foreach ($accessibleClasses as $c): ?>
                                <option value="<?= htmlspecialchars($c['class_id'], ENT_QUOTES, 'UTF-8') ?>" <?= $selClassId === $c['class_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['label'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="att-sub">Assigned Subject / Lab</label>
                        <select id="att-sub" name="subject">
                            <?php if (empty($classSubjects)): ?>
                                <option value="">No assigned subjects in this class</option>
                            <?php else: ?>
                                <?php foreach ($classSubjects as $sub): ?>
                                    <option value="<?= htmlspecialchars((string) $sub['code'], ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp($selSubjectCode, (string) $sub['code']) === 0 ? 'selected' : '' ?>>
                                        <?= htmlspecialchars((string) $sub['code'] . ' — ' . $sub['name'] . ' (' . ($sub['type'] ?? 'Theory') . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="att-batch">Internal Batch</label>
                        <select id="att-batch" name="batch">
                            <option value="ALL" <?= $selBatch === 'ALL' ? 'selected' : '' ?>>All Students in Class</option>
                            <?php foreach ($classBatches as $b): ?>
                                <option value="<?= htmlspecialchars((string) $b['code'], ENT_QUOTES, 'UTF-8') ?>" <?= $selBatch === strtoupper((string) $b['code']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $b['code'] . ' — ' . ($b['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="att-date">Date</label>
                        <input type="date" id="att-date" name="date" value="<?= htmlspecialchars($attDate, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="att-period">Period (P1–P7)</label>
                        <select id="att-period" name="period">
                            <?php for ($p = 1; $p <= 7; $p++): ?>
                                <option value="<?= $p ?>" <?= $selPeriod === $p ? 'selected' : '' ?>>
                                    P<?= $p ?> (<?= htmlspecialchars($periodSlots[$p]['start'] . '–' . $periodSlots[$p]['end'], ENT_QUOTES, 'UTF-8') ?>)
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Class Roster</button>
                    </div>
                </form>

                <?php if ($selSubjectCode === '' || !canTeacherAccessClassSubject($teacher, $selDept, $selSem, $selSubjectCode, $academics)): ?>
                    <div class="alert alert-warning">
                        You are not assigned to a subject in <strong><?= htmlspecialchars($selClassId, ENT_QUOTES, 'UTF-8') ?></strong>. Only assigned teachers (or HOD / Sub HOD) can mark period-wise attendance.
                    </div>
                <?php elseif (empty($classStudents)): ?>
                    <div class="alert alert-warning">
                        No students found in <strong><?= htmlspecialchars($selClassId . ($selBatch !== 'ALL' ? ' · Batch ' . $selBatch : ''), ENT_QUOTES, 'UTF-8') ?></strong>.
                    </div>
                <?php else: ?>
                    <form method="POST" action="?tab=attendance&amp;class_id=<?= urlencode($selClassId) ?>&amp;subject=<?= urlencode($selSubjectCode) ?>&amp;batch=<?= urlencode($selBatch) ?>&amp;date=<?= urlencode($attDate) ?>&amp;period=<?= $selPeriod ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="mark_period_attendance">
                        <input type="hidden" name="dept" value="<?= htmlspecialchars($selDept, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="semester" value="<?= $selSem ?>">
                        <input type="hidden" name="subject_code" value="<?= htmlspecialchars($selSubjectCode, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="batch" value="<?= htmlspecialchars($selBatch, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="att_date" value="<?= htmlspecialchars($attDate, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="period" value="<?= $selPeriod ?>">

                        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; margin-bottom:14px;">
                            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                <button type="button" class="btn btn-secondary btn-sm" id="btn-check-all">Check All Present</button>
                                <button type="button" class="btn btn-secondary btn-sm" id="btn-uncheck-all">Uncheck All (Absent)</button>
                            </div>
                            <div class="att-counter-pill" id="att-live-counter" aria-live="polite">
                                Present: <?= count($classStudents) ?> / <?= count($classStudents) ?>
                            </div>
                        </div>

                        <div class="table-wrapper" tabindex="0" role="region" aria-label="Period attendance checklist" style="margin-bottom:18px;">
                            <table class="portal-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Reg. No</th>
                                        <th scope="col">Student Name</th>
                                        <th scope="col">Batch</th>
                                        <th scope="col">Present (Check = Present)</th>
                                        <th scope="col">Late</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($classStudents as $stu):
                                        $rNo = (string) ($stu['reg_no'] ?? '');
                                        $savedStatus = strtoupper((string) ($academics['attendance'][$rNo][$attDate][(string) $selPeriod] ?? 'P'));
                                        $isPresentChecked = ($savedStatus === 'P' || $savedStatus === 'L');
                                        $isLateChecked = ($savedStatus === 'L');
                                    ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                            <td><?= htmlspecialchars((string) ($stu['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><span class="badge badge-info"><?= htmlspecialchars((string) ($stu['batch'] ?? 'B1'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                            <td>
                                                <label class="att-check-wrap">
                                                    <input type="checkbox" class="att-present-cb" name="present_regs[]" value="<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>" <?= $isPresentChecked ? 'checked' : '' ?>>
                                                    <span class="att-status-text"><?= $isPresentChecked ? 'Present' : 'Absent' ?></span>
                                                </label>
                                            </td>
                                            <td>
                                                <label style="display:inline-flex; align-items:center; gap:6px; cursor:pointer; font-size:13px;">
                                                    <input type="checkbox" class="att-late-cb" name="late_regs[]" value="<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>" <?= $isLateChecked ? 'checked' : '' ?> style="width:18px; height:18px; accent-color:var(--orange);">
                                                    <span>Late</span>
                                                </label>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <button type="submit" class="btn btn-primary">Save Period <?= $selPeriod ?> Attendance (<?= htmlspecialchars($selSubjectCode, ENT_QUOTES, 'UTF-8') ?>)</button>
                    </form>
                <?php endif; ?>
            </section>

            <section class="panel">
                <h2 class="panel-title">Recent Period Attendance Logs</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Recent attendance sessions">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">Period</th>
                                <th scope="col">Class &amp; Batch</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Present / Total</th>
                                <th scope="col">Marked By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $sessions = $academics['attendance_sessions'] ?? [];
                            if (empty($sessions)): ?>
                                <tr><td colspan="6" style="color:var(--muted);">No period-wise sessions logged yet.</td></tr>
                            <?php else: foreach (array_slice($sessions, 0, 15) as $sess): ?>
                                <tr>
                                    <td><?= htmlspecialchars((string) ($sess['date'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><strong>P<?= (int) ($sess['period'] ?? 1) ?></strong></td>
                                    <td><?= htmlspecialchars(($sess['department'] ?? '') . '-S' . ($sess['semester'] ?? '') . ' (' . ($sess['batch'] ?? 'ALL') . ')', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><strong><?= htmlspecialchars((string) ($sess['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><span class="badge badge-p"><?= (int) ($sess['present_count'] ?? 0) ?> / <?= (int) ($sess['total_count'] ?? 0) ?></span></td>
                                    <td><?= htmlspecialchars((string) ($sess['marked_by_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($tab === 'marks'): ?>
            <h1 class="section-heading">Marks &amp; Assessment Entry</h1>
            <p class="section-sub">Enter Internal Marks (/50), Assignment Marks (/10), Test Marks (/20), Schematic Marks (/10), and Attendance % (Auto from period attendance or Manual).</p>

            <section class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:20px;">
                    <input type="hidden" name="tab" value="marks">
                    <div class="field" style="margin:0;">
                        <label for="mk-class">Class (Dept · Sem)</label>
                        <select id="mk-class" name="class_id">
                            <?php foreach ($accessibleClasses as $c): ?>
                                <option value="<?= htmlspecialchars($c['class_id'], ENT_QUOTES, 'UTF-8') ?>" <?= $selClassId === $c['class_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['label'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="mk-sub">Subject / Lab</label>
                        <select id="mk-sub" name="subject">
                            <?php foreach ($classSubjects as $sub): ?>
                                <option value="<?= htmlspecialchars((string) $sub['code'], ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp($selSubjectCode, (string) $sub['code']) === 0 ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $sub['code'] . ' — ' . $sub['name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Class Marks Sheet</button>
                    </div>
                </form>

                <?php if ($selSubjectCode === '' || !canTeacherAccessClassSubject($teacher, $selDept, $selSem, $selSubjectCode, $academics)): ?>
                    <div class="alert alert-warning">Select an assigned class &amp; subject to enter marks.</div>
                <?php elseif (empty($allClassStudents)): ?>
                    <div class="alert alert-warning">No students enrolled in <?= htmlspecialchars($selClassId, ENT_QUOTES, 'UTF-8') ?>.</div>
                <?php else: ?>
                    <form method="POST" action="?tab=marks&amp;class_id=<?= urlencode($selClassId) ?>&amp;subject=<?= urlencode($selSubjectCode) ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_class_marks">
                        <input type="hidden" name="dept" value="<?= htmlspecialchars($selDept, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="semester" value="<?= $selSem ?>">
                        <input type="hidden" name="subject_code" value="<?= htmlspecialchars($selSubjectCode, ENT_QUOTES, 'UTF-8') ?>">

                        <div class="table-wrapper" tabindex="0" role="region" aria-label="Class marks table" style="margin-bottom:18px;">
                            <table class="portal-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Student</th>
                                        <th scope="col">Test (/20)</th>
                                        <th scope="col">Assignment (/10)</th>
                                        <th scope="col">Schematic (/10)</th>
                                        <th scope="col">Internal (/50)</th>
                                        <th scope="col">Att. Mode</th>
                                        <th scope="col">Attendance %</th>
                                        <th scope="col">Att. Mark (/5)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($allClassStudents as $stu):
                                        $rNo = (string) ($stu['reg_no'] ?? '');
                                        $an = buildStudentAttendanceAnalytics($stu, $academics);
                                        $asmt = computeStudentSubjectAssessment($stu, $selSubjectCode, $academics, $an);
                                    ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?></strong><br>
                                                <small style="color:var(--muted);"><?= htmlspecialchars((string) ($stu['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) ($stu['batch'] ?? 'B1'), ENT_QUOTES, 'UTF-8') ?>)</small>
                                            </td>
                                            <td><input class="tbl-input" type="number" step="0.5" min="0" max="20" name="marks[<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>][test]" value="<?= htmlspecialchars((string) $asmt['test'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Test marks for <?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>"></td>
                                            <td><input class="tbl-input" type="number" step="0.5" min="0" max="10" name="marks[<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>][assignment]" value="<?= htmlspecialchars((string) $asmt['assignment'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Assignment marks for <?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>"></td>
                                            <td><input class="tbl-input" type="number" step="0.5" min="0" max="10" name="marks[<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>][schematic]" value="<?= htmlspecialchars((string) $asmt['schematic'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Schematic marks for <?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>"></td>
                                            <td><input class="tbl-input" type="number" step="0.5" min="0" max="50" name="marks[<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>][internal]" value="<?= htmlspecialchars((string) $asmt['internal'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Internal marks for <?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>"></td>
                                            <td>
                                                <select class="tbl-input att-mode-select" name="marks[<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>][attendance_mode]" data-auto-pct="<?= htmlspecialchars((string) $asmt['auto_attendance_pct'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <option value="auto" <?= $asmt['attendance_mode'] === 'auto' ? 'selected' : '' ?>>Auto (<?= number_format($asmt['auto_attendance_pct'], 1) ?>%)</option>
                                                    <option value="manual" <?= $asmt['attendance_mode'] === 'manual' ? 'selected' : '' ?>>Manual</option>
                                                </select>
                                            </td>
                                            <td><input class="tbl-input att-pct-input" type="number" step="0.1" min="0" max="100" name="marks[<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>][attendance_pct]" value="<?= htmlspecialchars((string) $asmt['attendance_pct'], ENT_QUOTES, 'UTF-8') ?>" <?= $asmt['attendance_mode'] === 'auto' ? 'readonly' : '' ?>></td>
                                            <td><span class="badge <?= $asmt['eligible'] ? 'badge-p' : 'badge-a' ?>"><?= $asmt['attendance_mark'] ?> / 5</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <button type="submit" class="btn btn-primary">Save All Marks for <?= htmlspecialchars($selSubjectCode, ENT_QUOTES, 'UTF-8') ?></button>
                    </form>
                <?php endif; ?>
            </section>

        <?php elseif ($tab === 'lessons'): ?>
            <h1 class="section-heading">Lesson Planning Interface</h1>
            <p class="section-sub">Plan units, teaching methods, lab batch coverage, and track syllabus completion.</p>

            <div class="grid-2">
                <section class="panel">
                    <h2 class="panel-title">Create Lesson Plan</h2>
                    <form method="POST" action="?tab=lessons">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_lesson_plan">
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="lp-dept">Department</label>
                                <select id="lp-dept" name="dept">
                                    <?php foreach ($depts as $dCode => $dLabel): ?>
                                        <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= $dCode === $selDept ? 'selected' : '' ?>><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="lp-sem">Semester</label>
                                <select id="lp-sem" name="semester">
                                    <?php for ($s = 1; $s <= 6; $s++): ?>
                                        <option value="<?= $s ?>" <?= $s === $selSem ? 'selected' : '' ?>>Semester <?= $s ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="lp-batch">Batch</label>
                                <select id="lp-batch" name="batch">
                                    <option value="ALL">All Class</option>
                                    <option value="B1">B1</option>
                                    <option value="B2">B2</option>
                                    <option value="B3">B3</option>
                                </select>
                            </div>
                        </div>
                        <div class="field">
                            <label for="lp-sub">Subject Code</label>
                            <input type="text" id="lp-sub" name="subject_code" value="<?= htmlspecialchars($selSubjectCode, ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 6131C" required>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="lp-unit">Unit / Module</label>
                                <input type="text" id="lp-unit" name="unit_no" placeholder="e.g. Unit 2" required>
                            </div>
                            <div class="field">
                                <label for="lp-date">Planned Date</label>
                                <input type="date" id="lp-date" name="planned_date" value="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="field">
                                <label for="lp-hours">Hours</label>
                                <input type="number" step="0.5" min="0.5" max="12" id="lp-hours" name="hours" value="2.0" required>
                            </div>
                        </div>
                        <div class="field">
                            <label for="lp-topic">Lesson Topic</label>
                            <input type="text" id="lp-topic" name="topic" placeholder="Topic to cover..." required>
                        </div>
                        <div class="field">
                            <label for="lp-obj">Learning Objectives</label>
                            <textarea id="lp-obj" name="objectives" rows="2"></textarea>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="lp-method">Teaching Method</label>
                                <input type="text" id="lp-method" name="teaching_method" value="Lecture &amp; Practical Demo">
                            </div>
                            <div class="field">
                                <label for="lp-status">Initial Status</label>
                                <select id="lp-status" name="status">
                                    <option value="Planned">Planned</option>
                                    <option value="In Progress">In Progress</option>
                                    <option value="Completed">Completed</option>
                                </select>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Save Lesson Plan</button>
                    </form>
                </section>

                <section class="panel">
                    <h2 class="panel-title">Lesson Plans Schedule</h2>
                    <?php if (empty($myLessonPlans)): ?>
                        <p style="color:var(--muted);">No lesson plans created yet.</p>
                    <?php else: ?>
                        <div style="display:flex; flex-direction:column; gap:12px;">
                            <?php foreach ($myLessonPlans as $lp):
                                $st = (string) ($lp['status'] ?? 'Planned');
                                $bCls = $st === 'Completed' ? 'badge-p' : ($st === 'In Progress' ? 'badge-l' : 'badge-info');
                            ?>
                                <article style="padding:14px; border:1px solid var(--line); border-radius:12px; background:var(--bg);">
                                    <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:6px;">
                                        <strong><?= htmlspecialchars(($lp['department'] ?? '') . '-S' . ($lp['semester'] ?? '') . ' · ' . ($lp['subject_code'] ?? '') . ' (' . ($lp['unit_no'] ?? '') . ')', ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span class="badge <?= $bCls ?>"><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <div style="font-weight:600; margin-bottom:4px;"><?= htmlspecialchars((string) ($lp['topic'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                    <small style="color:var(--muted);">
                                        Date: <?= htmlspecialchars((string) ($lp['planned_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string) ($lp['hours'] ?? '1'), ENT_QUOTES, 'UTF-8') ?> hr(s) · Batch: <?= htmlspecialchars((string) ($lp['batch'] ?? 'ALL'), ENT_QUOTES, 'UTF-8') ?> · By <?= htmlspecialchars((string) ($lp['teacher_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    </small>
                                    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:10px;">
                                        <form method="POST" action="?tab=lessons" style="display:inline-flex; gap:6px; align-items:center;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="update_lesson_status">
                                            <input type="hidden" name="plan_id" value="<?= htmlspecialchars((string) $lp['id'], ENT_QUOTES, 'UTF-8') ?>">
                                            <select name="new_status" style="min-height:34px; padding:4px 8px; border:1px solid #96a89f; border-radius:8px; font-size:12.5px;">
                                                <?php foreach (['Planned', 'In Progress', 'Completed'] as $opt): ?>
                                                    <option value="<?= $opt ?>" <?= $st === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-secondary btn-sm">Update</button>
                                        </form>
                                        <?php if ($perms['full_dept_access'] || $perms['full_college_access']): ?>
                                            <form method="POST" action="?tab=lessons" style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="delete_lesson_plan">
                                                <input type="hidden" name="plan_id" value="<?= htmlspecialchars((string) $lp['id'], ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                        </form>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

        <?php elseif ($tab === 'materials'): ?>
            <h1 class="section-heading">Question Banks &amp; Study Notes Sharing</h1>
            <p class="section-sub">Publish Google Drive or OneDrive study materials for students to view &amp; download.</p>

            <div class="grid-2">
                <section class="panel">
                    <h2 class="panel-title">Upload / Add Material Link</h2>
                    <form method="POST" action="?tab=materials">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="add_material">
                        <div class="field">
                            <label for="mat-title">Material Title</label>
                            <input type="text" id="mat-title" name="title" placeholder="e.g. Unit 1–5 Software Testing Question Bank" required>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="mat-type">Category</label>
                                <select id="mat-type" name="type">
                                    <option value="Question Bank">Question Bank</option>
                                    <option value="Study Notes">Study Notes</option>
                                    <option value="Lab Manual">Lab Manual</option>
                                    <option value="Solved Paper">Solved Paper</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="mat-dept">Department</label>
                                <select id="mat-dept" name="department">
                                    <?php foreach ($depts as $dCode => $dLabel): ?>
                                        <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= $dCode === $teacherDept ? 'selected' : '' ?>><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="mat-sem">Semester</label>
                                <select id="mat-sem" name="semester">
                                    <?php for ($s = 1; $s <= 6; $s++): ?>
                                        <option value="<?= $s ?>" <?= $s === $selSem ? 'selected' : '' ?>>Semester <?= $s ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="mat-sub">Subject Code</label>
                                <input type="text" id="mat-sub" name="subject_code" value="<?= htmlspecialchars($selSubjectCode, ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 6131C">
                            </div>
                            <div class="field">
                                <label for="mat-prov">Cloud Storage</label>
                                <select id="mat-prov" name="provider">
                                    <option value="Google Drive">Google Drive</option>
                                    <option value="OneDrive">OneDrive</option>
                                    <option value="External Link">External Link</option>
                                </select>
                            </div>
                        </div>
                        <div class="field">
                            <label for="mat-url">Google Drive / OneDrive Share URL (https://...)</label>
                            <input type="url" id="mat-url" name="url" placeholder="https://drive.google.com/..." required>
                        </div>
                        <div class="field">
                            <label for="mat-desc">Description</label>
                            <textarea id="mat-desc" name="description" rows="2" placeholder="Modules covered, BTE revision year..."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Publish Material</button>
                    </form>
                </section>

                <section class="panel">
                    <h2 class="panel-title">Shared Question Banks &amp; Notes (<?= count($materialsList) ?>)</h2>
                    <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
                        <a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars($driveLinks['google_drive'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">Open Google Drive Hub ↗</a>
                        <a class="btn btn-secondary btn-sm" href="<?= htmlspecialchars($driveLinks['onedrive'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">Open OneDrive Hub ↗</a>
                        <a class="btn btn-secondary btn-sm" href="../resources.php" target="_blank">Public Resource Page ↗</a>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:10px;">
                        <?php foreach ($materialsList as $mat): ?>
                            <div style="padding:12px 14px; border:1px solid var(--line); border-radius:10px; background:var(--bg);">
                                <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                                    <strong><?= htmlspecialchars((string) ($mat['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span class="badge badge-info"><?= htmlspecialchars(($mat['type'] ?? '') . ' · ' . ($mat['provider'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <small style="color:var(--muted);">
                                    <?= htmlspecialchars(($mat['department'] ?? '') . ' · Semester ' . ($mat['semester'] ?? '') . ' · ' . ($mat['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · Uploaded by <?= htmlspecialchars((string) ($mat['uploaded_by_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                </small>
                                <div style="display:flex; gap:8px; margin-top:8px; flex-wrap:wrap;">
                                    <a class="btn btn-primary btn-sm" href="<?= htmlspecialchars((string) ($mat['url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">View / Download ↗</a>
                                    <?php if ($perms['full_dept_access'] || $perms['full_college_access']): ?>
                                        <form method="POST" action="?tab=materials" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="delete_material">
                                            <input type="hidden" name="material_id" value="<?= htmlspecialchars((string) $mat['id'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>

        <?php elseif ($tab === 'my_attendance'): ?>
            <h1 class="section-heading">Teacher Self-Attendance</h1>
            <p class="section-sub">Mark your daily faculty attendance and review your attendance log.</p>

            <div class="grid-2">
                <section class="panel">
                    <h2 class="panel-title">Mark My Attendance</h2>
                    <form method="POST" action="?tab=my_attendance">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="mark_teacher_attendance">
                        <div class="field">
                            <label for="ta-date">Date</label>
                            <input type="date" id="ta-date" name="att_date" value="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="ta-status">Attendance Status</label>
                                <select id="ta-status" name="status">
                                    <option value="Present">Present</option>
                                    <option value="On Duty">On Duty</option>
                                    <option value="Half Day">Half Day</option>
                                    <option value="Leave">Leave</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="ta-sess">Session</label>
                                <select id="ta-sess" name="session">
                                    <option value="Full Day">Full Day</option>
                                    <option value="FN">FN (Morning)</option>
                                    <option value="AN">AN (Afternoon)</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="ta-time">Check-In Time</label>
                                <input type="time" id="ta-time" name="check_in" value="<?= htmlspecialchars(date('H:i'), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                        <div class="field">
                            <label for="ta-rem">Remarks (Optional)</label>
                            <input type="text" id="ta-rem" name="remarks" placeholder="e.g. Lab supervision, Valuation duty...">
                        </div>
                        <button type="submit" class="btn btn-primary">Submit My Attendance</button>
                    </form>
                </section>

                <section class="panel">
                    <h2 class="panel-title">My Attendance History</h2>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="My attendance history">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Session</th>
                                    <th scope="col">Time</th>
                                    <th scope="col">Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($mySelfAttendance)): ?>
                                    <tr><td colspan="5" style="color:var(--muted);">No self-attendance records marked yet.</td></tr>
                                <?php else: foreach ($mySelfAttendance as $d => $rec): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) $d, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><span class="badge <?= ($rec['status'] ?? '') === 'Present' ? 'badge-p' : (($rec['status'] ?? '') === 'Leave' ? 'badge-a' : 'badge-l') ?>"><?= htmlspecialchars((string) ($rec['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td><?= htmlspecialchars((string) ($rec['session'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($rec['check_in'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($rec['remarks'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

        <?php elseif ($tab === 'reports' && in_array('reports', $allowedTabs, true)):
            $repDept = $perms['full_college_access']
                ? normalizeDeptCode((string) ($_GET['rep_dept'] ?? $selDept))
                : ($perms['full_dept_access'] ? $teacherDept : $selDept);
            $repSem = (int) ($_GET['rep_sem'] ?? $selSem);
            if (!$perms['full_dept_access'] && !$perms['full_college_access'] && !empty($perms['tutor_classes'])) {
                $tc0 = $perms['tutor_classes'][0];
                $repDept = normalizeDeptCode((string) $tc0['department']);
                $repSem = (int) $tc0['semester'];
            }
            $repStudents = resolveTeacherStudentsForScope($allStudents, $repDept, $repSem, 'ALL');
            $repBatches = getClassBatches($repDept, $repSem, $academics);
            $tutorId = getClassTutorStaffId($repDept, $repSem, $academics, $allTeachers);
        ?>
            <h1 class="section-heading">
                <?= $perms['can_view_all_reports'] ? 'All Academic Reports (HOD Control)' : ($roleName === 'Sub HOD' ? "Department Reports ({$teacherDept})" : 'Class Tutor Full Class Reports') ?>
            </h1>
            <p class="section-sub">
                Consolidated class attendance, shortage watchlist (&lt;75%), internal batch allocation, and marks overview.
                <?php if ($tutorId !== ''): ?> · Class Tutor: <strong><?= htmlspecialchars($tutorId, ENT_QUOTES, 'UTF-8') ?></strong><?php endif; ?>
            </p>

            <section class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:18px;">
                    <input type="hidden" name="tab" value="reports">
                    <?php if ($perms['full_college_access']): ?>
                        <div class="field" style="margin:0;">
                            <label for="rep-dept">Department</label>
                            <select id="rep-dept" name="rep_dept">
                                <?php foreach ($depts as $dCode => $dLabel): ?>
                                    <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= $repDept === $dCode ? 'selected' : '' ?>><?= htmlspecialchars($dCode . ' — ' . $dLabel, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <?php if ($perms['full_dept_access'] || $perms['full_college_access']): ?>
                        <div class="field" style="margin:0;">
                            <label for="rep-sem">Semester</label>
                            <select id="rep-sem" name="rep_sem">
                                <?php for ($s = 1; $s <= 6; $s++): ?>
                                    <option value="<?= $s ?>" <?= $repSem === $s ? 'selected' : '' ?>>Semester <?= $s ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div><button type="submit" class="btn btn-secondary">Load Report</button></div>
                    <?php endif; ?>
                    <div style="display:flex; gap:8px;">
                        <a class="btn btn-primary btn-sm" href="?tab=reports&amp;rep_dept=<?= urlencode($repDept) ?>&amp;rep_sem=<?= $repSem ?>&amp;export=csv">Download CSV</a>
                        <button type="button" class="btn btn-secondary btn-sm" id="btn-print-report">Print Report</button>
                    </div>
                </form>

                <div class="table-wrapper" tabindex="0" role="region" aria-label="Full class report">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Reg. No</th>
                                <th scope="col">Student</th>
                                <th scope="col">Internal Batch</th>
                                <th scope="col">P / L / A</th>
                                <th scope="col">Attendance %</th>
                                <th scope="col">Att. Mark (/5)</th>
                                <th scope="col">Eligibility</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($repStudents)): ?>
                                <tr><td colspan="7" style="color:var(--muted);">No students enrolled in <?= htmlspecialchars("{$repDept} Semester {$repSem}", ENT_QUOTES, 'UTF-8') ?>.</td></tr>
                            <?php else: foreach ($repStudents as $stu):
                                $rNo = (string) ($stu['reg_no'] ?? '');
                                $an = buildStudentAttendanceAnalytics($stu, $academics);
                                $curBatch = strtoupper((string) ($stu['batch'] ?? 'B1'));
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) ($stu['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <form method="POST" action="?tab=reports&amp;rep_dept=<?= urlencode($repDept) ?>&amp;rep_sem=<?= $repSem ?>" style="display:inline-flex; gap:6px; align-items:center;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="assign_student_batch">
                                            <input type="hidden" name="return_tab" value="reports">
                                            <input type="hidden" name="reg_no" value="<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>">
                                            <select name="batch_code" style="min-height:34px; padding:4px 8px; border:1px solid #96a89f; border-radius:8px; font-size:12.5px;">
                                                <?php
                                                $batchOpts = !empty($repBatches) ? array_column($repBatches, 'code') : ['B1', 'B2', 'B3'];
                                                if (!in_array($curBatch, $batchOpts, true)) {
                                                    $batchOpts[] = $curBatch;
                                                }
                                                foreach ($batchOpts as $bOpt):
                                                ?>
                                                    <option value="<?= htmlspecialchars((string) $bOpt, ENT_QUOTES, 'UTF-8') ?>" <?= $curBatch === strtoupper((string) $bOpt) ? 'selected' : '' ?>><?= htmlspecialchars((string) $bOpt, ENT_QUOTES, 'UTF-8') ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-secondary btn-sm">Set</button>
                                        </form>
                                    </td>
                                    <td><?= $an['present_count'] ?>P / <?= $an['late_count'] ?>L / <?= $an['absent_count'] ?>A</td>
                                    <td><span class="badge <?= $an['overall_pct'] >= 75 ? 'badge-p' : 'badge-a' ?>"><?= number_format($an['overall_pct'], 1) ?>%</span></td>
                                    <td><?= $an['attendance_marks']['marks'] ?> / 5</td>
                                    <td><span class="badge <?= $an['overall_pct'] >= 75 ? 'badge-p' : 'badge-a' ?>"><?= $an['overall_pct'] >= 75 ? 'Eligible' : 'Shortage' ?></span></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <?php if ($perms['can_view_all_reports'] || $roleName === 'Sub HOD'): ?>
                <section class="panel">
                    <h2 class="panel-title">Faculty Self-Attendance Summary</h2>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Faculty attendance report">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Staff ID</th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Dept</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Session &amp; Time</th>
                                    <th scope="col">Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $rowsShown = 0;
                                foreach ($allTeacherAttendance as $sid => $datesMap):
                                    foreach ($datesMap as $dStr => $rec):
                                        if (!$perms['can_view_all_reports'] && normalizeDeptCode((string) ($rec['department'] ?? '')) !== $teacherDept) {
                                            continue;
                                        }
                                        $rowsShown++;
                                ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) $sid, ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars((string) ($rec['teacher_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)</td>
                                        <td><?= htmlspecialchars((string) $dStr, ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($rec['department'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="badge badge-p"><?= htmlspecialchars((string) ($rec['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td><?= htmlspecialchars(($rec['session'] ?? '') . ' · ' . ($rec['check_in'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($rec['remarks'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; endforeach;
                                if ($rowsShown === 0): ?>
                                    <tr><td colspan="6" style="color:var(--muted);">No faculty self-attendance entries recorded yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>

        <?php elseif ($tab === 'structure' && in_array('structure', $allowedTabs, true)):
            $manageDept = $perms['full_college_access']
                ? normalizeDeptCode((string) ($_GET['mdept'] ?? $teacherDept))
                : $teacherDept;
            $deptSubjectsList = $academics['subjects'][$manageDept] ?? [];
            $deptLabsList = getDepartmentLabs($manageDept, $academics);
            $deptTeachersList = $perms['full_college_access']
                ? $allTeachers
                : array_values(array_filter($allTeachers, static fn($t) => normalizeDeptCode((string) ($t['department'] ?? '')) === $manageDept));
            $deptAssignments = array_values(array_filter(
                $academics['teacher_assignments'] ?? [],
                static fn($a) => $perms['full_college_access'] || normalizeDeptCode((string) ($a['department'] ?? '')) === $manageDept
            ));
        ?>
            <h1 class="section-heading">Academic Structure &amp; Assignments (<?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?>)</h1>
            <p class="section-sub">Manage Departments, Subjects, Internal Batches (B1, B2, B3...), Labs, Class Tutors, and Teacher-Subject Assignments.</p>

            <?php if ($perms['can_manage_departments']): ?>
                <section class="panel">
                    <h2 class="panel-title">Create Department (HOD Full Control)</h2>
                    <form method="POST" action="?tab=structure" class="form-grid-inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="create_department">
                        <div class="field" style="margin:0;">
                            <label for="nd-code">Dept Code</label>
                            <input type="text" id="nd-code" name="dept_code" placeholder="e.g. ME" maxlength="8" required>
                        </div>
                        <div class="field" style="margin:0;">
                            <label for="nd-name">Department Full Name</label>
                            <input type="text" id="nd-name" name="dept_name" placeholder="e.g. Mechanical Engineering" required>
                        </div>
                        <div class="field" style="margin:0;">
                            <label for="nd-short">Short Name</label>
                            <input type="text" id="nd-short" name="short_name" placeholder="e.g. Mechanical">
                        </div>
                        <div><button type="submit" class="btn btn-primary">Save Department</button></div>
                    </form>
                </section>
            <?php endif; ?>

            <div class="grid-2">
                <section class="panel">
                    <h2 class="panel-title">Add Subject to Class</h2>
                    <form method="POST" action="?tab=structure">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="add_subject">
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="as-dept">Department</label>
                                <select id="as-dept" name="department">
                                    <?php if ($perms['full_college_access']): foreach ($depts as $dCode => $dLabel): ?>
                                        <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= $dCode === $manageDept ? 'selected' : '' ?>><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; else: ?>
                                        <option value="<?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="as-sem">Semester</label>
                                <select id="as-sem" name="semester">
                                    <?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>">Semester <?= $s ?></option><?php endfor; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="as-type">Type</label>
                                <select id="as-type" name="type">
                                    <option value="Theory">Theory</option>
                                    <option value="Lab">Lab</option>
                                    <option value="Practical">Practical</option>
                                    <option value="Project">Project</option>
                                    <option value="Seminar">Seminar</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="as-code">Subject Code</label>
                                <input type="text" id="as-code" name="code" placeholder="e.g. 6135" required>
                            </div>
                            <div class="field">
                                <label for="as-name">Subject Name</label>
                                <input type="text" id="as-name" name="name" placeholder="e.g. Cloud Computing" required>
                            </div>
                            <div class="field">
                                <label for="as-cred">Credits</label>
                                <input type="number" step="0.5" id="as-cred" name="credits" value="3.0" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Add Subject</button>
                    </form>
                </section>

                <section class="panel">
                    <h2 class="panel-title">Assign Subject to Teacher</h2>
                    <form method="POST" action="?tab=structure">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="assign_subject_teacher">
                        <div class="field">
                            <label for="ast-tch">Teacher</label>
                            <select id="ast-tch" name="target_staff_id" required>
                                <?php foreach ($deptTeachersList as $dt): ?>
                                    <option value="<?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars(($dt['full_name'] ?? $dt['name'] ?? '') . ' (' . ($dt['staff_id'] ?? '') . ' · ' . ($dt['department'] ?? '') . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="ast-dept">Department</label>
                                <select id="ast-dept" name="department">
                                    <?php if ($perms['full_college_access']): foreach ($depts as $dCode => $dLabel): ?>
                                        <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= $dCode === $manageDept ? 'selected' : '' ?>><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; else: ?>
                                        <option value="<?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="ast-sem">Semester</label>
                                <select id="ast-sem" name="semester">
                                    <?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>">Semester <?= $s ?></option><?php endfor; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="ast-batch">Batch Scope</label>
                                <select id="ast-batch" name="batch">
                                    <option value="ALL">Entire Class</option>
                                    <option value="B1">Batch B1</option>
                                    <option value="B2">Batch B2</option>
                                    <option value="B3">Batch B3</option>
                                </select>
                            </div>
                        </div>
                        <div class="field">
                            <label for="ast-sub">Subject</label>
                            <select id="ast-sub" name="subject_code" required>
                                <?php foreach ($deptSubjectsList as $sItem): ?>
                                    <option value="<?= htmlspecialchars((string) ($sItem['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars(($sItem['code'] ?? '') . ' — ' . ($sItem['name'] ?? '') . ' (Sem ' . ($sItem['semester'] ?? '') . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary">Assign Subject</button>
                    </form>
                </section>
            </div>

            <div class="grid-2">
                <section class="panel">
                    <h2 class="panel-title">Internal Batches (B1, B2, B3...)</h2>
                    <form method="POST" action="?tab=structure">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="create_batch">
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="bt-dept">Department</label>
                                <select id="bt-dept" name="department">
                                    <?php if ($perms['full_college_access']): foreach ($depts as $dCode => $dLabel): ?>
                                        <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= $dCode === $manageDept ? 'selected' : '' ?>><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; else: ?>
                                        <option value="<?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="bt-sem">Semester</label>
                                <select id="bt-sem" name="semester">
                                    <?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>">Semester <?= $s ?></option><?php endfor; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="bt-code">Batch Code</label>
                                <input type="text" id="bt-code" name="batch_code" placeholder="e.g. B1" required>
                            </div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="bt-name">Batch Label</label>
                                <input type="text" id="bt-name" name="batch_name" placeholder="Batch B1 (Lab Group)">
                            </div>
                            <div class="field">
                                <label for="bt-lab">Linked Lab (Optional)</label>
                                <input type="text" id="bt-lab" name="lab_code" placeholder="e.g. CT-LAB1">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Create / Update Batch</button>
                    </form>

                    <h3 style="font-size:15px; margin:18px 0 10px; color:var(--accent-dark);">Assign Class Tutor</h3>
                    <form method="POST" action="?tab=structure" class="form-grid-inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="assign_class_tutor">
                        <div class="field" style="margin:0;">
                            <label for="ct-dept">Dept</label>
                            <select id="ct-dept" name="department">
                                <?php if ($perms['full_college_access']): foreach ($depts as $dCode => $dLabel): ?>
                                    <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= $dCode === $manageDept ? 'selected' : '' ?>><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; else: ?>
                                    <option value="<?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="field" style="margin:0;">
                            <label for="ct-sem">Semester</label>
                            <select id="ct-sem" name="semester">
                                <?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>">Semester <?= $s ?></option><?php endfor; ?>
                            </select>
                        </div>
                        <div class="field" style="margin:0;">
                            <label for="ct-tch">Tutor</label>
                            <select id="ct-tch" name="tutor_staff_id">
                                <?php foreach ($deptTeachersList as $dt): ?>
                                    <option value="<?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars(($dt['full_name'] ?? $dt['name'] ?? '') . ' (' . ($dt['staff_id'] ?? '') . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div><button type="submit" class="btn btn-secondary">Assign Tutor</button></div>
                    </form>
                </section>

                <section class="panel">
                    <h2 class="panel-title">Labs &amp; Practical Facilities</h2>
                    <form method="POST" action="?tab=structure">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_lab">
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="lb-dept">Department</label>
                                <select id="lb-dept" name="department">
                                    <?php if ($perms['full_college_access']): foreach ($depts as $dCode => $dLabel): ?>
                                        <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= $dCode === $manageDept ? 'selected' : '' ?>><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; else: ?>
                                        <option value="<?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="lb-sem">Semester</label>
                                <select id="lb-sem" name="semester">
                                    <?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>">Semester <?= $s ?></option><?php endfor; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="lb-code">Lab Code</label>
                                <input type="text" id="lb-code" name="lab_code" placeholder="e.g. CT-LAB3" required>
                            </div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="lb-name">Lab Name</label>
                                <input type="text" id="lb-name" name="lab_name" placeholder="e.g. Embedded IoT Lab" required>
                            </div>
                            <div class="field">
                                <label for="lb-room">Room No</label>
                                <input type="text" id="lb-room" name="room_no" placeholder="Block 204">
                            </div>
                            <div class="field">
                                <label for="lb-cap">Capacity</label>
                                <input type="number" id="lb-cap" name="capacity" value="30" min="5" max="120">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Save Lab</button>
                    </form>

                    <div class="table-wrapper" style="margin-top:16px;" tabindex="0" role="region" aria-label="Department labs">
                        <table class="portal-table">
                            <thead><tr><th scope="col">Code</th><th scope="col">Lab</th><th scope="col">Room</th><th scope="col">Cap</th><th scope="col">Delete</th></tr></thead>
                            <tbody>
                                <?php foreach ($deptLabsList as $lb): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) ($lb['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) ($lb['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?> (S<?= (int) ($lb['semester'] ?? 1) ?>)</td>
                                        <td><?= htmlspecialchars((string) ($lb['room_no'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= (int) ($lb['capacity'] ?? 30) ?></td>
                                        <td>
                                            <form method="POST" action="?tab=structure" onsubmit="return confirm('Delete lab <?= htmlspecialchars((string) ($lb['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="delete_lab">
                                                <input type="hidden" name="lab_id" value="<?= htmlspecialchars((string) ($lb['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <?php
                $editFacId = strtoupper(trim((string) ($_GET['edit_fac'] ?? '')));
                $editingFac = null;
                if ($editFacId !== '') {
                    foreach ($deptTeachersList as $ft) {
                        if (strcasecmp((string) ($ft['staff_id'] ?? ''), $editFacId) === 0) {
                            $editingFac = $ft;
                            break;
                        }
                    }
                }
                $editStuId = strtoupper(trim((string) ($_GET['edit_stu'] ?? '')));
                $editingStu = null;
                $deptStudentsManage = $perms['full_college_access']
                    ? $allStudents
                    : array_values(array_filter($allStudents, static fn($s) => normalizeDeptCode((string) ($s['department'] ?? '')) === $manageDept));
                if ($editStuId !== '') {
                    foreach ($deptStudentsManage as $fs) {
                        if (strcasecmp((string) ($fs['reg_no'] ?? ''), $editStuId) === 0) {
                            $editingStu = $fs;
                            break;
                        }
                    }
                }
            ?>

            <div class="grid-2">
                <section class="panel">
                    <h2 class="panel-title"><?= $editingFac ? 'Edit Faculty (' . htmlspecialchars((string) $editingFac['staff_id'], ENT_QUOTES, 'UTF-8') . ')' : 'Add / Manage Faculty (HOD &amp; Sub HOD)' ?></h2>
                    <form method="POST" action="?tab=structure">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_faculty">
                        <input type="hidden" name="orig_staff_id" value="<?= htmlspecialchars((string) ($editingFac['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="hf-id">Staff ID</label>
                                <input type="text" id="hf-id" name="staff_id" value="<?= htmlspecialchars((string) ($editingFac['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. CT09" required>
                            </div>
                            <div class="field">
                                <label for="hf-name">Full Name</label>
                                <input type="text" id="hf-name" name="full_name" value="<?= htmlspecialchars((string) ($editingFac['full_name'] ?? $editingFac['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="hf-dept">Department</label>
                                <select id="hf-dept" name="department">
                                    <?php if ($perms['full_college_access']): foreach ($depts as $dCode => $dLabel): ?>
                                        <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= ($editingFac['department'] ?? $manageDept) === $dCode ? 'selected' : '' ?>><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; else: ?>
                                        <option value="<?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="hf-role">Role</label>
                                <select id="hf-role" name="role">
                                    <?php $efRole = normalizeFacultyRole((string) ($editingFac['role'] ?? 'Teacher')); ?>
                                    <?php foreach (['HOD', 'Sub HOD', 'Class Tutor', 'Teacher'] as $rOpt): ?>
                                        <option value="<?= $rOpt ?>" <?= $efRole === $rOpt ? 'selected' : '' ?>><?= $rOpt ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="hf-desig">Designation</label>
                                <input type="text" id="hf-desig" name="designation" value="<?= htmlspecialchars((string) ($editingFac['designation'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Lecturer / Demonstrator">
                            </div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="hf-class">Assigned Class (Optional)</label>
                                <input type="text" id="hf-class" name="assigned_class" value="<?= htmlspecialchars((string) ($editingFac['assigned_class'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Semester 5">
                            </div>
                            <div class="field">
                                <label for="hf-pw">Password <?= $editingFac ? '(Leave blank to keep)' : '(min 8 chars)' ?></label>
                                <input type="password" id="hf-pw" name="password" minlength="8" <?= $editingFac ? '' : 'required' ?>>
                            </div>
                        </div>
                        <div style="display:flex; gap:8px;">
                            <button type="submit" class="btn btn-primary"><?= $editingFac ? 'Update Faculty' : 'Add Faculty' ?></button>
                            <?php if ($editingFac): ?><a class="btn btn-secondary" href="?tab=structure">Cancel</a><?php endif; ?>
                        </div>
                    </form>

                    <div class="table-wrapper" style="margin-top:16px; max-height:280px; overflow:auto;" tabindex="0" role="region" aria-label="Faculty directory">
                        <table class="portal-table">
                            <thead><tr><th scope="col">ID</th><th scope="col">Name</th><th scope="col">Dept</th><th scope="col">Role</th><th scope="col">Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($deptTeachersList as $dt): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) ($dt['full_name'] ?? $dt['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($dt['department'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="badge badge-info"><?= htmlspecialchars((string) ($dt['role'] ?? 'Teacher'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td>
                                            <div style="display:flex; gap:6px;">
                                                <a class="btn btn-secondary btn-sm" href="?tab=structure&amp;edit_fac=<?= urlencode((string) ($dt['staff_id'] ?? '')) ?>">Edit</a>
                                                <?php if (strcasecmp((string) ($dt['staff_id'] ?? ''), $teacherStaffId) !== 0): ?>
                                                    <form method="POST" action="?tab=structure" onsubmit="return confirm('Delete faculty <?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>?');">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="action" value="delete_faculty">
                                                        <input type="hidden" name="staff_id" value="<?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="panel">
                    <h2 class="panel-title"><?= $editingStu ? 'Edit Student (' . htmlspecialchars((string) $editingStu['reg_no'], ENT_QUOTES, 'UTF-8') . ')' : 'Add / Manage Students (HOD &amp; Sub HOD)' ?></h2>
                    <form method="POST" action="?tab=structure">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_student">
                        <input type="hidden" name="orig_reg_no" value="<?= htmlspecialchars((string) ($editingStu['reg_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="hs-reg">PRN / Register No.</label>
                                <input type="text" id="hs-reg" name="reg_no" value="<?= htmlspecialchars((string) ($editingStu['reg_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="240113..." required>
                            </div>
                            <div class="field">
                                <label for="hs-name">Full Name</label>
                                <input type="text" id="hs-name" name="name" value="<?= htmlspecialchars((string) ($editingStu['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="hs-dept">Department</label>
                                <select id="hs-dept" name="department">
                                    <?php if ($perms['full_college_access']): foreach ($depts as $dCode => $dLabel): ?>
                                        <option value="<?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?>" <?= ($editingStu['department'] ?? $manageDept) === $dCode ? 'selected' : '' ?>><?= htmlspecialchars($dCode, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; else: ?>
                                        <option value="<?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($teacherDept, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="hs-sem">Semester</label>
                                <select id="hs-sem" name="semester">
                                    <?php $esSem = parseSemesterNumber((string) ($editingStu['semester'] ?? '5')) ?: 5; ?>
                                    <?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>" <?= $esSem === $s ? 'selected' : '' ?>>Semester <?= $s ?></option><?php endfor; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="hs-batch">Batch</label>
                                <select id="hs-batch" name="batch">
                                    <?php foreach (['B1', 'B2', 'B3'] as $bOpt): ?>
                                        <option value="<?= $bOpt ?>" <?= strtoupper((string) ($editingStu['batch'] ?? 'B1')) === $bOpt ? 'selected' : '' ?>><?= $bOpt ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="hs-roll">Roll No.</label>
                                <input type="number" id="hs-roll" name="roll_no" min="1" value="<?= (int) ($editingStu['roll_no'] ?? 0) ?>">
                            </div>
                            <div class="field">
                                <label for="hs-pw">Password <?= $editingStu ? '(Leave blank to keep)' : '(min 8 chars)' ?></label>
                                <input type="password" id="hs-pw" name="password" minlength="8" <?= $editingStu ? '' : 'required' ?>>
                            </div>
                        </div>
                        <div style="display:flex; gap:8px;">
                            <button type="submit" class="btn btn-primary"><?= $editingStu ? 'Update Student' : 'Add Student' ?></button>
                            <?php if ($editingStu): ?><a class="btn btn-secondary" href="?tab=structure">Cancel</a><?php endif; ?>
                        </div>
                    </form>

                    <div class="table-wrapper" style="margin-top:16px; max-height:280px; overflow:auto;" tabindex="0" role="region" aria-label="Students directory">
                        <table class="portal-table">
                            <thead><tr><th scope="col">PRN</th><th scope="col">Name</th><th scope="col">Class</th><th scope="col">Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($deptStudentsManage as $ds): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) ($ds['reg_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) ($ds['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars(($ds['department'] ?? '') . ' · ' . ($ds['semester'] ?? '') . ' (' . ($ds['batch'] ?? 'B1') . ')', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <div style="display:flex; gap:6px;">
                                                <a class="btn btn-secondary btn-sm" href="?tab=structure&amp;edit_stu=<?= urlencode((string) ($ds['reg_no'] ?? '')) ?>">Edit</a>
                                                <form method="POST" action="?tab=structure" onsubmit="return confirm('Delete student <?= htmlspecialchars((string) ($ds['reg_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?>?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="delete_student">
                                                    <input type="hidden" name="reg_no" value="<?= htmlspecialchars((string) ($ds['reg_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <section class="panel">
                <h2 class="panel-title">Current Teacher-Subject Assignments</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Teacher assignments">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Teacher</th>
                                <th scope="col">Class</th>
                                <th scope="col">Batch</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($deptAssignments as $asg):
                                $meta = findSubjectMeta((string) $asg['department'], (string) $asg['subject_code'], $academics);
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) ($asg['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) ($asg['class_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="badge badge-info"><?= htmlspecialchars((string) ($asg['batch'] ?? 'ALL'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><strong><?= htmlspecialchars((string) ($asg['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong> — <?= htmlspecialchars((string) ($meta['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <form method="POST" action="?tab=structure">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="remove_subject_assignment">
                                            <input type="hidden" name="assignment_id" value="<?= htmlspecialchars((string) ($asg['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($tab === 'profile'): ?>
            <h1 class="section-heading">Faculty Profile &amp; Role Access</h1>
            <p class="section-sub">Account credentials, role permissions, assigned classes, and sign-out controls.</p>
            <div class="panel">
                <div class="profile-hero">
                    <div class="profile-identity">
                        <?php if ($photoPath !== ''): ?>
                            <img class="profile-avatar-lg" src="<?= htmlspecialchars($photoPath, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?>">
                        <?php else: ?>
                            <span class="profile-avatar-fallback"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                        <div>
                            <h2 style="margin:0 0 6px; font-size:22px;"><?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></h2>
                            <div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
                                <span class="role-pill"><?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="badge badge-p">Active Account</span>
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
                        <span class="profile-meta-label">Staff ID</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($teacherStaffId, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Department</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($deptName . ' (' . $teacherDept . ')', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Role</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($roleName, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Tutor Class(es)</span>
                        <span class="profile-meta-value">
                            <?php if (!empty($perms['tutor_classes'])):
                                echo htmlspecialchars(implode(', ', array_map(static fn($c) => $c['id'], $perms['tutor_classes'])), ENT_QUOTES, 'UTF-8');
                            else:
                                echo 'None Assigned';
                            endif; ?>
                        </span>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'timetable'):
            renderTeacherPersonalTimetableTab($teacher, 'timetable');
        ?>

        <?php elseif ($tab === 'dept_timetable' && in_array('dept_timetable', $allowedTabs, true)):
            renderHODDepartmentTimetableTab($teacherDept, $users, $academics);
        ?>

        <?php endif; ?>
    </main>

    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
    (() => {
        const presentBoxes = Array.from(document.querySelectorAll('.att-present-cb'));
        const counter = document.getElementById('att-live-counter');
        const checkAll = document.getElementById('btn-check-all');
        const uncheckAll = document.getElementById('btn-uncheck-all');

        function syncAttendanceUI() {
            if (!counter || presentBoxes.length === 0) return;
            let present = 0;
            presentBoxes.forEach((cb) => {
                const labelText = cb.parentElement?.querySelector('.att-status-text');
                if (cb.checked) {
                    present++;
                    if (labelText) labelText.textContent = 'Present';
                } else {
                    if (labelText) labelText.textContent = 'Absent';
                }
            });
            counter.textContent = 'Present: ' + present + ' / ' + presentBoxes.length;
        }

        presentBoxes.forEach((cb) => cb.addEventListener('change', syncAttendanceUI));
        document.querySelectorAll('.att-late-cb').forEach((lcb) => {
            lcb.addEventListener('change', () => {
                const row = lcb.closest('tr');
                const pcb = row?.querySelector('.att-present-cb');
                if (lcb.checked && pcb) {
                    pcb.checked = true;
                    syncAttendanceUI();
                }
            });
        });

        checkAll?.addEventListener('click', () => {
            presentBoxes.forEach((cb) => { cb.checked = true; });
            syncAttendanceUI();
        });
        uncheckAll?.addEventListener('click', () => {
            presentBoxes.forEach((cb) => { cb.checked = false; });
            document.querySelectorAll('.att-late-cb').forEach((lcb) => { lcb.checked = false; });
            syncAttendanceUI();
        });
        syncAttendanceUI();

        document.querySelectorAll('.att-mode-select').forEach((sel) => {
            sel.addEventListener('change', () => {
                const row = sel.closest('tr');
                const pctInput = row?.querySelector('.att-pct-input');
                if (!pctInput) return;
                if (sel.value === 'auto') {
                    pctInput.value = sel.dataset.autoPct || '0';
                    pctInput.readOnly = true;
                } else {
                    pctInput.readOnly = false;
                }
            });
        });

        document.getElementById('btn-print-report')?.addEventListener('click', () => window.print());
        document.querySelectorAll('.btn-print-trigger').forEach((btn) => {
            btn.addEventListener('click', () => window.print());
        });
    })();
    </script>
</body>

</html>
