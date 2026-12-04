<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/db_sync.php';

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

$teacherStaffId = (string) ($teacher['staff_id'] ?? '');
$teacherRole = trim((string) ($teacher['role'] ?? $teacher['designation'] ?? 'Subject Teacher'));

$rolePolicies = [
    'HOD' => [
        'label' => 'HOD · Full Department Authority & Timetables',
        'tabs' => ['overview', 'timetable', 'attendance', 'monthly_report', 'marks', 'notes', 'profile'],
        'can_attendance' => true,
        'can_monthly_report' => true,
        'can_marks' => true,
        'can_exams' => true,
        'can_notes' => true,
        'can_edit_timetable' => true,
        'full_dept_access' => true,
    ],
    'Class Teacher' => [
        'label' => 'Class Teacher · Assigned Class, Period Attendance & Timetable',
        'tabs' => ['overview', 'timetable', 'attendance', 'monthly_report', 'marks', 'notes', 'profile'],
        'can_attendance' => true,
        'can_monthly_report' => true,
        'can_marks' => true,
        'can_exams' => false,
        'can_notes' => true,
        'can_edit_timetable' => true,
        'full_dept_access' => false,
    ],
    'Subject Teacher' => [
        'label' => 'Subject Teacher · Attending Classes, Period Attendance & Marks',
        'tabs' => ['overview', 'timetable', 'attendance', 'marks', 'notes', 'profile'],
        'can_attendance' => true,
        'can_monthly_report' => false,
        'can_marks' => true,
        'can_exams' => true,
        'can_notes' => true,
        'can_edit_timetable' => true,
        'full_dept_access' => false,
    ],
    'Lab Assistant' => [
        'label' => 'Lab Assistant · Practical Sessions, Lab Attendance & Marks',
        'tabs' => ['overview', 'timetable', 'attendance', 'marks', 'notes', 'profile'],
        'can_attendance' => true,
        'can_monthly_report' => false,
        'can_marks' => true,
        'can_exams' => false,
        'can_notes' => true,
        'can_edit_timetable' => true,
        'full_dept_access' => false,
    ],
];
$policy = $rolePolicies[$teacherRole] ?? $rolePolicies['Subject Teacher'];

$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $policy['tabs'], true)) {
    $tab = 'overview';
}

function parseSemesterNumber(?string $semLabel): int
{
    if ($semLabel === null || trim($semLabel) === '') {
        return 0;
    }
    if (preg_match('/(\d+)/', $semLabel, $m)) {
        $num = (int) $m[1];
        return ($num >= 1 && $num <= 6) ? $num : 0;
    }
    return 0;
}

function formatSemesterAndYear(int $semNum): string
{
    $ordinalMap = [
        1 => '1st Semester',
        2 => '2nd Semester',
        3 => '3rd Semester',
        4 => '4th Semester',
        5 => '5th Semester',
        6 => '6th Semester',
    ];
    $semText = $ordinalMap[$semNum] ?? ("Semester " . $semNum);
    if ($semNum === 1 || $semNum === 2) {
        $yearText = '1st Year';
    } elseif ($semNum === 3 || $semNum === 4) {
        $yearText = '2nd Year';
    } elseif ($semNum === 5 || $semNum === 6) {
        $yearText = '3rd Year';
    } else {
        $yearText = 'Diploma';
    }
    return "{$semText} ({$yearText})";
}

function resolveEssentialDepartmentSubjects(
    array $allDeptSubjects,
    string $role,
    array $assignedCodes,
    int $targetSemNum
): array {
    $cleanCodes = array_values(array_unique(array_filter(
        array_map(static fn($c) => strtoupper(trim((string) $c)), $assignedCodes),
        static fn($c) => $c !== ''
    )));

    if (!empty($cleanCodes)) {
        $matched = array_values(array_filter(
            $allDeptSubjects,
            static fn($s) => in_array(strtoupper(trim((string) ($s['code'] ?? ''))), $cleanCodes, true)
        ));
        if (!empty($matched)) {
            if ($role === 'Lab Assistant') {
                $labOnly = array_values(array_filter(
                    $matched,
                    static fn($s) => in_array((string) ($s['type'] ?? ''), ['Lab', 'Practical'], true)
                ));
                return !empty($labOnly) ? $labOnly : $matched;
            }
            return $matched;
        }
    }

    $pool = $allDeptSubjects;
    if ($targetSemNum >= 1 && $targetSemNum <= 6) {
        $semFiltered = array_values(array_filter(
            $pool,
            static fn($s) => (int) ($s['semester'] ?? 0) === $targetSemNum
        ));
        if (!empty($semFiltered)) {
            $pool = $semFiltered;
        }
    }

    if ($role === 'Lab Assistant') {
        $labs = array_values(array_filter(
            $pool,
            static fn($s) => in_array((string) ($s['type'] ?? ''), ['Lab', 'Practical'], true)
        ));
        if (!empty($labs)) {
            return $labs;
        }
        $allLabs = array_values(array_filter(
            $allDeptSubjects,
            static fn($s) => in_array((string) ($s['type'] ?? ''), ['Lab', 'Practical'], true)
        ));
        return !empty($allLabs) ? $allLabs : array_slice($allDeptSubjects, 0, 6);
    }

    if ($role === 'HOD') {
        return array_slice($pool, 0, 10);
    }

    return array_slice($pool, 0, 8);
}

/**
 * Builds an individual teacher's weekly attending timetable across days & periods,
 * combining any custom saved slots with sensible default slots when none are saved yet.
 */
function buildIndividualTeacherTimetable(
    string $staffId,
    string $deptCode,
    array $allDeptSubjects,
    array $assignedCodes,
    int $fallbackSem,
    array $customSlots
): array {
    $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
    $grid = [];
    foreach ($days as $day) {
        $grid[$day] = [];
        for ($p = 1; $p <= 7; $p++) {
            $grid[$day][$p] = null;
        }
    }

    $subjectByCode = [];
    foreach ($allDeptSubjects as $sub) {
        $c = strtoupper(trim((string) ($sub['code'] ?? '')));
        if ($c !== '') {
            $subjectByCode[$c] = $sub;
        }
    }

    $teacherCustom = $customSlots[$staffId] ?? [];
    if (is_array($teacherCustom) && !empty($teacherCustom)) {
        foreach ($teacherCustom as $slot) {
            $day = (string) ($slot['day'] ?? '');
            $p = (int) ($slot['period'] ?? 0);
            if (!isset($grid[$day]) || $p < 1 || $p > 7) {
                continue;
            }
            $sem = max(1, min(6, (int) ($slot['semester'] ?? ($fallbackSem > 0 ? $fallbackSem : 6))));
            $code = strtoupper(trim((string) ($slot['subject_code'] ?? '')));
            $subName = trim((string) ($slot['subject_name'] ?? ''));
            if ($subName === '' && isset($subjectByCode[$code])) {
                $subName = (string) ($subjectByCode[$code]['name'] ?? $code);
            }
            if ($subName === '') {
                $subName = $code !== '' ? $code : 'Assigned Class';
            }
            $room = trim((string) ($slot['room'] ?? ($deptCode . ' Hall ' . (100 + $sem))));
            $grid[$day][$p] = [
                'day' => $day,
                'period' => $p,
                'semester' => $sem,
                'sem_year_label' => formatSemesterAndYear($sem),
                'subject_code' => $code,
                'subject_name' => $subName,
                'room' => $room,
                'source' => 'custom',
            ];
        }
        return $grid;
    }

    // Default attending schedule when no custom slots exist for this staff ID:
    // Example pattern includes 6th sem (3rd year) & 2nd sem (1st year) slots
    $pool = [];
    foreach ($assignedCodes as $c) {
        $up = strtoupper(trim((string) $c));
        if (isset($subjectByCode[$up])) {
            $pool[] = $subjectByCode[$up];
        }
    }
    if (empty($pool)) {
        $pool = !empty($allDeptSubjects)
            ? array_values($allDeptSubjects)
            : [['code' => $deptCode . '601', 'name' => 'Core Subject', 'semester' => 6, 'type' => 'Theory']];
    }

    $defaultPattern = [
        'Monday'    => [1 => 6, 3 => 6, 6 => 2],
        'Tuesday'   => [2 => 4, 4 => 6, 5 => 2],
        'Wednesday' => [1 => 2, 3 => 4, 6 => 6],
        'Thursday'  => [2 => 6, 4 => 2, 7 => 4],
        'Friday'    => [1 => 4, 3 => 2, 5 => 6],
    ];

    $idx = 0;
    foreach ($days as $day) {
        foreach ($defaultPattern[$day] as $p => $semVal) {
            $sub = $pool[$idx % count($pool)];
            $idx++;
            $code = strtoupper(trim((string) ($sub['code'] ?? ($deptCode . $semVal . '1'))));
            $subName = (string) ($sub['name'] ?? 'Assigned Class');
            $type = (string) ($sub['type'] ?? 'Theory');
            $room = in_array($type, ['Lab', 'Practical'], true)
                ? ($deptCode . ' Lab ' . ((($p + $semVal) % 3) + 1))
                : ($deptCode . ' Room ' . ($semVal * 10 + $p));

            $grid[$day][$p] = [
                'day' => $day,
                'period' => $p,
                'semester' => $semVal,
                'sem_year_label' => formatSemesterAndYear($semVal),
                'subject_code' => $code,
                'subject_name' => $subName,
                'room' => $room,
                'source' => 'default',
            ];
        }
    }

    return $grid;
}

function detectOngoingPeriodIndex(array $periodSlots, ?string $overrideTime = null): ?int
{
    $nowMinutes = null;
    if ($overrideTime !== null && preg_match('/^(\d{1,2}):(\d{2})$/', trim($overrideTime), $tm)) {
        $nowMinutes = ((int) $tm[1] * 60) + (int) $tm[2];
    } else {
        $dayOfWeek = (int) date('N');
        if ($dayOfWeek >= 6) {
            return null;
        }
        $nowMinutes = ((int) date('H') * 60) + (int) date('i');
    }

    $slotsOrdered = [];
    for ($p = 1; $p <= 7; $p++) {
        $startStr = (string) ($periodSlots[$p]['start'] ?? '');
        if (preg_match('/^(\d{1,2}):(\d{2})/', $startStr, $m)) {
            $slotsOrdered[$p] = ((int) $m[1] * 60) + (int) $m[2];
        }
    }

    $pNums = array_keys($slotsOrdered);
    foreach ($pNums as $idx => $pNum) {
        $startMin = $slotsOrdered[$pNum];
        $nextStart = isset($pNums[$idx + 1]) ? $slotsOrdered[$pNums[$idx + 1]] : ($startMin + 50);
        $endMin = min($startMin + 55, $nextStart);
        if ($nowMinutes >= $startMin && $nowMinutes < $endMin) {
            return $pNum;
        }
    }
    return null;
}

$deptCode = strtoupper(trim((string) ($teacher['department'] ?? 'CT')));
$depts = getDepartmentNames();
$deptName = $depts[$deptCode] ?? $deptCode;
$periodSlots = getPeriodSlots();
$academics = storeRead('academics', []);
$allDeptSubjects = $academics['subjects'][$deptCode] ?? [];

$assignedSubjects = is_array($teacher['subjects'] ?? null) ? $teacher['subjects'] : [];
$assignedClassLabel = trim((string) ($teacher['assigned_class'] ?? ''));
$assignedSemNum = parseSemesterNumber($assignedClassLabel);

$allDeptStudents = array_values(array_filter(
    $users['students'] ?? [],
    static fn($s) => strcasecmp((string) ($s['department'] ?? ''), $deptCode) === 0
));

$scopedStudents = ($policy['full_dept_access'] || $assignedClassLabel === '')
    ? $allDeptStudents
    : array_values(array_filter(
        $allDeptStudents,
        static fn($s) => strcasecmp(trim((string) ($s['semester'] ?? '')), $assignedClassLabel) === 0
    ));
if (empty($scopedStudents)) {
    $scopedStudents = $allDeptStudents;
}

$scopedRegMap = [];
$semestersList = [];
foreach ($allDeptStudents as $stu) {
    $semVal = trim((string) ($stu['semester'] ?? ''));
    if ($semVal !== '' && !in_array($semVal, $semestersList, true)) {
        $semestersList[] = $semVal;
    }
}
sort($semestersList);

foreach ($scopedStudents as $stu) {
    $reg = (string) ($stu['reg_no'] ?? '');
    if ($reg !== '') {
        $scopedRegMap[$reg] = $stu;
    }
}

$selectedStu = $_GET['student'] ?? ($scopedStudents[0]['reg_no'] ?? '');
if (!isset($scopedRegMap[$selectedStu])) {
    $selectedStu = $scopedStudents[0]['reg_no'] ?? '';
}

$selectedStuSemNum = isset($scopedRegMap[$selectedStu])
    ? parseSemesterNumber((string) ($scopedRegMap[$selectedStu]['semester'] ?? ''))
    : 0;
$effectiveSemNum = $selectedStuSemNum > 0 ? $selectedStuSemNum : ($assignedSemNum > 0 ? $assignedSemNum : 6);

$deptSubjects = resolveEssentialDepartmentSubjects(
    $allDeptSubjects,
    $teacherRole,
    $assignedSubjects,
    $effectiveSemNum
);

$deptSubjectCodes = array_values(array_unique(array_filter(
    array_map(static fn($s) => strtoupper(trim((string) ($s['code'] ?? ''))), $deptSubjects)
)));

$flashSuccess = '';
$flashError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Security token mismatch. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_timetable_slot') {
            $tab = 'timetable';
            if (!$policy['can_edit_timetable']) {
                $flashError = 'Your role does not permit updating timetable slots.';
            } else {
                $targetStaffId = $policy['full_dept_access'] && !empty($_POST['target_staff_id'])
                    ? trim((string) $_POST['target_staff_id'])
                    : $teacherStaffId;
                $dayVal = trim((string) ($_POST['day'] ?? 'Monday'));
                $periodVal = (int) ($_POST['period'] ?? 1);
                $semVal = max(1, min(6, (int) ($_POST['semester'] ?? 6)));
                $subCodeVal = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
                $roomVal = trim((string) ($_POST['room'] ?? ''));

                $validDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
                if (!in_array($dayVal, $validDays, true) || $periodVal < 1 || $periodVal > 7 || $subCodeVal === '') {
                    $flashError = 'Please select a valid day, period (1–7), semester, and subject.';
                } else {
                    $subNameResolved = $subCodeVal;
                    foreach ($allDeptSubjects as $sItem) {
                        if (strcasecmp((string) ($sItem['code'] ?? ''), $subCodeVal) === 0) {
                            $subNameResolved = (string) ($sItem['name'] ?? $subCodeVal);
                            break;
                        }
                    }

                    $resolvedRoom = $roomVal !== '' ? $roomVal : ($deptCode . ' Hall ' . ($semVal * 10 + $periodVal));
                    storeUpdate('teacher_timetables', static function (array $ttStore) use (
                        $targetStaffId,
                        $dayVal,
                        $periodVal,
                        $semVal,
                        $subCodeVal,
                        $subNameResolved,
                        $resolvedRoom
                    ): array {
                        $existingList = is_array($ttStore[$targetStaffId] ?? null) ? $ttStore[$targetStaffId] : [];
                        $filtered = array_values(array_filter(
                            $existingList,
                            static fn($row) => !((string) ($row['day'] ?? '') === $dayVal && (int) ($row['period'] ?? 0) === $periodVal)
                        ));
                        $filtered[] = [
                            'day' => $dayVal,
                            'period' => $periodVal,
                            'semester' => $semVal,
                            'subject_code' => $subCodeVal,
                            'subject_name' => $subNameResolved,
                            'room' => $resolvedRoom,
                            'updated_at' => date('c'),
                        ];
                        $ttStore[$targetStaffId] = $filtered;
                        return $ttStore;
                    }, []);

                    dbRunSync(static function (PDO $pdo) use ($targetStaffId, $deptCode, $semVal, $dayVal, $periodVal, $subCodeVal, $subNameResolved, $resolvedRoom): void {
                        dbSyncTimetableSlot($pdo, $targetStaffId, $deptCode, $semVal, $dayVal, $periodVal, $subCodeVal, $subNameResolved, $resolvedRoom);
                    });

                    recordSecurityEvent('TEACHER_TIMETABLE_UPDATED', $teacherStaffId, "Saved {$dayVal} P{$periodVal} ({$subCodeVal}, Sem {$semVal}) for {$targetStaffId}.");
                    $flashSuccess = "Saved {$dayVal} Period {$periodVal} — {$subCodeVal} (" . formatSemesterAndYear($semVal) . ") for {$targetStaffId}.";
                }
            }
        } elseif ($action === 'bulk_attendance') {
            $tab = 'attendance';
            if (!$policy['can_attendance']) {
                $flashError = 'Your role does not permit attendance updates.';
            } else {
                $attDate = trim((string) ($_POST['att_date'] ?? ''));
                $targetPeriodFilter = (int) ($_POST['target_period'] ?? 0);
                $matrix = $_POST['att'] ?? [];
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
                    $flashError = 'Please choose a valid date.';
                } else {
                    $updatedCount = 0;
                    $syncedRows = [];
                    storeUpdate('academics', static function (array $acad) use ($matrix, $scopedRegMap, $attDate, $targetPeriodFilter, &$updatedCount, &$syncedRows): array {
                        foreach ($matrix as $regNo => $periodsInput) {
                            $regKey = (string) $regNo;
                            if (!isset($scopedRegMap[$regKey]) || !is_array($periodsInput)) {
                                continue;
                            }
                            $existing = is_array($acad['attendance'][$regKey][$attDate] ?? null)
                                ? $acad['attendance'][$regKey][$attDate]
                                : [];
                            for ($p = 1; $p <= 7; $p++) {
                                if ($targetPeriodFilter >= 1 && $targetPeriodFilter <= 7 && $p !== $targetPeriodFilter) {
                                    if (!isset($existing[(string) $p])) {
                                        $existing[(string) $p] = 'P';
                                    }
                                    continue;
                                }
                                $v = strtoupper((string) ($periodsInput[(string) $p] ?? $periodsInput[$p] ?? ($existing[(string) $p] ?? 'P')));
                                $existing[(string) $p] = in_array($v, ['P', 'A', 'L'], true) ? $v : 'P';
                            }
                            $acad['attendance'][$regKey][$attDate] = $existing;
                            $syncedRows[$regKey] = $existing;
                            $updatedCount++;
                        }
                        return $acad;
                    });
                    if (!empty($syncedRows)) {
                        dbRunSync(static function (PDO $pdo) use ($syncedRows, $attDate, $teacherStaffId): void {
                            foreach ($syncedRows as $rNo => $pMap) {
                                dbSyncAttendanceDay($pdo, (string)$rNo, $attDate, $pMap, $teacherStaffId);
                            }
                        });
                    }
                    $pLabel = ($targetPeriodFilter >= 1 && $targetPeriodFilter <= 7) ? "Period {$targetPeriodFilter}" : "Periods 1-7";
                    recordSecurityEvent('TEACHER_ATTENDANCE_BULK', $teacherStaffId, "({$teacherRole}) Saved {$pLabel} attendance for {$updatedCount} {$deptCode} student(s) on {$attDate}.");
                    $flashSuccess = "Saved {$pLabel} attendance for {$updatedCount} student(s) on {$attDate}.";
                }
            }
        } elseif ($action === 'save_internal') {
            $tab = 'marks';
            if (!$policy['can_marks']) {
                $flashError = 'Your role does not permit saving internal marks.';
            } else {
                $regNo = trim((string) ($_POST['reg_no'] ?? ''));
                $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
                $s1 = ($teacherRole === 'Lab Assistant') ? 0 : max(0, min(20, (int) ($_POST['series1'] ?? 0)));
                $s2 = ($teacherRole === 'Lab Assistant') ? 0 : max(0, min(20, (int) ($_POST['series2'] ?? 0)));
                $assign = max(0, min(10, (int) ($_POST['assignment'] ?? 0)));

                if (!isset($scopedRegMap[$regNo]) || !in_array($subCode, $deptSubjectCodes, true)) {
                    $flashError = 'Student or subject/lab code is outside your assigned scope.';
                } else {
                    storeUpdate('academics', static function (array $acad) use ($regNo, $subCode, $s1, $s2, $assign): array {
                        $acad['internals'][$regNo][$subCode] = [
                            'series1' => $s1,
                            'series2' => $s2,
                            'assignment' => $assign,
                        ];
                        return $acad;
                    });
                    dbRunSync(static function (PDO $pdo) use ($regNo, $subCode, $s1, $s2, $assign, $teacherStaffId): void {
                        dbSyncInternalMarks($pdo, $regNo, $subCode, $s1, $s2, $assign, $teacherStaffId);
                    });
                    recordSecurityEvent('TEACHER_INTERNALS_UPDATED', $teacherStaffId, "({$teacherRole}) Updated {$subCode} marks for {$regNo}.");
                    $flashSuccess = "Saved marks for {$regNo} ({$subCode}).";
                }
            }
        } elseif ($action === 'add_exam_record') {
            $tab = 'marks';
            if (!$policy['can_exams']) {
                $flashError = 'Only HOD and Subject Teachers can add or update exam entries.';
            } else {
                $regNo = trim((string) ($_POST['reg_no'] ?? ''));
                $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
                $subject = trim((string) ($_POST['subject'] ?? ''));
                $examDate = trim((string) ($_POST['exam_date'] ?? ''));
                $grade = trim((string) ($_POST['grade'] ?? 'Pending'));
                $status = trim((string) ($_POST['status'] ?? 'Scheduled'));

                if (!isset($scopedRegMap[$regNo]) || $code === '' || $subject === '' || $examDate === '') {
                    $flashError = 'Please complete student, subject code, subject name, and exam date.';
                } else {
                    $examEntry = [
                        'id' => 'ex-' . bin2hex(random_bytes(3)),
                        'code' => $code,
                        'subject' => $subject,
                        'exam_date' => $examDate,
                        'session' => 'FN (09:30 AM)',
                        'previous_sem_grade' => $grade,
                        'status' => in_array($status, ['Scheduled', 'Passed', 'Published'], true) ? $status : 'Scheduled',
                    ];
                    storeUpdate('academics', static function (array $acad) use ($regNo, $examEntry): array {
                        $acad['exams'][$regNo][] = $examEntry;
                        return $acad;
                    });
                    dbRunSync(static function (PDO $pdo) use ($regNo, $examEntry, $teacherStaffId): void {
                        dbSyncExamRecord($pdo, $regNo, $examEntry, $teacherStaffId);
                    });
                    recordSecurityEvent('TEACHER_EXAM_ADDED', $teacherStaffId, "({$teacherRole}) Added exam record {$code} for {$regNo}.");
                    $flashSuccess = "Saved exam record {$code} for {$regNo}.";
                }
            }
        } elseif ($action === 'post_note') {
            $tab = 'notes';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $category = trim((string) ($_POST['category'] ?? 'Academic Update'));
            $message = trim((string) ($_POST['message'] ?? ''));
            $allowedCats = ['Academic Update', 'Attendance Alert', 'Lab Notice', 'PTA Notice', 'Leave Response'];

            if (!isset($scopedRegMap[$regNo])) {
                $flashError = 'You can post remarks for students in your assigned scope.';
            } elseif (strlen($message) < 5 || strlen($message) > 500) {
                $flashError = 'Remark must be between 5 and 500 characters.';
            } else {
                $safeCat = ($teacherRole === 'Lab Assistant')
                    ? 'Lab Notice'
                    : (in_array($category, $allowedCats, true) ? $category : 'Academic Update');
                $noteEntry = [
                    'id' => 'note-' . bin2hex(random_bytes(4)),
                    'reg_no' => $regNo,
                    'sender_role' => 'teacher',
                    'sender_id' => $teacher['staff_id'],
                    'sender_name' => ($teacher['full_name'] ?? $teacher['name']) . " ({$teacherRole} · {$deptCode})",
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
                recordSecurityEvent('TEACHER_NOTE_POSTED', $teacherStaffId, "({$teacherRole}) Posted {$safeCat} for {$regNo}.");
                $flashSuccess = "Remark posted for {$regNo}.";
            }
        }
    }
}

$academics = storeRead('academics', []);
$commsData = storeRead('communications', ['notes' => []]);
$customTimetables = storeRead('teacher_timetables', []);
$csrf = getCsrfToken();

$deptTeachers = array_values(array_filter(
    $users['teachers'] ?? [],
    static fn($t) => strcasecmp((string) ($t['department'] ?? ''), $deptCode) === 0
));
if (empty($deptTeachers)) {
    $deptTeachers = [$teacher];
}

$selectedTtStaffId = ($policy['full_dept_access'] && !empty($_GET['tt_staff']))
    ? trim((string) $_GET['tt_staff'])
    : $teacherStaffId;
$selectedTtTeacher = $teacher;
foreach ($deptTeachers as $dt) {
    if (strcasecmp((string) ($dt['staff_id'] ?? ''), $selectedTtStaffId) === 0) {
        $selectedTtTeacher = $dt;
        break;
    }
}
$selectedTtStaffId = (string) ($selectedTtTeacher['staff_id'] ?? $teacherStaffId);
$selectedTtName = (string) ($selectedTtTeacher['full_name'] ?? $selectedTtTeacher['name'] ?? $selectedTtStaffId);
$selectedTtSubjects = is_array($selectedTtTeacher['subjects'] ?? null) ? $selectedTtTeacher['subjects'] : $assignedSubjects;
$selectedTtSem = parseSemesterNumber((string) ($selectedTtTeacher['assigned_class'] ?? ''));

$teacherTimetable = buildIndividualTeacherTimetable(
    $selectedTtStaffId,
    $deptCode,
    $allDeptSubjects,
    $selectedTtSubjects,
    $selectedTtSem,
    $customTimetables
);

$simTime = trim((string) ($_GET['sim_time'] ?? ''));
$ongoingPeriod = detectOngoingPeriodIndex($periodSlots, $simTime !== '' ? $simTime : null);
$todayDayName = (date('N') >= 1 && date('N') <= 5) ? date('l') : 'Monday';
$ongoingSlotInfo = ($ongoingPeriod !== null) ? ($teacherTimetable[$todayDayName][$ongoingPeriod] ?? null) : null;

$studentSummaries = [];
$shortageCount = 0;
foreach ($scopedStudents as $stu) {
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

$selectedPeriodMark = (int) ($_GET['period'] ?? ($ongoingPeriod ?? 0));
if ($selectedPeriodMark < 0 || $selectedPeriodMark > 7) {
    $selectedPeriodMark = 0;
}

$classSemFilter = trim((string) ($_GET['semester'] ?? ($policy['full_dept_access'] ? '' : $assignedClassLabel)));
if ($classSemFilter !== '' && !in_array($classSemFilter, $semestersList, true)) {
    $classSemFilter = '';
}

$reportMonth = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $reportMonth)) {
    $reportMonth = date('Y-m');
}

function computeMonthlyAttendanceForStudent(string $regNo, string $yearMonth, array $academics): array
{
    $daysMap = $academics['attendance'][$regNo] ?? [];
    if (!is_array($daysMap)) {
        $daysMap = [];
    }

    $matchingDates = [];
    foreach ($daysMap as $dateKey => $periods) {
        if (is_string($dateKey) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateKey) && str_starts_with($dateKey, $yearMonth . '-')) {
            $matchingDates[$dateKey] = is_array($periods) ? $periods : [];
        }
    }
    ksort($matchingDates);

    $present = 0;
    $late = 0;
    $absent = 0;
    $totalPeriods = 0;

    foreach ($matchingDates as $pMap) {
        for ($p = 1; $p <= 7; $p++) {
            $val = strtoupper((string) ($pMap[(string) $p] ?? $pMap[$p] ?? ''));
            if (!in_array($val, ['P', 'A', 'L'], true)) {
                continue;
            }
            $totalPeriods++;
            if ($val === 'P') {
                $present++;
            } elseif ($val === 'L') {
                $late++;
            } else {
                $absent++;
            }
        }
    }

    $attended = $present + $late;
    $pct = $totalPeriods > 0 ? round(($attended / $totalPeriods) * 100, 1) : 0.0;

    return [
        'days_count' => count($matchingDates),
        'present' => $present,
        'late' => $late,
        'absent' => $absent,
        'attended' => $attended,
        'total_periods' => $totalPeriods,
        'pct' => $pct,
    ];
}

if ($tab === 'monthly_report' && $policy['can_monthly_report'] && (($_GET['export'] ?? '') === 'csv')) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="monthly_attendance_' . $deptCode . '_' . $reportMonth . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Reg No', 'Student Name', 'Semester', 'Recorded Days', 'Present', 'Late', 'Absent', 'Attended Periods', 'Total Periods', 'Attendance %']);
    foreach ($scopedStudents as $stu) {
        $rNo = (string) $stu['reg_no'];
        $mStat = computeMonthlyAttendanceForStudent($rNo, $reportMonth, $academics);
        fputcsv($out, [$rNo, (string) $stu['name'], (string) $stu['semester'], $mStat['days_count'], $mStat['present'], $mStat['late'], $mStat['absent'], $mStat['attended'], $mStat['total_periods'], number_format($mStat['pct'], 1) . '%']);
    }
    fclose($out);
    exit;
}

$deptNotes = array_values(array_filter(
    $commsData['notes'] ?? [],
    static fn($n) => isset($scopedRegMap[$n['reg_no']])
));

$filteredClassStudents = $classSemFilter === ''
    ? $scopedStudents
    : array_values(array_filter($scopedStudents, static fn($s) => (string) ($s['semester'] ?? '') === $classSemFilter));

$displayName = (string) ($teacher['full_name'] ?? $teacher['name'] ?? 'Faculty');
$photoPath = trim((string) ($teacher['photo_path'] ?? ''));
$mobileVal = trim((string) ($teacher['mobile'] ?? ''));
$createdAtVal = trim((string) ($teacher['created_at'] ?? ''));
$activeFlag = !array_key_exists('active', $teacher) || !empty($teacher['active']);
$initials = strtoupper(substr($displayName, 0, 1)) ?: 'T';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Portal | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
    <style nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
        .role-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            background: #e6f0ea;
            color: #1f4634;
            font-weight: 600;
            font-size: 12.5px;
            border: 1px solid #b8cec2;
        }
        .live-banner {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 18px;
            border-radius: 12px;
            background: #edf6f1;
            border: 1px solid #b5cfc0;
            margin-bottom: 18px;
        }
        .live-dot {
            display: inline-block;
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #1b8754;
            margin-right: 6px;
        }
        .tt-active-cell {
            background: #e3f3ea !important;
            outline: 2px solid #26734d;
        }
        .tt-slot-card {
            padding: 7px 9px;
            border-radius: 8px;
            background: #f5f9f7;
            border: 1px solid #cad9d1;
            font-size: 12px;
            line-height: 1.35;
        }
        .tt-free-slot {
            color: #7b8d84;
            font-size: 11.5px;
        }
        .essential-chip-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
        }
        .essential-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 11px;
            border-radius: 8px;
            background: #f3f7f5;
            border: 1px solid #c5d4cc;
            font-size: 12.5px;
            color: #24382e;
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
        .profile-identity {
            display: flex;
            align-items: center;
            gap: 18px;
        }
        .profile-avatar-lg {
            width: 78px;
            height: 78px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #2d5a43;
            background: #e7efe9;
            flex-shrink: 0;
        }
        .profile-avatar-fallback {
            width: 78px;
            height: 78px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 700;
            color: #1f4634;
            background: #dcebe2;
            border: 2px solid #2d5a43;
            flex-shrink: 0;
        }
        .profile-meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 14px;
            margin-top: 14px;
        }
        .profile-meta-item {
            padding: 14px 16px;
            border-radius: 10px;
            background: #f8faf9;
            border: 1px solid #dce5e0;
        }
        .profile-meta-label {
            display: block;
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #5b6e64;
            margin-bottom: 4px;
            font-weight: 600;
        }
        .profile-meta-value {
            font-size: 14.5px;
            font-weight: 600;
            color: #1c2b24;
            word-break: break-word;
        }
    </style>
</head>

<body>
    <header class="portal-topbar">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo">
            <div>
                <strong>MPTC Faculty Portal</strong>
                <small><?= htmlspecialchars($deptName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>) · <?= htmlspecialchars($teacherRole, ENT_QUOTES, 'UTF-8') ?></small>
            </div>
        </a>
        <div class="portal-userbar">
            <a href="?tab=profile" class="user-chip" style="text-decoration:none;">👩‍🏫 <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($teacherStaffId, ENT_QUOTES, 'UTF-8') ?>)</a>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <nav class="portal-tabs" aria-label="Teacher portal sections">
        <div class="portal-tabs-inner">
            <a class="tab-link" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>🏠 Overview</a>
            <a class="tab-link" href="?tab=timetable" <?= $tab === 'timetable' ? 'aria-current="page"' : '' ?>>🕒 My Attending Timetable</a>
            <?php if ($policy['can_attendance']): ?>
                <a class="tab-link" href="?tab=attendance" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>🗓 Class &amp; Period Attendance</a>
            <?php endif; ?>
            <?php if ($policy['can_monthly_report']): ?>
                <a class="tab-link" href="?tab=monthly_report" <?= $tab === 'monthly_report' ? 'aria-current="page"' : '' ?>>📅 Monthly Report</a>
            <?php endif; ?>
            <?php if ($policy['can_marks']): ?>
                <a class="tab-link" href="?tab=marks" <?= $tab === 'marks' ? 'aria-current="page"' : '' ?>>📝 <?= $teacherRole === 'Lab Assistant' ? 'Lab Marks' : 'Marks &amp; Exams' ?></a>
            <?php endif; ?>
            <?php if ($policy['can_notes']): ?>
                <a class="tab-link" href="?tab=notes" <?= $tab === 'notes' ? 'aria-current="page"' : '' ?>>💬 Remarks</a>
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

        <div class="live-banner">
            <div>
                <?php if ($ongoingPeriod !== null && $ongoingSlotInfo !== null): ?>
                    <strong>
                        <span class="live-dot"></span>Now Going: Period <?= $ongoingPeriod ?>
                        (<?= htmlspecialchars((string) ($periodSlots[$ongoingPeriod]['start'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)
                        — <?= htmlspecialchars($ongoingSlotInfo['subject_code'] . ' · ' . $ongoingSlotInfo['subject_name'], ENT_QUOTES, 'UTF-8') ?>
                    </strong>
                    <span style="color:var(--muted); margin-left:8px;">
                        · <?= htmlspecialchars($ongoingSlotInfo['sem_year_label'] . ' · ' . $ongoingSlotInfo['room'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                <?php elseif ($ongoingPeriod !== null): ?>
                    <strong><span class="live-dot"></span>Now Going: Period <?= $ongoingPeriod ?> (<?= htmlspecialchars((string) ($periodSlots[$ongoingPeriod]['start'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)</strong>
                    <span style="color:var(--muted); margin-left:8px;">· Free / Unassigned slot for <?= htmlspecialchars($selectedTtName, ENT_QUOTES, 'UTF-8') ?></span>
                <?php else: ?>
                    <strong>🕒 No Active Period Right Now</strong>
                    <span style="color:var(--muted); margin-left:8px;">· Outside scheduled class hours or weekend</span>
                <?php endif; ?>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <?php if ($policy['can_attendance'] && $ongoingPeriod !== null): ?>
                    <a class="btn btn-primary btn-sm" href="?tab=attendance&amp;period=<?= $ongoingPeriod ?>">Mark Period <?= $ongoingPeriod ?> Attendance</a>
                <?php endif; ?>
                <a class="btn btn-secondary btn-sm" href="?tab=timetable">Attending Timetable</a>
            </div>
        </div>

        <?php if ($tab === 'overview'): ?>
            <h1 class="section-heading">Welcome, <?= htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="section-sub">
                <span class="role-pill"><?= htmlspecialchars($teacherRole, ENT_QUOTES, 'UTF-8') ?></span>
                <span style="margin-left:8px;"><?= htmlspecialchars($policy['label'], ENT_QUOTES, 'UTF-8') ?> · <strong><?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?></strong></span>
            </p>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Accessible Students</div>
                    <div class="kpi-val"><?= count($scopedStudents) ?></div>
                    <div class="kpi-note"><?= $policy['full_dept_access'] ? 'Full Department' : 'Assigned Class Scope' ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Shortage Alerts (&lt;75%)</div>
                    <div class="kpi-val"><?= $shortageCount ?></div>
                    <div class="kpi-note">Attendance eligibility watchlist</div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Essential Aligned Courses</div>
                    <div class="kpi-val"><?= count($deptSubjects) ?></div>
                    <div class="kpi-note">Filtered for <?= htmlspecialchars($teacherRole, ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Remarks &amp; Notes</div>
                    <div class="kpi-val"><?= count($deptNotes) ?></div>
                    <div class="kpi-note"><a href="?tab=notes" style="color:var(--accent-dark); font-weight:600;">Open Remarks →</a></div>
                </div>
            </div>

            <section class="panel" style="margin-bottom:20px;">
                <h2 class="panel-title">Essential Aligned Subjects / Labs</h2>
                <div class="essential-chip-list">
                    <?php foreach ($deptSubjects as $sub): ?>
                        <span class="essential-chip">
                            <strong><?= htmlspecialchars((string) ($sub['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                            <span><?= htmlspecialchars((string) ($sub['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="badge badge-info">Sem <?= htmlspecialchars((string) ($sub['semester'] ?? '-'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string) ($sub['type'] ?? 'Theory'), ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel">
                <h2 class="panel-title">Student Attendance Roster</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Student roster">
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
                            <?php foreach ($scopedStudents as $stu):
                                $sum = $studentSummaries[$stu['reg_no']];
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) $stu['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $stu['semester'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <span class="badge <?= $sum['overall_pct'] >= 75 ? 'badge-p' : 'badge-a' ?>">
                                            <?= number_format((float) $sum['overall_pct'], 1) ?>%
                                        </span>
                                    </td>
                                    <td><?= $sum['attendance_marks']['marks'] ?> / 5</td>
                                    <td>
                                        <?php if ($policy['can_marks']): ?>
                                            <a class="btn btn-secondary btn-sm" href="?tab=marks&amp;student=<?= urlencode((string) $stu['reg_no']) ?>">Marks</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($tab === 'timetable'): ?>
            <h1 class="section-heading">Individual Teacher Attending Timetable — <?= htmlspecialchars($selectedTtName, ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="section-sub">Shows exact day, period, semester/year, and subject attended by <?= htmlspecialchars($selectedTtName, ENT_QUOTES, 'UTF-8') ?> (e.g., Monday Period 1 &amp; 3 in 6th Semester / 3rd Year, or Period 6 in 2nd Semester / 1st Year).</p>

            <div class="panel" style="margin-bottom:20px;">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:16px;">
                    <input type="hidden" name="tab" value="timetable">
                    <?php if ($policy['full_dept_access']): ?>
                        <div class="field" style="margin:0; min-width:240px;">
                            <label for="tt-staff">Select Faculty Member (<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>)</label>
                            <select id="tt-staff" name="tt_staff">
                                <?php foreach ($deptTeachers as $dt):
                                    $sid = (string) ($dt['staff_id'] ?? '');
                                    $dName = (string) ($dt['full_name'] ?? $dt['name'] ?? $sid);
                                ?>
                                    <option value="<?= htmlspecialchars($sid, ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp($sid, $selectedTtStaffId) === 0 ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($dName . ' (' . $sid . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="field" style="margin:0; max-width:200px;">
                        <label for="sim-time">Simulate Time (HH:MM)</label>
                        <input type="text" id="sim-time" name="sim_time" value="<?= htmlspecialchars($simTime, ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 09:35">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Timetable</button>
                    </div>
                </form>

                <div class="table-wrapper" tabindex="0" role="region" aria-label="Individual teacher attending timetable">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Day</th>
                                <?php for ($p = 1; $p <= 7; $p++): ?>
                                    <th scope="col" class="<?= $ongoingPeriod === $p ? 'tt-active-cell' : '' ?>">
                                        P<?= $p ?><br><small><?= htmlspecialchars((string) ($periodSlots[$p]['start'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                    </th>
                                <?php endfor; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teacherTimetable as $dayName => $periodsRow):
                                $isToday = (strcasecmp($dayName, $todayDayName) === 0);
                            ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($dayName, ENT_QUOTES, 'UTF-8') ?></strong>
                                        <?php if ($isToday): ?><br><span class="badge badge-info">Today</span><?php endif; ?>
                                    </td>
                                    <?php for ($p = 1; $p <= 7; $p++):
                                        $slot = $periodsRow[$p];
                                        $isNow = ($isToday && $ongoingPeriod === $p);
                                    ?>
                                        <td class="<?= $isNow ? 'tt-active-cell' : '' ?>">
                                            <?php if ($slot !== null): ?>
                                                <div class="tt-slot-card">
                                                    <div>
                                                        <strong><?= htmlspecialchars($slot['subject_code'], ENT_QUOTES, 'UTF-8') ?></strong>
                                                        <?php if ($isNow): ?><span class="badge badge-p">NOW</span><?php endif; ?>
                                                    </div>
                                                    <div><?= htmlspecialchars($slot['subject_name'], ENT_QUOTES, 'UTF-8') ?></div>
                                                    <div style="color:#1f4634; font-weight:600; margin-top:2px;">
                                                        <?= htmlspecialchars($slot['sem_year_label'], ENT_QUOTES, 'UTF-8') ?>
                                                    </div>
                                                    <div style="color:var(--muted);"><?= htmlspecialchars($slot['room'], ENT_QUOTES, 'UTF-8') ?></div>
                                                    <div style="margin-top:4px;">
                                                        <a href="?tab=attendance&amp;semester=<?= urlencode('Semester ' . $slot['semester']) ?>&amp;period=<?= $p ?>" style="font-size:11px; color:var(--accent-dark); font-weight:600;">Attend / Mark →</a>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <span class="tt-free-slot">— Free —</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endfor; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($policy['can_edit_timetable']): ?>
                <div class="panel">
                    <h2 class="panel-title">Assign / Update Attending Class Slot</h2>
                    <p class="panel-sub">Set which day, period, semester/year, and subject <?= htmlspecialchars($selectedTtName, ENT_QUOTES, 'UTF-8') ?> attends.</p>
                    <form method="POST" action="?tab=timetable&amp;tt_staff=<?= urlencode($selectedTtStaffId) ?>&amp;sim_time=<?= urlencode($simTime) ?>" class="form-grid-inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_timetable_slot">
                        <input type="hidden" name="target_staff_id" value="<?= htmlspecialchars($selectedTtStaffId, ENT_QUOTES, 'UTF-8') ?>">

                        <div class="field" style="margin:0;">
                            <label for="slot-day">Day</label>
                            <select id="slot-day" name="day">
                                <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'] as $dOpt): ?>
                                    <option value="<?= $dOpt ?>"><?= $dOpt ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field" style="margin:0;">
                            <label for="slot-period">Period</label>
                            <select id="slot-period" name="period">
                                <?php for ($p = 1; $p <= 7; $p++): ?>
                                    <option value="<?= $p ?>">Period <?= $p ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="field" style="margin:0;">
                            <label for="slot-sem">Semester &amp; Year</label>
                            <select id="slot-sem" name="semester">
                                <?php for ($s = 1; $s <= 6; $s++): ?>
                                    <option value="<?= $s ?>" <?= $s === 6 ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterAndYear($s), ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="field" style="margin:0; min-width:220px;">
                            <label for="slot-sub">Subject</label>
                            <select id="slot-sub" name="subject_code">
                                <?php foreach ($allDeptSubjects as $sItem):
                                    $sc = (string) ($sItem['code'] ?? '');
                                    $sn = (string) ($sItem['name'] ?? '');
                                    $ss = (string) ($sItem['semester'] ?? '');
                                ?>
                                    <option value="<?= htmlspecialchars($sc, ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($sc . ' — ' . $sn . ' (Sem ' . $ss . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field" style="margin:0; max-width:160px;">
                            <label for="slot-room">Room / Lab</label>
                            <input type="text" id="slot-room" name="room" placeholder="<?= htmlspecialchars($deptCode . ' 301', ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div>
                            <button type="submit" class="btn btn-primary">Save Slot</button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

        <?php elseif ($tab === 'attendance' && $policy['can_attendance']): ?>
            <h1 class="section-heading">Class &amp; Period Attendance (<?= htmlspecialchars($teacherRole, ENT_QUOTES, 'UTF-8') ?>)</h1>
            <p class="section-sub">Mark attendance for your assigned class/period students on <?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>.</p>

            <div class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:16px;">
                    <input type="hidden" name="tab" value="attendance">
                    <div class="field" style="margin:0; max-width:200px;">
                        <label for="bulk-date">Attendance Date</label>
                        <input type="date" id="bulk-date" name="date" value="<?= htmlspecialchars($attDate, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="field" style="margin:0; max-width:200px;">
                        <label for="bulk-sem">Semester</label>
                        <select id="bulk-sem" name="semester">
                            <option value="">All Accessible</option>
                            <?php foreach ($semestersList as $sVal): ?>
                                <option value="<?= htmlspecialchars($sVal, ENT_QUOTES, 'UTF-8') ?>" <?= $classSemFilter === $sVal ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($sVal, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field" style="margin:0; max-width:210px;">
                        <label for="bulk-period">Period Scope</label>
                        <select id="bulk-period" name="period">
                            <option value="0" <?= $selectedPeriodMark === 0 ? 'selected' : '' ?>>All Periods (P1–P7)</option>
                            <?php for ($p = 1; $p <= 7; $p++): ?>
                                <option value="<?= $p ?>" <?= $selectedPeriodMark === $p ? 'selected' : '' ?>>
                                    Period <?= $p ?> (<?= htmlspecialchars((string) ($periodSlots[$p]['start'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)<?= $ongoingPeriod === $p ? ' · LIVE' : '' ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Sheet</button>
                    </div>
                </form>

                <div style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:16px;">
                    <button type="button" class="btn btn-secondary btn-sm" id="btn-mark-all-p">Mark All Present (P)</button>
                    <button type="button" class="btn btn-secondary btn-sm" id="btn-mark-all-a">Mark All Absent (A)</button>
                </div>

                <form method="POST" action="?tab=attendance&amp;date=<?= urlencode($attDate) ?>&amp;semester=<?= urlencode($classSemFilter) ?>&amp;period=<?= $selectedPeriodMark ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="bulk_attendance">
                    <input type="hidden" name="att_date" value="<?= htmlspecialchars($attDate, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="target_period" value="<?= $selectedPeriodMark ?>">

                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Attendance sheet" style="margin-bottom:18px;">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Student</th>
                                    <th scope="col">Semester</th>
                                    <?php for ($p = 1; $p <= 7; $p++):
                                        if ($selectedPeriodMark > 0 && $selectedPeriodMark !== $p) {
                                            continue;
                                        }
                                    ?>
                                        <th scope="col" class="<?= $ongoingPeriod === $p ? 'tt-active-cell' : '' ?>">
                                            P<?= $p ?> (<?= htmlspecialchars((string) $periodSlots[$p]['start'], ENT_QUOTES, 'UTF-8') ?>)
                                        </th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($filteredClassStudents as $stu):
                                    $rNo = (string) $stu['reg_no'];
                                    $savedDay = $academics['attendance'][$rNo][$attDate] ?? [];
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?></strong><br>
                                            <small style="color:var(--muted);"><?= htmlspecialchars((string) $stu['name'], ENT_QUOTES, 'UTF-8') ?></small>
                                        </td>
                                        <td><?= htmlspecialchars((string) ($stu['semester'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <?php for ($p = 1; $p <= 7; $p++):
                                            if ($selectedPeriodMark > 0 && $selectedPeriodMark !== $p) {
                                                continue;
                                            }
                                            $cur = $savedDay[(string) $p] ?? 'P';
                                        ?>
                                            <td class="<?= $ongoingPeriod === $p ? 'tt-active-cell' : '' ?>">
                                                <select class="att-period-select" name="att[<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?>][<?= $p ?>]" aria-label="<?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?> Period <?= $p ?>" style="min-height:38px; padding:4px 8px; border:1px solid #96a89f; border-radius:8px; background:#fff;">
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

                    <button type="submit" class="btn btn-primary">Save Attendance</button>
                </form>
            </div>

        <?php elseif ($tab === 'monthly_report' && $policy['can_monthly_report']): ?>
            <h1 class="section-heading">Monthly Full Attendance Report</h1>
            <p class="section-sub">Monthly attendance summary for <?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?> students.</p>

            <div class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:18px;">
                    <input type="hidden" name="tab" value="monthly_report">
                    <div class="field" style="margin:0; max-width:220px;">
                        <label for="rep-month">Select Month</label>
                        <input type="month" id="rep-month" name="month" value="<?= htmlspecialchars($reportMonth, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Month</button>
                    </div>
                    <div>
                        <a class="btn btn-primary btn-sm" href="?tab=monthly_report&amp;month=<?= urlencode($reportMonth) ?>&amp;export=csv">Download CSV</a>
                    </div>
                </form>

                <div class="table-wrapper" tabindex="0" role="region" aria-label="Monthly report">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Reg. No</th>
                                <th scope="col">Student Name</th>
                                <th scope="col">Semester</th>
                                <th scope="col">Days</th>
                                <th scope="col">P / L / A</th>
                                <th scope="col">Attended / Total</th>
                                <th scope="col">Monthly %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($scopedStudents as $stu):
                                $rNo = (string) $stu['reg_no'];
                                $mStat = computeMonthlyAttendanceForStudent($rNo, $reportMonth, $academics);
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($rNo, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) $stu['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $stu['semester'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= $mStat['days_count'] ?></td>
                                    <td><?= $mStat['present'] ?>P / <?= $mStat['late'] ?>L / <?= $mStat['absent'] ?>A</td>
                                    <td><?= $mStat['attended'] ?> / <?= $mStat['total_periods'] ?></td>
                                    <td>
                                        <span class="badge <?= $mStat['pct'] >= 75.0 ? 'badge-p' : 'badge-a' ?>">
                                            <?= number_format($mStat['pct'], 1) ?>%
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'marks' && $policy['can_marks']): ?>
            <h1 class="section-heading"><?= $teacherRole === 'Lab Assistant' ? 'Lab & Assignment Marks' : 'Internal & Exam Marks' ?></h1>
            <p class="section-sub">Essential aligned courses for <?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?> · Role: <strong><?= htmlspecialchars($teacherRole, ENT_QUOTES, 'UTF-8') ?></strong>.</p>

            <div class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:20px;">
                    <input type="hidden" name="tab" value="marks">
                    <div class="field" style="margin:0; max-width:360px;">
                        <label for="tch-stu">Select Student</label>
                        <select id="tch-stu" name="student">
                            <?php foreach ($scopedStudents as $stu): ?>
                                <option value="<?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>" <?= $selectedStu === $stu['reg_no'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $stu['reg_no'] . ' — ' . $stu['name'] . ' (' . $stu['semester'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Student</button>
                    </div>
                </form>

                <?php if ($selectedStu !== ''): ?>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Student marks table" style="margin-bottom:24px;">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Code</th>
                                    <th scope="col">Essential Subject / Lab</th>
                                    <th scope="col">Sem &amp; Type</th>
                                    <?php if ($teacherRole !== 'Lab Assistant'): ?>
                                        <th scope="col">Series 1 (/20)</th>
                                        <th scope="col">Series 2 (/20)</th>
                                    <?php endif; ?>
                                    <th scope="col">Lab / Assign (/10)</th>
                                    <th scope="col">Save</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($deptSubjects as $sub):
                                    $m = $academics['internals'][$selectedStu][$sub['code']] ?? ['series1' => 0, 'series2' => 0, 'assignment' => 0];
                                ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) $sub['code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) $sub['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="badge badge-info">S<?= htmlspecialchars((string) ($sub['semester'] ?? '-'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string) ($sub['type'] ?? 'Theory'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td colspan="<?= $teacherRole !== 'Lab Assistant' ? '4' : '2' ?>">
                                            <form method="POST" action="?tab=marks&amp;student=<?= urlencode($selectedStu) ?>" class="form-grid-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="save_internal">
                                                <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="subject_code" value="<?= htmlspecialchars((string) $sub['code'], ENT_QUOTES, 'UTF-8') ?>">
                                                <?php if ($teacherRole !== 'Lab Assistant'): ?>
                                                    <input type="number" name="series1" min="0" max="20" value="<?= (int) $m['series1'] ?>" aria-label="Series 1" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                                    <input type="number" name="series2" min="0" max="20" value="<?= (int) $m['series2'] ?>" aria-label="Series 2" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                                <?php endif; ?>
                                                <input type="number" name="assignment" min="0" max="10" value="<?= (int) $m['assignment'] ?>" aria-label="Lab or Assignment Mark" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                                <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($policy['can_exams']): ?>
                        <h2 class="panel-title">Add Exam Schedule / Result Entry (<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>)</h2>
                        <form method="POST" action="?tab=marks&amp;student=<?= urlencode($selectedStu) ?>" class="form-grid-inline">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="add_exam_record">
                            <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="field" style="margin:0;">
                                <label for="t-ex-code">Code</label>
                                <input type="text" id="t-ex-code" name="code" placeholder="4131" required>
                            </div>
                            <div class="field" style="margin:0;">
                                <label for="t-ex-sub">Subject</label>
                                <input type="text" id="t-ex-sub" name="subject" required>
                            </div>
                            <div class="field" style="margin:0;">
                                <label for="t-ex-date">Exam Date</label>
                                <input type="text" id="t-ex-date" name="exam_date" placeholder="2026-12-15" required>
                            </div>
                            <div class="field" style="margin:0;">
                                <label for="t-ex-grade">Grade / Mark</label>
                                <input type="text" id="t-ex-grade" name="grade" value="Pending" required>
                            </div>
                            <div class="field" style="margin:0;">
                                <label for="t-ex-stat">Status</label>
                                <select id="t-ex-stat" name="status">
                                    <option value="Scheduled">Scheduled</option>
                                    <option value="Passed">Passed</option>
                                    <option value="Published">Published</option>
                                </select>
                            </div>
                            <div>
                                <button type="submit" class="btn btn-primary">Save Exam Entry</button>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

        <?php elseif ($tab === 'notes' && $policy['can_notes']): ?>
            <h1 class="section-heading">Parent &amp; Student Remarks</h1>
            <p class="section-sub">Post notices or respond to parent notes for accessible students.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Post New Remark</h2>
                    <form method="POST" action="?tab=notes">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="post_note">
                        <div class="field">
                            <label for="note-stu">Student</label>
                            <select id="note-stu" name="reg_no">
                                <?php foreach ($scopedStudents as $stu): ?>
                                    <option value="<?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $stu['reg_no'] . ' — ' . $stu['name'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="note-cat">Category</label>
                            <select id="note-cat" name="category">
                                <option value="Academic Update">Academic Update</option>
                                <option value="Attendance Alert">Attendance Alert</option>
                                <option value="Lab Notice">Lab Notice</option>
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
                    <h2 class="panel-title">Communication Feed</h2>
                    <?php if (empty($deptNotes)): ?>
                        <p style="color:var(--muted);">No remarks or parent notes yet.</p>
                    <?php else: ?>
                        <div style="display:flex; flex-direction:column; gap:10px;">
                            <?php foreach (array_slice($deptNotes, 0, 20) as $n): ?>
                                <div style="padding:12px 14px; border:1px solid var(--line); border-radius:10px; background:var(--bg);">
                                    <div style="display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                                        <strong><?= htmlspecialchars((string) $n['reg_no'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string) $n['sender_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span class="badge <?= ($n['sender_role'] ?? '') === 'parent' ? 'badge-l' : 'badge-info' ?>">
                                            <?= htmlspecialchars((string) $n['category'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>
                                    <p style="font-size:13.5px;"><?= htmlspecialchars((string) $n['message'], ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($tab === 'profile'): ?>
            <h1 class="section-heading">Faculty Profile &amp; Account Details</h1>
            <p class="section-sub">Your profile photo, role permissions, assigned class/subjects, and sign-out controls.</p>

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
                                <span class="role-pill"><?= htmlspecialchars($teacherRole, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="badge <?= $activeFlag ? 'badge-p' : 'badge-a' ?>">
                                    <?= $activeFlag ? 'Active Account' : 'Inactive' ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <form action="logout.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn btn-danger">Sign Out of Portal</button>
                    </form>
                </div>

                <div class="profile-meta-grid">
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Staff ID</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($teacherStaffId, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Department</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($deptName . ' (' . $deptCode . ')', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Role &amp; Access Level</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($teacherRole, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Assigned Class / Semester</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($assignedClassLabel !== '' ? $assignedClassLabel : ($policy['full_dept_access'] ? 'All Department Classes' : 'Department-Wide'), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Assigned Subject Codes</span>
                        <span class="profile-meta-value"><?= !empty($assignedSubjects) ? htmlspecialchars(implode(', ', $assignedSubjects), ENT_QUOTES, 'UTF-8') : 'Aligned by Role & Semester' ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Mobile Number</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($mobileVal !== '' ? $mobileVal : 'Not Provided', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Login Identifier</span>
                        <span class="profile-meta-value"><?= htmlspecialchars((string) ($auth['identifier'] ?? $teacherStaffId), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span class="profile-meta-label">Account Created</span>
                        <span class="profile-meta-value"><?= htmlspecialchars($createdAtVal !== '' ? date('d M Y, h:i A', strtotime($createdAtVal)) : 'System Account', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
    (() => {
        const allP = document.getElementById('btn-mark-all-p');
        const allA = document.getElementById('btn-mark-all-a');
        const selects = () => Array.from(document.querySelectorAll('.att-period-select'));

        allP?.addEventListener('click', () => {
            selects().forEach((sel) => { sel.value = 'P'; });
        });
        allA?.addEventListener('click', () => {
            selects().forEach((sel) => { sel.value = 'A'; });
        });
    })();
    </script>
</body>

</html>