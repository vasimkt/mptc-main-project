<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/portal_components.php';

ensureSeedData();
$auth = requireAuth('parent', '../login/parent-login.php');
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$users = storeRead('users', []);
$parent = null;
foreach ($users['parents'] ?? [] as $par) {
    if ($par['parent_id'] === $auth['identifier']) {
        $parent = $par;
        break;
    }
}

if (!$parent) {
    destroyAuthSession();
    header('Location: ../login/parent-login.php');
    exit;
}

// Resolve strictly linked wards only (anti-IDOR)
$linkedWards = [];
foreach ($users['students'] ?? [] as $stu) {
    if (parentHasStudentAccess($parent, $stu['reg_no'])) {
        $linkedWards[$stu['reg_no']] = $stu;
    }
}

$requestedWard = strtoupper(trim((string) ($_GET['ward'] ?? '')));
if ($requestedWard !== '' && !isset($linkedWards[$requestedWard])) {
    recordSecurityEvent('IDOR_BLOCKED', $parent['parent_id'], "Attempted access to unlinked student {$requestedWard}.");
    $requestedWard = '';
}
$activeWard = $requestedWard !== '' ? $linkedWards[$requestedWard] : (reset($linkedWards) ?: null);

$validTabs = ['overview', 'attendance', 'calendar', 'internals', 'notes'];
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $validTabs, true)) {
    $tab = 'overview';
}

$flashSuccess = '';
$flashError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Security token mismatch. Please refresh and try again.';
    } elseif (($_POST['action'] ?? '') === 'send_parent_note') {
        $tab = 'notes';
        $regNo = strtoupper(trim((string) ($_POST['reg_no'] ?? '')));
        $category = trim((string) ($_POST['category'] ?? 'Leave Request'));
        $message = trim((string) ($_POST['message'] ?? ''));
        $allowedCats = ['Leave Request', 'PTA Query', 'Medical / Absence Note'];

        if (!isset($linkedWards[$regNo])) {
            recordSecurityEvent('IDOR_BLOCKED', $parent['parent_id'], "POST note rejected for unlinked ward {$regNo}.");
            $flashError = 'Unauthorized student reference.';
        } elseif (strlen($message) < 5 || strlen($message) > 500) {
            $flashError = 'Please enter a message between 5 and 500 characters.';
        } else {
            $safeCat = in_array($category, $allowedCats, true) ? $category : 'Leave Request';
            storeUpdate('communications', static function (array $cData) use ($regNo, $parent, $safeCat, $message): array {
                $notes = $cData['notes'] ?? [];
                array_unshift($notes, [
                    'id' => 'note-' . bin2hex(random_bytes(4)),
                    'reg_no' => $regNo,
                    'sender_role' => 'parent',
                    'sender_id' => $parent['parent_id'],
                    'sender_name' => $parent['name'] . ' (Parent)',
                    'category' => $safeCat,
                    'message' => $message,
                    'created_at' => date('c'),
                ]);
                $cData['notes'] = array_slice($notes, 0, 200);
                return $cData;
            }, ['notes' => []]);
            recordSecurityEvent('PARENT_NOTE_SENT', $parent['parent_id'], "Sent {$safeCat} for {$regNo}.");
            $flashSuccess = "Your {$safeCat} has been sent to the department faculty.";
        }
    }
}

$academics = storeRead('academics', []);
$commsData = storeRead('communications', ['notes' => []]);
$periodSlots = getPeriodSlots();
$depts = getDepartmentNames();
$csrf = getCsrfToken();
$monthParam = $_GET['month'] ?? date('Y-m');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parent Portal | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
</head>

<body>
    <header class="portal-topbar">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo">
            <div>
                <strong>MPTC Parent Portal</strong>
                <small>Model Polytechnic College, Vadakara</small>
            </div>
        </a>
        <div class="portal-userbar">
            <span class="user-chip">👪 <?= htmlspecialchars($parent['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($parent['parent_id'], ENT_QUOTES, 'UTF-8') ?>)</span>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <?php if (!$activeWard): ?>
        <main class="portal-main">
            <div class="alert alert-warning">No student account is currently linked to your Parent ID. Please contact the college office.</div>
        </main>
    <?php else:
        $wardReg = $activeWard['reg_no'];
        $deptName = $depts[$activeWard['department']] ?? $activeWard['department'];
        $analytics = buildStudentAttendanceAnalytics($activeWard, $academics);
        $nowCtx = buildStudentNowPeriods($activeWard, $analytics, $academics, $periodSlots);
        $attMarksInfo = $analytics['attendance_marks'];
        $wardNotes = array_values(array_filter(
            $commsData['notes'] ?? [],
            static fn($n) => strcasecmp((string) $n['reg_no'], $wardReg) === 0
        ));
        $wardQuery = 'ward=' . urlencode($wardReg);
    ?>
        <nav class="portal-tabs" aria-label="Parent portal sections">
            <div class="portal-tabs-inner">
                <a class="tab-link" href="?tab=overview&amp;<?= $wardQuery ?>" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>🏠 Ward Overview</a>
                <a class="tab-link" href="?tab=attendance&amp;<?= $wardQuery ?>" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>📊 Graphical &amp; 7-Period Attendance</a>
                <a class="tab-link" href="?tab=calendar&amp;<?= $wardQuery ?>" <?= $tab === 'calendar' ? 'aria-current="page"' : '' ?>>📅 Attendance Calendar</a>
                <a class="tab-link" href="?tab=internals&amp;<?= $wardQuery ?>" <?= $tab === 'internals' ? 'aria-current="page"' : '' ?>>📝 Internal Results &amp; Exams</a>
                <a class="tab-link" href="?tab=notes&amp;<?= $wardQuery ?>" <?= $tab === 'notes' ? 'aria-current="page"' : '' ?>>💬 Leave &amp; Faculty Notes</a>
            </div>
        </nav>

        <main class="portal-main">
            <?php if (count($linkedWards) > 1): ?>
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:18px; max-width:420px;">
                    <input type="hidden" name="tab" value="<?= htmlspecialchars($tab, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="field" style="margin:0;">
                        <label for="ward-select">Viewing Ward</label>
                        <select id="ward-select" name="ward">
                            <?php foreach ($linkedWards as $wReg => $wInfo): ?>
                                <option value="<?= htmlspecialchars($wReg, ENT_QUOTES, 'UTF-8') ?>" <?= $wReg === $wardReg ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($wReg . ' — ' . $wInfo['name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary btn-sm">Switch</button>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($flashSuccess !== ''): ?>
                <div class="alert alert-success" role="status"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($flashError !== ''): ?>
                <div class="alert alert-error" role="alert"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <?php if ($analytics['overall_pct'] < 75.0): ?>
                <div class="alert alert-warning" role="status">
                    <strong>Attendance Shortage Alert:</strong> <?= htmlspecialchars($activeWard['name'], ENT_QUOTES, 'UTF-8') ?>'s overall attendance is
                    <strong><?= number_format($analytics['overall_pct'], 1) ?>%</strong> (below the 75% exam eligibility requirement).
                </div>
            <?php endif; ?>

            <?php if ($tab === 'overview'): ?>
                <h1 class="section-heading">Ward Progress: <?= htmlspecialchars($activeWard['name'], ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="section-sub">
                    Register No: <strong><?= htmlspecialchars($wardReg, ENT_QUOTES, 'UTF-8') ?></strong> •
                    <?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($activeWard['semester'], ENT_QUOTES, 'UTF-8') ?>
                </p>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-label">Overall Attendance</div>
                        <div class="kpi-val"><?= number_format($analytics['overall_pct'], 1) ?>%</div>
                        <div class="kpi-note"><?= $analytics['present_count'] + $analytics['late_count'] ?> of <?= $analytics['total_classes'] ?> periods</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-label">Attendance Mark (7-Period)</div>
                        <div class="kpi-val"><?= $attMarksInfo['marks'] ?> / <?= $attMarksInfo['max'] ?></div>
                        <div class="kpi-note"><?= htmlspecialchars($attMarksInfo['label'], ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-label">Absent Periods</div>
                        <div class="kpi-val"><?= $analytics['absent_count'] ?></div>
                        <div class="kpi-note">Across <?= $analytics['working_days'] ?> recorded days</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-label">Faculty / Leave Notes</div>
                        <div class="kpi-val"><?= count($wardNotes) ?></div>
                        <div class="kpi-note"><a href="?tab=notes&amp;<?= $wardQuery ?>" style="color:var(--accent-dark); font-weight:600;">View / Message →</a></div>
                    </div>
                </div>

                <?php renderNowPeriodsPanel($nowCtx); ?>
                <?php renderAttendanceDonutAndSlab($analytics); ?>

            <?php elseif ($tab === 'attendance'): ?>
                <h1 class="section-heading">Ward 7-Period Graphical Attendance</h1>
                <p class="section-sub"><?= htmlspecialchars($activeWard['name'] . ' (' . $wardReg . ')', ENT_QUOTES, 'UTF-8') ?> — Subject &amp; Period 1–7 consistency.</p>
                <?php renderAttendanceGraphicalPanels($analytics, $periodSlots); ?>

            <?php elseif ($tab === 'calendar'): ?>
                <h1 class="section-heading">Ward Attendance Calendar</h1>
                <p class="section-sub">Click any highlighted working date to inspect all 7 periods (P1–P7).</p>
                <?php renderAttendanceCalendarPanel($analytics, $periodSlots, $monthParam, $nowCtx['latestRecordedDate'], $cspNonce, $wardQuery); ?>

            <?php elseif ($tab === 'internals'): ?>
                <h1 class="section-heading">Ward Internal Results &amp; Exams</h1>
                <p class="section-sub"><?= htmlspecialchars($activeWard['name'] . ' (' . $wardReg . ')', ENT_QUOTES, 'UTF-8') ?> — Internal marks, eligibility, and exams.</p>
                <?php renderInternalsAndExamsPanels($activeWard, $analytics, $academics); ?>

            <?php elseif ($tab === 'notes'): ?>
                <h1 class="section-heading">Leave Request &amp; Faculty Communication</h1>
                <p class="section-sub">Submit a leave or absence note for <?= htmlspecialchars($activeWard['name'], ENT_QUOTES, 'UTF-8') ?> and view faculty updates.</p>

                <div class="grid-2">
                    <div class="panel">
                        <h2 class="panel-title">Send Note / Leave Request</h2>
                        <form method="POST" action="?tab=notes&amp;<?= $wardQuery ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="send_parent_note">
                            <input type="hidden" name="reg_no" value="<?= htmlspecialchars($wardReg, ENT_QUOTES, 'UTF-8') ?>">

                            <div class="field">
                                <label for="par-cat">Category</label>
                                <select id="par-cat" name="category">
                                    <option value="Leave Request">Leave Request</option>
                                    <option value="Medical / Absence Note">Medical / Absence Note</option>
                                    <option value="PTA Query">PTA Query</option>
                                </select>
                            </div>

                            <div class="field">
                                <label for="par-msg">Message to Faculty</label>
                                <textarea id="par-msg" name="message" rows="4" minlength="5" maxlength="500" required></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary">Send Note</button>
                        </form>
                    </div>

                    <div class="panel">
                        <h2 class="panel-title">Communication History</h2>
                        <?php if (empty($wardNotes)): ?>
                            <p style="color:var(--muted);">No faculty remarks or parent notes yet.</p>
                        <?php else: ?>
                            <div style="display:flex; flex-direction:column; gap:10px;">
                                <?php foreach ($wardNotes as $n): ?>
                                    <div style="padding:12px 14px; border:1px solid var(--line); border-radius:10px; background:var(--bg);">
                                        <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                                            <strong><?= htmlspecialchars($n['sender_name'], ENT_QUOTES, 'UTF-8') ?></strong>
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
    <?php endif; ?>
</body>

</html>
