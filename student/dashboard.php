<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/portal_components.php';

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
$commsData = storeRead('communications', ['notes' => []]);
$analytics = buildStudentAttendanceAnalytics($student, $academics);
$periodSlots = getPeriodSlots();
$depts = getDepartmentNames();
$deptName = $depts[$student['department']] ?? $student['department'];
$csrf = getCsrfToken();

$nowCtx = buildStudentNowPeriods($student, $analytics, $academics, $periodSlots);
$monthParam = $_GET['month'] ?? date('Y-m');
$attMarksInfo = $analytics['attendance_marks'];

$mySurveyResponses = [];
foreach ($surveyData['responses'] ?? [] as $r) {
    if ($r['reg_no'] === $student['reg_no']) {
        $mySurveyResponses[$r['survey_id']] = $r;
    }
}

$studentNotes = array_values(array_filter(
    $commsData['notes'] ?? [],
    static fn($n) => strcasecmp((string) $n['reg_no'], $student['reg_no']) === 0
));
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
                    <div class="kpi-val"><?= number_format($analytics['overall_pct'], 1) ?>%</div>
                    <div class="kpi-note"><?= $analytics['present_count'] + $analytics['late_count'] ?> of <?= $analytics['total_classes'] ?> periods attended</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Attendance Mark (7-Period)</div>
                    <div class="kpi-val"><?= $attMarksInfo['marks'] ?> / <?= $attMarksInfo['max'] ?></div>
                    <div class="kpi-note"><?= htmlspecialchars($attMarksInfo['label'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Now Period Status</div>
                    <div class="kpi-val"><?= $nowCtx['currentLivePeriod'] !== null ? 'P' . $nowCtx['currentLivePeriod'] : ($nowCtx['isWeekend'] ? 'Weekend' : 'After Hrs') ?></div>
                    <div class="kpi-note">IST Time: <?= htmlspecialchars($nowCtx['nowTime'], ENT_QUOTES, 'UTF-8') ?> (7-Period Schedule)</div>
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

            <?php renderNowPeriodsPanel($nowCtx); ?>
            <?php renderAttendanceDonutAndSlab($analytics); ?>

            <?php if (!empty($studentNotes)): ?>
                <section class="panel" aria-label="Faculty remarks">
                    <h2 class="panel-title">Recent Faculty &amp; PTA Notices</h2>
                    <div style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                        <?php foreach (array_slice($studentNotes, 0, 5) as $n): ?>
                            <div style="padding:12px 14px; border:1px solid var(--line); border-radius:10px; background:var(--bg);">
                                <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                                    <strong><?= htmlspecialchars($n['sender_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span class="badge badge-info"><?= htmlspecialchars($n['category'], ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <p style="font-size:13.5px; color:var(--ink);"><?= htmlspecialchars($n['message'], ENT_QUOTES, 'UTF-8') ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

        <?php elseif ($tab === 'attendance'): ?>
            <h1 class="section-heading">Graphical &amp; 7-Period Attendance</h1>
            <p class="section-sub">Visual breakdown by Subject (with 75% eligibility line) and by Period (Period 1 to Period 7).</p>
            <?php renderAttendanceGraphicalPanels($analytics, $periodSlots); ?>

        <?php elseif ($tab === 'calendar'): ?>
            <h1 class="section-heading">7-Period Attendance Calendar</h1>
            <p class="section-sub">Click any highlighted working date to inspect all 7 periods (P1–P7) for that day.</p>
            <?php renderAttendanceCalendarPanel($analytics, $periodSlots, $monthParam, $nowCtx['latestRecordedDate'], $cspNonce); ?>

        <?php elseif ($tab === 'internals'): ?>
            <h1 class="section-heading">Full Internal Results &amp; Exam Schedule</h1>
            <p class="section-sub">Subject-wise Series 1, Series 2, Assignment, 7-Period Attendance Marks, and Exam Timetable/Results.</p>
            <?php renderInternalsAndExamsPanels($student, $analytics, $academics); ?>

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
