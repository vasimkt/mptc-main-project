<?php
/**
 * Advanced Master Timetable Management, Conflict Detection, Live Period Tracking,
 * Role-Scoped Views (Admin, HOD, Teacher, Student), and Monthly Calendar Engine.
 */

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/academics.php';

function ttDayNames(): array
{
    return [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];
}

function ttTimeToMinutes(string $hhmm): int
{
    if (preg_match('/^(\d{1,2}):(\d{2})/', trim($hhmm), $m)) {
        return ((int) $m[1] * 60) + (int) $m[2];
    }
    return -1;
}

function ttDefaultPeriodSlots(): array
{
    $base = getPeriodSlots();
    $out = [];
    foreach ($base as $num => $slot) {
        $out[(string) $num] = [
            'period' => (int) $num,
            'label' => (string) ($slot['label'] ?? ('Period ' . $num)),
            'short' => (string) ($slot['short'] ?? ('P' . $num)),
            'start' => (string) ($slot['start'] ?? '09:00'),
            'end' => (string) ($slot['end'] ?? '09:50'),
        ];
    }
    return $out;
}

/**
 * Shared Rooms / Classrooms / Examination Halls Store (`data/rooms.json.php`).
 */
function getClassrooms(bool $onlyAvailable = false): array
{
    $rooms = storeRead('rooms', []);
    if (empty($rooms)) {
        // Initialize non-destructively from existing configured labs (no fake data)
        $acad = storeRead('academics', []);
        foreach ($acad['labs'] ?? [] as $lb) {
            $code = strtoupper(trim((string) ($lb['code'] ?? '')));
            if ($code === '') {
                continue;
            }
            $cap = max(1, (int) ($lb['capacity'] ?? 30));
            $cols = 6;
            $rows = max(1, (int) ceil($cap / $cols));
            $rooms[] = [
                'id' => 'rm-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $code)),
                'room_code' => $code,
                'room_name' => (string) ($lb['name'] ?? $code),
                'building_name' => 'Academic Block',
                'floor_number' => '1st Floor',
                'department' => normalizeDeptCode((string) ($lb['department'] ?? '')),
                'room_type' => 'Lab',
                'rows' => $rows,
                'cols' => $cols,
                'seats_per_row' => 1,
                'total_seats' => $cap,
                'available' => (bool) ($lb['active'] ?? true),
                'room_location' => (string) ($lb['room_no'] ?? $code),
                'updated_at' => date('c'),
            ];
        }
        if (!empty($rooms)) {
            storeWrite('rooms', $rooms);
        }
    }

    if ($onlyAvailable) {
        return array_values(array_filter($rooms, static fn($r) => !empty($r['available'])));
    }
    return array_values($rooms);
}

function saveClassroomRecord(array $input): array
{
    $roomCode = strtoupper(trim((string) ($input['room_code'] ?? '')));
    $roomName = trim((string) ($input['room_name'] ?? ''));
    $building = trim((string) ($input['building_name'] ?? 'Main Block')) ?: 'Main Block';
    $floor = trim((string) ($input['floor_number'] ?? 'Ground Floor')) ?: 'Ground Floor';
    $dept = normalizeDeptCode((string) ($input['department'] ?? ''));
    $roomType = in_array($input['room_type'] ?? '', ['Classroom', 'Lab', 'Drawing Hall', 'Auditorium', 'Seminar Hall'], true)
        ? $input['room_type']
        : 'Classroom';
    $rows = max(1, min(30, (int) ($input['rows'] ?? 5)));
    $cols = max(1, min(20, (int) ($input['cols'] ?? 6)));
    $seatsPerBench = max(1, min(4, (int) ($input['seats_per_row'] ?? 1)));
    $calcSeats = $rows * $cols * $seatsPerBench;
    $totalSeats = max(1, min($calcSeats, (int) ($input['total_seats'] ?? $calcSeats)));
    $available = isset($input['available']) ? (bool) $input['available'] : true;
    $origId = trim((string) ($input['room_id'] ?? ''));

    if ($roomCode === '' || strlen($roomName) < 2) {
        return ['ok' => false, 'error' => 'Room number/code and room name are required.'];
    }

    $dupError = '';
    storeUpdate('rooms', static function (array $rooms) use (
        $origId, $roomCode, $roomName, $building, $floor, $dept, $roomType,
        $rows, $cols, $seatsPerBench, $totalSeats, $available, &$dupError
    ): array {
        $targetId = $origId !== '' ? $origId : ('rm-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $roomCode)));
        foreach ($rooms as $r) {
            if (strcasecmp((string) ($r['room_code'] ?? ''), $roomCode) === 0 && ($r['id'] ?? '') !== $origId) {
                if ($origId !== '' || ($r['id'] ?? '') !== $targetId) {
                    $dupError = "Room code {$roomCode} already exists.";
                    return $rooms;
                }
            }
        }
        $record = [
            'id' => $targetId,
            'room_code' => $roomCode,
            'room_name' => $roomName,
            'building_name' => $building,
            'floor_number' => $floor,
            'department' => $dept,
            'room_type' => $roomType,
            'rows' => $rows,
            'cols' => $cols,
            'seats_per_row' => $seatsPerBench,
            'total_seats' => $totalSeats,
            'available' => $available,
            'room_location' => "{$building} ({$floor})",
            'updated_at' => date('c'),
        ];
        $updated = false;
        foreach ($rooms as &$existing) {
            if (($existing['id'] ?? '') === $targetId || strcasecmp((string) ($existing['room_code'] ?? ''), $roomCode) === 0) {
                $existing = $record;
                $updated = true;
                break;
            }
        }
        if (!$updated) {
            $rooms[] = $record;
        }
        return $rooms;
    }, getClassrooms());

    if ($dupError !== '') {
        return ['ok' => false, 'error' => $dupError];
    }
    return ['ok' => true, 'error' => ''];
}

function toggleClassroomAvailability(string $roomId): void
{
    storeUpdate('rooms', static function (array $rooms) use ($roomId): array {
        foreach ($rooms as &$r) {
            if (($r['id'] ?? '') === $roomId) {
                $r['available'] = !($r['available'] ?? true);
                $r['updated_at'] = date('c');
                break;
            }
        }
        return $rooms;
    }, getClassrooms());
}

function deleteClassroomRecord(string $roomId): void
{
    storeUpdate('rooms', static function (array $rooms) use ($roomId): array {
        return array_values(array_filter($rooms, static fn($r) => ($r['id'] ?? '') !== $roomId));
    }, getClassrooms());
}

/**
 * Load Master Timetable Store (`data/timetables_v2.json.php`).
 */
function loadTimetableStore(): array
{
    $default = [
        'academic_years' => ['2026-2027'],
        'active_year' => '2026-2027',
        'working_days' => [1, 2, 3, 4, 5],
        'periods' => ttDefaultPeriodSlots(),
        'breaks' => [
            ['label' => 'Morning Break', 'after_period' => 2, 'start' => '10:40', 'end' => '10:55'],
            ['label' => 'Lunch Break', 'after_period' => 4, 'start' => '12:35', 'end' => '13:30'],
            ['label' => 'Afternoon Break', 'after_period' => 6, 'start' => '15:10', 'end' => '15:15'],
        ],
        'divisions' => ['A'],
        'timetables' => [],
    ];
    $store = storeRead('timetables_v2', []);
    if (empty($store) || empty($store['periods'])) {
        storeWrite('timetables_v2', $default);
        return $default;
    }
    if (empty($store['academic_years'])) {
        $store['academic_years'] = ['2026-2027'];
    }
    if (empty($store['active_year'])) {
        $store['active_year'] = $store['academic_years'][0];
    }
    if (empty($store['working_days'])) {
        $store['working_days'] = [1, 2, 3, 4, 5];
    }
    if (empty($store['divisions'])) {
        $store['divisions'] = ['A'];
    }
    return $store;
}

function makeTimetableKey(string $year, string $dept, int $sem, string $div = 'A'): string
{
    $y = trim($year) ?: '2026-2027';
    $d = normalizeDeptCode($dept);
    $s = max(1, min(6, $sem));
    $v = strtoupper(preg_replace('/[^A-Z0-9]/', '', $div)) ?: 'A';
    return "{$y}|{$d}|{$s}|{$v}";
}

function saveMasterTimetableConfig(array $workingDays, array $periodsInput, array $breaksInput, string $academicYear, string $divisionInput = ''): array
{
    $cleanDays = array_values(array_unique(array_filter(array_map('intval', $workingDays), static fn($d) => $d >= 1 && $d <= 6)));
    sort($cleanDays);
    if (empty($cleanDays)) {
        return ['ok' => false, 'error' => 'Select at least one working day (Monday–Saturday).'];
    }

    ksort($periodsInput);
    $cleanPeriods = [];
    $prevEnd = -1;
    foreach ($periodsInput as $pKey => $row) {
        $pNum = (int) $pKey;
        if ($pNum < 1 || $pNum > 10) {
            continue;
        }
        $sStr = trim((string) ($row['start'] ?? ''));
        $eStr = trim((string) ($row['end'] ?? ''));
        $sMin = ttTimeToMinutes($sStr);
        $eMin = ttTimeToMinutes($eStr);
        if ($sMin < 0 || $eMin < 0 || $eMin <= $sMin) {
            return ['ok' => false, 'error' => "Invalid timing for Period {$pNum}: End time must be after Start time."];
        }
        if ($prevEnd > 0 && $sMin < $prevEnd) {
            return ['ok' => false, 'error' => "Period {$pNum} overlaps with the previous period."];
        }
        $prevEnd = $eMin;
        $cleanPeriods[(string) $pNum] = [
            'period' => $pNum,
            'label' => trim((string) ($row['label'] ?? "Period {$pNum}")) ?: "Period {$pNum}",
            'short' => 'P' . $pNum,
            'start' => $sStr,
            'end' => $eStr,
        ];
    }

    if (empty($cleanPeriods)) {
        return ['ok' => false, 'error' => 'Configure at least one valid period slot.'];
    }

    $year = trim($academicYear) ?: '2026-2027';
    $newDiv = strtoupper(preg_replace('/[^A-Z0-9]/', '', $divisionInput));

    storeUpdate('timetables_v2', static function (array $tt) use ($cleanDays, $cleanPeriods, $breaksInput, $year, $newDiv): array {
        $years = $tt['academic_years'] ?? ['2026-2027'];
        if (!in_array($year, $years, true)) {
            $years[] = $year;
        }
        $tt['academic_years'] = array_values(array_unique($years));
        $tt['active_year'] = $year;
        $tt['working_days'] = $cleanDays;
        $tt['periods'] = $cleanPeriods;
        if (!empty($breaksInput)) {
            $tt['breaks'] = $breaksInput;
        }
        if ($newDiv !== '') {
            $divs = $tt['divisions'] ?? ['A'];
            if (!in_array($newDiv, $divs, true)) {
                $divs[] = $newDiv;
            }
            $tt['divisions'] = array_values(array_unique($divs));
        }
        return $tt;
    }, loadTimetableStore());

    return ['ok' => true, 'error' => ''];
}

/**
 * Conflict detection across ALL departments, classes, teachers, and classrooms.
 */
function detectTimetableSlotConflict(
    array $ttStore,
    string $year,
    string $dept,
    int $sem,
    string $div,
    int $day,
    int $period,
    string $staffId,
    string $roomCode,
    string $batchCode = 'ALL',
    string $subjectCode = '',
    array $users = [],
    array $academics = []
): array {
    $conflicts = [];
    $warnings = [];
    $targetKey = makeTimetableKey($year, $dept, $sem, $div);

    if (!isset($ttStore['periods'][(string) $period])) {
        $conflicts[] = "Period {$period} is not configured in the college timetable settings.";
    }
    if (!in_array($day, $ttStore['working_days'] ?? [1, 2, 3, 4, 5], true)) {
        $dayName = ttDayNames()[$day] ?? "Day {$day}";
        $conflicts[] = "{$dayName} is not configured as a working day.";
    }

    // Teacher subject qualification/assignment notice (when teacher has explicit subject list)
    if ($staffId !== '' && $subjectCode !== '' && !empty($users['teachers'])) {
        foreach ($users['teachers'] as $t) {
            if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                $subs = array_map('strtoupper', (array) ($t['subjects'] ?? []));
                $assignedCodes = [];
                foreach ($academics['teacher_assignments'] ?? [] as $asg) {
                    if (strcasecmp((string) ($asg['staff_id'] ?? ''), $staffId) === 0) {
                        $assignedCodes[] = strtoupper((string) ($asg['subject_code'] ?? ''));
                    }
                }
                $known = array_unique(array_merge($subs, $assignedCodes));
                if (!empty($known) && !in_array(strtoupper($subjectCode), $known, true)) {
                    $warnings[] = "Note: {$staffId} did not previously have {$subjectCode} in their subject assignment list.";
                }
                break;
            }
        }
    }

    foreach ($ttStore['timetables'] ?? [] as $ttKey => $ttObj) {
        $parts = explode('|', (string) $ttKey);
        if (($parts[0] ?? '') !== $year) {
            continue;
        }
        $slotEntries = $ttObj['slots'][(string) $day][(string) $period] ?? [];
        if (!is_array($slotEntries)) {
            continue;
        }
        foreach ($slotEntries as $entry) {
            $eStaff = strtoupper((string) ($entry['staff_id'] ?? ''));
            $eRoom = strtoupper((string) ($entry['room_code'] ?? ''));
            $eBatch = strtoupper((string) ($entry['batch'] ?? 'ALL'));
            $classLabel = ($parts[1] ?? '') . '-S' . ($parts[2] ?? '') . ' (' . ($parts[3] ?? 'A') . ')';

            if ($ttKey === $targetKey) {
                if ($eBatch === $batchCode || $eBatch === 'ALL' || $batchCode === 'ALL') {
                    // Updating the exact same class+batch slot overwrites cleanly, only conflict if another batch overlaps with ALL
                    if ($eBatch !== $batchCode) {
                        $conflicts[] = "Class {$classLabel} already has batch {$eBatch} scheduled in Day {$day} P{$period}.";
                    }
                }
                continue;
            }

            if ($staffId !== '' && strcasecmp($eStaff, $staffId) === 0) {
                $conflicts[] = "Teacher conflict: {$staffId} is already assigned to {$classLabel} during Day {$day} Period {$period}.";
            }
            if ($roomCode !== '' && strcasecmp($eRoom, $roomCode) === 0) {
                $conflicts[] = "Classroom conflict: Room {$roomCode} is already occupied by {$classLabel} during Day {$day} Period {$period}.";
            }
        }
    }

    return ['ok' => empty($conflicts), 'conflicts' => $conflicts, 'warnings' => $warnings];
}

function saveMasterTimetableSlot(array $input, string $actorId, array $users, array $academics): array
{
    $year = trim((string) ($input['academic_year'] ?? '2026-2027')) ?: '2026-2027';
    $dept = normalizeDeptCode((string) ($input['department'] ?? 'CT'));
    $sem = max(1, min(6, (int) ($input['semester'] ?? 1)));
    $div = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) ($input['division'] ?? 'A'))) ?: 'A';
    $day = (int) ($input['day'] ?? 1);
    $period = (int) ($input['period'] ?? 1);
    $subCode = strtoupper(trim((string) ($input['subject_code'] ?? '')));
    $staffId = strtoupper(trim((string) ($input['staff_id'] ?? '')));
    $roomCode = strtoupper(trim((string) ($input['room_code'] ?? '')));
    $batchCode = strtoupper(trim((string) ($input['batch'] ?? 'ALL'))) ?: 'ALL';

    if ($subCode === '' || $staffId === '') {
        return ['ok' => false, 'error' => 'Subject and Teacher are required to schedule a period.'];
    }

    $ttStore = loadTimetableStore();
    $chk = detectTimetableSlotConflict($ttStore, $year, $dept, $sem, $div, $day, $period, $staffId, $roomCode, $batchCode, $subCode, $users, $academics);
    if (!$chk['ok']) {
        return ['ok' => false, 'error' => implode(' ', $chk['conflicts'])];
    }

    $subMeta = findSubjectMeta($dept, $subCode, $academics);
    $subName = (string) ($subMeta['name'] ?? $subCode);
    $subType = (string) ($subMeta['type'] ?? 'Theory');
    $teacherName = $staffId;
    foreach ($users['teachers'] ?? [] as $t) {
        if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
            $teacherName = (string) ($t['full_name'] ?? $t['name'] ?? $staffId);
            break;
        }
    }

    $key = makeTimetableKey($year, $dept, $sem, $div);
    storeUpdate('timetables_v2', static function (array $store) use (
        $key, $year, $dept, $sem, $div, $day, $period, $subCode, $subName, $subType, $staffId, $teacherName, $roomCode, $batchCode, $actorId
    ): array {
        if (!isset($store['timetables'][$key])) {
            $store['timetables'][$key] = [
                'key' => $key,
                'academic_year' => $year,
                'department' => $dept,
                'semester' => $sem,
                'division' => $div,
                'status' => 'draft',
                'published_by' => '',
                'published_at' => '',
                'updated_at' => date('c'),
                'slots' => [],
            ];
        }
        $entries = $store['timetables'][$key]['slots'][(string) $day][(string) $period] ?? [];
        $entries = array_values(array_filter($entries, static fn($e) => strtoupper((string) ($e['batch'] ?? 'ALL')) !== $batchCode));
        $entries[] = [
            'subject_code' => $subCode,
            'subject_name' => $subName,
            'type' => $subType,
            'staff_id' => $staffId,
            'teacher_name' => $teacherName,
            'room_code' => $roomCode,
            'batch' => $batchCode,
            'updated_by' => $actorId,
        ];
        $store['timetables'][$key]['slots'][(string) $day][(string) $period] = $entries;
        $store['timetables'][$key]['updated_at'] = date('c');
        return $store;
    }, $ttStore);

    // Automatically link teacher to subject assignment if not already present so attendance/marks follow cleanly
    storeUpdate('academics', static function (array $acad) use ($staffId, $dept, $sem, $subCode, $batchCode, $actorId): array {
        $asgs = $acad['teacher_assignments'] ?? [];
        $asgId = 'ta-' . substr(md5("{$staffId}|{$dept}|{$sem}|{$subCode}|{$batchCode}"), 0, 8);
        $exists = false;
        foreach ($asgs as $a) {
            if (($a['id'] ?? '') === $asgId) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            $asgs[] = [
                'id' => $asgId,
                'staff_id' => $staffId,
                'department' => $dept,
                'semester' => $sem,
                'class_id' => makeClassId($dept, $sem),
                'subject_code' => $subCode,
                'batch' => $batchCode,
                'assigned_by' => $actorId,
                'created_at' => date('c'),
            ];
            $acad['teacher_assignments'] = $asgs;
        }
        return $acad;
    });

    return [
        'ok' => true,
        'error' => '',
        'warnings' => $chk['warnings'],
        'message' => "Scheduled {$subCode} ({$teacherName}" . ($roomCode !== '' ? " · {$roomCode}" : '') . ") on " . (ttDayNames()[$day] ?? "Day {$day}") . " Period {$period}.",
    ];
}

function removeMasterTimetableSlot(string $key, int $day, int $period, string $batch = ''): void
{
    storeUpdate('timetables_v2', static function (array $store) use ($key, $day, $period, $batch): array {
        if (!isset($store['timetables'][$key]['slots'][(string) $day][(string) $period])) {
            return $store;
        }
        if ($batch === '') {
            unset($store['timetables'][$key]['slots'][(string) $day][(string) $period]);
        } else {
            $store['timetables'][$key]['slots'][(string) $day][(string) $period] = array_values(array_filter(
                $store['timetables'][$key]['slots'][(string) $day][(string) $period],
                static fn($e) => strtoupper((string) ($e['batch'] ?? 'ALL')) !== strtoupper($batch)
            ));
            if (empty($store['timetables'][$key]['slots'][(string) $day][(string) $period])) {
                unset($store['timetables'][$key]['slots'][(string) $day][(string) $period]);
            }
        }
        $store['timetables'][$key]['updated_at'] = date('c');
        return $store;
    }, loadTimetableStore());
}

function setMasterTimetablePublishStatus(string $key, bool $publish, string $actorId): void
{
    storeUpdate('timetables_v2', static function (array $store) use ($key, $publish, $actorId): array {
        if (isset($store['timetables'][$key])) {
            $store['timetables'][$key]['status'] = $publish ? 'published' : 'draft';
            $store['timetables'][$key]['published_by'] = $publish ? $actorId : '';
            $store['timetables'][$key]['published_at'] = $publish ? date('c') : '';
            $store['timetables'][$key]['updated_at'] = date('c');
        }
        return $store;
    }, loadTimetableStore());
}

function deleteMasterTimetable(string $key): void
{
    storeUpdate('timetables_v2', static function (array $store) use ($key): array {
        unset($store['timetables'][$key]);
        return $store;
    }, loadTimetableStore());
}

/**
 * Determine current day, active period number, remaining minutes, and period timeline from live clock.
 */
function getLiveClockPeriodState(array $ttStore, ?DateTimeImmutable $now = null): array
{
    $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
    $dow = (int) $now->format('N');
    $nowMin = ((int) $now->format('H') * 60) + (int) $now->format('i');
    $workingDays = $ttStore['working_days'] ?? [1, 2, 3, 4, 5];
    $periods = $ttStore['periods'] ?? ttDefaultPeriodSlots();
    ksort($periods, SORT_NUMERIC);

    $isWorkingDay = in_array($dow, $workingDays, true);
    $currentPeriod = null;
    $remainingMins = 0;
    $nextPeriod = null;

    if ($isWorkingDay) {
        foreach ($periods as $pStr => $slot) {
            $pNum = (int) $pStr;
            $sMin = ttTimeToMinutes((string) ($slot['start'] ?? ''));
            $eMin = ttTimeToMinutes((string) ($slot['end'] ?? ''));
            if ($sMin < 0 || $eMin <= $sMin) {
                continue;
            }
            if ($nowMin >= $sMin && $nowMin < $eMin) {
                $currentPeriod = $pNum;
                $remainingMins = $eMin - $nowMin;
            } elseif ($nowMin < $sMin && $nextPeriod === null) {
                $nextPeriod = $pNum;
            }
        }
    }

    return [
        'date' => $now->format('Y-m-d'),
        'date_label' => $now->format('l, d M Y'),
        'time_label' => $now->format('h:i A'),
        'dow' => $dow,
        'is_working_day' => $isWorkingDay,
        'now_min' => $nowMin,
        'current_period' => $currentPeriod,
        'remaining_minutes' => $remainingMins,
        'next_period' => $nextPeriod,
    ];
}

/**
 * Build monthly calendar days mapped against configured weekly schedule.
 */
function buildMonthlyTimetableGrid(array $ttStore, array $weeklyScheduleByDay, string $yearMonth = ''): array
{
    $ym = preg_match('/^\d{4}-\d{2}$/', $yearMonth) ? $yearMonth : date('Y-m');
    $firstDay = new DateTimeImmutable($ym . '-01', new DateTimeZone('Asia/Kolkata'));
    $daysInMonth = (int) $firstDay->format('t');
    $startDow = (int) $firstDay->format('N'); // 1=Mon..7=Sun
    $workingDays = $ttStore['working_days'] ?? [1, 2, 3, 4, 5];

    $cells = [];
    for ($pad = 1; $pad < $startDow; $pad++) {
        $cells[] = null;
    }
    for ($d = 1; $d <= $daysInMonth; $d++) {
        $dt = $firstDay->modify('+' . ($d - 1) . ' days');
        $dow = (int) $dt->format('N');
        $isWork = in_array($dow, $workingDays, true);
        $sessions = $isWork ? ($weeklyScheduleByDay[$dow] ?? []) : [];
        ksort($sessions, SORT_NUMERIC);
        $cells[] = [
            'day' => $d,
            'date' => $dt->format('Y-m-d'),
            'dow' => $dow,
            'is_working_day' => $isWork,
            'sessions' => $sessions,
        ];
    }
    return ['month_label' => $firstDay->format('F Y'), 'year_month' => $ym, 'cells' => $cells];
}

/**
 * Teacher Individual Timetable & Live Period Bundle.
 */
function getTeacherTimetableBundle(string $staffId, string $academicYear = '', string $yearMonth = '', bool $publishedOnly = false): array
{
    $ttStore = loadTimetableStore();
    $year = $academicYear !== '' ? $academicYear : ($ttStore['active_year'] ?? '2026-2027');
    $periods = $ttStore['periods'] ?? ttDefaultPeriodSlots();
    $workingDays = $ttStore['working_days'] ?? [1, 2, 3, 4, 5];
    ksort($periods, SORT_NUMERIC);

    $weekly = [];
    $assignedSubjects = [];
    $assignedClasses = [];
    $overlaps = [];

    foreach ($workingDays as $d) {
        $weekly[$d] = [];
    }

    foreach ($ttStore['timetables'] ?? [] as $ttKey => $ttObj) {
        if (($ttObj['academic_year'] ?? '') !== $year) {
            continue;
        }
        if ($publishedOnly && ($ttObj['status'] ?? 'draft') !== 'published') {
            continue;
        }
        $dept = (string) ($ttObj['department'] ?? '');
        $sem = (int) ($ttObj['semester'] ?? 1);
        $div = (string) ($ttObj['division'] ?? 'A');
        $classLabel = "{$dept} Sem {$sem} ({$div})";

        foreach ($ttObj['slots'] ?? [] as $dStr => $pMap) {
            $d = (int) $dStr;
            if (!in_array($d, $workingDays, true)) {
                continue;
            }
            foreach ($pMap as $pStr => $entries) {
                $p = (int) $pStr;
                foreach ($entries as $e) {
                    if (strcasecmp((string) ($e['staff_id'] ?? ''), $staffId) !== 0) {
                        continue;
                    }
                    $slotInfo = $periods[(string) $p] ?? ['start' => '', 'end' => '', 'label' => "Period {$p}"];
                    $item = [
                        'day' => $d,
                        'period' => $p,
                        'start' => (string) ($slotInfo['start'] ?? ''),
                        'end' => (string) ($slotInfo['end'] ?? ''),
                        'department' => $dept,
                        'semester' => $sem,
                        'division' => $div,
                        'class_label' => $classLabel,
                        'batch' => (string) ($e['batch'] ?? 'ALL'),
                        'subject_code' => (string) ($e['subject_code'] ?? ''),
                        'subject_name' => (string) ($e['subject_name'] ?? ''),
                        'room_code' => (string) ($e['room_code'] ?? 'TBD'),
                        'type' => (string) ($e['type'] ?? 'Theory'),
                        'status' => (string) ($ttObj['status'] ?? 'draft'),
                    ];
                    if (isset($weekly[$d][$p])) {
                        $overlaps[] = "Overlap on " . (ttDayNames()[$d] ?? "Day {$d}") . " P{$p}: {$weekly[$d][$p]['class_label']} & {$classLabel}";
                    }
                    $weekly[$d][$p] = $item;
                    $assignedSubjects[$item['subject_code']] = $item['subject_code'] . ' — ' . $item['subject_name'];
                    $assignedClasses[$classLabel] = $classLabel;
                }
            }
        }
    }

    $clock = getLiveClockPeriodState($ttStore);
    $todayDow = $clock['dow'];
    $todayClasses = $clock['is_working_day'] ? ($weekly[$todayDow] ?? []) : [];
    ksort($todayClasses, SORT_NUMERIC);

    $currentClass = ($clock['current_period'] !== null && isset($todayClasses[$clock['current_period']]))
        ? $todayClasses[$clock['current_period']]
        : null;

    $completedToday = [];
    $upcomingToday = [];
    $freePeriodsToday = [];
    $nextClass = null;

    if ($clock['is_working_day']) {
        foreach ($periods as $pStr => $slotMeta) {
            $pNum = (int) $pStr;
            $sMin = ttTimeToMinutes((string) ($slotMeta['start'] ?? ''));
            $eMin = ttTimeToMinutes((string) ($slotMeta['end'] ?? ''));
            if (isset($todayClasses[$pNum])) {
                if ($eMin > 0 && $eMin <= $clock['now_min']) {
                    $completedToday[] = $todayClasses[$pNum];
                } elseif ($pNum !== $clock['current_period']) {
                    $upcomingToday[] = $todayClasses[$pNum];
                    if ($nextClass === null && $sMin >= $clock['now_min']) {
                        $nextClass = $todayClasses[$pNum];
                    }
                }
            } else {
                $freePeriodsToday[] = array_merge($slotMeta, ['period' => $pNum]);
            }
        }
    }

    // Weekly free periods count
    $weeklyFree = [];
    foreach ($workingDays as $d) {
        $weeklyFree[$d] = [];
        foreach (array_keys($periods) as $pStr) {
            $pNum = (int) $pStr;
            if (!isset($weekly[$d][$pNum])) {
                $weeklyFree[$d][] = $pNum;
            }
        }
    }

    return [
        'academic_year' => $year,
        'periods' => $periods,
        'working_days' => $workingDays,
        'weekly' => $weekly,
        'weekly_free' => $weeklyFree,
        'monthly' => buildMonthlyTimetableGrid($ttStore, $weekly, $yearMonth),
        'assigned_subjects' => array_values($assignedSubjects),
        'assigned_classes' => array_values($assignedClasses),
        'overlaps' => $overlaps,
        'clock' => $clock,
        'today_classes' => $todayClasses,
        'current_class' => $currentClass,
        'next_class' => $nextClass,
        'completed_today' => $completedToday,
        'upcoming_today' => $upcomingToday,
        'free_periods_today' => $freePeriodsToday,
    ];
}

/**
 * HOD Complete Department Timetable + Live Monitor (strictly scoped to $deptCode).
 */
function getHODDepartmentTimetableBundle(string $deptCode, array $users, array $filters = []): array
{
    $normDept = normalizeDeptCode($deptCode);
    $ttStore = loadTimetableStore();
    $year = trim((string) ($filters['academic_year'] ?? '')) ?: ($ttStore['active_year'] ?? '2026-2027');
    $fSem = (int) ($filters['semester'] ?? 0);
    $fDiv = strtoupper(trim((string) ($filters['division'] ?? '')));
    $fTeacher = strtoupper(trim((string) ($filters['teacher'] ?? '')));
    $fSubject = strtoupper(trim((string) ($filters['subject'] ?? '')));
    $fDay = (int) ($filters['day'] ?? 0);
    $fPeriod = (int) ($filters['period'] ?? 0);

    $periods = $ttStore['periods'] ?? ttDefaultPeriodSlots();
    ksort($periods, SORT_NUMERIC);
    $workingDays = $ttStore['working_days'] ?? [1, 2, 3, 4, 5];
    $clock = getLiveClockPeriodState($ttStore);

    $deptTeachers = array_values(array_filter(
        $users['teachers'] ?? [],
        static fn($t) => normalizeDeptCode((string) ($t['department'] ?? '')) === $normDept && ($t['active'] ?? true)
    ));

    $flatRows = [];
    $classTimetables = [];
    $liveRunningClasses = [];
    $occupiedRooms = [];
    $busyTeachers = [];
    $scheduledClassesNow = [];

    foreach ($ttStore['timetables'] ?? [] as $ttKey => $ttObj) {
        if (($ttObj['academic_year'] ?? '') !== $year) {
            continue;
        }
        if (normalizeDeptCode((string) ($ttObj['department'] ?? '')) !== $normDept) {
            continue;
        }
        $sem = (int) ($ttObj['semester'] ?? 1);
        $div = (string) ($ttObj['division'] ?? 'A');
        $classLabel = "{$normDept}-S{$sem} ({$div})";

        $classTimetables[$ttKey] = $ttObj;

        foreach ($ttObj['slots'] ?? [] as $dStr => $pMap) {
            $d = (int) $dStr;
            foreach ($pMap as $pStr => $entries) {
                $p = (int) $pStr;
                $slotMeta = $periods[(string) $p] ?? ['start' => '', 'end' => ''];
                foreach ($entries as $e) {
                    if ($clock['is_working_day'] && $clock['current_period'] !== null && $d === $clock['dow'] && $p === $clock['current_period']) {
                        $liveRunningClasses[] = array_merge($e, [
                            'class_label' => $classLabel,
                            'semester' => $sem,
                            'division' => $div,
                            'period' => $p,
                            'start' => $slotMeta['start'] ?? '',
                            'end' => $slotMeta['end'] ?? '',
                        ]);
                        if (!empty($e['room_code'])) {
                            $occupiedRooms[(string) $e['room_code']] = $classLabel;
                        }
                        if (!empty($e['staff_id'])) {
                            $busyTeachers[strtoupper((string) $e['staff_id'])] = $classLabel;
                        }
                        $scheduledClassesNow[$classLabel] = true;
                    }

                    if ($fSem > 0 && $sem !== $fSem) continue;
                    if ($fDiv !== '' && strcasecmp($div, $fDiv) !== 0) continue;
                    if ($fTeacher !== '' && strcasecmp((string) ($e['staff_id'] ?? ''), $fTeacher) !== 0) continue;
                    if ($fSubject !== '' && strcasecmp((string) ($e['subject_code'] ?? ''), $fSubject) !== 0) continue;
                    if ($fDay > 0 && $d !== $fDay) continue;
                    if ($fPeriod > 0 && $p !== $fPeriod) continue;

                    $flatRows[] = [
                        'academic_year' => $year,
                        'department' => $normDept,
                        'semester' => $sem,
                        'division' => $div,
                        'class_label' => $classLabel,
                        'day' => $d,
                        'day_name' => ttDayNames()[$d] ?? "Day {$d}",
                        'period' => $p,
                        'time' => ($slotMeta['start'] ?? '') . ' – ' . ($slotMeta['end'] ?? ''),
                        'subject_code' => (string) ($e['subject_code'] ?? ''),
                        'subject_name' => (string) ($e['subject_name'] ?? ''),
                        'staff_id' => (string) ($e['staff_id'] ?? ''),
                        'teacher_name' => (string) ($e['teacher_name'] ?? ''),
                        'room_code' => (string) ($e['room_code'] ?? ''),
                        'batch' => (string) ($e['batch'] ?? 'ALL'),
                        'status' => (string) ($ttObj['status'] ?? 'draft'),
                    ];
                }
            }
        }
    }

    usort($flatRows, static fn($a, $b) => [$a['semester'], $a['day'], $a['period']] <=> [$b['semester'], $b['day'], $b['period']]);

    $freeTeachersNow = [];
    foreach ($deptTeachers as $dt) {
        $sid = strtoupper((string) ($dt['staff_id'] ?? ''));
        if (!isset($busyTeachers[$sid])) {
            $freeTeachersNow[] = $dt;
        }
    }

    $unscheduledClassesNow = [];
    foreach ($classTimetables as $ttObj) {
        $lbl = $normDept . '-S' . ($ttObj['semester'] ?? 1) . ' (' . ($ttObj['division'] ?? 'A') . ')';
        if (!isset($scheduledClassesNow[$lbl])) {
            $unscheduledClassesNow[] = $lbl;
        }
    }

    return [
        'department' => $normDept,
        'academic_year' => $year,
        'periods' => $periods,
        'working_days' => $workingDays,
        'clock' => $clock,
        'dept_teachers' => $deptTeachers,
        'class_timetables' => $classTimetables,
        'filtered_rows' => $flatRows,
        'live_running' => $liveRunningClasses,
        'occupied_rooms' => $occupiedRooms,
        'free_teachers' => $freeTeachersNow,
        'unscheduled_classes' => $unscheduledClassesNow,
    ];
}

/**
 * Student Published Class Timetable (Daily, Weekly, Monthly).
 */
function getStudentPublishedTimetable(string $deptCode, int $sem, string $division = 'A', string $yearMonth = ''): array
{
    $normDept = normalizeDeptCode($deptCode);
    $div = strtoupper(trim($division)) ?: 'A';
    $ttStore = loadTimetableStore();
    $year = $ttStore['active_year'] ?? '2026-2027';
    $periods = $ttStore['periods'] ?? ttDefaultPeriodSlots();
    $workingDays = $ttStore['working_days'] ?? [1, 2, 3, 4, 5];
    ksort($periods, SORT_NUMERIC);

    $key = makeTimetableKey($year, $normDept, $sem, $div);
    $ttObj = $ttStore['timetables'][$key] ?? null;
    $isPublished = $ttObj && (($ttObj['status'] ?? 'draft') === 'published');

    $weekly = [];
    foreach ($workingDays as $d) {
        $weekly[$d] = [];
        if ($isPublished) {
            foreach ($ttObj['slots'][(string) $d] ?? [] as $pStr => $entries) {
                $p = (int) $pStr;
                $first = $entries[0] ?? null;
                if ($first) {
                    $slotInfo = $periods[(string) $p] ?? ['start' => '', 'end' => ''];
                    $weekly[$d][$p] = [
                        'period' => $p,
                        'start' => (string) ($slotInfo['start'] ?? ''),
                        'end' => (string) ($slotInfo['end'] ?? ''),
                        'code' => (string) ($first['subject_code'] ?? ''),
                        'subject' => (string) ($first['subject_name'] ?? ''),
                        'teacher' => (string) ($first['teacher_name'] ?? ''),
                        'room' => (string) ($first['room_code'] ?? 'TBD'),
                        'type' => (string) ($first['type'] ?? 'Theory'),
                        'entries' => $entries,
                    ];
                }
            }
        }
    }

    $clock = getLiveClockPeriodState($ttStore);
    return [
        'published' => $isPublished,
        'academic_year' => $year,
        'periods' => $periods,
        'working_days' => $workingDays,
        'weekly' => $weekly,
        'monthly' => buildMonthlyTimetableGrid($ttStore, $weekly, $yearMonth),
        'clock' => $clock,
        'today_classes' => $clock['is_working_day'] ? ($weekly[$clock['dow']] ?? []) : [],
    ];
}
