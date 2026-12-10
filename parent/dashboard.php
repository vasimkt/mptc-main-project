<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/portal_components.php';
require_once __DIR__ . '/../includes/db_sync.php';

ensureSeedData();
$auth = requireAuth('parent', '../login/parent-login.php');
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$users = storeRead('users', ['parents' => [], 'students' => []]);
$parent = null;
foreach ($users['parents'] ?? [] as $par) {
    if (strcasecmp((string) ($par['parent_id'] ?? ''), (string) $auth['identifier']) === 0) {
        $parent = $par;
        break;
    }
}

if (!$parent || empty($parent['active'])) {
    destroyAuthSession();
    header('Location: ../login/parent-login.php');
    exit;
}

// Resolve strictly linked wards only (anti-IDOR)
$linkedWards = [];
foreach ($users['students'] ?? [] as $stu) {
    $reg = (string) ($stu['reg_no'] ?? '');
    if ($reg !== '' && parentHasStudentAccess($parent, $reg)) {
        $linkedWards[$reg] = $stu;
    }
}

$requestedWard = strtoupper(trim((string) ($_GET['ward'] ?? '')));
if ($requestedWard !== '' && !isset($linkedWards[$requestedWard])) {
    recordSecurityEvent('IDOR_BLOCKED', $parent['parent_id'], "Attempted access to unlinked student {$requestedWard}.");
    $requestedWard = '';
}
$activeWard = $requestedWard !== '' ? $linkedWards[$requestedWard] : (reset($linkedWards) ?: null);

$validTabs = ['overview', 'attendance', 'calendar', 'internals', 'notes', 'profile'];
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
            $noteEntry = [
                'id' => 'note-' . bin2hex(random_bytes(4)),
                'reg_no' => $regNo,
                'sender_role' => 'parent',
                'sender_id' => $parent['parent_id'],
                'sender_name' => (string) $parent['name'] . ' (Parent)',
                'category' => $safeCat,
                'message' => $message,
                'created_at' => date('c'),
            ];
            storeUpdate('communications', static function (array $cData) use ($noteEntry): array {
                $notes = $cData['notes'] ?? [];
                array_unshift($notes, $noteEntry);
                $cData['notes'] = array_slice($notes, 0, 200);
                return $cData;
            }, ['notes' => []]);
            dbRunSync(static function (PDO $pdo) use ($noteEntry): void {
                dbSyncNotice($pdo, $noteEntry);
            });
            recordSecurityEvent('PARENT_NOTE_SENT', $parent['parent_id'], "Sent {$safeCat} for {$regNo}.");
            $flashSuccess = "Your {$safeCat} has been sent to the department faculty.";
            $activeWard = $linkedWards[$regNo];
        }
    } elseif (($_POST['action'] ?? '') === 'change_own_password') {
        $tab = 'profile';
        $currentPw = (string) ($_POST['current_password'] ?? '');
        $newPw = (string) ($_POST['new_password'] ?? '');
        $confirmPw = (string) ($_POST['confirm_password'] ?? '');
        if ($currentPw === '' || strlen($newPw) < 8) {
            $flashError = 'Enter your current password and a new password (min 8 characters).';
        } elseif ($newPw !== $confirmPw) {
            $flashError = 'New password and confirmation do not match.';
        } else {
            $errMsg = '';
            $syncedParent = null;
            $newHash = password_hash($newPw, PASSWORD_DEFAULT);
            storeUpdate('users', static function (array $u) use ($parent, $currentPw, $newHash, &$errMsg, &$syncedParent): array {
                foreach ($u['parents'] ?? [] as &$p) {
                    if (strcasecmp((string) ($p['parent_id'] ?? ''), (string) $parent['parent_id']) === 0) {
                        if (!password_verify($currentPw, (string) ($p['password_hash'] ?? ''))) {
                            $errMsg = 'Current password is incorrect.';
                            return $u;
                        }
                        $p['password_hash'] = $newHash;
                        $syncedParent = $p;
                        break;
                    }
                }
                unset($p);
                if (!$syncedParent && $errMsg === '') {
                    $errMsg = 'Parent account record could not be verified.';
                }
                return $u;
            });
            if ($errMsg !== '') {
                $flashError = $errMsg;
            } else {
                dbRunSync(static function (PDO $pdo) use ($syncedParent): void {
                    dbSyncParent($pdo, $syncedParent);
                });
                if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                    rotateCsrfToken();
                }
                $flashSuccess = 'Your password has been updated.';
            }
        }
    }
}

$academics = storeRead('academics', []);
$commsData = storeRead('communications', ['notes' => []]);
$periodSlots = getPeriodSlots();
$depts = getDepartmentNames();
$csrf = getCsrfToken();
$monthParam = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
    $monthParam = date('Y-m');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parent Portal | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css?v=<?= @filemtime(__DIR__ . '/../assets/portal.css') ?: '2' ?>">
</head>

<body>
    <header class="portal-topbar">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo" width="38" height="38">
            <div>
                <strong>MPTC Parent Portal</strong>
                <small>Model Polytechnic College, Vadakara</small>
            </div>
        </a>
        <div class="portal-userbar">
            <a href="../login/student-login.php" class="btn btn-secondary btn-sm">Student Login</a>
            <span class="user-chip">👪 <?= htmlspecialchars((string) $parent['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $parent['parent_id'], ENT_QUOTES, 'UTF-8') ?>)</span>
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
        $wardReg = (string) $activeWard['reg_no'];
        $wardDept = strtoupper((string) ($activeWard['department'] ?? 'CT'));
        $deptName = $depts[$wardDept] ?? $wardDept;
        $analytics = buildStudentAttendanceAnalytics($activeWard, $academics);
        $nowCtx = buildStudentNowPeriods($activeWard, $analytics, $academics, $periodSlots);
        $attMarksInfo = $analytics['attendance_marks'];
        $wardNotes = array_values(array_filter(
            $commsData['notes'] ?? [],
            static fn($n) => strcasecmp((string) ($n['reg_no'] ?? ''), $wardReg) === 0
        ));
        $wardQuery = 'ward=' . urlencode($wardReg);

        // Monthly attendance stats for selected month
        $wMonthDays = $academics['attendance'][$wardReg] ?? [];
        $wPresent = 0;
        $wLate = 0;
        $wAbsent = 0;
        $wTotal = 0;
        $wDays = 0;
        foreach ($wMonthDays as $dKey => $pArr) {
            if (is_string($dKey) && str_starts_with($dKey, $monthParam . '-') && is_array($pArr)) {
                $wDays++;
                for ($p = 1; $p <= count($periodSlots); $p++) {
                    $v = strtoupper((string) ($pArr[(string) $p] ?? $pArr[$p] ?? ''));
                    if (!in_array($v, ['P', 'A', 'L'], true)) {
                        continue;
                    }
                    $wTotal++;
                    if ($v === 'P') {
                        $wPresent++;
                    } elseif ($v === 'L') {
                        $wLate++;
                    } else {
                        $wAbsent++;
                    }
                }
            }
        }
        $wAttended = $wPresent + $wLate;
        $wPct = $wTotal > 0 ? round(($wAttended / $wTotal) * 100, 1) : 0.0;
    ?>
        <nav class="portal-tabs" aria-label="Parent portal sections">
            <div class="portal-tabs-inner">
                <a class="tab-link" href="?tab=overview&amp;<?= $wardQuery ?>" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>🏠 Ward Overview</a>
                <a class="tab-link" href="?tab=attendance&amp;<?= $wardQuery ?>" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>📊 Graphical &amp; <?= count($periodSlots) ?>-Period Attendance</a>
                <a class="tab-link" href="?tab=calendar&amp;<?= $wardQuery ?>" <?= $tab === 'calendar' ? 'aria-current="page"' : '' ?>>📅 Monthly &amp; Calendar</a>
                <a class="tab-link" href="?tab=internals&amp;<?= $wardQuery ?>" <?= $tab === 'internals' ? 'aria-current="page"' : '' ?>>📝 Internal Results &amp; Exams</a>
                <a class="tab-link" href="?tab=notes&amp;<?= $wardQuery ?>" <?= $tab === 'notes' ? 'aria-current="page"' : '' ?>>💬 Leave &amp; Faculty Notes (<?= count($wardNotes) ?>)</a>
                <a class="tab-link" href="?tab=profile&amp;<?= $wardQuery ?>" <?= $tab === 'profile' ? 'aria-current="page"' : '' ?>>👤 My Account</a>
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
                                <option value="<?= htmlspecialchars((string) $wReg, ENT_QUOTES, 'UTF-8') ?>" <?= $wReg === $wardReg ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $wReg . ' — ' . $wInfo['name'], ENT_QUOTES, 'UTF-8') ?>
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

            <?php if ((float) $analytics['overall_pct'] < 75.0): ?>
                <div class="alert alert-warning" role="status">
                    <strong>Attendance Shortage Alert:</strong> <?= htmlspecialchars((string) $activeWard['name'], ENT_QUOTES, 'UTF-8') ?>'s overall attendance is
                    <strong><?= number_format((float) $analytics['overall_pct'], 1) ?>%</strong> (below the 75% exam eligibility requirement).
                </div>
            <?php endif; ?>

            <?php if ($tab === 'overview'): ?>
                <h1 class="section-heading">Ward Progress: <?= htmlspecialchars((string) $activeWard['name'], ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="section-sub">
                    Register No: <strong><?= htmlspecialchars($wardReg, ENT_QUOTES, 'UTF-8') ?></strong> •
                    <?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($wardDept, ENT_QUOTES, 'UTF-8') ?>) •
                    <?= htmlspecialchars((string) $activeWard['semester'], ENT_QUOTES, 'UTF-8') ?>
                </p>

                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-label">Overall Attendance</div>
                        <div class="kpi-val"><?= number_format((float) $analytics['overall_pct'], 1) ?>%</div>
                        <div class="kpi-note"><?= (int) $analytics['present_count'] + (int) $analytics['late_count'] ?> of <?= (int) $analytics['total_classes'] ?> periods</div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-label">Attendance Mark (<?= count($periodSlots) ?>-Period)</div>
                        <div class="kpi-val"><?= htmlspecialchars((string) $attMarksInfo['marks'], ENT_QUOTES, 'UTF-8') ?> / <?= htmlspecialchars((string) $attMarksInfo['max'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="kpi-note"><?= htmlspecialchars((string) $attMarksInfo['label'], ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-label">Absent Periods</div>
                        <div class="kpi-val"><?= (int) $analytics['absent_count'] ?></div>
                        <div class="kpi-note"><a href="?tab=calendar&amp;<?= $wardQuery ?>" style="color:var(--accent-dark); font-weight:600;">Monthly &amp; Calendar →</a></div>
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
                <h1 class="section-heading">Ward <?= count($periodSlots) ?>-Period Graphical Attendance</h1>
                <p class="section-sub"><?= htmlspecialchars((string) $activeWard['name'] . ' (' . $wardReg . ')', ENT_QUOTES, 'UTF-8') ?> — Subject &amp; Period 1–<?= count($periodSlots) ?> consistency.</p>
                <?php renderAttendanceGraphicalPanels($analytics, $periodSlots); ?>

            <?php elseif ($tab === 'calendar'): ?>
                <h1 class="section-heading">Ward Monthly Summary &amp; Attendance Calendar</h1>
                <p class="section-sub">Check monthly attendance and click any working date to inspect P1–P<?= count($periodSlots) ?>.</p>

                <section class="panel" style="margin-bottom:18px;">
                    <h2 class="panel-title">Monthly Attendance Summary (<?= htmlspecialchars($monthParam, ENT_QUOTES, 'UTF-8') ?>)</h2>
                    <form method="GET" action="" class="form-grid-inline" style="margin-bottom:14px;">
                        <input type="hidden" name="tab" value="calendar">
                        <input type="hidden" name="ward" value="<?= htmlspecialchars($wardReg, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="field" style="margin:0; max-width:220px;">
                            <label for="par-month-pick">Select Month</label>
                            <input type="month" id="par-month-pick" name="month" value="<?= htmlspecialchars($monthParam, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div>
                            <button type="submit" class="btn btn-secondary btn-sm">Update Month</button>
                        </div>
                    </form>
                    <p style="font-size:14px; color:var(--ink);">
                        <strong>Recorded Days:</strong> <?= $wDays ?> •
                        <strong>Present:</strong> <?= $wPresent ?> •
                        <strong>Late:</strong> <?= $wLate ?> •
                        <strong>Absent:</strong> <?= $wAbsent ?> •
                        <strong>Monthly Attendance:</strong> <span class="badge <?= $wPct >= 75.0 ? 'badge-p' : 'badge-a' ?>"><?= number_format($wPct, 1) ?>%</span>
                    </p>
                </section>

                <?php renderAttendanceCalendarPanel($analytics, $periodSlots, $monthParam, $nowCtx['latestRecordedDate'], $cspNonce, $wardQuery); ?>

            <?php elseif ($tab === 'internals'): ?>
                <h1 class="section-heading">Ward Internal Results &amp; Exams</h1>
                <p class="section-sub"><?= htmlspecialchars((string) $activeWard['name'] . ' (' . $wardReg . ')', ENT_QUOTES, 'UTF-8') ?> — Internal marks, eligibility, and exams.</p>
                <?php renderInternalsAndExamsPanels($activeWard, $analytics, $academics); ?>

            <?php elseif ($tab === 'notes'): ?>
                <h1 class="section-heading">Leave Request &amp; Faculty Communication</h1>
                <p class="section-sub">Submit a leave or absence note for <?= htmlspecialchars((string) $activeWard['name'], ENT_QUOTES, 'UTF-8') ?> and view faculty updates.</p>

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
                                            <strong><?= htmlspecialchars((string) ($n['sender_name'] ?? 'User'), ENT_QUOTES, 'UTF-8') ?></strong>
                                            <span class="badge <?= ($n['sender_role'] ?? '') === 'parent' ? 'badge-l' : 'badge-info' ?>">
                                                <?= htmlspecialchars((string) ($n['category'] ?? 'Note'), ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </div>
                                        <p style="font-size:13.5px;"><?= htmlspecialchars((string) ($n['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($tab === 'profile'): ?>
                <div class="panel" style="max-width:640px;">
                    <h2 class="panel-title">My Parent Account</h2>
                    <p class="panel-sub">
                        Parent ID: <strong><?= htmlspecialchars((string) $parent['parent_id'], ENT_QUOTES, 'UTF-8') ?></strong>
                        · Name: <?= htmlspecialchars((string) $parent['name'], ENT_QUOTES, 'UTF-8') ?>
                        · Linked ward(s): <?= count($linkedWards) ?>
                    </p>
                </div>
                <?php renderSelfChangePasswordPanel([
                    'id_prefix' => 'par-self-pw',
                    'heading' => 'Change My Password',
                    'form_action_url' => '?tab=profile&' . $wardQuery,
                    'action_name' => 'change_own_password',
                    'csrf' => $csrf,
                ]); ?>
            <?php endif; ?>
        </main>
    <?php endif; ?>
</body>

</html>