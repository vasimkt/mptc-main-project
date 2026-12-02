<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';

ensureSeedData();
$auth = requireAuth('teacher', '../login/teacher-login.php');
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$users = storeRead('users', []);
$teacher = null;
foreach ($users['teachers'] ?? [] as $tch) {
    if ($tch['staff_id'] === $auth['identifier']) {
        $teacher = $tch;
        break;
    }
}

if (!$teacher) {
    destroyAuthSession();
    header('Location: ../login/teacher-login.php');
    exit;
}

$validTabs = ['overview', 'attendance', 'marks', 'notes'];
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $validTabs, true)) {
    $tab = 'overview';
}

$deptCode = $teacher['department'];
$depts = getDepartmentNames();
$deptName = $depts[$deptCode] ?? $deptCode;
$periodSlots = getPeriodSlots();
$academics = storeRead('academics', []);
$deptSubjects = $academics['subjects'][$deptCode] ?? [];
$deptSubjectCodes = array_column($deptSubjects, 'code');

// Scope students strictly to this teacher's department
$deptStudents = array_values(array_filter(
    $users['students'] ?? [],
    static fn($s) => teacherHasDepartmentAccess($teacher, (string) ($s['department'] ?? ''))
));
$deptRegMap = [];
foreach ($deptStudents as $stu) {
    $deptRegMap[$stu['reg_no']] = $stu;
}

$flashSuccess = '';
$flashError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Security token mismatch. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'bulk_attendance') {
            $tab = 'attendance';
            $attDate = trim((string) ($_POST['att_date'] ?? ''));
            $matrix = $_POST['att'] ?? [];

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
                $flashError = 'Please choose a valid date.';
            } else {
                $updatedCount = 0;
                storeUpdate('academics', static function (array $acad) use ($matrix, $deptRegMap, $attDate, &$updatedCount): array {
                    foreach ($matrix as $regNo => $periodsInput) {
                        if (!isset($deptRegMap[$regNo]) || !is_array($periodsInput)) {
                            continue; // Enforce department ownership
                        }
                        $clean = [];
                        for ($p = 1; $p <= 7; $p++) {
                            $v = $periodsInput[(string) $p] ?? 'P';
                            $clean[(string) $p] = in_array($v, ['P', 'A', 'L'], true) ? $v : 'P';
                        }
                        $acad['attendance'][$regNo][$attDate] = $clean;
                        $updatedCount++;
                    }
                    return $acad;
                });
                recordSecurityEvent('TEACHER_ATTENDANCE_BULK', $teacher['staff_id'], "Saved 7-period attendance for {$updatedCount} {$deptCode} student(s) on {$attDate}.");
                $flashSuccess = "Saved 7-period attendance for {$updatedCount} student(s) on {$attDate}.";
            }
        } elseif ($action === 'save_internal') {
            $tab = 'marks';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $subCode = trim((string) ($_POST['subject_code'] ?? ''));
            $s1 = max(0, min(20, (int) ($_POST['series1'] ?? 0)));
            $s2 = max(0, min(20, (int) ($_POST['series2'] ?? 0)));
            $assign = max(0, min(10, (int) ($_POST['assignment'] ?? 0)));

            if (!isset($deptRegMap[$regNo]) || !in_array($subCode, $deptSubjectCodes, true)) {
                recordSecurityEvent('IDOR_BLOCKED', $teacher['staff_id'], "Attempted internal edit outside department scope ({$regNo}/{$subCode}).");
                $flashError = 'Unauthorized student or subject outside your department.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($regNo, $subCode, $s1, $s2, $assign): array {
                    $acad['internals'][$regNo][$subCode] = [
                        'series1' => $s1,
                        'series2' => $s2,
                        'assignment' => $assign,
                    ];
                    return $acad;
                });
                recordSecurityEvent('TEACHER_INTERNALS_UPDATED', $teacher['staff_id'], "Updated {$subCode} internals for {$regNo}.");
                $flashSuccess = "Updated internal marks for {$regNo} ({$subCode}).";
            }
        } elseif ($action === 'post_note') {
            $tab = 'notes';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $category = trim((string) ($_POST['category'] ?? 'Academic Update'));
            $message = trim((string) ($_POST['message'] ?? ''));
            $allowedCats = ['Academic Update', 'Attendance Alert', 'PTA Notice', 'Leave Response'];

            if (!isset($deptRegMap[$regNo])) {
                recordSecurityEvent('IDOR_BLOCKED', $teacher['staff_id'], "Attempted note post for non-department student {$regNo}.");
                $flashError = 'You can only send remarks for students in your department.';
            } elseif (strlen($message) < 5 || strlen($message) > 500) {
                $flashError = 'Remark must be between 5 and 500 characters.';
            } else {
                $safeCat = in_array($category, $allowedCats, true) ? $category : 'Academic Update';
                storeUpdate('communications', static function (array $cData) use ($regNo, $teacher, $deptCode, $safeCat, $message): array {
                    $notes = $cData['notes'] ?? [];
                    array_unshift($notes, [
                        'id' => 'note-' . bin2hex(random_bytes(4)),
                        'reg_no' => $regNo,
                        'sender_role' => 'teacher',
                        'sender_id' => $teacher['staff_id'],
                        'sender_name' => $teacher['name'] . " ({$deptCode})",
                        'category' => $safeCat,
                        'message' => $message,
                        'created_at' => date('c'),
                    ]);
                    $cData['notes'] = array_slice($notes, 0, 200);
                    return $cData;
                }, ['notes' => []]);
                recordSecurityEvent('TEACHER_NOTE_POSTED', $teacher['staff_id'], "Posted {$safeCat} note for {$regNo}.");
                $flashSuccess = "Remark posted for {$regNo}.";
            }
        }
    }
}

$academics = storeRead('academics', []);
$commsData = storeRead('communications', ['notes' => []]);
$csrf = getCsrfToken();

$studentSummaries = [];
$shortageCount = 0;
foreach ($deptStudents as $stu) {
    $sum = buildStudentAttendanceAnalytics($stu, $academics);
    if ($sum['overall_pct'] < 75.0) {
        $shortageCount++;
    }
    $studentSummaries[$stu['reg_no']] = $sum;
}

$attDate = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
    $attDate = date('Y-m-d');
}

$selectedStu = $_GET['student'] ?? ($deptStudents[0]['reg_no'] ?? '');
if (!isset($deptRegMap[$selectedStu])) {
    $selectedStu = $deptStudents[0]['reg_no'] ?? '';
}

$nowTime = date('H:i');
$todayDow = (int) date('N');
$isWeekend = ($todayDow > 5);
$activeDow = $isWeekend ? 5 : $todayDow;
$deptSchedule = $academics['timetables'][$deptCode][(string) $activeDow] ?? [];
$subjectMap = [];
foreach ($deptSubjects as $sub) {
    $subjectMap[$sub['code']] = $sub;
}

$deptNotes = array_values(array_filter(
    $commsData['notes'] ?? [],
    static fn($n) => isset($deptRegMap[$n['reg_no']])
));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Portal | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
</head>

<body>
    <header class="portal-topbar">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo">
            <div>
                <strong>MPTC Faculty Portal</strong>
                <small><?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>)</small>
            </div>
        </a>
        <div class="portal-userbar">
            <span class="user-chip">👩‍🏫 <?= htmlspecialchars($teacher['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($teacher['staff_id'], ENT_QUOTES, 'UTF-8') ?>)</span>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <nav class="portal-tabs" aria-label="Teacher portal sections">
        <div class="portal-tabs-inner">
            <a class="tab-link" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>🏠 Department Overview</a>
            <a class="tab-link" href="?tab=attendance" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>🗓 Bulk 7-Period Attendance</a>
            <a class="tab-link" href="?tab=marks" <?= $tab === 'marks' ? 'aria-current="page"' : '' ?>>📝 Internal Marks</a>
            <a class="tab-link" href="?tab=notes" <?= $tab === 'notes' ? 'aria-current="page"' : '' ?>>💬 Parent &amp; Student Remarks</a>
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
            <h1 class="section-heading">Welcome, <?= htmlspecialchars($teacher['name'], ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="section-sub"><?= htmlspecialchars($teacher['designation'], ENT_QUOTES, 'UTF-8') ?> • Assigned Subjects: <?= htmlspecialchars(implode(', ', $teacher['subjects'] ?? []), ENT_QUOTES, 'UTF-8') ?></p>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Department Students</div>
                    <div class="kpi-val"><?= count($deptStudents) ?></div>
                    <div class="kpi-note">Scoped to <?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Shortage Alerts (&lt;75%)</div>
                    <div class="kpi-val"><?= $shortageCount ?></div>
                    <div class="kpi-note">Requires parent/faculty follow-up</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Department Subjects</div>
                    <div class="kpi-val"><?= count($deptSubjects) ?></div>
                    <div class="kpi-note">Active theory &amp; lab courses</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Parent/Faculty Notes</div>
                    <div class="kpi-val"><?= count($deptNotes) ?></div>
                    <div class="kpi-note"><a href="?tab=notes" style="color:var(--accent-dark); font-weight:600;">Open Remarks →</a></div>
                </div>
            </div>

            <section class="panel" aria-labelledby="tch-schedule-heading">
                <h2 class="panel-title" id="tch-schedule-heading">Today's 7-Period Department Timetable (<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>)</h2>
                <p class="panel-sub"><?= $isWeekend ? 'Weekend — showing Friday schedule.' : 'IST Time: ' . htmlspecialchars($nowTime, ENT_QUOTES, 'UTF-8') ?></p>
                <div class="periods-strip">
                    <?php foreach ($periodSlots as $pNum => $slot):
                        $subCode = $deptSchedule[$pNum - 1] ?? '';
                        $subName = $subjectMap[$subCode]['name'] ?? 'General Period';
                        $isMine = in_array($subCode, $teacher['subjects'] ?? [], true);
                        $isNow = !$isWeekend && ($nowTime >= $slot['start'] && $nowTime <= $slot['end']);
                    ?>
                        <article class="period-tile <?= $isNow ? 'is-now' : '' ?>">
                            <div class="period-top">
                                <span><?= htmlspecialchars($slot['short'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php if ($isNow): ?>
                                    <span class="badge badge-info">LIVE NOW</span>
                                <?php endif; ?>
                            </div>
                            <div class="period-time"><?= htmlspecialchars($slot['start'] . ' – ' . $slot['end'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="period-sub"><?= htmlspecialchars($subName, ENT_QUOTES, 'UTF-8') ?></div>
                            <div>
                                <span class="badge <?= $isMine ? 'badge-p' : 'badge-muted' ?>">
                                    <?= $isMine ? 'Your Subject' : htmlspecialchars($subCode, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel" aria-labelledby="dept-roster-heading">
                <h2 class="panel-title" id="dept-roster-heading">Department Student Attendance &amp; Mark Summary</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Department student roster">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Reg. No</th>
                                <th scope="col">Student Name</th>
                                <th scope="col">Semester</th>
                                <th scope="col">Attendance %</th>
                                <th scope="col">Att. Mark (/5)</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($deptStudents as $stu):
                                $sum = $studentSummaries[$stu['reg_no']];
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($stu['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($stu['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($stu['semester'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <span class="badge <?= $sum['overall_pct'] >= 75 ? 'badge-p' : 'badge-a' ?>">
                                            <?= number_format($sum['overall_pct'], 1) ?>%
                                        </span>
                                    </td>
                                    <td><?= $sum['attendance_marks']['marks'] ?> / 5</td>
                                    <td>
                                        <a class="btn btn-secondary btn-sm" href="?tab=marks&amp;student=<?= urlencode($stu['reg_no']) ?>">Edit Marks</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($tab === 'attendance'): ?>
            <h1 class="section-heading">Bulk 7-Period Class Attendance</h1>
            <p class="section-sub">Mark Period 1 through Period 7 for all <?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?> students in a single submission.</p>

            <div class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:20px;">
                    <input type="hidden" name="tab" value="attendance">
                    <div class="field" style="margin:0; max-width:240px;">
                        <label for="bulk-date">Attendance Date</label>
                        <input type="date" id="bulk-date" name="date" value="<?= htmlspecialchars($attDate, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Date</button>
                    </div>
                </form>

                <form method="POST" action="?tab=attendance&amp;date=<?= urlencode($attDate) ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="bulk_attendance">
                    <input type="hidden" name="att_date" value="<?= htmlspecialchars($attDate, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Bulk 7-period attendance sheet" style="margin-bottom:18px;">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Student</th>
                                    <?php for ($p = 1; $p <= 7; $p++): ?>
                                        <th scope="col">P<?= $p ?> (<?= htmlspecialchars($periodSlots[$p]['start'], ENT_QUOTES, 'UTF-8') ?>)</th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($deptStudents as $stu):
                                    $rNo = $stu['reg_no'];
                                    $savedDay = $academics['attendance'][$rNo][$attDate] ?? [];
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?></strong><br>
                                            <small style="color:var(--muted);"><?= htmlspecialchars($stu['name'], ENT_QUOTES, 'UTF-8') ?></small>
                                        </td>
                                        <?php for ($p = 1; $p <= 7; $p++):
                                            $cur = $savedDay[(string) $p] ?? 'P';
                                        ?>
                                            <td>
                                                <select name="att[<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>][<?= $p ?>]" aria-label="<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?> Period <?= $p ?>" style="min-height:38px; padding:4px 8px; border:1px solid #96a89f; border-radius:8px; background:#fff;">
                                                    <option value="P" <?= $cur === 'P' ? 'selected' : '' ?>>P</option>
                                                    <option value="L" <?= $cur === 'L' ? 'selected' : '' ?>>L</option>
                                                    <option value="A" <?= $cur === 'A' ? 'selected' : '' ?>>A</option>
                                                </select>
                                            </td>
                                        <?php endfor; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <button type="submit" class="btn btn-primary">Save Class 7-Period Attendance</button>
                </form>
            </div>

        <?php elseif ($tab === 'marks'): ?>
            <h1 class="section-heading">Department Internal Marks</h1>
            <p class="section-sub">Update Series 1 (/20), Series 2 (/20), and Assignment (/10) for <?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?> students.</p>

            <div class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:20px;">
                    <input type="hidden" name="tab" value="marks">
                    <div class="field" style="margin:0; max-width:340px;">
                        <label for="tch-stu">Select Student</label>
                        <select id="tch-stu" name="student">
                            <?php foreach ($deptStudents as $stu): ?>
                                <option value="<?= htmlspecialchars($stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>" <?= $selectedStu === $stu['reg_no'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($stu['reg_no'] . ' — ' . $stu['name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Student</button>
                    </div>
                </form>

                <?php if ($selectedStu !== ''): ?>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Edit student internal marks">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Code</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col">Series 1 (/20)</th>
                                    <th scope="col">Series 2 (/20)</th>
                                    <th scope="col">Assignment (/10)</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($deptSubjects as $sub):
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
                                                <input type="number" name="series1" min="0" max="20" value="<?= (int) $m['series1'] ?>" aria-label="Series 1" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                                <input type="number" name="series2" min="0" max="20" value="<?= (int) $m['series2'] ?>" aria-label="Series 2" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                                <input type="number" name="assignment" min="0" max="10" value="<?= (int) $m['assignment'] ?>" aria-label="Assignment" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                                <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        <?php elseif ($tab === 'notes'): ?>
            <h1 class="section-heading">Parent &amp; Student Remarks</h1>
            <p class="section-sub">Send academic notices or reply to parent leave requests for <?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?> students.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Post New Remark / Alert</h2>
                    <form method="POST" action="?tab=notes">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="post_note">
                        <div class="field">
                            <label for="note-stu">Student</label>
                            <select id="note-stu" name="reg_no">
                                <?php foreach ($deptStudents as $stu): ?>
                                    <option value="<?= htmlspecialchars($stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($stu['reg_no'] . ' — ' . $stu['name'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="note-cat">Category</label>
                            <select id="note-cat" name="category">
                                <option value="Academic Update">Academic Update</option>
                                <option value="Attendance Alert">Attendance Alert</option>
                                <option value="PTA Notice">PTA Notice</option>
                                <option value="Leave Response">Leave Response</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="note-msg">Message</label>
                            <textarea id="note-msg" name="message" rows="4" minlength="5" maxlength="500" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Send Remark</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Department Communication Feed</h2>
                    <?php if (empty($deptNotes)): ?>
                        <p style="color:var(--muted);">No remarks or parent notes yet.</p>
                    <?php else: ?>
                        <div style="display:flex; flex-direction:column; gap:10px;">
                            <?php foreach (array_slice($deptNotes, 0, 20) as $n): ?>
                                <div style="padding:12px 14px; border:1px solid var(--line); border-radius:10px; background:var(--bg);">
                                    <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                                        <strong><?= htmlspecialchars($n['reg_no'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($n['sender_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span class="badge <?= $n['sender_role'] === 'parent' ? 'badge-l' : 'badge-info' ?>">
                                            <?= htmlspecialchars($n['category'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>
                                    <p style="font-size:13.5px;"><?= htmlspecialchars($n['message'], ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </main>
</body>

</html>
