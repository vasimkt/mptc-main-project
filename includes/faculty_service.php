<?php
/**
 * Faculty Portal request handlers, RBAC enforcement, and academic query helpers.
 * Serves HOD, Sub HOD, Class Tutor, and Teacher operations cleanly.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/academics.php';

function resolveTeacherStudentsForScope(
    array $allStudents,
    string $deptCode,
    int $semester = 0,
    string $batchCode = 'ALL'
): array {
    $normDept = normalizeDeptCode($deptCode);
    $cleanBatch = strtoupper(trim($batchCode));

    return array_values(array_filter($allStudents, static function (array $stu) use ($normDept, $semester, $cleanBatch): bool {
        $sDept = normalizeDeptCode((string) ($stu['department'] ?? ''));
        if ($sDept !== $normDept) {
            return false;
        }
        if ($semester > 0) {
            $sSem = parseSemesterNumber((string) ($stu['semester'] ?? ''));
            if ($sSem !== $semester) {
                return false;
            }
        }
        if ($cleanBatch !== '' && $cleanBatch !== 'ALL') {
            $sBatch = strtoupper(trim((string) ($stu['batch'] ?? 'B1')));
            if ($sBatch !== $cleanBatch) {
                return false;
            }
        }
        return true;
    }));
}

function getAccessibleClassesForTeacher(array $teacher, array $perms, array $academics): array
{
    $depts = getDepartmentNames($academics);
    $classes = [];

    if ($perms['full_college_access']) {
        foreach ($depts as $dCode => $dName) {
            for ($s = 1; $s <= 6; $s++) {
                $cId = makeClassId($dCode, $s);
                $classes[$cId] = [
                    'class_id' => $cId,
                    'department' => $dCode,
                    'dept_name' => $dName,
                    'semester' => $s,
                    'label' => "{$dCode} · Semester {$s} (" . formatSemesterAndYear($s) . ")",
                ];
            }
        }
        return array_values($classes);
    }

    if ($perms['full_dept_access']) {
        $dCode = $perms['dept_scope'];
        $dName = $depts[$dCode] ?? $dCode;
        for ($s = 1; $s <= 6; $s++) {
            $cId = makeClassId($dCode, $s);
            $classes[$cId] = [
                'class_id' => $cId,
                'department' => $dCode,
                'dept_name' => $dName,
                'semester' => $s,
                'label' => "{$dCode} · Semester {$s} (" . formatSemesterAndYear($s) . ")",
            ];
        }
        return array_values($classes);
    }

    foreach (getTeacherAssignedAssignments($teacher, $academics) as $asg) {
        $dCode = $asg['department'];
        $s = (int) $asg['semester'];
        $cId = makeClassId($dCode, $s);
        $classes[$cId] = [
            'class_id' => $cId,
            'department' => $dCode,
            'dept_name' => $depts[$dCode] ?? $dCode,
            'semester' => $s,
            'label' => "{$dCode} · Semester {$s} (" . formatSemesterAndYear($s) . ")",
        ];
    }

    foreach ($perms['tutor_classes'] as $tc) {
        $dCode = normalizeDeptCode((string) ($tc['department'] ?? ''));
        $s = (int) ($tc['semester'] ?? 0);
        if ($dCode !== '' && $s >= 1 && $s <= 6) {
            $cId = makeClassId($dCode, $s);
            if (!isset($classes[$cId])) {
                $classes[$cId] = [
                    'class_id' => $cId,
                    'department' => $dCode,
                    'dept_name' => $depts[$dCode] ?? $dCode,
                    'semester' => $s,
                    'label' => "{$dCode} · Semester {$s} (" . formatSemesterAndYear($s) . ")",
                ];
            }
        }
    }

    return array_values($classes);
}

function getAccessibleSubjectsForClass(
    array $teacher,
    array $perms,
    string $deptCode,
    int $semester,
    array $academics
): array {
    $normDept = normalizeDeptCode($deptCode);
    $allClassSubs = getSubjectsForClass($normDept, $semester, $academics);
    if ($perms['full_college_access'] || ($perms['full_dept_access'] && $normDept === $perms['dept_scope'])) {
        return $allClassSubs;
    }

    // Class Tutor of this class has full access to all subjects in their tutor class
    foreach ($perms['tutor_classes'] as $tc) {
        if (normalizeDeptCode((string) ($tc['department'] ?? '')) === $normDept && (int) ($tc['semester'] ?? 0) === $semester) {
            return $allClassSubs;
        }
    }

    $assignedCodes = [];
    foreach (getTeacherAssignedAssignments($teacher, $academics) as $asg) {
        if ($asg['department'] === $normDept && (int) $asg['semester'] === $semester) {
            $assignedCodes[strtoupper($asg['subject_code'])] = true;
        }
    }

    return array_values(array_filter(
        $allClassSubs,
        static fn($s) => isset($assignedCodes[strtoupper((string) ($s['code'] ?? ''))])
    ));
}

function getAllowedBatchesForTeacherSubject(
    array $teacher,
    array $perms,
    string $deptCode,
    int $semester,
    string $subjectCode,
    array $academics
): array {
    $normDept = normalizeDeptCode($deptCode);
    $classBatches = getClassBatches($normDept, $semester, $academics);
    $allCodes = array_values(array_unique(array_map(
        static fn($b) => strtoupper((string) ($b['code'] ?? '')),
        $classBatches
    )));
    if (empty($allCodes)) {
        $allCodes = ['B1', 'B2', 'B3'];
    }

    $auth = resolveAttendanceAuthority($teacher, $normDept, $semester, $subjectCode, 'ALL', $academics);
    if ($auth['allowed']) {
        return array_merge(['ALL'], $allCodes);
    }
    return !empty($auth['allowed_batches']) ? array_values($auth['allowed_batches']) : [];
}

function handleFacultyPostAction(array $teacher, array $perms, string &$tab): array
{
    $flashSuccess = '';
    $flashError = '';

    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        return ['success' => '', 'error' => 'Security token mismatch. Please refresh and try again.'];
    }

    $action = (string) ($_POST['action'] ?? '');
    $staffId = (string) ($teacher['staff_id'] ?? '');
    $teacherName = (string) ($teacher['full_name'] ?? $teacher['name'] ?? $staffId);
    $teacherDept = normalizeDeptCode((string) ($teacher['department'] ?? 'CT'));
    $academics = storeRead('academics', []);
    $users = storeRead('users', ['students' => [], 'teachers' => []]);

    if ($action === 'mark_period_attendance') {
        $tab = 'attendance';
        $dept = normalizeDeptCode((string) ($_POST['dept'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only mark attendance within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
        $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $batch = strtoupper(trim((string) ($_POST['batch'] ?? 'ALL'))) ?: 'ALL';
        $attDate = trim((string) ($_POST['att_date'] ?? ''));
        $period = max(1, min(7, (int) ($_POST['period'] ?? 1)));

        $authority = resolveAttendanceAuthority($teacher, $dept, $sem, $subCode, $batch, $academics);
        if (!$perms['can_mark_attendance'] || $subCode === '' || empty($authority['allowed'])) {
            recordSecurityEvent('ATTENDANCE_UNAUTHORIZED', $staffId, "Blocked attendance marking for {$dept} S{$sem} ({$batch}) {$subCode}: " . ($authority['reason'] ?? 'Unauthorized'));
            return ['success' => '', 'error' => ($authority['reason'] ?: 'Only teachers assigned to this class/batch, Class Tutor, or Department HOD can mark attendance.')];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
            return ['success' => '', 'error' => 'Please choose a valid attendance date.'];
        }

        // Priority enforcement: block lower-priority overwrite if higher authority already marked this period
        foreach ($academics['attendance_sessions'] ?? [] as $existingSess) {
            if (
                ($existingSess['date'] ?? '') === $attDate
                && (int) ($existingSess['period'] ?? 0) === $period
                && normalizeDeptCode((string) ($existingSess['department'] ?? '')) === $dept
                && (int) ($existingSess['semester'] ?? 0) === $sem
            ) {
                $exBatch = strtoupper(trim((string) ($existingSess['batch'] ?? 'ALL'))) ?: 'ALL';
                $batchOverlaps = ($exBatch === $batch || $exBatch === 'ALL' || $batch === 'ALL');
                $exPrio = (int) ($existingSess['marked_by_priority'] ?? 1);
                if ($batchOverlaps && $exPrio > (int) $authority['priority']) {
                    $exRole = (string) ($existingSess['marked_by_role'] ?? 'Higher Authority');
                    $exName = (string) ($existingSess['marked_by_name'] ?? '');
                    recordSecurityEvent('ATTENDANCE_PRIORITY_BLOCKED', $staffId, "Blocked P{$period} overwrite on {$attDate} ({$dept} S{$sem}): locked by {$exRole} ({$exName}, Priority {$exPrio}).");
                    return ['success' => '', 'error' => "Priority Lock: Period {$period} ({$dept} S{$sem} {$exBatch}) was already marked by {$exRole} ({$exName}). Only {$exRole} or higher can modify it."];
                }
            }
        }

        $targetStudents = resolveTeacherStudentsForScope($users['students'] ?? [], $dept, $sem, $batch);
        if (empty($targetStudents)) {
            return ['success' => '', 'error' => 'No students are enrolled in the selected class/batch.'];
        }

        $presentMap = [];
        foreach ((array) ($_POST['present_regs'] ?? []) as $reg) {
            $presentMap[strtoupper(trim((string) $reg))] = true;
        }
        $lateMap = [];
        foreach ((array) ($_POST['late_regs'] ?? []) as $reg) {
            $lateMap[strtoupper(trim((string) $reg))] = true;
        }

        $presentCount = 0;
        $totalCount = count($targetStudents);
        $markedRoleLabel = (string) ($authority['role_label'] ?? $perms['role']);
        $markedPriority = (int) ($authority['priority'] ?? 1);

        storeUpdate('academics', static function (array $acad) use (
            $targetStudents,
            $presentMap,
            $lateMap,
            $attDate,
            $period,
            $dept,
            $sem,
            $batch,
            $subCode,
            $staffId,
            $teacherName,
            $markedRoleLabel,
            $markedPriority,
            &$presentCount
        ): array {
            foreach ($targetStudents as $stu) {
                $rNo = (string) ($stu['reg_no'] ?? '');
                $rUpper = strtoupper($rNo);
                $existing = is_array($acad['attendance'][$rNo][$attDate] ?? null) ? $acad['attendance'][$rNo][$attDate] : [];

                if (isset($lateMap[$rUpper])) {
                    $status = 'L';
                    $presentCount++;
                } elseif (isset($presentMap[$rUpper])) {
                    $status = 'P';
                    $presentCount++;
                } else {
                    $status = 'A';
                }

                $existing[(string) $period] = $status;
                $acad['attendance'][$rNo][$attDate] = $existing;
            }

            $sessions = $acad['attendance_sessions'] ?? [];
            $sessionKey = "{$attDate}|{$period}|{$dept}|{$sem}|{$batch}|{$subCode}";
            $sessions = array_values(array_filter(
                $sessions,
                static fn($s) => ($s['key'] ?? '') !== $sessionKey
            ));
            array_unshift($sessions, [
                'key' => $sessionKey,
                'date' => $attDate,
                'period' => $period,
                'department' => $dept,
                'semester' => $sem,
                'batch' => $batch,
                'subject_code' => $subCode,
                'marked_by_staff_id' => $staffId,
                'marked_by_name' => $teacherName,
                'marked_by_role' => $markedRoleLabel,
                'marked_by_priority' => $markedPriority,
                'present_count' => $presentCount,
                'total_count' => count($targetStudents),
                'updated_at' => date('c'),
            ]);
            $acad['attendance_sessions'] = array_slice($sessions, 0, 300);
            return $acad;
        });

        recordSecurityEvent('PERIOD_ATTENDANCE_SAVED', $staffId, "Marked {$dept} S{$sem} ({$batch}) {$subCode} P{$period} on {$attDate} as {$markedRoleLabel} (Priority {$markedPriority}): {$presentCount}/{$totalCount} present.");
        return ['success' => "Saved Period {$period} attendance ({$markedRoleLabel}, Priority {$markedPriority}) for {$dept} Semester {$sem} ({$batch}) · {$subCode} on {$attDate}: {$presentCount}/{$totalCount} present.", 'error' => ''];
    }

    if ($action === 'save_class_marks') {
        $tab = 'marks';
        $dept = normalizeDeptCode((string) ($_POST['dept'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only enter marks within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
        $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $rows = $_POST['marks'] ?? [];

        if (!$perms['can_enter_marks'] || $subCode === '' || !canTeacherAccessClassSubject($teacher, $dept, $sem, $subCode, $academics)) {
            return ['success' => '', 'error' => 'You are not authorized to enter marks for this class/subject.'];
        }

        $allowedStudents = resolveTeacherStudentsForScope($users['students'] ?? [], $dept, $sem, 'ALL');
        $allowedMap = [];
        foreach ($allowedStudents as $stu) {
            $allowedMap[(string) $stu['reg_no']] = $stu;
        }

        $savedCount = 0;
        storeUpdate('academics', static function (array $acad) use ($rows, $allowedMap, $subCode, $staffId, &$savedCount): array {
            foreach ($rows as $regNo => $vals) {
                $rKey = (string) $regNo;
                if (!isset($allowedMap[$rKey]) || !is_array($vals)) {
                    continue;
                }
                $test = max(0.0, min(20.0, (float) ($vals['test'] ?? 0)));
                $s1 = isset($vals['series1']) ? max(0.0, min(20.0, (float) $vals['series1'])) : $test;
                $s2 = isset($vals['series2']) ? max(0.0, min(20.0, (float) $vals['series2'])) : $test;
                $assign = max(0.0, min(10.0, (float) ($vals['assignment'] ?? 0)));
                $schematic = max(0.0, min(10.0, (float) ($vals['schematic'] ?? 0)));
                $attMode = (($vals['attendance_mode'] ?? 'auto') === 'manual') ? 'manual' : 'auto';
                $attPct = max(0.0, min(100.0, (float) ($vals['attendance_pct'] ?? 0)));
                $internalRaw = trim((string) ($vals['internal'] ?? ''));
                $attMark = (float) calculateAttendanceMarks($attPct)['marks'];
                $internal = ($internalRaw !== '')
                    ? max(0.0, min(50.0, (float) $internalRaw))
                    : round($test + $assign + $schematic + $attMark, 1);

                $acad['internals'][$rKey][$subCode] = [
                    'series1' => $s1,
                    'series2' => $s2,
                    'test' => $test,
                    'assignment' => $assign,
                    'schematic' => $schematic,
                    'internal' => $internal,
                    'attendance_mode' => $attMode,
                    'attendance_pct' => $attPct,
                    'remarks' => trim((string) ($vals['remarks'] ?? '')),
                    'updated_by' => $staffId,
                    'updated_at' => date('c'),
                ];
                $savedCount++;
            }
            return $acad;
        });

        recordSecurityEvent('CLASS_MARKS_SAVED', $staffId, "Saved assessment marks for {$dept} S{$sem} ({$subCode}) across {$savedCount} student(s).");
        return ['success' => "Saved marks & assessments for {$savedCount} student(s) in {$subCode}.", 'error' => ''];
    }

    if ($action === 'save_lesson_plan') {
        $tab = 'lessons';
        if (!$perms['can_manage_lesson_plans']) {
            return ['success' => '', 'error' => 'Permission denied for lesson plans.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['dept'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only create lesson plans within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
        $batch = strtoupper(trim((string) ($_POST['batch'] ?? 'ALL'))) ?: 'ALL';
        $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $unitNo = trim((string) ($_POST['unit_no'] ?? ''));
        $topic = trim((string) ($_POST['topic'] ?? ''));
        $objectives = trim((string) ($_POST['objectives'] ?? ''));
        $method = trim((string) ($_POST['teaching_method'] ?? 'Lecture & Demonstration'));
        $plannedDate = trim((string) ($_POST['planned_date'] ?? date('Y-m-d')));
        $hours = max(0.5, min(12.0, (float) ($_POST['hours'] ?? 1.0)));
        $status = in_array($_POST['status'] ?? '', ['Planned', 'In Progress', 'Completed'], true) ? $_POST['status'] : 'Planned';
        $remarks = trim((string) ($_POST['remarks'] ?? ''));

        if ($subCode === '' || strlen($unitNo) < 1 || strlen($topic) < 3) {
            return ['success' => '', 'error' => 'Please enter Subject, Unit, and Topic for the lesson plan.'];
        }
        $meta = findSubjectMeta($dept, $subCode, $academics);
        $subName = (string) ($meta['name'] ?? $subCode);

        storeUpdate('lesson_plans', static function (array $lp) use (
            $staffId,
            $teacherName,
            $dept,
            $sem,
            $batch,
            $subCode,
            $subName,
            $unitNo,
            $topic,
            $objectives,
            $method,
            $plannedDate,
            $hours,
            $status,
            $remarks
        ): array {
            $plans = $lp['plans'] ?? [];
            array_unshift($plans, [
                'id' => 'lp-' . bin2hex(random_bytes(4)),
                'staff_id' => $staffId,
                'teacher_name' => $teacherName,
                'department' => $dept,
                'semester' => $sem,
                'batch' => $batch,
                'subject_code' => $subCode,
                'subject_name' => $subName,
                'unit_no' => $unitNo,
                'topic' => $topic,
                'objectives' => $objectives,
                'teaching_method' => $method,
                'planned_date' => $plannedDate,
                'hours' => $hours,
                'status' => $status,
                'completed_date' => $status === 'Completed' ? date('Y-m-d') : '',
                'remarks' => $remarks,
                'created_at' => date('c'),
                'updated_at' => date('c'),
            ]);
            $lp['plans'] = array_slice($plans, 0, 500);
            return $lp;
        }, ['plans' => []]);

        recordSecurityEvent('LESSON_PLAN_CREATED', $staffId, "Created lesson plan {$subCode} ({$unitNo}: {$topic}).");
        return ['success' => "Lesson plan added for {$subCode} — {$unitNo}.", 'error' => ''];
    }

    if ($action === 'update_lesson_status') {
        $tab = 'lessons';
        $planId = trim((string) ($_POST['plan_id'] ?? ''));
        $newStatus = in_array($_POST['new_status'] ?? '', ['Planned', 'In Progress', 'Completed'], true) ? $_POST['new_status'] : 'Planned';
        storeUpdate('lesson_plans', static function (array $lp) use ($planId, $newStatus, $staffId, $perms): array {
            foreach ($lp['plans'] ?? [] as &$p) {
                if (($p['id'] ?? '') === $planId) {
                    $isOwner = strcasecmp((string) ($p['staff_id'] ?? ''), $staffId) === 0;
                    if ($isOwner || $perms['full_dept_access'] || $perms['full_college_access']) {
                        $p['status'] = $newStatus;
                        $p['completed_date'] = $newStatus === 'Completed' ? date('Y-m-d') : '';
                        $p['updated_at'] = date('c');
                    }
                    break;
                }
            }
            return $lp;
        }, ['plans' => []]);
        return ['success' => 'Lesson plan status updated.', 'error' => ''];
    }

    if ($action === 'delete_lesson_plan') {
        $tab = 'lessons';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can delete lesson plans. Teachers can add or update status.'];
        }
        $planId = trim((string) ($_POST['plan_id'] ?? ''));
        storeUpdate('lesson_plans', static function (array $lp) use ($planId): array {
            $lp['plans'] = array_values(array_filter(
                $lp['plans'] ?? [],
                static fn(array $p): bool => ($p['id'] ?? '') !== $planId
            ));
            return $lp;
        }, ['plans' => []]);
        return ['success' => 'Lesson plan removed.', 'error' => ''];
    }

    if ($action === 'add_material') {
        $tab = 'materials';
        if (!$perms['can_manage_materials']) {
            return ['success' => '', 'error' => 'Permission denied for uploading materials.'];
        }
        $title = trim((string) ($_POST['title'] ?? ''));
        $type = in_array($_POST['type'] ?? '', ['Question Bank', 'Study Notes', 'Lab Manual', 'Solved Paper'], true)
            ? $_POST['type']
            : 'Study Notes';
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only upload study materials within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
        $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $provider = in_array($_POST['provider'] ?? '', ['Google Drive', 'OneDrive', 'External Link'], true)
            ? $_POST['provider']
            : 'Google Drive';
        $url = trim((string) ($_POST['url'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));

        if (strlen($title) < 3) {
            return ['success' => '', 'error' => 'Please enter a descriptive material title.'];
        }
        if (!isSafeExternalUrl($url)) {
            return ['success' => '', 'error' => 'Please provide a valid http(s) Google Drive or OneDrive URL.'];
        }
        $meta = $subCode !== '' ? findSubjectMeta($dept, $subCode, $academics) : null;
        $subName = (string) ($meta['name'] ?? ($subCode !== '' ? $subCode : 'Department Resource'));

        storeUpdate('materials', static function (array $mat) use (
            $title,
            $type,
            $dept,
            $sem,
            $subCode,
            $subName,
            $provider,
            $url,
            $desc,
            $staffId,
            $teacherName,
            $perms
        ): array {
            $items = $mat['items'] ?? [];
            array_unshift($items, [
                'id' => 'mat-' . bin2hex(random_bytes(4)),
                'title' => $title,
                'type' => $type,
                'department' => $dept,
                'semester' => $sem,
                'subject_code' => $subCode,
                'subject_name' => $subName,
                'provider' => $provider,
                'url' => $url,
                'description' => $desc,
                'uploaded_by_id' => $staffId,
                'uploaded_by_name' => $teacherName,
                'uploaded_by_role' => $perms['role'],
                'created_at' => date('c'),
            ]);
            $mat['items'] = array_slice($items, 0, 500);
            return $mat;
        }, ['drive_links' => getDriveHubLinks(), 'items' => []]);

        recordSecurityEvent('MATERIAL_UPLOADED', $staffId, "Uploaded {$type}: {$title} ({$dept} S{$sem}).");
        return ['success' => "Published {$type}: {$title}.", 'error' => ''];
    }

    if ($action === 'delete_material') {
        $tab = 'materials';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can delete study materials. Teachers can add or update.'];
        }
        $matId = trim((string) ($_POST['material_id'] ?? ''));
        storeUpdate('materials', static function (array $mat) use ($matId): array {
            $mat['items'] = array_values(array_filter(
                $mat['items'] ?? [],
                static fn(array $item): bool => ($item['id'] ?? '') !== $matId
            ));
            return $mat;
        });
        return ['success' => 'Study material removed.', 'error' => ''];
    }

    // Teacher Self-Attendance intentionally disabled (student attendance only by owning teacher / class tutor / HOD)

    // ---- HOD & SUB HOD STRUCTURE MANAGEMENT ----
    if ($action === 'create_department') {
        $tab = 'structure';
        if (!$perms['can_manage_departments']) {
            return ['success' => '', 'error' => 'Only HOD can create departments.'];
        }
        $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) ($_POST['dept_code'] ?? '')));
        $name = trim((string) ($_POST['dept_name'] ?? ''));
        $short = trim((string) ($_POST['short_name'] ?? ''));
        if (strlen($code) < 2 || strlen($code) > 8 || strlen($name) < 3) {
            return ['success' => '', 'error' => 'Enter a valid department code (2-8 chars) and name.'];
        }
        storeUpdate('academics', static function (array $acad) use ($code, $name, $short): array {
            $acad['departments'][$code] = [
                'code' => $code,
                'name' => $name,
                'short_name' => $short !== '' ? $short : $name,
                'active' => true,
            ];
            for ($s = 1; $s <= 6; $s++) {
                $cId = makeClassId($code, $s);
                if (!isset($acad['classes'][$cId])) {
                    $acad['classes'][$cId] = [
                        'id' => $cId,
                        'department' => $code,
                        'semester' => $s,
                        'semester_label' => 'Semester ' . $s,
                        'year_label' => formatSemesterAndYear($s),
                        'tutor_staff_id' => '',
                        'academic_year' => '2026-2027',
                    ];
                }
            }
            return $acad;
        });
        recordSecurityEvent('DEPARTMENT_CREATED', $staffId, "Created/updated department {$code} ({$name}).");
        return ['success' => "Department {$code} — {$name} saved.", 'error' => ''];
    }

    if ($action === 'add_subject') {
        $tab = 'structure';
        if (!$perms['can_manage_subjects']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can add subjects.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only upload study materials within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Sub HOD can only add subjects in their own department.'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $name = trim((string) ($_POST['name'] ?? ''));
        $type = in_array($_POST['type'] ?? '', ['Theory', 'Lab', 'Practical', 'Project', 'Seminar'], true) ? $_POST['type'] : 'Theory';
        $credits = max(0.5, min(10.0, (float) ($_POST['credits'] ?? 3.0)));
        if ($code === '' || strlen($name) < 2) {
            return ['success' => '', 'error' => 'Enter valid subject code and name.'];
        }
        storeUpdate('academics', static function (array $acad) use ($dept, $sem, $code, $name, $type, $credits): array {
            $list = $acad['subjects'][$dept] ?? [];
            $list = array_values(array_filter(
                $list,
                static fn($item) => !(strcasecmp((string) ($item['code'] ?? ''), $code) === 0 && (int) ($item['semester'] ?? 0) === $sem)
            ));
            $list[] = [
                'code' => $code,
                'name' => $name,
                'semester' => $sem,
                'type' => $type,
                'credits' => $credits,
            ];
            $acad['subjects'][$dept] = $list;
            return $acad;
        });
        recordSecurityEvent('SUBJECT_ADDED', $staffId, "Added {$type} {$code} ({$name}) to {$dept} S{$sem}.");
        return ['success' => "Saved {$type} {$code} — {$name} in {$dept} Semester {$sem}.", 'error' => ''];
    }

    if ($action === 'assign_subject_teacher') {
        $tab = 'structure';
        if (!$perms['can_assign_subjects']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can assign subjects to teachers.'];
        }
        $targetStaffId = strtoupper(trim((string) ($_POST['target_staff_id'] ?? '')));
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only upload study materials within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
        $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $batch = strtoupper(trim((string) ($_POST['batch'] ?? 'ALL'))) ?: 'ALL';

        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Sub HOD can only assign subjects within their own department.'];
        }
        if ($targetStaffId === '' || $subCode === '') {
            return ['success' => '', 'error' => 'Select a teacher and subject to assign.'];
        }

        storeUpdate('academics', static function (array $acad) use ($targetStaffId, $dept, $sem, $subCode, $batch, $staffId): array {
            $list = $acad['teacher_assignments'] ?? [];
            $id = 'ta-' . substr(md5("{$targetStaffId}|{$dept}|{$sem}|{$subCode}|{$batch}"), 0, 8);
            $list = array_values(array_filter($list, static fn($a) => ($a['id'] ?? '') !== $id));
            $list[] = [
                'id' => $id,
                'staff_id' => $targetStaffId,
                'department' => $dept,
                'semester' => $sem,
                'class_id' => makeClassId($dept, $sem),
                'subject_code' => $subCode,
                'batch' => $batch,
                'assigned_by' => $staffId,
                'created_at' => date('c'),
            ];
            $acad['teacher_assignments'] = $list;
            return $acad;
        });

        storeUpdate('users', static function (array $u) use ($targetStaffId, $subCode): array {
            foreach ($u['teachers'] ?? [] as &$t) {
                if (strcasecmp((string) ($t['staff_id'] ?? ''), $targetStaffId) === 0) {
                    $subs = is_array($t['subjects'] ?? null) ? $t['subjects'] : [];
                    if (!in_array($subCode, $subs, true)) {
                        $subs[] = $subCode;
                    }
                    $t['subjects'] = $subs;
                }
            }
            return $u;
        });

        recordSecurityEvent('SUBJECT_ASSIGNED', $staffId, "Assigned {$subCode} ({$dept} S{$sem}, {$batch}) to {$targetStaffId}.");
        return ['success' => "Assigned {$subCode} ({$dept} Semester {$sem}, {$batch}) to {$targetStaffId}.", 'error' => ''];
    }

    if ($action === 'remove_subject_assignment') {
        $tab = 'structure';
        if (!$perms['can_assign_subjects']) {
            return ['success' => '', 'error' => 'Permission denied.'];
        }
        $asgId = trim((string) ($_POST['assignment_id'] ?? ''));
        $removedTarget = null;
        storeUpdate('academics', static function (array $acad) use ($asgId, $perms, &$removedTarget): array {
            $acad['teacher_assignments'] = array_values(array_filter(
                $acad['teacher_assignments'] ?? [],
                static function (array $a) use ($asgId, $perms, &$removedTarget): bool {
                    if (($a['id'] ?? '') !== $asgId) {
                        return true;
                    }
                    if (!$perms['full_college_access'] && normalizeDeptCode((string) ($a['department'] ?? '')) !== $perms['dept_scope']) {
                        return true;
                    }
                    $removedTarget = $a;
                    return false;
                }
            ));
            return $acad;
        });

        // Clean legacy subjects array on the teacher so removed assignments don't ghost back
        if ($removedTarget !== null) {
            $tStaff = strtoupper((string) ($removedTarget['staff_id'] ?? ''));
            $tSub = strtoupper((string) ($removedTarget['subject_code'] ?? ''));
            $acadNow = storeRead('academics', []);
            $stillHasSub = false;
            foreach ($acadNow['teacher_assignments'] ?? [] as $a) {
                if (strcasecmp((string) ($a['staff_id'] ?? ''), $tStaff) === 0 && strcasecmp((string) ($a['subject_code'] ?? ''), $tSub) === 0) {
                    $stillHasSub = true;
                    break;
                }
            }
            if (!$stillHasSub && $tStaff !== '' && $tSub !== '') {
                storeUpdate('users', static function (array $u) use ($tStaff, $tSub): array {
                    foreach ($u['teachers'] ?? [] as &$t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $tStaff) === 0 && is_array($t['subjects'] ?? null)) {
                            $t['subjects'] = array_values(array_filter(
                                $t['subjects'],
                                static fn($c) => strcasecmp((string) $c, $tSub) !== 0
                            ));
                        }
                    }
                    return $u;
                });
            }
        }
        return ['success' => 'Subject assignment removed.', 'error' => ''];
    }

    if ($action === 'create_batch') {
        $tab = 'structure';
        if (!$perms['can_manage_batches']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can create internal batches.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only upload study materials within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Sub HOD can only manage batches in their own department.'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
        $batchCode = strtoupper(preg_replace('/[^A-Z0-9_-]/', '', (string) ($_POST['batch_code'] ?? '')));
        $batchName = trim((string) ($_POST['batch_name'] ?? ''));
        $labCode = strtoupper(trim((string) ($_POST['lab_code'] ?? '')));

        if ($batchCode === '') {
            return ['success' => '', 'error' => 'Enter a valid Batch Code (e.g. B1, B2, B3).'];
        }
        $classId = makeClassId($dept, $sem);
        $bId = strtolower($classId . '-' . $batchCode);
        storeUpdate('academics', static function (array $acad) use ($bId, $classId, $dept, $sem, $batchCode, $batchName, $labCode): array {
            $batches = $acad['batches'] ?? [];
            $batches = array_values(array_filter($batches, static fn($b) => ($b['id'] ?? '') !== $bId));
            $batches[] = [
                'id' => $bId,
                'class_id' => $classId,
                'department' => $dept,
                'semester' => $sem,
                'code' => $batchCode,
                'name' => $batchName !== '' ? $batchName : "Batch {$batchCode}",
                'lab_code' => $labCode,
                'active' => true,
            ];
            $acad['batches'] = $batches;
            return $acad;
        });
        recordSecurityEvent('BATCH_CREATED', $staffId, "Created internal batch {$batchCode} for {$classId}.");
        return ['success' => "Created internal batch {$batchCode} in {$classId}.", 'error' => ''];
    }

    if ($action === 'assign_student_batch') {
        $regNo = trim((string) ($_POST['reg_no'] ?? ''));
        $batchCode = strtoupper(trim((string) ($_POST['batch_code'] ?? 'B1'))) ?: 'B1';
        $redirectTab = (string) ($_POST['return_tab'] ?? 'structure');
        $tab = in_array($redirectTab, ['structure', 'reports'], true) ? $redirectTab : 'structure';

        $targetStu = null;
        foreach ($users['students'] ?? [] as $s) {
            if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) === 0) {
                $targetStu = $s;
                break;
            }
        }
        if (!$targetStu) {
            return ['success' => '', 'error' => 'Student not found.'];
        }
        $sDept = normalizeDeptCode((string) ($targetStu['department'] ?? ''));
        $sSem = parseSemesterNumber((string) ($targetStu['semester'] ?? ''));
        $canManage = $perms['can_manage_batches'] && ($perms['full_college_access'] || $sDept === $perms['dept_scope']);
        if (!$canManage) {
            foreach ($perms['tutor_classes'] as $tc) {
                if (normalizeDeptCode((string) ($tc['department'] ?? '')) === $sDept && (int) ($tc['semester'] ?? 0) === $sSem) {
                    $canManage = true;
                    break;
                }
            }
        }
        if (!$canManage) {
            return ['success' => '', 'error' => 'Permission denied to update batch for this student.'];
        }

        storeUpdate('users', static function (array $u) use ($regNo, $batchCode): array {
            foreach ($u['students'] ?? [] as &$s) {
                if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) === 0) {
                    $s['batch'] = $batchCode;
                }
            }
            return $u;
        });
        return ['success' => "Assigned {$regNo} to batch {$batchCode}.", 'error' => ''];
    }

    if ($action === 'save_lab') {
        $tab = 'structure';
        if (!$perms['can_manage_labs']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can manage labs.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only upload study materials within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Sub HOD can only manage labs in their own department.'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
        $code = strtoupper(trim((string) ($_POST['lab_code'] ?? '')));
        $name = trim((string) ($_POST['lab_name'] ?? ''));
        $room = trim((string) ($_POST['room_no'] ?? ''));
        $cap = max(5, min(120, (int) ($_POST['capacity'] ?? 30)));
        $incharge = strtoupper(trim((string) ($_POST['incharge_staff_id'] ?? '')));
        if ($code === '' || strlen($name) < 2) {
            return ['success' => '', 'error' => 'Please enter a Lab Code and Lab Name.'];
        }

        storeUpdate('academics', static function (array $acad) use ($dept, $sem, $code, $name, $room, $cap, $incharge): array {
            $labs = $acad['labs'] ?? [];
            $id = 'lab-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $dept . '-' . $code));
            $labs = array_values(array_filter($labs, static fn($l) => ($l['id'] ?? '') !== $id));
            $labs[] = [
                'id' => $id,
                'code' => $code,
                'name' => $name,
                'department' => $dept,
                'semester' => $sem,
                'room_no' => $room,
                'capacity' => $cap,
                'incharge_staff_id' => $incharge,
                'active' => true,
            ];
            $acad['labs'] = $labs;
            return $acad;
        });
        recordSecurityEvent('LAB_SAVED', $staffId, "Saved lab {$code} ({$name}) in {$dept}.");
        return ['success' => "Lab {$code} — {$name} saved.", 'error' => ''];
    }

    if ($action === 'assign_class_tutor') {
        $tab = 'structure';
        if (!$perms['can_assign_class_tutors']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can assign Class Tutors.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only upload study materials within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Sub HOD can only assign Class Tutors in their own department.'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
        $tutorStaffId = strtoupper(trim((string) ($_POST['tutor_staff_id'] ?? '')));
        if ($tutorStaffId === '') {
            return ['success' => '', 'error' => 'Select a faculty member as Class Tutor.'];
        }
        $classId = makeClassId($dept, $sem);

        storeUpdate('academics', static function (array $acad) use ($classId, $dept, $sem, $tutorStaffId): array {
            $acad['classes'][$classId] = [
                'id' => $classId,
                'department' => $dept,
                'semester' => $sem,
                'semester_label' => 'Semester ' . $sem,
                'year_label' => formatSemesterAndYear($sem),
                'tutor_staff_id' => $tutorStaffId,
                'academic_year' => '2026-2027',
            ];
            return $acad;
        });

        storeUpdate('users', static function (array $u) use ($tutorStaffId, $sem): array {
            foreach ($u['teachers'] ?? [] as &$t) {
                if (strcasecmp((string) ($t['staff_id'] ?? ''), $tutorStaffId) === 0) {
                    $t['assigned_class'] = 'Semester ' . $sem;
                    $curRole = normalizeFacultyRole((string) ($t['role'] ?? 'Teacher'));
                    if ($curRole === 'Teacher') {
                        $t['role'] = 'Class Tutor';
                        $t['designation'] = 'Class Tutor';
                    }
                }
            }
            return $u;
        });

        recordSecurityEvent('CLASS_TUTOR_ASSIGNED', $staffId, "Assigned {$tutorStaffId} as Class Tutor for {$classId}.");
        return ['success' => "Assigned {$tutorStaffId} as Class Tutor for {$classId}.", 'error' => ''];
    }

    if ($action === 'save_faculty') {
        $tab = 'structure';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can add or edit faculty accounts.'];
        }
        $origStaffId = strtoupper(trim((string) ($_POST['orig_staff_id'] ?? '')));
        $newStaffId = strtoupper(trim((string) ($_POST['staff_id'] ?? $origStaffId)));
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only upload study materials within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        $role = normalizeFacultyRole((string) ($_POST['role'] ?? 'Teacher'));
        $designation = trim((string) ($_POST['designation'] ?? '')) ?: $role;
        $assignedClass = trim((string) ($_POST['assigned_class'] ?? ''));
        $mobile = trim((string) ($_POST['mobile'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Sub HOD can only manage faculty within their own department.'];
        }
        if ($newStaffId === '' || strlen($fullName) < 2) {
            return ['success' => '', 'error' => 'Staff ID and Full Name are required.'];
        }
        if ($origStaffId === '' && strlen($password) < 8) {
            return ['success' => '', 'error' => 'New faculty password must be at least 8 characters.'];
        }

        $errMsg = '';
        storeUpdate('users', static function (array $u) use ($origStaffId, $newStaffId, $fullName, $dept, $role, $designation, $assignedClass, $mobile, $password, &$errMsg): array {
            $list = $u['teachers'] ?? [];
            if ($origStaffId !== '') {
                $found = false;
                foreach ($list as &$t) {
                    if (strcasecmp((string) ($t['staff_id'] ?? ''), $origStaffId) === 0) {
                        $t['staff_id'] = $newStaffId;
                        $t['full_name'] = $fullName;
                        $t['name'] = $fullName;
                        $t['department'] = $dept;
                        $t['role'] = $role;
                        $t['designation'] = $designation;
                        $t['assigned_class'] = $assignedClass;
                        $t['mobile'] = $mobile;
                        if (strlen($password) >= 8) {
                            $t['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                        }
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $errMsg = 'Faculty record not found.';
                }
            } else {
                foreach ($list as $t) {
                    if (strcasecmp((string) ($t['staff_id'] ?? ''), $newStaffId) === 0) {
                        $errMsg = "Staff ID {$newStaffId} already exists.";
                        return $u;
                    }
                }
                $list[] = [
                    'id' => 'tch-' . bin2hex(random_bytes(4)),
                    'staff_id' => $newStaffId,
                    'full_name' => $fullName,
                    'name' => $fullName,
                    'department' => $dept,
                    'role' => $role,
                    'designation' => $designation,
                    'assigned_class' => $assignedClass,
                    'subjects' => [],
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'mobile' => $mobile,
                    'photo_path' => '',
                    'active' => true,
                    'created_at' => date('c'),
                ];
            }
            $u['teachers'] = $list;
            return $u;
        });

        if ($errMsg !== '') {
            return ['success' => '', 'error' => $errMsg];
        }
        recordSecurityEvent('FACULTY_SAVED', $staffId, "Saved faculty {$newStaffId} ({$fullName}, {$role}, {$dept}).");
        return ['success' => "Saved faculty {$fullName} ({$newStaffId}).", 'error' => ''];
    }

    if ($action === 'delete_faculty') {
        $tab = 'structure';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can delete faculty accounts.'];
        }
        $targetId = strtoupper(trim((string) ($_POST['staff_id'] ?? '')));
        if ($targetId === '' || strcasecmp($targetId, $staffId) === 0) {
            return ['success' => '', 'error' => 'Invalid faculty selection (cannot delete yourself).'];
        }
        storeUpdate('users', static function (array $u) use ($targetId, $perms): array {
            $u['teachers'] = array_values(array_filter(
                $u['teachers'] ?? [],
                static function (array $t) use ($targetId, $perms): bool {
                    if (strcasecmp((string) ($t['staff_id'] ?? ''), $targetId) !== 0) {
                        return true;
                    }
                    if (!$perms['full_college_access'] && normalizeDeptCode((string) ($t['department'] ?? '')) !== $perms['dept_scope']) {
                        return true;
                    }
                    return false;
                }
            ));
            return $u;
        });
        recordSecurityEvent('FACULTY_DELETED', $staffId, "Deleted faculty {$targetId}.");
        return ['success' => "Removed faculty {$targetId}.", 'error' => ''];
    }

    if ($action === 'save_student') {
        $tab = 'structure';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can add or edit students.'];
        }
        $origReg = strtoupper(trim((string) ($_POST['orig_reg_no'] ?? '')));
        $regNo = strtoupper(trim((string) ($_POST['reg_no'] ?? $origReg)));
        $name = trim((string) ($_POST['name'] ?? ''));
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only upload study materials within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        $semNum = max(1, min(6, (int) ($_POST['semester'] ?? 5)));
        $batch = strtoupper(trim((string) ($_POST['batch'] ?? 'B1'))) ?: 'B1';
        $rollNo = (int) ($_POST['roll_no'] ?? 0);
        $password = (string) ($_POST['password'] ?? '');

        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Sub HOD can only manage students within their own department.'];
        }
        if ($regNo === '' || strlen($name) < 2) {
            return ['success' => '', 'error' => 'Register Number (PRN) and Student Name are required.'];
        }
        if ($origReg === '' && strlen($password) < 8) {
            return ['success' => '', 'error' => 'New student password must be at least 8 characters.'];
        }

        $errMsg = '';
        storeUpdate('users', static function (array $u) use ($origReg, $regNo, $name, $dept, $semNum, $batch, $rollNo, $password, &$errMsg): array {
            $list = $u['students'] ?? [];
            if ($origReg !== '') {
                $found = false;
                foreach ($list as &$s) {
                    if (strcasecmp((string) ($s['reg_no'] ?? ''), $origReg) === 0) {
                        $s['reg_no'] = $regNo;
                        $s['name'] = $name;
                        $s['department'] = $dept;
                        $s['semester'] = 'Semester ' . $semNum;
                        $s['batch'] = $batch;
                        if ($rollNo > 0) {
                            $s['roll_no'] = $rollNo;
                        }
                        if (strlen($password) >= 8) {
                            $s['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                        }
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $errMsg = 'Student record not found.';
                }
            } else {
                foreach ($list as $s) {
                    if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) === 0) {
                        $errMsg = "Student {$regNo} already exists.";
                        return $u;
                    }
                }
                $list[] = [
                    'id' => 'stu-' . bin2hex(random_bytes(4)),
                    'roll_no' => $rollNo > 0 ? $rollNo : (count($list) + 1),
                    'reg_no' => $regNo,
                    'name' => $name,
                    'department' => $dept,
                    'semester' => 'Semester ' . $semNum,
                    'batch' => $batch,
                    'email' => strtolower($regNo) . '@mptc.local',
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'photo_path' => '',
                    'active' => true,
                    'created_at' => date('c'),
                ];
            }
            $u['students'] = $list;
            return $u;
        });

        if ($errMsg !== '') {
            return ['success' => '', 'error' => $errMsg];
        }
        recordSecurityEvent('STUDENT_SAVED', $staffId, "Saved student {$regNo} ({$name}, {$dept} S{$semNum}).");
        return ['success' => "Saved student {$name} ({$regNo}).", 'error' => ''];
    }

    if ($action === 'delete_student') {
        $tab = 'structure';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can delete students.'];
        }
        $regNo = strtoupper(trim((string) ($_POST['reg_no'] ?? '')));
        if ($regNo === '') {
            return ['success' => '', 'error' => 'Invalid student selected.'];
        }
        storeUpdate('users', static function (array $u) use ($regNo, $perms): array {
            $u['students'] = array_values(array_filter(
                $u['students'] ?? [],
                static function (array $s) use ($regNo, $perms): bool {
                    if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) !== 0) {
                        return true;
                    }
                    if (!$perms['full_college_access'] && normalizeDeptCode((string) ($s['department'] ?? '')) !== $perms['dept_scope']) {
                        return true;
                    }
                    return false;
                }
            ));
            return $u;
        });
        recordSecurityEvent('STUDENT_DELETED', $staffId, "Deleted student {$regNo}.");
        return ['success' => "Removed student {$regNo}.", 'error' => ''];
    }

    if ($action === 'delete_subject') {
        $tab = 'structure';
        if (!$perms['can_manage_subjects']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can delete subjects.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'You can only upload study materials within your assigned department (' . $perms['dept_scope'] . ').'];
        }
        $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $sem = (int) ($_POST['semester'] ?? 0);
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Sub HOD can only delete subjects in their own department.'];
        }
        storeUpdate('academics', static function (array $acad) use ($dept, $subCode, $sem): array {
            $acad['subjects'][$dept] = array_values(array_filter(
                $acad['subjects'][$dept] ?? [],
                static fn(array $s): bool => !(strcasecmp((string) ($s['code'] ?? ''), $subCode) === 0 && ($sem <= 0 || (int) ($s['semester'] ?? 0) === $sem))
            ));
            return $acad;
        });
        return ['success' => "Deleted subject {$subCode} from {$dept}.", 'error' => ''];
    }

    if ($action === 'delete_lab') {
        $tab = 'structure';
        if (!$perms['can_manage_labs']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can delete labs.'];
        }
        $labId = trim((string) ($_POST['lab_id'] ?? ''));
        storeUpdate('academics', static function (array $acad) use ($labId, $perms): array {
            $acad['labs'] = array_values(array_filter(
                $acad['labs'] ?? [],
                static function (array $l) use ($labId, $perms): bool {
                    if (($l['id'] ?? '') !== $labId) {
                        return true;
                    }
                    if (!$perms['full_college_access'] && normalizeDeptCode((string) ($l['department'] ?? '')) !== $perms['dept_scope']) {
                        return true;
                    }
                    return false;
                }
            ));
            return $acad;
        });
        return ['success' => 'Lab removed.', 'error' => ''];
    }

    if ($action === 'post_note') {
        $tab = 'reports';
        $regNo = strtoupper(trim((string) ($_POST['reg_no'] ?? '')));
        $category = trim((string) ($_POST['category'] ?? 'Academic Update'));
        $message = trim((string) ($_POST['message'] ?? ''));

        $targetStu = null;
        foreach ($users['students'] ?? [] as $s) {
            if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) === 0) {
                $targetStu = $s;
                break;
            }
        }
        if (!$targetStu) {
            return ['success' => '', 'error' => 'Student register number not found.'];
        }
        $sDept = normalizeDeptCode((string) ($targetStu['department'] ?? ''));
        $sSem = parseSemesterNumber((string) ($targetStu['semester'] ?? '1'));
        if (!$perms['full_college_access'] && !($perms['full_dept_access'] && $sDept === $perms['dept_scope'])) {
            $hasClassAccess = false;
            foreach (getAccessibleClassesForTeacher($teacher, $perms, $academics) as $ac) {
                if ($ac['department'] === $sDept && (int) $ac['semester'] === $sSem) {
                    $hasClassAccess = true;
                    break;
                }
            }
            if (!$hasClassAccess) {
                recordSecurityEvent('NOTE_IDOR_BLOCKED', $staffId, "Blocked remark on out-of-scope student {$regNo} ({$sDept} S{$sSem}).");
                return ['success' => '', 'error' => 'You can only post academic remarks for students in your department or assigned classes.'];
            }
        }
        if (strlen($message) < 5 || strlen($message) > 500) {
            return ['success' => '', 'error' => 'Remark must be 5–500 characters.'];
        }
        storeUpdate('communications', static function (array $cData) use ($regNo, $staffId, $teacherName, $perms, $teacherDept, $category, $message): array {
            $notes = $cData['notes'] ?? [];
            array_unshift($notes, [
                'id' => 'note-' . bin2hex(random_bytes(4)),
                'reg_no' => $regNo,
                'sender_role' => 'teacher',
                'sender_id' => $staffId,
                'sender_name' => "{$teacherName} ({$perms['role']} · {$teacherDept})",
                'category' => $category,
                'message' => $message,
                'created_at' => date('c'),
            ]);
            $cData['notes'] = array_slice($notes, 0, 200);
            return $cData;
        }, ['notes' => [], 'requests' => []]);
        return ['success' => "Remark posted for {$regNo}.", 'error' => ''];
    }

    return ['success' => '', 'error' => 'Unknown action requested.'];
}
