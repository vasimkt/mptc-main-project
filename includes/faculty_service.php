<?php
/**
 * Faculty Portal request handlers, RBAC enforcement, and academic query helpers.
 * Serves HOD, Sub HOD, Class Tutor, and Teacher operations cleanly.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/academics.php';
require_once __DIR__ . '/timetable_service.php';

/**
 * Check whether the logged-in faculty member may manage (edit / delete /
 * enable-disable) another faculty account. Targets with equal or higher
 * priority are protected, mirroring the password-reset authority rules.
 */
function canManageTargetFaculty(array $actor, array $perms, array $target, ?array $academics = null): array
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $actorId = strtoupper(trim((string) ($actor['staff_id'] ?? '')));
    $targetId = strtoupper(trim((string) ($target['staff_id'] ?? '')));
    $targetPerms = getFacultyRolePermissions($target, $academics);
    $actorPriority = (int) ($perms['priority'] ?? 1);
    $targetPriority = (int) ($targetPerms['priority'] ?? 1);

    if (!empty($perms['full_college_access'])) {
        return ['allowed' => true, 'reason' => '', 'self' => $actorId !== '' && $actorId === $targetId, 'target_priority' => $targetPriority];
    }
    if ($actorId !== '' && strcasecmp($actorId, $targetId) === 0) {
        return ['allowed' => true, 'reason' => '', 'self' => true, 'target_priority' => $targetPriority];
    }
    if ($targetPriority >= $actorPriority) {
        return [
            'allowed' => false,
            'reason' => "Priority Block: {$perms['role']} (Priority {$actorPriority}) cannot manage {$targetPerms['role']} (Priority {$targetPriority}) - the target must have strictly lower priority.",
            'self' => false,
            'target_priority' => $targetPriority,
        ];
    }
    return ['allowed' => true, 'reason' => '', 'self' => false, 'target_priority' => $targetPriority];
}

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

    $semOrder = [2, 4, 6, 1, 3, 5];

    if ($perms['full_college_access']) {
        foreach ($depts as $dCode => $dName) {
            foreach ($semOrder as $s) {
                $cId = makeClassId($dCode, $s);
                $classes[$cId] = [
                    'class_id' => $cId,
                    'department' => $dCode,
                    'dept_name' => $dName,
                    'semester' => $s,
                    'label' => "{$dCode} · " . formatSemesterOptionLabel($s, true),
                ];
            }
        }
        return array_values($classes);
    }

    if ($perms['full_dept_access']) {
        $dCode = $perms['dept_scope'];
        $dName = $depts[$dCode] ?? $dCode;
        foreach ($semOrder as $s) {
            $cId = makeClassId($dCode, $s);
            $classes[$cId] = [
                'class_id' => $cId,
                'department' => $dCode,
                'dept_name' => $dName,
                'semester' => $s,
                'label' => "{$dCode} · " . formatSemesterOptionLabel($s, true),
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
            'label' => "{$dCode} · " . formatSemesterOptionLabel($s, true),
        ];
    }

    foreach (getLabsForStaff((string) ($teacher['staff_id'] ?? ''), $academics) as $lab) {
        $dCode = normalizeDeptCode((string) ($lab['department'] ?? ''));
        $s = (int) ($lab['semester'] ?? 0);
        if ($dCode !== '' && $s >= 1 && $s <= 6) {
            $cId = makeClassId($dCode, $s);
            if (!isset($classes[$cId])) {
                $classes[$cId] = [
                    'class_id' => $cId,
                    'department' => $dCode,
                    'dept_name' => $depts[$dCode] ?? $dCode,
                    'semester' => $s,
                    'label' => "{$dCode} · " . formatSemesterOptionLabel($s, true),
                ];
            }
        }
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
                    'label' => "{$dCode} · " . formatSemesterOptionLabel($s, true),
                ];
            }
        }
    }
    $list = array_values($classes);
    usort($list, static function (array $a, array $b): int {
        $sa = (int) ($a['semester'] ?? 6);
        $sb = (int) ($b['semester'] ?? 6);
        return [isOngoingSemester($sa) ? 0 : 1, $sa, (string) ($a['department'] ?? '')]
            <=> [isOngoingSemester($sb) ? 0 : 1, $sb, (string) ($b['department'] ?? '')];
    });
    return $list;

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
        $period = max(1, min(count(getPeriodSlots()) ?: 6, (int) ($_POST['period'] ?? 1)));

        $authority = resolveAttendanceAuthority($teacher, $dept, $sem, $subCode, $batch, $academics);
        if (!$perms['can_mark_attendance'] || $subCode === '' || empty($authority['allowed'])) {
            recordSecurityEvent('ATTENDANCE_UNAUTHORIZED', $staffId, "Blocked attendance marking for {$dept} S{$sem} ({$batch}) {$subCode}: " . ($authority['reason'] ?? 'Unauthorized'));
            return ['success' => '', 'error' => ($authority['reason'] ?: 'Only teachers assigned to this class/batch, Class Tutor, or Department HOD can mark attendance.')];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)
            || !checkdate((int) substr($attDate, 5, 2), (int) substr($attDate, 8, 2), (int) substr($attDate, 0, 4))) {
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

        $dbAttBatch = [];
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
            &$presentCount,
            &$dbAttBatch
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
                $dbAttBatch[$rNo] = $existing;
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

        if (!empty($dbAttBatch)) {
            dbRunSync(static function (PDO $pdo) use ($dbAttBatch, $attDate, $staffId): void {
                $ownTx = !$pdo->inTransaction();
                if ($ownTx) {
                    $pdo->beginTransaction();
                }
                try {
                    foreach ($dbAttBatch as $rNo => $periodsMap) {
                        dbSyncAttendanceDay($pdo, (string) $rNo, $attDate, $periodsMap, $staffId);
                    }
                    if ($ownTx && $pdo->inTransaction()) {
                        $pdo->commit();
                    }
                } catch (Throwable $e) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                }
            });
        }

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
        $dbMarksBatch = [];
        storeUpdate('academics', static function (array $acad) use ($rows, $allowedMap, $subCode, $staffId, &$savedCount, &$dbMarksBatch): array {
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

                // Merge with the existing row: the marks form does not submit
                // series1/series2/remarks, so those must never be wiped.
                $existing = $acad['internals'][$rKey][$subCode] ?? [];
                $rowData = is_array($existing) ? $existing : [];
                $rowData['test'] = $test;
                $rowData['assignment'] = $assign;
                $rowData['schematic'] = $schematic;
                $rowData['internal'] = $internal;
                $rowData['attendance_mode'] = $attMode;
                $rowData['attendance_pct'] = $attPct;
                $rowData['updated_by'] = $staffId;
                $rowData['updated_at'] = date('c');
                if (isset($vals['series1'])) {
                    $rowData['series1'] = $s1;
                }
                if (isset($vals['series2'])) {
                    $rowData['series2'] = $s2;
                }
                if (isset($vals['remarks'])) {
                    $rowData['remarks'] = trim((string) $vals['remarks']);
                }
                $acad['internals'][$rKey][$subCode] = $rowData;
                $dbMarksBatch[$rKey] = $rowData;
                $savedCount++;
            }
            return $acad;
        });

        if (!empty($dbMarksBatch)) {
            dbRunSync(static function (PDO $pdo) use ($dbMarksBatch, $subCode, $staffId): void {
                $ownTx = !$pdo->inTransaction();
                if ($ownTx) {
                    $pdo->beginTransaction();
                }
                try {
                    foreach ($dbMarksBatch as $rKey => $m) {
                        dbSyncInternalMarks(
                            $pdo,
                            (string) $rKey,
                            $subCode,
                            (float) $m['series1'],
                            (float) $m['series2'],
                            (float) $m['assignment'],
                            $staffId,
                            (float) $m['schematic'],
                            (float) $m['internal'],
                            (string) $m['attendance_mode'],
                            (float) $m['attendance_pct'],
                            (string) $m['remarks']
                        );
                    }
                    if ($ownTx && $pdo->inTransaction()) {
                        $pdo->commit();
                    }
                } catch (Throwable $e) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                }
            });
        }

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

        $savedPlan = [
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
        ];
        storeUpdate('lesson_plans', static function (array $lp) use ($savedPlan): array {
            $plans = $lp['plans'] ?? [];
            array_unshift($plans, $savedPlan);
            $lp['plans'] = array_slice($plans, 0, 500);
            return $lp;
        }, ['plans' => []]);
        dbRunSync(static function (PDO $pdo) use ($savedPlan): void {
            dbSyncLessonPlan($pdo, $savedPlan);
        });

        recordSecurityEvent('LESSON_PLAN_CREATED', $staffId, "Created lesson plan {$subCode} ({$unitNo}: {$topic}).");
        return ['success' => "Lesson plan added for {$subCode} — {$unitNo}.", 'error' => ''];
    }

    if ($action === 'update_lesson_status') {
        $tab = 'lessons';
        $planId = trim((string) ($_POST['plan_id'] ?? ''));
        $newStatus = in_array($_POST['new_status'] ?? '', ['Planned', 'In Progress', 'Completed'], true) ? $_POST['new_status'] : 'Planned';
        $updatedPlan = null;
        storeUpdate('lesson_plans', static function (array $lp) use ($planId, $newStatus, $staffId, $perms, &$updatedPlan): array {
            $lp['plans'] = $lp['plans'] ?? [];
            foreach ($lp['plans'] as &$p) {
                if (($p['id'] ?? '') === $planId) {
                    $isOwner = strcasecmp((string) ($p['staff_id'] ?? ''), $staffId) === 0;
                    $inDeptScope = normalizeDeptCode((string) ($p['department'] ?? '')) === (string) ($perms['dept_scope'] ?? '');
                    $canManage = $isOwner || $perms['full_college_access'] || ($perms['full_dept_access'] && $inDeptScope);
                    if ($canManage) {
                        $p['status'] = $newStatus;
                        $p['completed_date'] = $newStatus === 'Completed' ? date('Y-m-d') : '';
                        $p['updated_at'] = date('c');
                        $updatedPlan = $p;
                    }
                    break;
                }
            }
            unset($p);
            return $lp;
        }, ['plans' => []]);
        if ($updatedPlan) {
            dbRunSync(static function (PDO $pdo) use ($updatedPlan): void {
                dbSyncLessonPlan($pdo, $updatedPlan);
            });
            return ['success' => 'Lesson plan status updated.', 'error' => ''];
        }
        return ['success' => '', 'error' => 'Lesson plan not found or outside your department scope.'];
    }

    if ($action === 'delete_lesson_plan') {
        $tab = 'lessons';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can delete lesson plans. Teachers can add or update status.'];
        }
        $planId = trim((string) ($_POST['plan_id'] ?? ''));
        $removedPlan = null;
        storeUpdate('lesson_plans', static function (array $lp) use ($planId, $perms, &$removedPlan): array {
            $kept = [];
            foreach ($lp['plans'] ?? [] as $p) {
                if (($p['id'] ?? '') === $planId) {
                    $pDept = normalizeDeptCode((string) ($p['department'] ?? ''));
                    if ($perms['full_college_access'] || $pDept === (string) ($perms['dept_scope'] ?? '')) {
                        $removedPlan = $p;
                        continue;
                    }
                }
                $kept[] = $p;
            }
            $lp['plans'] = $kept;
            return $lp;
        }, ['plans' => []]);
        if ($removedPlan !== null) {
            dbRunSync(static function (PDO $pdo) use ($removedPlan): void {
                dbDeleteLessonPlan($pdo, $removedPlan);
            });
            return ['success' => 'Lesson plan removed.', 'error' => ''];
        }
        return ['success' => '', 'error' => 'Lesson plan not found or outside your department scope.'];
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
            return ['success' => '', 'error' => 'HOD / Sub HOD can only assign subjects within their own department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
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

        $savedMat = [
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
            'uploader_remark' => "Uploaded by {$teacherName} ({$perms['role']} · {$staffId})",
            'created_at' => date('c'),
        ];
        storeUpdate('materials', static function (array $mat) use ($savedMat): array {
            $items = $mat['items'] ?? [];
            array_unshift($items, $savedMat);
            $mat['items'] = array_slice($items, 0, 500);
            return $mat;
        }, ['drive_links' => getDriveHubLinks(), 'items' => []]);
        dbRunSync(static function (PDO $pdo) use ($savedMat): void {
            dbSyncStudyMaterial($pdo, $savedMat);
        });

        recordSecurityEvent('MATERIAL_UPLOADED', $staffId, "Uploaded {$type}: {$title} ({$dept} S{$sem}).");
        return ['success' => "Published {$type}: {$title}.", 'error' => ''];
    }

    if ($action === 'delete_material') {
        $tab = 'materials';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can delete study materials. Teachers can add or update.'];
        }
        $matId = trim((string) ($_POST['material_id'] ?? ''));
        $removedMat = null;
        storeUpdate('materials', static function (array $mat) use ($matId, &$removedMat): array {
            $mat['items'] = array_values(array_filter(
                $mat['items'] ?? [],
                static function (array $item) use ($matId, &$removedMat): bool {
                    if (($item['id'] ?? '') === $matId) {
                        $removedMat = $item;
                        return false;
                    }
                    return true;
                }
            ));
            return $mat;
        });
        if ($removedMat) {
            dbRunSync(static function (PDO $pdo) use ($removedMat): void {
                dbDeleteStudyMaterialRow($pdo, (string) ($removedMat['title'] ?? ''), (string) ($removedMat['url'] ?? ''));
            });
        }
        return ['success' => 'Study material removed.', 'error' => ''];
    }

    // Teacher Self-Attendance intentionally disabled (student attendance only by owning teacher / class tutor / HOD)

    // ---- HOD & SUB HOD STRUCTURE MANAGEMENT ----
    if ($action === 'create_department') {
        $tab = 'structure';
        if (!$perms['can_manage_departments']) {
            return ['success' => '', 'error' => 'Only HOD can create departments.'];
        }
        $code = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($_POST['dept_code'] ?? '')));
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
        dbRunSync(static function (PDO $pdo) use ($code, $name, $short): void {
            dbSyncDepartment($pdo, ['code' => $code, 'name' => $name, 'short_name' => $short !== '' ? $short : $name, 'active' => true]);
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
            return ['success' => '', 'error' => 'HOD / Sub HOD can only add subjects within their own department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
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
        dbRunSync(static function (PDO $pdo) use ($dept, $code, $name, $sem, $type, $credits): void {
            dbSyncSubject($pdo, $dept, ['code' => $code, 'name' => $name, 'semester' => $sem, 'type' => $type, 'credits' => $credits]);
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
            return ['success' => '', 'error' => 'HOD / Sub HOD can only assign subjects within their own department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
        $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $batch = strtoupper(trim((string) ($_POST['batch'] ?? 'ALL'))) ?: 'ALL';

        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Sub HOD can only assign subjects within their own department.'];
        }
        if ($targetStaffId === '' || $subCode === '') {
            return ['success' => '', 'error' => 'Select a teacher and subject to assign.'];
        }

        $targetTeacherRec = null;
        foreach ($users['teachers'] ?? [] as $tRec) {
            if (strcasecmp((string) ($tRec['staff_id'] ?? ''), $targetStaffId) === 0) {
                $targetTeacherRec = $tRec;
                break;
            }
        }
        if ($targetTeacherRec === null) {
            return ['success' => '', 'error' => "Faculty {$targetStaffId} not found."];
        }
        $targetDept = normalizeDeptCode((string) ($targetTeacherRec['department'] ?? ''));
        if (!$perms['full_college_access'] && $targetDept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => "Faculty {$targetStaffId} belongs to {$targetDept}, outside your department ({$perms['dept_scope']})."];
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

        dbRunSync(static function (PDO $pdo) use ($targetStaffId, $dept, $sem, $subCode, $batch): void {
            dbSyncTeacherSubjectAssignment($pdo, [
                'staff_id' => $targetStaffId,
                'department' => $dept,
                'semester' => $sem,
                'subject_code' => $subCode,
                'batch' => $batch,
            ]);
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
            dbRunSync(static function (PDO $pdo) use ($removedTarget): void {
                dbDeleteTeacherSubjectAssignment($pdo, $removedTarget);
            });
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
                    $u['teachers'] = $u['teachers'] ?? [];
                    foreach ($u['teachers'] as &$t) {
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
            return ['success' => '', 'error' => 'HOD / Sub HOD can only manage batches in their own department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
        $batchCode = preg_replace('/[^A-Z0-9_-]/', '', strtoupper((string) ($_POST['batch_code'] ?? '')));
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
        dbRunSync(static function (PDO $pdo) use ($dept, $sem, $batchCode, $batchName, $labCode): void {
            dbSyncBatch($pdo, [
                'department' => $dept,
                'semester' => $sem,
                'code' => $batchCode,
                'name' => $batchName !== '' ? $batchName : "Batch {$batchCode}",
                'lab_code' => $labCode,
                'active' => true,
            ]);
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
            $u['students'] = $u['students'] ?? [];
            foreach ($u['students'] as &$s) {
                if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) === 0) {
                    $s['batch'] = $batchCode;
                }
            }
            return $u;
        });
        dbRunSync(static function (PDO $pdo) use ($regNo, $sDept, $sSem, $batchCode): void {
            dbSyncStudentBatch($pdo, $regNo, $sDept, $sSem ?: 2, $batchCode);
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
            return ['success' => '', 'error' => 'HOD / Sub HOD can only manage labs in their own department (' . $perms['dept_scope'] . ').'];
        }
        $editLabId = trim((string) ($_POST['edit_lab_id'] ?? ''));
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
        $code = strtoupper(trim((string) ($_POST['lab_code'] ?? '')));
        $name = trim((string) ($_POST['lab_name'] ?? ''));
        $room = trim((string) ($_POST['room_no'] ?? ''));
        $cap = max(5, min(120, (int) ($_POST['capacity'] ?? 30)));
        $incharge = strtoupper(trim((string) ($_POST['incharge_staff_id'] ?? '')));
        $rawAssist = $_POST['assistant_staff_ids'] ?? [];
        if (is_string($rawAssist)) {
            $rawAssist = explode(',', $rawAssist);
        }
        $assistantIds = array_values(array_unique(array_filter(
            array_map(static fn($x) => strtoupper(trim((string) $x)), (array) $rawAssist),
            static fn($x) => $x !== '' && $x !== $incharge
        )));
        $batchCodes = strtoupper(trim((string) ($_POST['batch_codes'] ?? 'B1,B2,B3'))) ?: 'B1,B2,B3';
        if ($code === '' || strlen($name) < 2) {
            return ['success' => '', 'error' => 'Please enter a Lab Code and Lab Name.'];
        }

        $errMsg = '';
        $oldLab = null;
        storeUpdate('academics', static function (array $acad) use ($dept, $sem, $code, $name, $room, $cap, $incharge, $assistantIds, $batchCodes, $editLabId, $perms, &$errMsg, &$oldLab): array {
            $labs = $acad['labs'] ?? [];
            $id = $editLabId !== '' ? $editLabId : ('lab-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $dept . '-' . $code)));
            foreach ($labs as $existing) {
                if (($existing['id'] ?? '') === $id) {
                    $oldLab = $existing;
                    $existingDept = normalizeDeptCode((string) ($existing['department'] ?? ''));
                    if (!$perms['full_college_access'] && $existingDept !== $perms['dept_scope']) {
                        $errMsg = "Permission denied: this lab belongs to department {$existingDept}.";
                        return $acad;
                    }
                }
            }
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
                'assistant_staff_ids' => $assistantIds,
                'batch_codes' => $batchCodes,
                'active' => true,
            ];
            $acad['labs'] = $labs;
            return $acad;
        });
        if ($errMsg !== '') {
            return ['success' => '', 'error' => $errMsg];
        }
        dbRunSync(static function (PDO $pdo) use ($dept, $sem, $code, $name, $room, $cap, $incharge, $oldLab): void {
            if (is_array($oldLab)
                && (strcasecmp((string) ($oldLab['code'] ?? ''), $code) !== 0
                    || normalizeDeptCode((string) ($oldLab['department'] ?? '')) !== $dept)) {
                dbDeleteLabByCode($pdo, (string) ($oldLab['department'] ?? ''), (string) ($oldLab['code'] ?? ''));
            }
            dbSyncLab($pdo, [
                'code' => $code,
                'name' => $name,
                'department' => $dept,
                'semester' => $sem,
                'room_no' => $room,
                'capacity' => $cap,
                'incharge_staff_id' => $incharge,
                'active' => true,
            ]);
        });
        recordSecurityEvent('LAB_SAVED', $staffId, "Saved lab {$code} ({$name}) in {$dept} (Incharge: {$incharge}).");
        return ['success' => "Lab {$code} — {$name} saved.", 'error' => ''];
    }

    if ($action === 'assign_class_tutor') {
        $tab = 'structure';
        if (!$perms['can_assign_class_tutors']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can assign Class Tutors.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'HOD / Sub HOD can only assign Class Tutors in their own department (' . $perms['dept_scope'] . ').'];
        }
        $sem = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
        $tutorStaffId = strtoupper(trim((string) ($_POST['tutor_staff_id'] ?? '')));
        if ($tutorStaffId === '') {
            return ['success' => '', 'error' => 'Select a faculty member as Class Tutor.'];
        }
        $targetTeacherFound = null;
        foreach ($users['teachers'] ?? [] as $cand) {
            if (strcasecmp((string) ($cand['staff_id'] ?? ''), $tutorStaffId) === 0) {
                $targetTeacherFound = $cand;
                break;
            }
        }
        if (!$targetTeacherFound) {
            return ['success' => '', 'error' => "Selected faculty member {$tutorStaffId} not found."];
        }
        if (!$perms['full_college_access'] && normalizeDeptCode((string) ($targetTeacherFound['department'] ?? '')) !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Class Tutor must belong to your own department (' . $perms['dept_scope'] . ').'];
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

        $syncedTch = null;
        storeUpdate('users', static function (array $u) use ($tutorStaffId, $sem, &$syncedTch): array {
            $u['teachers'] = $u['teachers'] ?? [];
            foreach ($u['teachers'] as &$t) {
                if (strcasecmp((string) ($t['staff_id'] ?? ''), $tutorStaffId) === 0) {
                    $t['assigned_class'] = 'Semester ' . $sem;
                    $curRole = normalizeFacultyRole((string) ($t['role'] ?? 'Teacher'));
                    if ($curRole === 'Teacher' || $curRole === 'Lab Assistant') {
                        $t['role'] = 'Class Tutor';
                        if (empty($t['designation']) || $t['designation'] === 'Teacher') {
                            $t['designation'] = 'Class Tutor';
                        }
                    }
                    $syncedTch = $t;
                }
            }
            return $u;
        });
        if ($syncedTch) {
            dbRunSync(static function (PDO $pdo) use ($syncedTch, $dept, $sem, $tutorStaffId): void {
                dbSyncTeacher($pdo, $syncedTch);
                dbSyncClassTutor($pdo, $dept, $sem, $tutorStaffId);
            });
        } else {
            dbRunSync(static function (PDO $pdo) use ($dept, $sem, $tutorStaffId): void {
                dbSyncClassTutor($pdo, $dept, $sem, $tutorStaffId);
            });
        }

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
            return ['success' => '', 'error' => 'HOD / Sub HOD can only manage faculty within their own department (' . $perms['dept_scope'] . ').'];
        }
        $role = normalizeFacultyRole((string) ($_POST['role'] ?? 'Teacher'));
        $designation = trim((string) ($_POST['designation'] ?? '')) ?: $role;
        $assignedClass = trim((string) ($_POST['assigned_class'] ?? ''));
        $mobile = trim((string) ($_POST['mobile'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $activePosted = isset($_POST['active']) ? ($_POST['active'] === '1') : null;

        if ($newStaffId === '' || strlen($fullName) < 2) {
            return ['success' => '', 'error' => 'Staff ID and Full Name are required.'];
        }
        if ($origStaffId === '' && strlen($password) < 8) {
            return ['success' => '', 'error' => 'New faculty password must be at least 8 characters.'];
        }
        if ($origStaffId !== '' && strcasecmp($newStaffId, $origStaffId) !== 0) {
            return ['success' => '', 'error' => 'Staff ID cannot be changed after the account is created (it is a permanent login ID).'];
        }

        // Privilege protection: never edit/disable an equal or higher faculty role.
        $guardTarget = null;
        foreach ($users['teachers'] ?? [] as $tRec) {
            if (strcasecmp((string) ($tRec['staff_id'] ?? ''), $origStaffId) === 0) {
                $guardTarget = $tRec;
                break;
            }
        }
        if ($guardTarget !== null) {
            $guard = canManageTargetFaculty($teacher, $perms, $guardTarget, $academics);
            if (!$guard['allowed']) {
                return ['success' => '', 'error' => $guard['reason']];
            }
            if (!empty($guard['self']) && normalizeFacultyRole($role) !== normalizeFacultyRole((string) ($guardTarget['role'] ?? 'Teacher'))) {
                return ['success' => '', 'error' => 'You cannot change your own role. Ask a higher authority.'];
            }
        } else {
            $newPerms = getFacultyRolePermissions(['role' => $role, 'department' => $dept], $academics);
            if (!$perms['full_college_access'] && (int) ($newPerms['priority'] ?? 1) >= (int) $perms['priority']) {
                return ['success' => '', 'error' => 'Priority Block: you cannot create a faculty account with equal or higher priority than your own.'];
            }
        }

        $errMsg = '';
        $savedTeacherRec = null;
        storeUpdate('users', static function (array $u) use ($origStaffId, $newStaffId, $fullName, $dept, $role, $designation, $assignedClass, $mobile, $password, $activePosted, $perms, &$errMsg, &$savedTeacherRec): array {
            $list = $u['teachers'] ?? [];
            if ($origStaffId !== '') {
                $found = false;
                foreach ($list as &$t) {
                    if (strcasecmp((string) ($t['staff_id'] ?? ''), $origStaffId) === 0) {
                        $existingDept = normalizeDeptCode((string) ($t['department'] ?? ''));
                        if (!$perms['full_college_access'] && $existingDept !== $perms['dept_scope']) {
                            $errMsg = 'Permission denied: cannot modify faculty from another department (' . $existingDept . ').';
                            return $u;
                        }
                        $t['staff_id'] = $newStaffId;
                        $t['full_name'] = $fullName;
                        $t['name'] = $fullName;
                        $t['department'] = $dept;
                        $t['role'] = $role;
                        $t['designation'] = $designation;
                        $t['assigned_class'] = $assignedClass;
                        $t['mobile'] = $mobile;
                        if ($activePosted !== null) {
                            $t['active'] = $activePosted;
                        }
                        if (strlen($password) >= 8) {
                            $t['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                        }
                        $savedTeacherRec = $t;
                        $found = true;
                        break;
                    }
                }
                if (!$found && $errMsg === '') {
                    $errMsg = 'Faculty record not found.';
                }
            } else {
                foreach ($list as $t) {
                    if (strcasecmp((string) ($t['staff_id'] ?? ''), $newStaffId) === 0) {
                        $errMsg = "Staff ID {$newStaffId} already exists.";
                        return $u;
                    }
                }
                $newRec = [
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
                    'active' => $activePosted ?? true,
                    'created_at' => date('c'),
                ];
                $list[] = $newRec;
                $savedTeacherRec = $newRec;
            }
            $u['teachers'] = $list;
            return $u;
        });

        if ($errMsg !== '') {
            return ['success' => '', 'error' => $errMsg];
        }
        if ($role === 'Class Tutor' && ($semNum = parseSemesterNumber($assignedClass)) >= 1) {
            storeUpdate('academics', static function (array $acad) use ($newStaffId, $dept, $semNum): array {
                $cId = makeClassId($dept, $semNum);
                $acad['classes'][$cId] = [
                    'id' => $cId,
                    'department' => $dept,
                    'semester' => $semNum,
                    'semester_label' => 'Semester ' . $semNum,
                    'year_label' => formatSemesterAndYear($semNum),
                    'tutor_staff_id' => $newStaffId,
                    'academic_year' => '2026-2027',
                ];
                return $acad;
            });
        }
        if ($savedTeacherRec) {
            dbRunSync(static function (PDO $pdo) use ($savedTeacherRec): void {
                dbSyncTeacher($pdo, $savedTeacherRec);
            });
        }
        recordSecurityEvent('FACULTY_SAVED', $staffId, "Saved faculty {$newStaffId} ({$fullName}, {$role}, {$dept}).");
        return ['success' => "Saved faculty {$fullName} ({$newStaffId}) as {$role}.", 'error' => ''];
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
        $targetRec = null;
        foreach ($users['teachers'] ?? [] as $tRec) {
            if (strcasecmp((string) ($tRec['staff_id'] ?? ''), $targetId) === 0) {
                $targetRec = $tRec;
                break;
            }
        }
        if ($targetRec === null) {
            return ['success' => '', 'error' => "Faculty {$targetId} not found."];
        }
        $guard = canManageTargetFaculty($teacher, $perms, $targetRec, $academics);
        if (!$guard['allowed']) {
            return ['success' => '', 'error' => $guard['reason']];
        }
        $deletedTchId = '';
        storeUpdate('users', static function (array $u) use ($targetId, $perms, &$deletedTchId): array {
            $u['teachers'] = array_values(array_filter(
                $u['teachers'] ?? [],
                static function (array $t) use ($targetId, $perms, &$deletedTchId): bool {
                    if (strcasecmp((string) ($t['staff_id'] ?? ''), $targetId) !== 0) {
                        return true;
                    }
                    if (!$perms['full_college_access'] && normalizeDeptCode((string) ($t['department'] ?? '')) !== $perms['dept_scope']) {
                        return true;
                    }
                    $deletedTchId = (string) ($t['staff_id'] ?? $targetId);
                    return false;
                }
            ));
            return $u;
        });
        if ($deletedTchId !== '') {
            dbRunSync(static function (PDO $pdo) use ($deletedTchId): void {
                dbDeleteTeacherByStaffId($pdo, $deletedTchId);
            });
            recordSecurityEvent('FACULTY_DELETED', $staffId, "Deleted faculty {$targetId}.");
            return ['success' => "Removed faculty {$targetId}.", 'error' => ''];
        }
        return ['success' => '', 'error' => "Faculty {$targetId} could not be removed (not found or outside your scope)."];
    }

    if ($action === 'save_student') {
        $tab = 'structure';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can add or edit students.'];
        }
        $origReg = strtoupper(trim((string) ($_POST['orig_reg_no'] ?? '')));
        $regNo = strtoupper(trim((string) ($_POST['reg_no'] ?? $origReg)));
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($origReg !== '' && strcasecmp($regNo, $origReg) !== 0) {
            return ['success' => '', 'error' => 'Register Number cannot be changed after the student account is created (it is a permanent login ID).'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'HOD / Sub HOD can only manage students within their own department (' . $perms['dept_scope'] . ').'];
        }
        $semNum = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
        $batch = strtoupper(trim((string) ($_POST['batch'] ?? 'B1'))) ?: 'B1';
        $rollNo = (int) ($_POST['roll_no'] ?? 0);
        $password = (string) ($_POST['password'] ?? '');
        $activePosted = isset($_POST['active']) ? ($_POST['active'] === '1') : null;
        if ($regNo === '' || strlen($name) < 2) {
            return ['success' => '', 'error' => 'Register Number (PRN) and Student Name are required.'];
        }
        if ($origReg === '' && strlen($password) < 8) {
            return ['success' => '', 'error' => 'New student password must be at least 8 characters.'];
        }

        $errMsg = '';
        $savedStu = null;
        storeUpdate('users', static function (array $u) use ($origReg, $regNo, $name, $dept, $semNum, $batch, $rollNo, $password, $activePosted, $perms, &$errMsg, &$savedStu): array {
            $list = $u['students'] ?? [];
            if ($origReg !== '') {
                $found = false;
                foreach ($list as &$s) {
                    if (strcasecmp((string) ($s['reg_no'] ?? ''), $origReg) === 0) {
                        $existingDept = normalizeDeptCode((string) ($s['department'] ?? ''));
                        if (!$perms['full_college_access'] && $existingDept !== $perms['dept_scope']) {
                            $errMsg = 'Permission denied: cannot modify student from another department (' . $existingDept . ').';
                            return $u;
                        }
                        $s['reg_no'] = $regNo;
                        $s['name'] = $name;
                        $s['department'] = $dept;
                        $s['semester'] = 'Semester ' . $semNum;
                        $s['batch'] = $batch;
                        if ($rollNo > 0) {
                            $s['roll_no'] = $rollNo;
                        }
                        if ($activePosted !== null) {
                            $s['active'] = $activePosted;
                        }
                        if (strlen($password) >= 8) {
                            $s['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                        }
                        $savedStu = $s;
                        $found = true;
                        break;
                    }
                }
                if (!$found && $errMsg === '') {
                    $errMsg = 'Student record not found.';
                }
            } else {
                foreach ($list as $s) {
                    if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) === 0) {
                        $errMsg = "Student {$regNo} already exists.";
                        return $u;
                    }
                }
                $newStu = [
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
                    'active' => $activePosted ?? true,
                    'created_at' => date('c'),
                ];
                $list[] = $newStu;
                $savedStu = $newStu;
            }
            $u['students'] = $list;
            return $u;
        });

        if ($errMsg !== '') {
            return ['success' => '', 'error' => $errMsg];
        }
        if ($savedStu) {
            dbRunSync(static function (PDO $pdo) use ($savedStu): void {
                dbSyncStudent($pdo, $savedStu);
            });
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
        $deletedStuReg = '';
        storeUpdate('users', static function (array $u) use ($regNo, $perms, &$deletedStuReg): array {
            $u['students'] = array_values(array_filter(
                $u['students'] ?? [],
                static function (array $s) use ($regNo, $perms, &$deletedStuReg): bool {
                    if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) !== 0) {
                        return true;
                    }
                    if (!$perms['full_college_access'] && normalizeDeptCode((string) ($s['department'] ?? '')) !== $perms['dept_scope']) {
                        return true;
                    }
                    $deletedStuReg = (string) ($s['reg_no'] ?? $regNo);
                    return false;
                }
            ));
            return $u;
        });
        if ($deletedStuReg !== '') {
            dbRunSync(static function (PDO $pdo) use ($deletedStuReg): void {
                dbDeleteStudentByRegNo($pdo, $deletedStuReg);
            });
        }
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
            return ['success' => '', 'error' => 'HOD / Sub HOD can only delete subjects in their own department (' . $perms['dept_scope'] . ').'];
        }
        $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
        $sem = (int) ($_POST['semester'] ?? 0);
        storeUpdate('academics', static function (array $acad) use ($dept, $subCode, $sem): array {
            $acad['subjects'][$dept] = array_values(array_filter(
                $acad['subjects'][$dept] ?? [],
                static fn(array $s): bool => !(strcasecmp((string) ($s['code'] ?? ''), $subCode) === 0 && ($sem <= 0 || (int) ($s['semester'] ?? 0) === $sem))
            ));
            return $acad;
        });
        dbRunSync(static function (PDO $pdo) use ($dept, $subCode, $sem): void {
            dbDeleteSubject($pdo, $dept, $subCode, $sem);
        });
        return ['success' => "Deleted subject {$subCode} from {$dept}.", 'error' => ''];
    }

    if ($action === 'delete_lab') {
        $tab = 'structure';
        if (!$perms['can_manage_labs']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can delete labs.'];
        }
        $labId = trim((string) ($_POST['lab_id'] ?? ''));
        $removedLab = null;
        storeUpdate('academics', static function (array $acad) use ($labId, $perms, &$removedLab): array {
            $acad['labs'] = array_values(array_filter(
                $acad['labs'] ?? [],
                static function (array $l) use ($labId, $perms, &$removedLab): bool {
                    if (($l['id'] ?? '') !== $labId) {
                        return true;
                    }
                    if (!$perms['full_college_access'] && normalizeDeptCode((string) ($l['department'] ?? '')) !== $perms['dept_scope']) {
                        return true;
                    }
                    $removedLab = $l;
                    return false;
                }
            ));
            return $acad;
        });
        if ($removedLab) {
            dbRunSync(static function (PDO $pdo) use ($removedLab): void {
                dbDeleteLabByCode($pdo, (string) ($removedLab['department'] ?? 'CT'), (string) ($removedLab['code'] ?? ''));
            });
        }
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
        $savedNote = null;
        storeUpdate('communications', static function (array $cData) use ($regNo, $staffId, $teacherName, $perms, $teacherDept, $category, $message, &$savedNote): array {
            $notes = $cData['notes'] ?? [];
            $savedNote = [
                'id' => 'note-' . bin2hex(random_bytes(4)),
                'reg_no' => $regNo,
                'sender_role' => 'teacher',
                'sender_id' => $staffId,
                'sender_name' => "{$teacherName} ({$perms['role']} · {$teacherDept})",
                'category' => $category,
                'message' => $message,
                'created_at' => date('c'),
            ];
            array_unshift($notes, $savedNote);
            $cData['notes'] = array_slice($notes, 0, 200);
            return $cData;
        }, ['notes' => [], 'requests' => []]);
        if ($savedNote) {
            dbRunSync(static function (PDO $pdo) use ($savedNote): void {
                dbSyncNotice($pdo, $savedNote);
            });
        }
        return ['success' => "Remark posted for {$regNo}.", 'error' => ''];
    }

    if ($action === 'edit_subject') {
        $tab = 'structure';
        if (!$perms['can_manage_subjects']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can edit subjects.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'HOD / Sub HOD can only edit subjects within their own department (' . $perms['dept_scope'] . ').'];
        }
        $origCode = strtoupper(trim((string) ($_POST['orig_code'] ?? '')));
        $origSem = max(1, min(6, (int) ($_POST['orig_semester'] ?? 2)));
        $newSem = max(1, min(6, (int) ($_POST['semester'] ?? $origSem)));
        $newCode = strtoupper(trim((string) ($_POST['code'] ?? $origCode)));
        $newName = trim((string) ($_POST['name'] ?? ''));
        $newType = in_array($_POST['type'] ?? '', ['Theory', 'Lab', 'Practical', 'Project', 'Seminar'], true) ? $_POST['type'] : 'Theory';
        $newCredits = max(0.5, min(10.0, (float) ($_POST['credits'] ?? 3.0)));
        if ($origCode === '' || $newCode === '' || strlen($newName) < 2) {
            return ['success' => '', 'error' => 'Valid subject code and name are required.'];
        }
        $foundSub = false;
        storeUpdate('academics', static function (array $acad) use ($dept, $origCode, $origSem, $newCode, $newSem, $newName, $newType, $newCredits, &$foundSub): array {
            $list = $acad['subjects'][$dept] ?? [];
            foreach ($list as &$sItem) {
                if (strcasecmp((string) ($sItem['code'] ?? ''), $origCode) === 0 && (int) ($sItem['semester'] ?? 0) === $origSem) {
                    $sItem['code'] = $newCode;
                    $sItem['name'] = $newName;
                    $sItem['semester'] = $newSem;
                    $sItem['type'] = $newType;
                    $sItem['credits'] = $newCredits;
                    $foundSub = true;
                    break;
                }
            }
            $acad['subjects'][$dept] = $list;
            return $acad;
        });
        if (!$foundSub) {
            return ['success' => '', 'error' => "Subject {$origCode} (S{$origSem}) not found in {$dept}."];
        }
        dbRunSync(static function (PDO $pdo) use ($dept, $origCode, $origSem, $newCode, $newSem, $newName, $newType, $newCredits): void {
            $deptId = dbResolveDepartmentId($pdo, $dept);
            $pdo->prepare('UPDATE subjects SET code = :nc, name = :nn, semester = :ns, type = :nt, credits = :ncr WHERE department_id = :did AND code = :oc AND semester = :os')
                ->execute(['nc' => $newCode, 'nn' => $newName, 'ns' => $newSem, 'nt' => $newType, 'ncr' => $newCredits, 'did' => $deptId, 'oc' => $origCode, 'os' => $origSem]);
        });
        recordSecurityEvent('SUBJECT_UPDATED', $staffId, "Updated subject {$origCode}-> {$newCode} ({$newName}) in {$dept} S{$newSem}.");
        return ['success' => "Updated {$newCode} — {$newName} ({$dept} S{$newSem}).", 'error' => ''];
    }

    if ($action === 'assign_lab_incharge') {
        $tab = 'structure';
        if (!$perms['can_manage_labs']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can assign Lab Assistants and In-charges.'];
        }
        $labId = trim((string) ($_POST['lab_id'] ?? ''));
        $inchargeId = strtoupper(trim((string) ($_POST['incharge_staff_id'] ?? '')));
        $rawAssist = $_POST['assistant_staff_ids'] ?? '';
        if (is_string($rawAssist)) {
            $rawAssist = explode(',', $rawAssist);
        }
        $assistantIds = array_values(array_unique(array_filter(
            array_map(static fn($x) => strtoupper(trim((string) $x)), (array) $rawAssist),
            static fn($x) => $x !== '' && $x !== $inchargeId
        )));
        $errMsg = '';
        $updatedName = '';
        storeUpdate('academics', static function (array $acad) use ($labId, $inchargeId, $assistantIds, $perms, &$errMsg, &$updatedName): array {
            $acad['labs'] = $acad['labs'] ?? [];
            $found = false;
            foreach ($acad['labs'] as &$l) {
                if (($l['id'] ?? '') === $labId) {
                    $lDept = normalizeDeptCode((string) ($l['department'] ?? ''));
                    if (!$perms['full_college_access'] && $lDept !== $perms['dept_scope']) {
                        $errMsg = 'Permission denied: cannot modify labs outside your department (' . $perms['dept_scope'] . ').';
                        return $acad;
                    }
                    $l['incharge_staff_id'] = $inchargeId;
                    $l['assistant_staff_ids'] = $assistantIds;
                    $updatedName = (string) ($l['name'] ?? $labId);
                    $found = true;
                    break;
                }
            }
            if (!$found && $errMsg === '') {
                $errMsg = 'Selected lab not found.';
            }
            return $acad;
        });
        if ($errMsg !== '') {
            return ['success' => '', 'error' => $errMsg];
        }
        $acadAfterLab = storeRead('academics', []);
        foreach ($acadAfterLab['labs'] ?? [] as $lbRow) {
            if (($lbRow['id'] ?? '') === $labId) {
                dbRunSync(static function (PDO $pdo) use ($lbRow): void {
                    dbSyncLab($pdo, $lbRow);
                });
                break;
            }
        }
        recordSecurityEvent('LAB_INCHARGE_ASSIGNED', $staffId, "Assigned {$inchargeId} (assistants: " . implode(',', $assistantIds) . ") to {$labId}.");
        return ['success' => "Assigned Lab In-Charge/Assistants for {$updatedName}.", 'error' => ''];
    }

    if ($action === 'toggle_faculty') {
        $tab = 'structure';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can enable/disable faculty accounts.'];
        }
        $targetId = strtoupper(trim((string) ($_POST['staff_id'] ?? '')));
        if ($targetId === '' || strcasecmp($targetId, $staffId) === 0) {
            return ['success' => '', 'error' => 'Invalid faculty selection (cannot disable your own account).'];
        }
        $targetRec = null;
        foreach ($users['teachers'] ?? [] as $tRec) {
            if (strcasecmp((string) ($tRec['staff_id'] ?? ''), $targetId) === 0) {
                $targetRec = $tRec;
                break;
            }
        }
        if ($targetRec === null) {
            return ['success' => '', 'error' => "Faculty {$targetId} not found."];
        }
        $guard = canManageTargetFaculty($teacher, $perms, $targetRec, $academics);
        if (!$guard['allowed']) {
            return ['success' => '', 'error' => $guard['reason']];
        }
        $errMsg = '';
        $synced = null;
        storeUpdate('users', static function (array $u) use ($targetId, $perms, &$errMsg, &$synced): array {
            $u['teachers'] = $u['teachers'] ?? [];
            $found = false;
            foreach ($u['teachers'] as &$t) {
                if (strcasecmp((string) ($t['staff_id'] ?? ''), $targetId) === 0) {
                    $tDept = normalizeDeptCode((string) ($t['department'] ?? ''));
                    if (!$perms['full_college_access'] && $tDept !== $perms['dept_scope']) {
                        $errMsg = 'Permission denied: cannot modify faculty from another department (' . $tDept . ').';
                        return $u;
                    }
                    $t['active'] = empty($t['active']);
                    $synced = $t;
                    $found = true;
                    break;
                }
            }
            if (!$found && $errMsg === '') {
                $errMsg = "Faculty {$targetId} not found.";
            }
            return $u;
        });
        if ($errMsg !== '') {
            return ['success' => '', 'error' => $errMsg];
        }
        if ($synced) {
            dbRunSync(static function (PDO $pdo) use ($synced): void {
                dbSyncTeacher($pdo, $synced);
            });
        }
        recordSecurityEvent('FACULTY_TOGGLED', $staffId, "Toggled active status for faculty {$targetId}.");
        return ['success' => "Updated active status for faculty {$targetId}.", 'error' => ''];
    }

    if ($action === 'toggle_student') {
        $tab = 'structure';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can enable/disable student accounts.'];
        }
        $regNo = strtoupper(trim((string) ($_POST['reg_no'] ?? '')));
        $errMsg = '';
        $synced = null;
        storeUpdate('users', static function (array $u) use ($regNo, $perms, &$errMsg, &$synced): array {
            $u['students'] = $u['students'] ?? [];
            $found = false;
            foreach ($u['students'] as &$s) {
                if (strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) === 0) {
                    $sDept = normalizeDeptCode((string) ($s['department'] ?? ''));
                    if (!$perms['full_college_access'] && $sDept !== $perms['dept_scope']) {
                        $errMsg = 'Permission denied: cannot modify students from another department (' . $sDept . ').';
                        return $u;
                    }
                    $s['active'] = empty($s['active']);
                    $synced = $s;
                    $found = true;
                    break;
                }
            }
            if (!$found && $errMsg === '') {
                $errMsg = "Student {$regNo} not found.";
            }
            return $u;
        });
        if ($errMsg !== '') {
            return ['success' => '', 'error' => $errMsg];
        }
        if ($synced) {
            dbRunSync(static function (PDO $pdo) use ($synced): void {
                dbSyncStudent($pdo, $synced);
            });
        }
        recordSecurityEvent('STUDENT_STATUS_TOGGLED', $staffId, "Toggled active status for student {$regNo}.");
        return ['success' => "Updated account status for {$regNo}.", 'error' => ''];
    }

    if ($action === 'promote_cohort') {
        $tab = 'structure';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Sub HOD can promote student cohorts.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Permission denied: cannot promote students outside your department (' . $perms['dept_scope'] . ').'];
        }
        $fromSem = max(1, min(6, (int) ($_POST['from_sem'] ?? 5)));
        $toSem = max(1, min(6, (int) ($_POST['to_sem'] ?? 6)));
        if ($toSem <= $fromSem) {
            return ['success' => '', 'error' => 'Promotion must move students to a higher semester (e.g. S2 to S4). To correct a wrong semester, edit the student individually.'];
        }
        $moved = [];
        storeUpdate('users', static function (array $u) use ($dept, $fromSem, $toSem, &$moved): array {
            $u['students'] = $u['students'] ?? [];
            foreach ($u['students'] as &$s) {
                if (normalizeDeptCode((string) ($s['department'] ?? '')) === $dept && parseSemesterNumber((string) ($s['semester'] ?? '')) === $fromSem) {
                    $s['semester'] = 'Semester ' . $toSem;
                    $moved[] = $s;
                }
            }
            return $u;
        });
        if (!empty($moved)) {
            dbRunSync(static function (PDO $pdo) use ($moved): void {
                foreach ($moved as $stuRow) {
                    dbSyncStudent($pdo, $stuRow);
                }
            });
        }
        $cnt = count($moved);
        recordSecurityEvent('COHORT_PROMOTED', $staffId, "Promoted {$cnt} students in {$dept} from S{$fromSem} to S{$toSem}.");
        return ['success' => "Promoted {$cnt} student(s) in {$dept} from Semester {$fromSem} to Semester {$toSem}.", 'error' => ''];
    }

    if ($action === 'hod_tt_save_slot') {
        $tab = 'dept_timetable';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Only HOD or Admin can schedule department timetable periods.'];
        }
        $dept = normalizeDeptCode((string) ($_POST['department'] ?? $teacherDept));
        if (!$perms['full_college_access'] && $dept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Permission denied: HOD can only schedule periods for ' . $perms['dept_scope'] . '.'];
        }
        $slotInput = [
            'academic_year' => trim((string) ($_POST['academic_year'] ?? '2026-2027')),
            'department' => $dept,
            'semester' => (int) ($_POST['semester'] ?? 2),
            'division' => trim((string) ($_POST['division'] ?? 'A')) ?: 'A',
            'day' => (int) ($_POST['day'] ?? 1),
            'period' => (int) ($_POST['period'] ?? 1),
            'subject_code' => strtoupper(trim((string) ($_POST['subject_code'] ?? ''))),
            'staff_id' => strtoupper(trim((string) ($_POST['staff_id'] ?? ''))),
            'room_code' => strtoupper(trim((string) ($_POST['room_code'] ?? ''))),
            'batch' => strtoupper(trim((string) ($_POST['batch'] ?? 'ALL'))) ?: 'ALL',
            'notes' => trim((string) ($_POST['notes'] ?? '')),
            'slot_type' => trim((string) ($_POST['slot_type'] ?? 'Lecture')),
        ];
        $res = saveMasterTimetableSlot($slotInput, $staffId, $users, $academics);
        if (empty($res['ok'])) {
            return ['success' => '', 'error' => implode(' ', $res['conflicts'] ?? ['Could not save timetable period.'])];
        }
        $semVal = (int) $slotInput['semester'];
        recordSecurityEvent('HOD_TT_SLOT_SAVED', $staffId, "Assigned {$slotInput['staff_id']} to {$dept} S{$semVal} Day {$slotInput['day']} P{$slotInput['period']} ({$slotInput['subject_code']}).");
        return ['success' => "Period P{$slotInput['period']} assigned to {$slotInput['staff_id']} for {$dept} S{$semVal}.", 'error' => ''];
    }

    if ($action === 'hod_tt_remove_slot') {
        $tab = 'dept_timetable';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Permission denied.'];
        }
        $ttKey = trim((string) ($_POST['tt_key'] ?? ''));
        $parts = explode('|', $ttKey);
        $keyDept = normalizeDeptCode((string) ($parts[1] ?? ''));
        if (!$perms['full_college_access'] && $keyDept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Permission denied: cannot modify another department timetable (' . $keyDept . ').'];
        }
        $day = (int) ($_POST['day'] ?? 1);
        $period = (int) ($_POST['period'] ?? 1);
        $batch = trim((string) ($_POST['batch'] ?? ''));
        removeMasterTimetableSlot($ttKey, $day, $period, $batch);
        recordSecurityEvent('HOD_TT_SLOT_REMOVED', $staffId, "Removed slot {$ttKey} D{$day} P{$period}.");
        return ['success' => 'Timetable period removed.', 'error' => ''];
    }

    if ($action === 'hod_tt_publish_class') {
        $tab = 'dept_timetable';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Permission denied.'];
        }
        $ttKey = trim((string) ($_POST['tt_key'] ?? ''));
        $parts = explode('|', $ttKey);
        $keyDept = normalizeDeptCode((string) ($parts[1] ?? ''));
        if (!$perms['full_college_access'] && $keyDept !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Permission denied: cannot publish another department timetable (' . $keyDept . ').'];
        }
        $pubState = ($_POST['publish_state'] ?? '1') === '1';
        setMasterTimetablePublishStatus($ttKey, $pubState, $staffId);
        return ['success' => $pubState ? 'Class timetable published live to students & teachers.' : 'Class timetable reverted to draft.', 'error' => ''];
    }

    if ($action === 'hod_tt_publish_teacher') {
        $tab = 'dept_timetable';
        if (!$perms['full_dept_access'] && !$perms['full_college_access']) {
            return ['success' => '', 'error' => 'Permission denied.'];
        }
        $tStaffId = strtoupper(trim((string) ($_POST['staff_id'] ?? '')));
        $aYear = trim((string) ($_POST['academic_year'] ?? '2026-2027'));
        $pubState = ($_POST['publish_state'] ?? '1') === '1';
        $tFound = null;
        foreach ($users['teachers'] ?? [] as $tc) {
            if (strcasecmp((string) ($tc['staff_id'] ?? ''), $tStaffId) === 0) {
                $tFound = $tc;
                break;
            }
        }
        if (!$tFound) {
            return ['success' => '', 'error' => 'Teacher not found.'];
        }
        if (!$perms['full_college_access'] && normalizeDeptCode((string) ($tFound['department'] ?? '')) !== $perms['dept_scope']) {
            return ['success' => '', 'error' => 'Permission denied: teacher does not belong to ' . $perms['dept_scope'] . '.'];
        }
        $cnt = publishTeacherTimetables($tStaffId, $aYear, $pubState, $staffId);
        return ['success' => ($pubState ? 'Published' : 'Unpublished') . " {$cnt} class timetable(s) for {$tStaffId}.", 'error' => ''];
    }

    if ($action === 'reset_student_password') {
        $regRaw = (string) (($_POST['reg_no'] ?? '') !== '' ? $_POST['reg_no'] : ($_POST['reg_no_select'] ?? ''));
        $regNo = strtoupper(trim($regRaw));
        $newPw = (string) ($_POST['new_password'] ?? '');
        if ($regNo === '' || strlen($newPw) < 8) {
            return ['success' => '', 'error' => 'Enter or select a Student Register Number and enter a new password (min 8 characters).'];
        }

        $academics = storeRead('academics', []);
        $errMsg = '';
        $syncedStu = null;
        $newHash = password_hash($newPw, PASSWORD_DEFAULT);

        storeUpdate('users', static function (array $u) use ($teacher, $academics, $regNo, $newHash, &$errMsg, &$syncedStu): array {
            $students = $u['students'] ?? [];
            $found = false;
            foreach ($students as &$stu) {
                if (strcasecmp((string) ($stu['reg_no'] ?? ''), $regNo) === 0) {
                    $found = true;
                    $authRes = resolvePasswordResetAuthority('teacher', $teacher, 'student', $stu, $academics);
                    if (empty($authRes['allowed'])) {
                        $errMsg = (string) ($authRes['reason'] ?? 'Permission denied for resetting this student password.');
                        return $u;
                    }
                    $stu['password_hash'] = $newHash;
                    $syncedStu = $stu;
                    break;
                }
            }
            unset($stu);
            if (!$found && $errMsg === '') {
                $errMsg = "Student {$regNo} not found.";
                return $u;
            }
            $u['students'] = $students;
            return $u;
        });

        if ($errMsg !== '') {
            recordSecurityEvent('PASSWORD_RESET_PRIORITY_BLOCKED', $staffId, "Blocked student reset for {$regNo}: {$errMsg}");
            return ['success' => '', 'error' => $errMsg];
        }
        if ($syncedStu) {
            dbRunSync(static function (PDO $pdo) use ($syncedStu, $newHash): void {
                dbSyncStudent($pdo, $syncedStu);
                dbUpdateStudentPassword($pdo, (string) ($syncedStu['reg_no'] ?? ''), $newHash);
            });
        }
        $stuName = (string) ($syncedStu['name'] ?? $regNo);
        $stuDept = (string) ($syncedStu['department'] ?? '');
        recordSecurityEvent('STUDENT_PASSWORD_RESET', $staffId, "{$perms['role']} (P{$perms['priority']}) reset password for student {$regNo} ({$stuDept}).");
        return ['success' => "Password updated & synced for {$stuName} ({$regNo} · {$stuDept}) by {$perms['role']} (Priority {$perms['priority']}).", 'error' => ''];
    }

    if ($action === 'reset_faculty_password') {
        $targetStaffRaw = (string) (($_POST['staff_id'] ?? '') !== '' ? $_POST['staff_id'] : ($_POST['staff_id_select'] ?? ''));
        $targetStaffId = strtoupper(trim($targetStaffRaw));
        $newPw = (string) ($_POST['new_password'] ?? '');
        if ($targetStaffId === '' || strlen($newPw) < 8) {
            return ['success' => '', 'error' => 'Enter or select a valid Staff ID and enter a new password (min 8 characters).'];
        }

        $academics = storeRead('academics', []);
        $errMsg = '';
        $syncedTch = null;
        $targetAuthInfo = [];
        $newHash = password_hash($newPw, PASSWORD_DEFAULT);

        storeUpdate('users', static function (array $u) use ($teacher, $academics, $targetStaffId, $newHash, &$errMsg, &$syncedTch, &$targetAuthInfo): array {
            $teachers = $u['teachers'] ?? [];
            $found = false;
            foreach ($teachers as &$t) {
                if (strcasecmp((string) ($t['staff_id'] ?? ''), $targetStaffId) === 0) {
                    $found = true;
                    $authRes = resolvePasswordResetAuthority('teacher', $teacher, 'teacher', $t, $academics);
                    if (empty($authRes['allowed'])) {
                        $errMsg = (string) ($authRes['reason'] ?? 'Permission denied for resetting this faculty password.');
                        return $u;
                    }
                    $t['password_hash'] = $newHash;
                    $syncedTch = $t;
                    $targetAuthInfo = $authRes;
                    break;
                }
            }
            unset($t);
            if (!$found && $errMsg === '') {
                $errMsg = "Faculty account {$targetStaffId} not found.";
                return $u;
            }
            $u['teachers'] = $teachers;
            return $u;
        });

        if ($errMsg !== '') {
            recordSecurityEvent('PASSWORD_RESET_PRIORITY_BLOCKED', $staffId, "Blocked faculty reset for {$targetStaffId}: {$errMsg}");
            return ['success' => '', 'error' => $errMsg];
        }
        if ($syncedTch) {
            dbRunSync(static function (PDO $pdo) use ($syncedTch, $newHash): void {
                dbSyncTeacher($pdo, $syncedTch);
                dbUpdateTeacherPassword($pdo, (string) ($syncedTch['staff_id'] ?? ''), $newHash);
            });
        }
        $tName = (string) ($syncedTch['full_name'] ?? $syncedTch['name'] ?? $targetStaffId);
        $tRole = (string) ($targetAuthInfo['target_role'] ?? 'Faculty');
        $tPri = (int) ($targetAuthInfo['target_priority'] ?? 1);
        recordSecurityEvent('TEACHER_PASSWORD_RESET', $staffId, "{$perms['role']} (P{$perms['priority']}) reset password for {$targetStaffId} ({$tRole} P{$tPri}).");
        return ['success' => "Password updated & synced for {$tName} ({$targetStaffId} · {$tRole} Priority {$tPri}) by {$perms['role']} (Priority {$perms['priority']}).", 'error' => ''];
    }

    if ($action === 'change_own_password') {
        $currentPw = (string) ($_POST['current_password'] ?? '');
        $newPw = (string) ($_POST['new_password'] ?? '');
        $confirmPw = (string) ($_POST['confirm_password'] ?? '');
        if ($currentPw === '' || strlen($newPw) < 8) {
            return ['success' => '', 'error' => 'Provide your current password and a new password (min 8 characters).'];
        }
        if ($newPw !== $confirmPw) {
            return ['success' => '', 'error' => 'New password and confirmation do not match.'];
        }

        $errMsg = '';
        $syncedOwn = null;
        $newHash = password_hash($newPw, PASSWORD_DEFAULT);
        storeUpdate('users', static function (array $u) use ($staffId, $currentPw, $newHash, &$errMsg, &$syncedOwn): array {
            foreach ($u['teachers'] as &$t) {
                if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                    if (!password_verify($currentPw, (string) ($t['password_hash'] ?? ''))) {
                        $errMsg = 'Current password is incorrect.';
                        return $u;
                    }
                    $t['password_hash'] = $newHash;
                    $syncedOwn = $t;
                    break;
                }
            }
            unset($t);
            if (!$syncedOwn && $errMsg === '') {
                $errMsg = 'Account record could not be verified.';
            }
            return $u;
        });

        if ($errMsg !== '') {
            return ['success' => '', 'error' => $errMsg];
        }
        if ($syncedOwn) {
            dbRunSync(static function (PDO $pdo) use ($syncedOwn, $newHash): void {
                dbSyncTeacher($pdo, $syncedOwn);
                dbUpdateTeacherPassword($pdo, (string) ($syncedOwn['staff_id'] ?? ''), $newHash);
            });
        }
        if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            rotateCsrfToken();
        }
        recordSecurityEvent('FACULTY_SELF_PASSWORD_CHANGED', $staffId, "{$staffId} updated personal password.");
        return ['success' => 'Your personal password has been updated and synced to the database.', 'error' => ''];
    }

    return ['success' => '', 'error' => 'Unknown action requested.'];
}
