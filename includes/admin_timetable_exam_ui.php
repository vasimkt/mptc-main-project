<?php
/**
 * Admin Dashboard Sub-Modules:
 *   1. Master Timetable Management & Conflict Detection Engine
 *   2. Automated Examination Seating Arrangement Generator, Visual Grid & Exports
 */

require_once __DIR__ . '/timetable_service.php';
require_once __DIR__ . '/exam_seating_service.php';

function adminCsvEscape(string $val): string
{
    return ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) ? "'" . $val : $val;
}

/**
 * Handle CSV / Excel file downloads for Admin Timetable & Examination Seating Reports.
 */
function handleAdminTimetableExamExport(string $tab): void
{
    $exportType = strtolower(trim((string) ($_GET['export'] ?? '')));
    if ($exportType === '') {
        return;
    }

    if ($tab === 'timetables' && in_array($exportType, ['tt_csv', 'tt_excel'], true)) {
        $ttStore = loadTimetableStore();
        $year = trim((string) ($_GET['tt_year'] ?? ($ttStore['active_year'] ?? '2026-2027')));
        $deptFilter = strtoupper(trim((string) ($_GET['tt_dept'] ?? '')));
        $semFilter = (int) ($_GET['tt_sem'] ?? 0);
        $periods = $ttStore['periods'] ?? ttDefaultPeriodSlots();
        $days = ttDayNames();

        if ($exportType === 'tt_excel') {
            header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
            header('Content-Disposition: attachment; filename="mptc_master_timetable_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $year) . '.xls"');
            echo "<html><head><meta charset='UTF-8'></head><body><table border='1'><tr><th>Academic Year</th><th>Department</th><th>Semester</th><th>Division</th><th>Status</th><th>Day</th><th>Period</th><th>Timing</th><th>Subject Code</th><th>Subject Name</th><th>Teacher</th><th>Room</th><th>Batch</th></tr>";
            foreach ($ttStore['timetables'] ?? [] as $ttObj) {
                if (($ttObj['academic_year'] ?? '') !== $year) continue;
                if ($deptFilter !== '' && ($ttObj['department'] ?? '') !== $deptFilter) continue;
                if ($semFilter > 0 && (int) ($ttObj['semester'] ?? 0) !== $semFilter) continue;
                foreach ($ttObj['slots'] ?? [] as $dStr => $pMap) {
                    foreach ($pMap as $pStr => $entries) {
                        $slot = $periods[(string) $pStr] ?? ['start' => '', 'end' => ''];
                        foreach ($entries as $e) {
                            echo '<tr>'
                                . '<td>' . htmlspecialchars(adminCsvEscape((string) $ttObj['academic_year']), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>' . htmlspecialchars(adminCsvEscape((string) $ttObj['department']), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>S' . (int) $ttObj['semester'] . '</td>'
                                . '<td>' . htmlspecialchars(adminCsvEscape((string) $ttObj['division']), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>' . htmlspecialchars((string) ($ttObj['status'] ?? 'draft'), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>' . htmlspecialchars($days[(int) $dStr] ?? "Day {$dStr}", ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>P' . (int) $pStr . '</td>'
                                . '<td>' . htmlspecialchars(($slot['start'] ?? '') . ' - ' . ($slot['end'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>' . htmlspecialchars(adminCsvEscape((string) ($e['subject_code'] ?? '')), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>' . htmlspecialchars(adminCsvEscape((string) ($e['subject_name'] ?? '')), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>' . htmlspecialchars(adminCsvEscape((string) ($e['teacher_name'] ?? $e['staff_id'] ?? '')), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>' . htmlspecialchars(adminCsvEscape((string) ($e['room_code'] ?? '')), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '<td>' . htmlspecialchars(adminCsvEscape((string) ($e['batch'] ?? 'ALL')), ENT_QUOTES, 'UTF-8') . '</td>'
                                . '</tr>';
                        }
                    }
                }
            }
            echo '</table></body></html>';
            exit;
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="mptc_master_timetable_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $year) . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Academic Year', 'Department', 'Semester', 'Division', 'Status', 'Day', 'Period', 'Timing', 'Subject Code', 'Subject Name', 'Teacher', 'Room', 'Batch']);
        foreach ($ttStore['timetables'] ?? [] as $ttObj) {
            if (($ttObj['academic_year'] ?? '') !== $year) continue;
            if ($deptFilter !== '' && ($ttObj['department'] ?? '') !== $deptFilter) continue;
            if ($semFilter > 0 && (int) ($ttObj['semester'] ?? 0) !== $semFilter) continue;
            foreach ($ttObj['slots'] ?? [] as $dStr => $pMap) {
                foreach ($pMap as $pStr => $entries) {
                    $slot = $periods[(string) $pStr] ?? ['start' => '', 'end' => ''];
                    foreach ($entries as $e) {
                        fputcsv($out, [
                            adminCsvEscape((string) $ttObj['academic_year']),
                            adminCsvEscape((string) $ttObj['department']),
                            'Semester ' . (int) $ttObj['semester'],
                            adminCsvEscape((string) $ttObj['division']),
                            (string) ($ttObj['status'] ?? 'draft'),
                            $days[(int) $dStr] ?? "Day {$dStr}",
                            'P' . (int) $pStr,
                            ($slot['start'] ?? '') . ' - ' . ($slot['end'] ?? ''),
                            adminCsvEscape((string) ($e['subject_code'] ?? '')),
                            adminCsvEscape((string) ($e['subject_name'] ?? '')),
                            adminCsvEscape((string) ($e['teacher_name'] ?? $e['staff_id'] ?? '')),
                            adminCsvEscape((string) ($e['room_code'] ?? '')),
                            adminCsvEscape((string) ($e['batch'] ?? 'ALL')),
                        ]);
                    }
                }
            }
        }
        fclose($out);
        exit;
    }

    if ($tab === 'exams' && in_array($exportType, ['exam_csv', 'exam_excel'], true)) {
        $examUid = trim((string) ($_GET['exam'] ?? ''));
        $verId = trim((string) ($_GET['ver'] ?? ''));
        $store = loadExaminationsStore();
        $exam = $store['exams'][$examUid] ?? null;
        if (!$exam) {
            return;
        }
        $targetVer = null;
        foreach ($exam['versions'] ?? [] as $v) {
            if (($verId !== '' && ($v['version_id'] ?? '') === $verId) || ($verId === '' && ($v['version_id'] ?? '') === ($exam['latest_version_id'] ?? ''))) {
                $targetVer = $v;
                break;
            }
        }
        if (!$targetVer && !empty($exam['versions'])) {
            $targetVer = end($exam['versions']);
        }
        if (!$targetVer) {
            return;
        }
        $reports = buildExamSeatingReports($targetVer);
        $safeExam = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) ($exam['exam_name'] ?? 'exam'));

        if ($exportType === 'exam_excel') {
            header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
            header("Content-Disposition: attachment; filename=\"seating_{$safeExam}.xls\"");
            echo "<html><head><meta charset='UTF-8'></head><body>";
            echo '<h3>' . htmlspecialchars((string) $exam['exam_name'], ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars((string) $exam['exam_date'] . ' ' . $exam['session'], ENT_QUOTES, 'UTF-8') . ')</h3>';
            echo "<table border='1'><tr><th>Reg No</th><th>Student Name</th><th>Department</th><th>Semester</th><th>Room</th><th>Building / Floor</th><th>Row</th><th>Col</th><th>Seat No</th><th>Invigilator Signature</th></tr>";
            foreach ($reports['student_list'] as $r) {
                echo '<tr>'
                    . '<td>' . htmlspecialchars(adminCsvEscape((string) $r['reg_no']), ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td>' . htmlspecialchars(adminCsvEscape((string) $r['student_name']), ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td>' . htmlspecialchars(adminCsvEscape((string) $r['department']), ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td>S' . (int) $r['semester'] . '</td>'
                    . '<td>' . htmlspecialchars(adminCsvEscape((string) $r['room_code']), ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td>' . htmlspecialchars(adminCsvEscape(($r['building_name'] ?? '') . ' ' . ($r['floor_number'] ?? '')), ENT_QUOTES, 'UTF-8') . '</td>'
                    . '<td>' . (int) $r['row'] . '</td>'
                    . '<td>' . (int) $r['col'] . '</td>'
                    . '<td>Seat ' . (int) $r['seat_no'] . '</td>'
                    . '<td></td>'
                    . '</tr>';
            }
            echo '</table></body></html>';
            exit;
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"seating_{$safeExam}.csv\"");
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Exam', $exam['exam_name'], 'Date', $exam['exam_date'] . ' ' . $exam['session'], 'Version', $targetVer['version_label']]);
        fputcsv($out, ['Reg No', 'Student Name', 'Department', 'Semester', 'Room', 'Building', 'Floor', 'Row', 'Column', 'Seat No']);
        foreach ($reports['student_list'] as $r) {
            fputcsv($out, [
                adminCsvEscape((string) $r['reg_no']),
                adminCsvEscape((string) $r['student_name']),
                adminCsvEscape((string) $r['department']),
                'Semester ' . (int) $r['semester'],
                adminCsvEscape((string) $r['room_code']),
                adminCsvEscape((string) ($r['building_name'] ?? '')),
                adminCsvEscape((string) ($r['floor_number'] ?? '')),
                (int) $r['row'],
                (int) $r['col'],
                (int) $r['seat_no'],
            ]);
        }
        fclose($out);
        exit;
    }
}

/**
 * Handle POST actions for Admin Master Timetables & Exam Seating Generator.
 */
function handleAdminTimetableExamPost(string $action, string $actorId, array $users, array $academics): ?array
{
    if ($action === 'tt_save_config') {
        $days = (array) ($_POST['working_days'] ?? [1, 2, 3, 4, 5]);
        $periodsIn = (array) ($_POST['periods'] ?? []);
        $breaksIn = [];
        foreach ((array) ($_POST['breaks'] ?? []) as $bk) {
            if (!empty($bk['label']) && !empty($bk['start']) && !empty($bk['end'])) {
                $breaksIn[] = [
                    'label' => trim((string) $bk['label']),
                    'after_period' => (int) ($bk['after_period'] ?? 2),
                    'start' => trim((string) $bk['start']),
                    'end' => trim((string) $bk['end']),
                ];
            }
        }
        $res = saveMasterTimetableConfig($days, $periodsIn, $breaksIn, (string) ($_POST['academic_year'] ?? '2026-2027'), (string) ($_POST['new_division'] ?? ''));
        if ($res['ok']) {
            recordSecurityEvent('TIMETABLE_CONFIG_SAVED', $actorId, 'Updated master timetable periods, working days, and academic year.');
            return ['tab' => 'timetables', 'success' => 'College timetable configuration updated.', 'error' => ''];
        }
        return ['tab' => 'timetables', 'success' => '', 'error' => $res['error']];
    }

    if ($action === 'tt_save_slot') {
        $res = saveMasterTimetableSlot($_POST, $actorId, $users, $academics);
        if ($res['ok']) {
            recordSecurityEvent('TIMETABLE_SLOT_SAVED', $actorId, $res['message']);
            $msg = $res['message'] . (!empty($res['warnings']) ? ' (' . implode(' ', $res['warnings']) . ')' : '');
            return ['tab' => 'timetables', 'success' => $msg, 'error' => ''];
        }
        return ['tab' => 'timetables', 'success' => '', 'error' => $res['error']];
    }

    if ($action === 'tt_remove_slot') {
        removeMasterTimetableSlot(
            trim((string) ($_POST['tt_key'] ?? '')),
            (int) ($_POST['day'] ?? 1),
            (int) ($_POST['period'] ?? 1),
            trim((string) ($_POST['batch'] ?? ''))
        );
        recordSecurityEvent('TIMETABLE_SLOT_DELETED', $actorId, 'Removed a timetable slot.');
        return ['tab' => 'timetables', 'success' => 'Period slot cleared.', 'error' => ''];
    }

    if ($action === 'tt_publish') {
        $key = trim((string) ($_POST['tt_key'] ?? ''));
        $pub = ($_POST['publish_state'] ?? '1') === '1';
        setMasterTimetablePublishStatus($key, $pub, $actorId);
        recordSecurityEvent('TIMETABLE_PUBLISH_TOGGLED', $actorId, ($pub ? 'Published ' : 'Unpublished ') . $key);
        return ['tab' => 'timetables', 'success' => 'Timetable ' . ($pub ? 'published to Teachers & Students.' : 'reverted to Draft.'), 'error' => ''];
    }

    if ($action === 'tt_delete') {
        $key = trim((string) ($_POST['tt_key'] ?? ''));
        deleteMasterTimetable($key);
        recordSecurityEvent('TIMETABLE_DELETED', $actorId, "Deleted timetable {$key}");
        return ['tab' => 'timetables', 'success' => "Deleted timetable {$key}.", 'error' => ''];
    }

    if ($action === 'room_save') {
        $res = saveClassroomRecord($_POST);
        $retTab = ($_POST['return_tab'] ?? '') === 'timetables' ? 'timetables' : 'exams';
        if ($res['ok']) {
            recordSecurityEvent('CLASSROOM_SAVED', $actorId, 'Saved classroom ' . strtoupper((string) ($_POST['room_code'] ?? '')));
            return ['tab' => $retTab, 'success' => 'Classroom / Examination Hall saved.', 'error' => ''];
        }
        return ['tab' => $retTab, 'success' => '', 'error' => $res['error']];
    }

    if ($action === 'room_toggle') {
        toggleClassroomAvailability(trim((string) ($_POST['room_id'] ?? '')));
        $retTab = ($_POST['return_tab'] ?? '') === 'timetables' ? 'timetables' : 'exams';
        return ['tab' => $retTab, 'success' => 'Room availability updated.', 'error' => ''];
    }

    if ($action === 'room_delete') {
        deleteClassroomRecord(trim((string) ($_POST['room_id'] ?? '')));
        $retTab = ($_POST['return_tab'] ?? '') === 'timetables' ? 'timetables' : 'exams';
        return ['tab' => $retTab, 'success' => 'Room removed.', 'error' => ''];
    }

    if ($action === 'exam_save') {
        $res = saveExaminationRecord($_POST, $actorId);
        if ($res['ok']) {
            recordSecurityEvent('EXAM_SAVED', $actorId, 'Saved examination ' . $res['exam_uid']);
            return ['tab' => 'exams', 'success' => 'Examination saved (' . $res['exam_uid'] . ').', 'error' => '', 'exam_uid' => $res['exam_uid']];
        }
        return ['tab' => 'exams', 'success' => '', 'error' => $res['error']];
    }

    if ($action === 'exam_add_schedule') {
        $res = addExaminationScheduleRow(trim((string) ($_POST['exam_uid'] ?? '')), $_POST, $actorId);
        return ['tab' => 'exams', 'success' => $res['ok'] ? 'Added subject exam slot to schedule.' : '', 'error' => $res['error']];
    }

    if ($action === 'exam_delete') {
        $exUid = trim((string) ($_POST['exam_uid'] ?? ''));
        deleteExaminationRecord($exUid);
        recordSecurityEvent('EXAM_DELETED', $actorId, "Deleted examination {$exUid}");
        return ['tab' => 'exams', 'success' => 'Examination deleted.', 'error' => ''];
    }

    if ($action === 'exam_import_db') {
        $exUid = trim((string) ($_POST['exam_uid'] ?? ''));
        $stats = importExamCandidatesFromDatabase($exUid, $_POST, $users['students'] ?? [], $actorId);
        return ['tab' => 'exams', 'success' => "Database intake: Added {$stats['added']} student(s), skipped {$stats['duplicates']} duplicate(s).", 'error' => ''];
    }

    if ($action === 'exam_import_csv') {
        $exUid = trim((string) ($_POST['exam_uid'] ?? ''));
        $tmpPath = (!empty($_FILES['csv_file']['tmp_name']) && is_uploaded_file($_FILES['csv_file']['tmp_name']))
            ? (string) $_FILES['csv_file']['tmp_name']
            : null;
        $fname = (string) ($_FILES['csv_file']['name'] ?? '');
        $rows = parseSpreadsheetOrCsvRows((string) ($_POST['csv_paste'] ?? ''), $tmpPath, $fname);
        if (empty($rows)) {
            return ['tab' => 'exams', 'success' => '', 'error' => 'No valid student rows found. Format: reg_no, name, department, semester, division.'];
        }
        $stats = mergeCandidatesIntoExam($exUid, $rows, $actorId, 'CSV/Excel Upload');
        return ['tab' => 'exams', 'success' => "Imported {$stats['added']} candidate(s) (skipped {$stats['duplicates']} duplicates, {$stats['invalid']} invalid).", 'error' => ''];
    }

    if ($action === 'exam_add_manual') {
        $exUid = trim((string) ($_POST['exam_uid'] ?? ''));
        $stats = mergeCandidatesIntoExam($exUid, [$_POST], $actorId, 'Manual Entry');
        if ($stats['added'] === 0) {
            return ['tab' => 'exams', 'success' => '', 'error' => $stats['duplicates'] > 0 ? 'Duplicate registration number rejected.' : 'Enter valid registration number and student name.'];
        }
        return ['tab' => 'exams', 'success' => 'Candidate added to examination list.', 'error' => ''];
    }

    if ($action === 'exam_remove_student') {
        removeExamCandidate(trim((string) ($_POST['exam_uid'] ?? '')), trim((string) ($_POST['reg_no'] ?? '')), $actorId);
        return ['tab' => 'exams', 'success' => 'Candidate removed.', 'error' => ''];
    }

    if ($action === 'exam_generate_seating') {
        $exUid = trim((string) ($_POST['exam_uid'] ?? ''));
        $roomIds = (array) ($_POST['room_ids'] ?? []);
        $strategy = trim((string) ($_POST['strategy'] ?? 'sequential'));
        $label = trim((string) ($_POST['version_label'] ?? ''));
        $res = generateExamSeatingArrangement($exUid, $roomIds, $strategy, $actorId, $label);
        if ($res['ok']) {
            recordSecurityEvent('SEATING_GENERATED', $actorId, "Generated {$res['version_id']} for {$exUid}");
            return ['tab' => 'exams', 'success' => 'Seating arrangement generated (' . $res['version_id'] . '). Preview before publishing.', 'error' => '', 'ver_id' => $res['version_id']];
        }
        return ['tab' => 'exams', 'success' => '', 'error' => $res['error']];
    }

    if ($action === 'exam_publish_version') {
        $exUid = trim((string) ($_POST['exam_uid'] ?? ''));
        $verId = trim((string) ($_POST['version_id'] ?? ''));
        $pub = ($_POST['publish_state'] ?? '1') === '1';
        setExamVersionPublishState($exUid, $verId, $pub, $actorId);
        recordSecurityEvent('SEATING_PUBLISH_TOGGLED', $actorId, ($pub ? 'Published ' : 'Unpublished ') . "{$verId} for {$exUid}");
        return ['tab' => 'exams', 'success' => $pub ? 'Seating arrangement published to students!' : 'Seating arrangement unpublished.', 'error' => '', 'ver_id' => $verId];
    }

    if ($action === 'exam_move_seat') {
        $res = moveOrSwapExamSeat(
            trim((string) ($_POST['exam_uid'] ?? '')),
            trim((string) ($_POST['version_id'] ?? '')),
            strtoupper(trim((string) ($_POST['reg_no'] ?? ''))),
            strtoupper(trim((string) ($_POST['target_room'] ?? ''))),
            (int) ($_POST['target_row'] ?? 1),
            (int) ($_POST['target_col'] ?? 1),
            $actorId
        );
        return ['tab' => 'exams', 'success' => $res['ok'] ? 'Seat assignment updated.' : '', 'error' => $res['error']];
    }

    return null;
}

/**
 * Render Admin Master Timetable Management Tab.
 */
function renderAdminTimetablesTab(array $depts, array $teachers, array $academics, string $csrf): void
{
    $ttStore = loadTimetableStore();
    $rooms = getClassrooms();
    $dayNames = ttDayNames();
    $years = $ttStore['academic_years'] ?? ['2026-2027'];
    $divs = $ttStore['divisions'] ?? ['A'];
    $selYear = trim((string) ($_GET['tt_year'] ?? ($ttStore['active_year'] ?? '2026-2027')));
    $selDept = normalizeDeptCode((string) ($_GET['tt_dept'] ?? (array_key_first($depts) ?? 'CT')));
    $selSem = max(1, min(6, (int) ($_GET['tt_sem'] ?? 5)));
    $selDiv = strtoupper(trim((string) ($_GET['tt_div'] ?? 'A'))) ?: 'A';

    $ttKey = makeTimetableKey($selYear, $selDept, $selSem, $selDiv);
    $currentTT = $ttStore['timetables'][$ttKey] ?? ['status' => 'draft', 'slots' => []];
    $periods = $ttStore['periods'] ?? ttDefaultPeriodSlots();
    ksort($periods, SORT_NUMERIC);
    $workingDays = $ttStore['working_days'] ?? [1, 2, 3, 4, 5];

    $classSubjects = getSubjectsForClass($selDept, $selSem, $academics);
    if (empty($classSubjects)) {
        $classSubjects = $academics['subjects'][$selDept] ?? [];
    }
    $qs = 'tt_year=' . urlencode($selYear) . '&tt_dept=' . urlencode($selDept) . '&tt_sem=' . $selSem . '&tt_div=' . urlencode($selDiv);
    ?>
    <h1 class="section-heading">Master Timetable Management</h1>
    <p class="section-sub">Configure working days, period timings, classrooms, assign teachers/subjects with automatic conflict detection, and publish college-wide timetables.</p>

    <div class="grid-2">
        <section class="panel">
            <h2 class="panel-title">1. Academic Year, Working Days &amp; Period Timings</h2>
            <form method="POST" action="?tab=timetables&amp;<?= $qs ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="tt_save_config">
                <div class="form-grid-inline">
                    <div class="field">
                        <label for="cfg-year">Academic Year</label>
                        <input type="text" id="cfg-year" name="academic_year" value="<?= htmlspecialchars($selYear, ENT_QUOTES, 'UTF-8') ?>" placeholder="2026-2027" required>
                    </div>
                    <div class="field">
                        <label for="cfg-div">Add Division (Optional)</label>
                        <input type="text" id="cfg-div" name="new_division" placeholder="e.g. B" maxlength="4">
                    </div>
                </div>
                <div class="field">
                    <label>Working Days</label>
                    <div style="display:flex; flex-wrap:wrap; gap:10px;">
                        <?php foreach ($dayNames as $dNum => $dLabel): ?>
                            <label style="display:inline-flex; align-items:center; gap:5px; font-weight:500;">
                                <input type="checkbox" name="working_days[]" value="<?= $dNum ?>" <?= in_array($dNum, $workingDays, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($dLabel, ENT_QUOTES, 'UTF-8') ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="table-wrapper" style="margin-bottom:12px;">
                    <table class="portal-table">
                        <thead><tr><th>Period</th><th>Start</th><th>End</th></tr></thead>
                        <tbody>
                            <?php for ($p = 1; $p <= 8; $p++):
                                $pSlot = $periods[(string) $p] ?? ['label' => "Period {$p}", 'start' => '', 'end' => ''];
                            ?>
                                <tr>
                                    <td><strong>P<?= $p ?></strong> <input type="hidden" name="periods[<?= $p ?>][label]" value="Period <?= $p ?>"></td>
                                    <td><input type="time" name="periods[<?= $p ?>][start]" value="<?= htmlspecialchars((string) ($pSlot['start'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="tbl-input"></td>
                                    <td><input type="time" name="periods[<?= $p ?>][end]" value="<?= htmlspecialchars((string) ($pSlot['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="tbl-input"></td>
                                </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Save Timetable Config</button>
            </form>
        </section>

        <section class="panel">
            <h2 class="panel-title">2. Classrooms &amp; Labs (Shared Catalog)</h2>
            <form method="POST" action="?tab=timetables&amp;<?= $qs ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="room_save">
                <input type="hidden" name="return_tab" value="timetables">
                <div class="form-grid-inline">
                    <div class="field"><label for="trm-code">Room No / Code</label><input type="text" id="trm-code" name="room_code" placeholder="e.g. A101" required></div>
                    <div class="field"><label for="trm-name">Room Name</label><input type="text" id="trm-name" name="room_name" placeholder="CT Lecture Hall 1" required></div>
                    <div class="field">
                        <label for="trm-type">Type</label>
                        <select id="trm-type" name="room_type">
                            <option value="Classroom">Classroom</option>
                            <option value="Lab">Lab</option>
                            <option value="Drawing Hall">Drawing Hall</option>
                            <option value="Seminar Hall">Seminar Hall</option>
                            <option value="Auditorium">Auditorium</option>
                        </select>
                    </div>
                </div>
                <div class="form-grid-inline">
                    <div class="field"><label for="trm-bld">Building</label><input type="text" id="trm-bld" name="building_name" value="Main Block"></div>
                    <div class="field"><label for="trm-flr">Floor</label><input type="text" id="trm-flr" name="floor_number" value="1st Floor"></div>
                    <div class="field"><label for="trm-rows">Rows</label><input type="number" id="trm-rows" name="rows" value="5" min="1" max="30"></div>
                    <div class="field"><label for="trm-cols">Cols</label><input type="number" id="trm-cols" name="cols" value="6" min="1" max="20"></div>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm">Add / Update Room</button>
            </form>
            <div class="table-wrapper" style="margin-top:12px; max-height:220px; overflow:auto;">
                <table class="portal-table">
                    <thead><tr><th>Room</th><th>Type</th><th>Seats</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($rooms as $rm): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars((string) $rm['room_code'], ENT_QUOTES, 'UTF-8') ?></strong> — <?= htmlspecialchars((string) $rm['room_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) $rm['room_type'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= (int) $rm['total_seats'] ?> (<?= (int) $rm['rows'] ?>×<?= (int) $rm['cols'] ?>)</td>
                                <td><span class="badge <?= !empty($rm['available']) ? 'badge-p' : 'badge-a' ?>"><?= !empty($rm['available']) ? 'Available' : 'Disabled' ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section class="panel">
        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:12px; margin-bottom:14px;">
            <div>
                <h2 class="panel-title" style="margin:0;">3. Class Timetable Builder — <?= htmlspecialchars("{$selYear} · {$selDept} Sem {$selSem} (Div {$selDiv})", ENT_QUOTES, 'UTF-8') ?></h2>
                <small style="color:var(--muted);">Status: <strong style="color:<?= ($currentTT['status'] ?? 'draft') === 'published' ? '#126e45' : '#b26100' ?>;"><?= strtoupper((string) ($currentTT['status'] ?? 'draft')) ?></strong></small>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <form method="POST" action="?tab=timetables&amp;<?= $qs ?>" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="tt_publish">
                    <input type="hidden" name="tt_key" value="<?= htmlspecialchars($ttKey, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="publish_state" value="<?= ($currentTT['status'] ?? 'draft') === 'published' ? '0' : '1' ?>">
                    <button type="submit" class="btn btn-primary btn-sm"><?= ($currentTT['status'] ?? 'draft') === 'published' ? 'Unpublish Timetable' : '✅ Publish Timetable' ?></button>
                </form>
                <a class="btn btn-secondary btn-sm" href="?tab=timetables&amp;<?= $qs ?>&amp;export=tt_excel">⬇ Export Excel</a>
                <a class="btn btn-secondary btn-sm" href="?tab=timetables&amp;<?= $qs ?>&amp;export=tt_csv">⬇ Export CSV</a>
            </div>
        </div>

        <form method="GET" action="" class="form-grid-inline" style="margin-bottom:16px;">
            <input type="hidden" name="tab" value="timetables">
            <div class="field" style="margin:0;">
                <label for="s-yr">Year</label>
                <select id="s-yr" name="tt_year">
                    <?php foreach ($years as $yr): ?><option value="<?= htmlspecialchars($yr, ENT_QUOTES, 'UTF-8') ?>" <?= $yr === $selYear ? 'selected' : '' ?>><?= htmlspecialchars($yr, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="s-dp">Department</label>
                <select id="s-dp" name="tt_dept">
                    <?php foreach ($depts as $dc => $dl): ?><option value="<?= htmlspecialchars($dc, ENT_QUOTES, 'UTF-8') ?>" <?= $dc === $selDept ? 'selected' : '' ?>><?= htmlspecialchars($dc . ' — ' . $dl, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="s-sm">Semester</label>
                <select id="s-sm" name="tt_sem">
                    <?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>" <?= $s === $selSem ? 'selected' : '' ?>>Semester <?= $s ?></option><?php endfor; ?>
                </select>
            </div>
            <div class="field" style="margin:0;">
                <label for="s-dv">Division</label>
                <select id="s-dv" name="tt_div">
                    <?php foreach ($divs as $dv): ?><option value="<?= htmlspecialchars($dv, ENT_QUOTES, 'UTF-8') ?>" <?= $dv === $selDiv ? 'selected' : '' ?>>Div <?= htmlspecialchars($dv, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                </select>
            </div>
            <div><button type="submit" class="btn btn-secondary">Load Class Grid</button></div>
        </form>

        <form method="POST" action="?tab=timetables&amp;<?= $qs ?>" class="panel" style="background:#f7faf8; margin-bottom:16px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="tt_save_slot">
            <input type="hidden" name="academic_year" value="<?= htmlspecialchars($selYear, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="department" value="<?= htmlspecialchars($selDept, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="semester" value="<?= $selSem ?>">
            <input type="hidden" name="division" value="<?= htmlspecialchars($selDiv, ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-grid-inline">
                <div class="field">
                    <label for="sl-day">Day</label>
                    <select id="sl-day" name="day">
                        <?php foreach ($workingDays as $d): ?><option value="<?= $d ?>"><?= htmlspecialchars($dayNames[$d] ?? "Day {$d}", ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="sl-per">Period</label>
                    <select id="sl-per" name="period">
                        <?php foreach ($periods as $pStr => $slotMeta): ?>
                            <option value="<?= (int) $pStr ?>">P<?= (int) $pStr ?> (<?= htmlspecialchars(($slotMeta['start'] ?? '') . '–' . ($slotMeta['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="sl-sub">Subject</label>
                    <select id="sl-sub" name="subject_code" required>
                        <?php foreach ($classSubjects as $sub): ?>
                            <option value="<?= htmlspecialchars((string) $sub['code'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sub['code'] . ' — ' . $sub['name'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="sl-tch">Teacher (Conflict-Checked)</label>
                    <select id="sl-tch" name="staff_id" required>
                        <?php foreach ($teachers as $t): ?>
                            <option value="<?= htmlspecialchars((string) $t['staff_id'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(($t['full_name'] ?? $t['name']) . ' (' . $t['staff_id'] . ' · ' . ($t['department'] ?? '') . ')', ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="sl-rm">Room / Lab</label>
                    <select id="sl-rm" name="room_code">
                        <option value="">-- Any Room --</option>
                        <?php foreach ($rooms as $rm): if (empty($rm['available'])) continue; ?>
                            <option value="<?= htmlspecialchars((string) $rm['room_code'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($rm['room_code'] . ' (' . $rm['room_name'] . ')', ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="sl-bt">Batch</label>
                    <select id="sl-bt" name="batch">
                        <option value="ALL">Entire Class</option>
                        <option value="B1">B1</option>
                        <option value="B2">B2</option>
                        <option value="B3">B3</option>
                    </select>
                </div>
                <div><button type="submit" class="btn btn-primary">Assign Period</button></div>
            </div>
        </form>

        <div class="table-wrapper" tabindex="0" role="region" aria-label="Master class timetable grid">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Day</th>
                        <?php foreach ($periods as $pStr => $slotMeta): ?>
                            <th>P<?= (int) $pStr ?><br><small><?= htmlspecialchars(($slotMeta['start'] ?? '') . '–' . ($slotMeta['end'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($workingDays as $d): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($dayNames[$d] ?? "Day {$d}", ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <?php foreach ($periods as $pStr => $slotMeta):
                                $entries = $currentTT['slots'][(string) $d][(string) $pStr] ?? [];
                            ?>
                                <td>
                                    <?php if (empty($entries)): ?>
                                        <span style="color:#94a69d;">Free</span>
                                    <?php else: foreach ($entries as $e): ?>
                                        <div class="tt-slot-card" style="margin-bottom:4px;">
                                            <span class="tt-sub"><?= htmlspecialchars(($e['subject_code'] ?? '') . ' ' . ($e['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                            <div class="tt-meta"><?= htmlspecialchars(($e['teacher_name'] ?? '') . ($e['room_code'] ? ' · ' . $e['room_code'] : '') . (($e['batch'] ?? 'ALL') !== 'ALL' ? ' · ' . $e['batch'] : ''), ENT_QUOTES, 'UTF-8') ?></div>
                                            <form method="POST" action="?tab=timetables&amp;<?= $qs ?>" style="margin-top:4px;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="tt_remove_slot">
                                                <input type="hidden" name="tt_key" value="<?= htmlspecialchars($ttKey, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="day" value="<?= $d ?>">
                                                <input type="hidden" name="period" value="<?= (int) $pStr ?>">
                                                <input type="hidden" name="batch" value="<?= htmlspecialchars((string) ($e['batch'] ?? 'ALL'), ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn btn-danger btn-sm" style="padding:2px 6px; font-size:11px;">Clear</button>
                                            </form>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <h2 class="panel-title">4. All College Timetables Overview</h2>
        <div class="table-wrapper">
            <table class="portal-table">
                <thead><tr><th>Class</th><th>Year</th><th>Scheduled Slots</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php if (empty($ttStore['timetables'])): ?>
                        <tr><td colspan="5" style="color:var(--muted);">No class timetables configured yet. Use the Class Timetable Builder above.</td></tr>
                    <?php else: foreach ($ttStore['timetables'] as $k => $obj):
                        $slotCount = 0;
                        foreach ($obj['slots'] ?? [] as $pm) { $slotCount += count($pm); }
                    ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($obj['department'] . ' · Semester ' . $obj['semester'] . ' (Div ' . $obj['division'] . ')', ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= htmlspecialchars((string) $obj['academic_year'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= $slotCount ?> period(s)</td>
                            <td><span class="badge <?= ($obj['status'] ?? 'draft') === 'published' ? 'badge-p' : 'badge-l' ?>"><?= strtoupper((string) ($obj['status'] ?? 'draft')) ?></span></td>
                            <td>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <a class="btn btn-secondary btn-sm" href="?tab=timetables&amp;tt_year=<?= urlencode((string) $obj['academic_year']) ?>&amp;tt_dept=<?= urlencode((string) $obj['department']) ?>&amp;tt_sem=<?= (int) $obj['semester'] ?>&amp;tt_div=<?= urlencode((string) $obj['division']) ?>">Edit</a>
                                    <form method="POST" action="?tab=timetables" onsubmit="return confirm('Delete timetable <?= htmlspecialchars((string) $k, ENT_QUOTES, 'UTF-8') ?>?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="tt_delete">
                                        <input type="hidden" name="tt_key" value="<?= htmlspecialchars((string) $k, ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
}

/**
 * Render Admin Automated Examination Creation & Seating Arrangement Tab.
 */
function renderAdminExamSeatingTab(array $depts, array $students, array $academics, string $csrf): void
{
    $rooms = getClassrooms();
    $store = loadExaminationsStore();
    $exams = $store['exams'] ?? [];
    $selExamUid = trim((string) ($_GET['exam'] ?? (array_key_first($exams) ?? '')));
    $selExam = ($selExamUid !== '' && isset($exams[$selExamUid])) ? $exams[$selExamUid] : null;
    $selVerId = trim((string) ($_GET['ver'] ?? ($selExam['latest_version_id'] ?? '')));
    $selVer = null;
    if ($selExam && !empty($selExam['versions'])) {
        foreach ($selExam['versions'] as $v) {
            if (($v['version_id'] ?? '') === $selVerId) {
                $selVer = $v;
                break;
            }
        }
        if (!$selVer) {
            $selVer = end($selExam['versions']);
            $selVerId = (string) ($selVer['version_id'] ?? '');
        }
    }
    $exQs = $selExam ? ('&exam=' . urlencode($selExamUid) . ($selVerId !== '' ? '&ver=' . urlencode($selVerId) : '')) : '';
    ?>
    <h1 class="section-heading">Automated Examination Seating Arrangement Generator</h1>
    <p class="section-sub">Configure examination halls, create exams, import eligible candidates from DB/CSV/Excel, generate visual conflict-free seating plans, and print official reports.</p>

    <div class="grid-2 no-print">
        <section class="panel">
            <h2 class="panel-title">1. Create / Edit Examination</h2>
            <form method="POST" action="?tab=exams<?= $exQs ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="exam_save">
                <div class="form-grid-inline">
                    <div class="field"><label for="ex-name">Exam Name</label><input type="text" id="ex-name" name="exam_name" placeholder="First Series Examination Dec 2026" required></div>
                    <div class="field">
                        <label for="ex-type">Exam Type</label>
                        <select id="ex-type" name="exam_type">
                            <option value="Internal">Internal / Series</option>
                            <option value="Model">Model Examination</option>
                            <option value="Semester">Semester / Board</option>
                            <option value="University">University / Practical</option>
                        </select>
                    </div>
                    <div class="field"><label for="ex-yr">Academic Year</label><input type="text" id="ex-yr" name="academic_year" value="2026-2027" required></div>
                </div>
                <div class="form-grid-inline">
                    <div class="field">
                        <label for="ex-dp">Department</label>
                        <select id="ex-dp" name="department">
                            <option value="ALL">All Departments (Combined)</option>
                            <?php foreach ($depts as $dc => $dl): ?><option value="<?= htmlspecialchars($dc, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($dc . ' — ' . $dl, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"><label for="ex-sm">Semester</label><input type="text" id="ex-sm" name="semester" value="5" placeholder="e.g. 5 or 3,5"></div>
                    <div class="field"><label for="ex-bt">Batches</label><input type="text" id="ex-bt" name="applicable_batches" value="B1, B2, B3"></div>
                </div>
                <div class="form-grid-inline">
                    <div class="field"><label for="ex-dt">Date</label><input type="date" id="ex-dt" name="exam_date" value="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required></div>
                    <div class="field"><label for="ex-sess">Session</label><select id="ex-sess" name="session"><option value="FN">FN (Forenoon)</option><option value="AN">AN (Afternoon)</option></select></div>
                    <div class="field"><label for="ex-st">Start</label><input type="time" id="ex-st" name="start_time" value="09:30" required></div>
                    <div class="field"><label for="ex-en">End</label><input type="time" id="ex-en" name="end_time" value="11:30" required></div>
                </div>
                <div class="form-grid-inline">
                    <div class="field"><label for="ex-sc">Subject Code</label><input type="text" id="ex-sc" name="subject_code" placeholder="5002"></div>
                    <div class="field"><label for="ex-sn">Subject Name</label><input type="text" id="ex-sn" name="subject_name" placeholder="Project Management & Software Engg"></div>
                </div>
                <div class="field"><label for="ex-inst">Exam Instructions</label><textarea id="ex-inst" name="instructions" rows="2" placeholder="Bring ID card and admit slip 15 minutes before exam."></textarea></div>
                <button type="submit" class="btn btn-primary">Create Examination</button>
            </form>
        </section>

        <section class="panel">
            <h2 class="panel-title">2. Examination Hall &amp; Classroom Capacity</h2>
            <form method="POST" action="?tab=exams<?= $exQs ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="room_save">
                <input type="hidden" name="return_tab" value="exams">
                <div class="form-grid-inline">
                    <div class="field"><label for="erm-cd">Room No</label><input type="text" id="erm-cd" name="room_code" placeholder="A101" required></div>
                    <div class="field"><label for="erm-nm">Room Name</label><input type="text" id="erm-nm" name="room_name" placeholder="Hall A101" required></div>
                    <div class="field"><label for="erm-bl">Building</label><input type="text" id="erm-bl" name="building_name" value="Academic Block A"></div>
                    <div class="field"><label for="erm-fl">Floor</label><input type="text" id="erm-fl" name="floor_number" value="1st Floor"></div>
                </div>
                <div class="form-grid-inline">
                    <div class="field"><label for="erm-rw">Rows</label><input type="number" id="erm-rw" name="rows" value="5" min="1" max="30" required></div>
                    <div class="field"><label for="erm-cl">Columns</label><input type="number" id="erm-cl" name="cols" value="6" min="1" max="20" required></div>
                    <div class="field"><label for="erm-sb">Seats / Col</label><input type="number" id="erm-sb" name="seats_per_row" value="1" min="1" max="4" required></div>
                    <div class="field"><label for="erm-tot">Total Seats</label><input type="number" id="erm-tot" name="total_seats" value="30" min="1" max="500" required></div>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm">Add / Update Exam Hall</button>
            </form>
            <div class="table-wrapper" style="margin-top:12px; max-height:210px; overflow:auto;">
                <table class="portal-table">
                    <thead><tr><th>Hall</th><th>Location</th><th>Grid</th><th>Seats</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($rooms as $rm): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars((string) $rm['room_code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td><?= htmlspecialchars(($rm['building_name'] ?? '') . ' · ' . ($rm['floor_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= (int) $rm['rows'] ?>×<?= (int) $rm['cols'] ?></td>
                                <td><strong><?= (int) $rm['total_seats'] ?></strong></td>
                                <td><span class="badge <?= !empty($rm['available']) ? 'badge-p' : 'badge-a' ?>"><?= !empty($rm['available']) ? 'Ready' : 'Disabled' ?></span></td>
                                <td>
                                    <div style="display:flex; gap:4px;">
                                        <form method="POST" action="?tab=exams<?= $exQs ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="room_toggle">
                                            <input type="hidden" name="return_tab" value="exams">
                                            <input type="hidden" name="room_id" value="<?= htmlspecialchars((string) $rm['id'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm"><?= !empty($rm['available']) ? 'Disable' : 'Enable' ?></button>
                                        </form>
                                        <form method="POST" action="?tab=exams<?= $exQs ?>" onsubmit="return confirm('Remove hall <?= htmlspecialchars((string) $rm['room_code'], ENT_QUOTES, 'UTF-8') ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="room_delete">
                                            <input type="hidden" name="return_tab" value="exams">
                                            <input type="hidden" name="room_id" value="<?= htmlspecialchars((string) $rm['id'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Del</button>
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

    <section class="panel no-print">
        <h2 class="panel-title">Select Active Examination</h2>
        <div class="table-wrapper">
            <table class="portal-table">
                <thead><tr><th>Exam</th><th>Date &amp; Session</th><th>Subject</th><th>Candidates</th><th>Published Plan</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php if (empty($exams)): ?>
                        <tr><td colspan="6" style="color:var(--muted);">No examinations created yet. Create one using Panel 1 above.</td></tr>
                    <?php else: foreach ($exams as $uid => $ex): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars((string) $ex['exam_name'], ENT_QUOTES, 'UTF-8') ?></strong><br><small><?= htmlspecialchars(($ex['exam_type'] ?? '') . ' · ' . ($ex['department'] ?? '') . ' S' . ($ex['semester'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                            <td><?= htmlspecialchars(($ex['exam_date'] ?? '') . ' (' . ($ex['session'] ?? 'FN') . ')', ENT_QUOTES, 'UTF-8') ?><br><small><?= htmlspecialchars(($ex['start_time'] ?? '') . '–' . ($ex['end_time'] ?? '') . ' · ' . ($ex['duration_minutes'] ?? 0) . 'm', ENT_QUOTES, 'UTF-8') ?></small></td>
                            <td><?= htmlspecialchars(($ex['subject_code'] ?? '') . ' ' . ($ex['subject_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><strong><?= count($ex['students'] ?? []) ?></strong></td>
                            <td><?= !empty($ex['published_version_id']) ? '<span class="badge badge-p">Published</span>' : '<span class="badge badge-l">Draft</span>' ?></td>
                            <td>
                                <div style="display:flex; gap:6px;">
                                    <a class="btn btn-primary btn-sm" href="?tab=exams&amp;exam=<?= urlencode($uid) ?>">Manage / Generate</a>
                                    <form method="POST" action="?tab=exams" onsubmit="return confirm('Delete this examination?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="exam_delete">
                                        <input type="hidden" name="exam_uid" value="<?= htmlspecialchars($uid, ENT_QUOTES, 'UTF-8') ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($selExam): ?>
        <div class="grid-2 no-print">
            <section class="panel">
                <h2 class="panel-title">3. Candidate Intake — <?= htmlspecialchars((string) $selExam['exam_name'], ENT_QUOTES, 'UTF-8') ?> (<?= count($selExam['students'] ?? []) ?> students)</h2>
                <details open style="margin-bottom:12px;">
                    <summary style="cursor:pointer; font-weight:700; color:var(--accent-dark);">Option A: Import from College Database / Register Range</summary>
                    <form method="POST" action="?tab=exams<?= $exQs ?>" style="margin-top:8px;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="exam_import_db">
                        <input type="hidden" name="exam_uid" value="<?= htmlspecialchars($selExamUid, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="form-grid-inline">
                            <div class="field"><label>Dept</label><select name="department"><option value="ALL">All</option><?php foreach ($depts as $dc => $dl): ?><option value="<?= htmlspecialchars($dc, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($dc, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
                            <div class="field"><label>Semester</label><select name="semester"><option value="0">All</option><?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>">S<?= $s ?></option><?php endfor; ?></select></div>
                            <div class="field"><label>Batch</label><select name="batch"><option value="ALL">All</option><option value="B1">B1</option><option value="B2">B2</option><option value="B3">B3</option></select></div>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field"><label>Start Reg No (Optional)</label><input type="text" name="start_reg" placeholder="2401130167"></div>
                            <div class="field"><label>End Reg No (Optional)</label><input type="text" name="end_reg" placeholder="2401133386"></div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">Add Matching DB Students</button>
                    </form>
                </details>

                <details style="margin-bottom:12px;">
                    <summary style="cursor:pointer; font-weight:700; color:var(--accent-dark);">Option B: Upload CSV / Excel (.xlsx) or Paste Rows</summary>
                    <form method="POST" action="?tab=exams<?= $exQs ?>" enctype="multipart/form-data" style="margin-top:8px;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="exam_import_csv">
                        <input type="hidden" name="exam_uid" value="<?= htmlspecialchars($selExamUid, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="field"><label>Upload .csv or .xlsx</label><input type="file" name="csv_file" accept=".csv,.xlsx,.txt"></div>
                        <div class="field"><label>Or Paste Rows (reg_no, name, department, semester, division)</label><textarea name="csv_paste" rows="3" placeholder="2401130167, AALVIN T, CT, 5, A"></textarea></div>
                        <button type="submit" class="btn btn-secondary btn-sm">Import Spreadsheet Rows</button>
                    </form>
                </details>

                <details>
                    <summary style="cursor:pointer; font-weight:700; color:var(--accent-dark);">Option C: Manual Single Student Add</summary>
                    <form method="POST" action="?tab=exams<?= $exQs ?>" class="form-grid-inline" style="margin-top:8px;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="exam_add_manual">
                        <input type="hidden" name="exam_uid" value="<?= htmlspecialchars($selExamUid, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="text" name="reg_no" placeholder="Reg No" class="tbl-input" required>
                        <input type="text" name="name" placeholder="Student Name" class="tbl-input" required>
                        <input type="text" name="department" value="CT" class="tbl-input" style="max-width:75px;">
                        <input type="number" name="semester" value="5" min="1" max="6" class="tbl-input" style="max-width:65px;">
                        <button type="submit" class="btn btn-secondary btn-sm">Add</button>
                    </form>
                </details>
            </section>

            <section class="panel">
                <h2 class="panel-title">4. Generate Intelligent Seating Arrangement</h2>
                <form method="POST" action="?tab=exams<?= $exQs ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="exam_generate_seating">
                    <input type="hidden" name="exam_uid" value="<?= htmlspecialchars($selExamUid, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="field">
                        <label>Select Available Rooms (<?= count($selExam['students'] ?? []) ?> students to seat)</label>
                        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(170px, 1fr)); gap:8px; max-height:150px; overflow:auto; padding:6px; border:1px solid var(--line); border-radius:8px;">
                            <?php foreach ($rooms as $rm): if (empty($rm['available'])) continue; ?>
                                <label style="display:flex; align-items:center; gap:6px; font-size:12.5px;">
                                    <input type="checkbox" name="room_ids[]" value="<?= htmlspecialchars((string) $rm['id'], ENT_QUOTES, 'UTF-8') ?>" checked>
                                    <strong><?= htmlspecialchars((string) $rm['room_code'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= (int) $rm['total_seats'] ?>)
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="form-grid-inline">
                        <div class="field">
                            <label for="alg-strat">Allocation Strategy</label>
                            <select id="alg-strat" name="strategy">
                                <option value="sequential">Sequential Registration Order</option>
                                <option value="department">Department-Wise Grouping</option>
                                <option value="mixed_dept">Mixed Department (Anti-Malpractice Interleave)</option>
                                <option value="mixed_sem">Mixed Semester Interleave</option>
                                <option value="custom">Custom Balanced / Fair-Share Rooms</option>
                            </select>
                        </div>
                        <div class="field"><label for="ver-lbl">Version Name (Optional)</label><input type="text" id="ver-lbl" name="version_label" placeholder="Final Plan v1"></div>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;">⚡ Generate Seating Arrangement</button>
                </form>

                <?php if (!empty($selExam['versions'])): ?>
                    <div style="margin-top:14px;">
                        <strong style="font-size:13px;">Saved Versions:</strong>
                        <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:6px;">
                            <?php foreach ($selExam['versions'] as $v): ?>
                                <a class="btn <?= ($v['version_id'] === $selVerId) ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="?tab=exams&amp;exam=<?= urlencode($selExamUid) ?>&amp;ver=<?= urlencode((string) $v['version_id']) ?>">
                                    <?= htmlspecialchars((string) $v['version_label'], ENT_QUOTES, 'UTF-8') ?> <?= !empty($v['is_published']) ? '✅' : '' ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <?php if ($selVer):
            $reports = buildExamSeatingReports($selVer);
            $repView = trim((string) ($_GET['rep_view'] ?? 'visual'));
        ?>
            <section class="panel">
                <div class="no-print" style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:10px; margin-bottom:14px;">
                    <div>
                        <h2 class="panel-title" style="margin:0;">Seating Output: <?= htmlspecialchars((string) $selVer['version_label'], ENT_QUOTES, 'UTF-8') ?></h2>
                        <small style="color:var(--muted);"><?= (int) $selVer['total_students'] ?> Allocated / <?= (int) $selVer['total_capacity'] ?> Capacity · Status: <strong><?= !empty($selVer['is_published']) ? 'PUBLISHED' : 'PREVIEW DRAFT' ?></strong></small>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <form method="POST" action="?tab=exams<?= $exQs ?>" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="exam_publish_version">
                            <input type="hidden" name="exam_uid" value="<?= htmlspecialchars($selExamUid, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="version_id" value="<?= htmlspecialchars($selVerId, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="publish_state" value="<?= !empty($selVer['is_published']) ? '0' : '1' ?>">
                            <button type="submit" class="btn btn-primary btn-sm"><?= !empty($selVer['is_published']) ? 'Unpublish' : '✅ Publish to Students' ?></button>
                        </form>
                        <button type="button" class="btn btn-secondary btn-sm btn-print-trigger">🖨 Print / PDF</button>
                        <a class="btn btn-secondary btn-sm" href="?tab=exams<?= $exQs ?>&amp;export=exam_excel">⬇ Excel</a>
                        <a class="btn btn-secondary btn-sm" href="?tab=exams<?= $exQs ?>&amp;export=exam_csv">⬇ CSV</a>
                    </div>
                </div>

                <div class="no-print" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
                    <?php foreach ([
                        'visual' => 'Visual Classroom Grid',
                        'student_list' => 'A. Student-Wise List',
                        'room_list' => 'B. Room Summary & Invigilator Sheet',
                        'dept_list' => 'D. Department Report & Slips',
                        'swap' => 'Manual Seat Swap / Audit',
                    ] as $rvKey => $rvLbl): ?>
                        <a class="btn <?= $repView === $rvKey ? 'btn-primary' : 'btn-secondary' ?> btn-sm" href="?tab=exams&amp;exam=<?= urlencode($selExamUid) ?>&amp;ver=<?= urlencode($selVerId) ?>&amp;rep_view=<?= $rvKey ?>"><?= $rvLbl ?></a>
                    <?php endforeach; ?>
                </div>

                <?php if ($repView === 'visual'): ?>
                    <?php foreach ($reports['room_map'] as $rc => $rData):
                        $meta = $rData['meta'];
                        $rowsCnt = max(1, (int) ($meta['rows'] ?? 5));
                        $colsCnt = max(1, (int) ($meta['cols'] ?? 6));
                    ?>
                        <div class="seat-room-card">
                            <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                                <strong><?= htmlspecialchars($rc . ' — ' . ($meta['room_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars(($meta['building_name'] ?? '') . ' · ' . ($meta['floor_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)</strong>
                                <span>Occupied: <strong><?= (int) $rData['occupied'] ?></strong> / <?= (int) $meta['total_seats'] ?> · Empty: <?= (int) $rData['available'] ?></span>
                            </div>
                            <div class="seat-board-banner">Invigilator Desk / Front Board</div>
                            <div class="seat-matrix" style="grid-template-columns:repeat(<?= $colsCnt ?>, minmax(108px, 1fr));">
                                <?php
                                $sNo = 0;
                                for ($r = 1; $r <= $rowsCnt; $r++):
                                    for ($c = 1; $c <= $colsCnt; $c++):
                                        $sNo++;
                                        $occupants = $rData['grid'][$r][$c] ?? [];
                                ?>
                                        <div class="seat-box <?= !empty($occupants) ? 'occupied' : 'empty' ?>">
                                            <div class="s-num">R<?= $r ?>·C<?= $c ?> (S<?= $sNo ?>)</div>
                                            <?php if (empty($occupants)): ?>
                                                <div style="margin-top:6px;">EMPTY</div>
                                            <?php else: foreach ($occupants as $occ): ?>
                                                <div class="s-reg"><?= htmlspecialchars((string) $occ['reg_no'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <div class="s-dept"><?= htmlspecialchars($occ['department'] . ' S' . $occ['semester'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <div style="font-size:10.5px; color:#2b4439;"><?= htmlspecialchars((string) $occ['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endforeach; endif; ?>
                                        </div>
                                <?php endfor; endfor; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                <?php elseif ($repView === 'student_list'): ?>
                    <div class="table-wrapper">
                        <table class="portal-table">
                            <thead><tr><th>Reg No</th><th>Student Name</th><th>Department</th><th>Semester</th><th>Room</th><th>Row</th><th>Col</th><th>Seat</th></tr></thead>
                            <tbody>
                                <?php foreach ($reports['student_list'] as $r): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) $r['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) $r['student_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) $r['department'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>S<?= (int) $r['semester'] ?></td>
                                        <td><strong><?= htmlspecialchars((string) $r['room_code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td>R<?= (int) $r['row'] ?></td>
                                        <td>C<?= (int) $r['col'] ?></td>
                                        <td>Seat <?= (int) $r['seat_no'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php elseif ($repView === 'room_list'): ?>
                    <h3 style="margin-bottom:10px;">Room Allocation Summary</h3>
                    <div class="table-wrapper" style="margin-bottom:18px;">
                        <table class="portal-table">
                            <thead><tr><th>Room</th><th>Location</th><th>Capacity</th><th>Occupied</th><th>Available</th><th>Reg No Range</th></tr></thead>
                            <tbody>
                                <?php foreach ($reports['room_map'] as $rc => $rd):
                                    $regs = array_column($rd['students'], 'reg_no');
                                    $range = !empty($regs) ? (min($regs) . ' – ' . max($regs)) : 'None';
                                ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($rc, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars(($rd['meta']['building_name'] ?? '') . ' · ' . ($rd['meta']['floor_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= (int) ($rd['meta']['total_seats'] ?? 0) ?></td>
                                        <td><strong><?= (int) $rd['occupied'] ?></strong></td>
                                        <td><?= (int) $rd['available'] ?></td>
                                        <td><?= htmlspecialchars($range, ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php foreach ($reports['room_map'] as $rc => $rd): if (empty($rd['students'])) continue; ?>
                        <div class="seat-room-card">
                            <h4 style="margin:0 0 8px;">Invigilator Attendance Sheet — Room <?= htmlspecialchars($rc, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $selExam['exam_name'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string) $selExam['exam_date'], ENT_QUOTES, 'UTF-8') ?>)</h4>
                            <table class="portal-table">
                                <thead><tr><th>Seat</th><th>Row/Col</th><th>Reg No</th><th>Student Name</th><th>Dept</th><th>Candidate Signature</th></tr></thead>
                                <tbody>
                                    <?php foreach ($rd['students'] as $st): ?>
                                        <tr>
                                            <td><strong>S<?= (int) $st['seat_no'] ?></strong></td>
                                            <td>R<?= (int) $st['row'] ?>·C<?= (int) $st['col'] ?></td>
                                            <td><strong><?= htmlspecialchars((string) $st['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                            <td><?= htmlspecialchars((string) $st['student_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($st['department'] . ' S' . $st['semester'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td style="min-width:130px;"></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endforeach; ?>

                <?php elseif ($repView === 'dept_list'): ?>
                    <h3 style="margin-bottom:10px;">Department-Wise Allocation Summary</h3>
                    <div class="table-wrapper" style="margin-bottom:20px;">
                        <table class="portal-table">
                            <thead><tr><th>Department</th><th>Total Seated</th><th>Allocated Halls</th></tr></thead>
                            <tbody>
                                <?php foreach ($reports['dept_map'] as $dp => $dList):
                                    $rUsed = array_unique(array_column($dList, 'room_code'));
                                ?>
                                    <tr><td><strong><?= htmlspecialchars($dp, ENT_QUOTES, 'UTF-8') ?></strong></td><td><?= count($dList) ?></td><td><?= htmlspecialchars(implode(', ', $rUsed), ENT_QUOTES, 'UTF-8') ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <h3 style="margin-bottom:10px;">Printable Student Seating Slips</h3>
                    <div class="slip-grid">
                        <?php foreach ($reports['student_list'] as $r): ?>
                            <div class="slip-card">
                                <div style="font-size:11px; color:#365749; font-weight:700; text-transform:uppercase;">MPTC Vadakara · Exam Seating Slip</div>
                                <div style="font-weight:800; font-size:15px; margin:4px 0;"><?= htmlspecialchars((string) $r['reg_no'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string) $r['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12.5px; color:#2b4439;"><?= htmlspecialchars((string) $selExam['exam_name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $selExam['exam_date'] . ' ' . $selExam['session'], ENT_QUOTES, 'UTF-8') ?>)</div>
                                <hr style="border:0; border-top:1px solid #d5e2db; margin:8px 0;">
                                <div style="font-size:13px;">Hall: <strong><?= htmlspecialchars((string) $r['room_code'], ENT_QUOTES, 'UTF-8') ?></strong> · Row <strong><?= (int) $r['row'] ?></strong> · Seat <strong><?= (int) $r['seat_no'] ?></strong></div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                <?php elseif ($repView === 'swap'): ?>
                    <h3 style="margin-bottom:10px;">Manual Move / Swap Seat</h3>
                    <form method="POST" action="?tab=exams<?= $exQs ?>&amp;rep_view=swap" class="form-grid-inline" style="margin-bottom:18px;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="exam_move_seat">
                        <input type="hidden" name="exam_uid" value="<?= htmlspecialchars($selExamUid, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="version_id" value="<?= htmlspecialchars($selVerId, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="field">
                            <label>Student</label>
                            <select name="reg_no" required>
                                <?php foreach ($reports['student_list'] as $st): ?>
                                    <option value="<?= htmlspecialchars((string) $st['reg_no'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($st['reg_no'] . ' (' . $st['room_code'] . ' R' . $st['row'] . 'C' . $st['col'] . ')', ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label>Target Room</label>
                            <select name="target_room" required>
                                <?php foreach ($rooms as $rm): if (empty($rm['available'])) continue; ?>
                                    <option value="<?= htmlspecialchars((string) $rm['room_code'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $rm['room_code'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field"><label>Target Row</label><input type="number" name="target_row" min="1" value="1" required></div>
                        <div class="field"><label>Target Col</label><input type="number" name="target_col" min="1" value="1" required></div>
                        <div><button type="submit" class="btn btn-primary btn-sm">Move / Swap Seat</button></div>
                    </form>

                    <h3 style="margin-bottom:10px;">Examination Audit Log</h3>
                    <div class="table-wrapper">
                        <table class="portal-table">
                            <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Details</th></tr></thead>
                            <tbody>
                                <?php foreach (array_slice($selExam['audit_logs'] ?? [], 0, 30) as $lg): ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) ($lg['time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><strong><?= htmlspecialchars((string) ($lg['actor'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><span class="badge badge-info"><?= htmlspecialchars((string) ($lg['action'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td><?= htmlspecialchars((string) ($lg['details'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    <?php endif; ?>
    <?php
}
