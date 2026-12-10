<?php
/**
 * Advanced Master Timetable Management, Conflict Detection, Live Period Tracking,
 * Role-Scoped Views (Admin, HOD, Teacher, Student), and Monthly Calendar Engine.
 */

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/academics.php';
require_once __DIR__ . '/db_sync.php';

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

function formatStudyYearNumber(int $semester): int
{
    if ($semester <= 2) {
        return 1;
    }
    if ($semester <= 4) {
        return 2;
    }
    return 3;
}

function formatStudyYearLabel(int $semester): string
{
    return match (formatStudyYearNumber($semester)) {
        1 => 'First Year',
        2 => 'Second Year',
        default => 'Third Year',
    };
}

function getEffectivePeriodsAndBreaks(array $ttStore, int $studyYear = 0): array
{
    $periods = $ttStore['periods'] ?? ttDefaultPeriodSlots();
    $breaks = $ttStore['breaks'] ?? [];
    if ($studyYear >= 1 && $studyYear <= 3) {
        $ys = $ttStore['year_schedules'][(string) $studyYear] ?? null;
        if (is_array($ys) && !empty($ys['periods'])) {
            $periods = $ys['periods'];
            if (isset($ys['breaks'])) {
                $breaks = $ys['breaks'];
            }
        }
    }
    ksort($periods, SORT_NUMERIC);
    return ['periods' => $periods, 'breaks' => array_values($breaks)];
}

function buildDailyTimelineWithBreaks(array $periods, array $breaks): array
{
    ksort($periods, SORT_NUMERIC);
    $timeline = [];
    $usedBreaks = [];

    foreach ($periods as $pStr => $slot) {
        $pNum = (int) $pStr;
        $timeline[] = [
            'kind' => 'period',
            'period' => $pNum,
            'label' => (string) ($slot['label'] ?? "Period {$pNum}"),
            'short' => (string) ($slot['short'] ?? "P{$pNum}"),
            'start' => (string) ($slot['start'] ?? ''),
            'end' => (string) ($slot['end'] ?? ''),
        ];
        foreach ($breaks as $bIdx => $bk) {
            if ((int) ($bk['after_period'] ?? 0) === $pNum) {
                $usedBreaks[$bIdx] = true;
                $timeline[] = [
                    'kind' => 'break',
                    'after_period' => $pNum,
                    'label' => (string) ($bk['label'] ?? 'Break'),
                    'start' => (string) ($bk['start'] ?? ''),
                    'end' => (string) ($bk['end'] ?? ''),
                ];
            }
        }
    }
    foreach ($breaks as $bIdx => $bk) {
        if (!isset($usedBreaks[$bIdx]) && !empty($bk['start'])) {
            $timeline[] = [
                'kind' => 'break',
                'after_period' => (int) ($bk['after_period'] ?? 0),
                'label' => (string) ($bk['label'] ?? 'Break'),
                'start' => (string) ($bk['start'] ?? ''),
                'end' => (string) ($bk['end'] ?? ''),
            ];
        }
    }
    usort($timeline, static function (array $a, array $b): int {
        $am = ttTimeToMinutes($a['start']);
        $bm = ttTimeToMinutes($b['start']);
        if ($am !== $bm && $am >= 0 && $bm >= 0) {
            return $am <=> $bm;
        }
        return ($a['kind'] === 'period' ? ($a['period'] ?? 0) * 10 : ($a['after_period'] ?? 0) * 10 + 5)
           <=> ($b['kind'] === 'period' ? ($b['period'] ?? 0) * 10 : ($b['after_period'] ?? 0) * 10 + 5);
    });
    return $timeline;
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
            'start' => (string) ($slot['start'] ?? '09:30'),
            'end' => (string) ($slot['end'] ?? '10:25'),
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
    dbRunSync(static function (PDO $pdo) use ($roomCode): void {
        foreach (getClassrooms() as $rm) {
            if (strcasecmp((string) ($rm['room_code'] ?? ''), $roomCode) === 0) {
                dbSyncClassroomRecord($pdo, $rm);
                break;
            }
        }
    });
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
            ['label' => 'Short Break', 'after_period' => 2, 'start' => '11:20', 'end' => '11:30'],
            ['label' => 'Lunch Break', 'after_period' => 3, 'start' => '12:25', 'end' => '13:30'],
            ['label' => 'Short Break', 'after_period' => 5, 'start' => '15:20', 'end' => '15:30'],
        ],
        'divisions' => ['A'],
        'timetables' => [],
    ];
    $store = storeRead('timetables_v2', []);
    // Only create the file when it truly does not exist. A corrupt or partial
    // store must be merged with defaults, never replaced (that would destroy
    // every timetable and publish state).
    if (!is_file(storePath('timetables_v2'))) {
        storeWrite('timetables_v2', $default);
        return $default;
    }
    foreach ($default as $key => $value) {
        if (!isset($store[$key]) || (is_array($store[$key]) && $store[$key] === [] && is_array($value) && $value !== [])) {
            $store[$key] = $value;
        }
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

function saveMasterTimetableConfig(
    array $workingDays,
    array $periodsInput,
    array $breaksInput,
    string $academicYear,
    string $divisionInput = '',
    int $studyYearProfile = 0,
    int $periodCount = 0
): array {
    $cleanDays = array_values(array_unique(array_filter(array_map('intval', $workingDays), static fn($d) => $d >= 1 && $d <= 6)));
    sort($cleanDays);
    if (empty($cleanDays)) {
        return ['ok' => false, 'error' => 'Select at least one working day (Monday–Saturday).'];
    }

    ksort($periodsInput, SORT_NUMERIC);
    $cleanPeriods = [];
    $prevEnd = -1;
    foreach ($periodsInput as $pKey => $row) {
        $pNum = (int) $pKey;
        if ($pNum < 1 || $pNum > 10) {
            continue;
        }
        if ($periodCount >= 1 && $periodCount <= 10 && $pNum > $periodCount) {
            continue;
        }
        $sStr = trim((string) ($row['start'] ?? ''));
        $eStr = trim((string) ($row['end'] ?? ''));
        if ($sStr === '' && $eStr === '') {
            continue;
        }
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

    // Validate break timings against active period slots
    $cleanBreaks = [];
    foreach ($breaksInput as $bk) {
        $bLabel = trim((string) ($bk['label'] ?? 'Break'));
        $bStartStr = trim((string) ($bk['start'] ?? ''));
        $bEndStr = trim((string) ($bk['end'] ?? ''));
        $bAfter = max(1, min(9, (int) ($bk['after_period'] ?? 2)));
        $bS = ttTimeToMinutes($bStartStr);
        $bE = ttTimeToMinutes($bEndStr);
        if ($bS < 0 || $bE <= $bS) {
            return ['ok' => false, 'error' => "Invalid break timing for '{$bLabel}': End time must be after Start time."];
        }
        foreach ($cleanPeriods as $pNumStr => $pMeta) {
            $pS = ttTimeToMinutes((string) $pMeta['start']);
            $pE = ttTimeToMinutes((string) $pMeta['end']);
            if ($pS < $bE && $pE > $bS) {
                return ['ok' => false, 'error' => "Break '{$bLabel}' ({$bStartStr}–{$bEndStr}) overlaps with Period {$pNumStr} ({$pMeta['start']}–{$pMeta['end']})."];
            }
        }
        $cleanBreaks[] = [
            'label' => $bLabel ?: 'Break',
            'after_period' => $bAfter,
            'start' => $bStartStr,
            'end' => $bEndStr,
        ];
    }

    $year = trim($academicYear) ?: '2026-2027';
    $newDiv = strtoupper(preg_replace('/[^A-Z0-9]/', '', $divisionInput));
    $updatedStore = null;

    storeUpdate('timetables_v2', static function (array $tt) use ($cleanDays, $cleanPeriods, $cleanBreaks, $year, $newDiv, $studyYearProfile, &$updatedStore): array {
        $years = $tt['academic_years'] ?? ['2026-2027'];
        if (!in_array($year, $years, true)) {
            $years[] = $year;
        }
        $tt['academic_years'] = array_values(array_unique($years));
        $tt['active_year'] = $year;
        $tt['working_days'] = $cleanDays;
        if ($studyYearProfile >= 1 && $studyYearProfile <= 3) {
            $tt['year_schedules'][(string) $studyYearProfile] = [
                'periods' => $cleanPeriods,
                'breaks' => $cleanBreaks,
            ];
        } else {
            $tt['periods'] = $cleanPeriods;
            if (!empty($cleanBreaks)) {
                $tt['breaks'] = $cleanBreaks;
            }
        }
        if ($newDiv !== '') {
            $divs = $tt['divisions'] ?? ['A'];
            if (!in_array($newDiv, $divs, true)) {
                $divs[] = $newDiv;
            }
            $tt['divisions'] = array_values(array_unique($divs));
        }
        $updatedStore = $tt;
        return $tt;
    }, loadTimetableStore());

    if (is_array($updatedStore)) {
        dbRunSync(static function (PDO $pdo) use ($year, $updatedStore): void {
            dbSyncTimetableConfig(
                $pdo,
                $year,
                $updatedStore['working_days'] ?? [1, 2, 3, 4, 5],
                $updatedStore['periods'] ?? [],
                $updatedStore['breaks'] ?? [],
                'admin',
                $updatedStore['year_schedules'] ?? []
            );
        });
    }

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
    array $academics = [],
    string $startTime = '',
    string $endTime = ''
): array {
    $conflicts = [];
    $warnings = [];
    $targetKey = makeTimetableKey($year, $dept, $sem, $div);
    $studyYr = formatStudyYearNumber($sem);
    $eff = getEffectivePeriodsAndBreaks($ttStore, $studyYr);
    $effPeriods = $eff['periods'];
    $effBreaks = $eff['breaks'];
    $dayName = ttDayNames()[$day] ?? "Day {$day}";

    if (!isset($effPeriods[(string) $period])) {
        $conflicts[] = "Period {$period} is not configured in the college timetable settings.";
    }
    if (!in_array($day, $ttStore['working_days'] ?? [1, 2, 3, 4, 5], true)) {
        $conflicts[] = "{$dayName} is not configured as a working day.";
    }

    $candStart = trim($startTime) !== '' ? trim($startTime) : (string) ($effPeriods[(string) $period]['start'] ?? '');
    $candEnd = trim($endTime) !== '' ? trim($endTime) : (string) ($effPeriods[(string) $period]['end'] ?? '');
    $candSMin = ttTimeToMinutes($candStart);
    $candEMin = ttTimeToMinutes($candEnd);
    if (($startTime !== '' || $endTime !== '') && ($candSMin < 0 || $candEMin <= $candSMin)) {
        $conflicts[] = "Invalid period timings ({$candStart}–{$candEnd}): End time must be strictly after Start time.";
    }

    if ($candSMin >= 0 && $candEMin > $candSMin) {
        foreach ($effBreaks as $bk) {
            $bS = ttTimeToMinutes((string) ($bk['start'] ?? ''));
            $bE = ttTimeToMinutes((string) ($bk['end'] ?? ''));
            if ($bS >= 0 && $bE > $bS && $candSMin < $bE && $candEMin > $bS) {
                $bLabel = (string) ($bk['label'] ?? 'Break');
                $conflicts[] = "Break conflict: Cannot assign class during configured break '{$bLabel}' ({$bk['start']}–{$bk['end']}).";
            }
        }
    }

    if ($roomCode !== '') {
        $roomMeta = null;
        foreach (getClassrooms(false) as $rm) {
            if (strcasecmp((string) ($rm['room_code'] ?? ''), $roomCode) === 0) {
                $roomMeta = $rm;
                break;
            }
        }
        if (!$roomMeta) {
            $conflicts[] = "Classroom {$roomCode} does not exist in the room catalog.";
        } elseif (empty($roomMeta['available'])) {
            $conflicts[] = "Classroom {$roomCode} is currently disabled/unavailable.";
        }
    }

    $staffLabel = $staffId;
    if ($staffId !== '' && !empty($users['teachers'])) {
        foreach ($users['teachers'] as $t) {
            if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                $staffLabel = ((string) ($t['full_name'] ?? $t['name'] ?? $staffId)) . " ({$staffId})";
                if ($subjectCode !== '') {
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
        $otherStudyYr = formatStudyYearNumber((int) ($parts[2] ?? 1));
        $otherPeriods = getEffectivePeriodsAndBreaks($ttStore, $otherStudyYr)['periods'];
        $daySlots = $ttObj['slots'][(string) $day] ?? [];
        if (!is_array($daySlots)) {
            continue;
        }

        foreach ($daySlots as $ePeriodStr => $slotEntries) {
            $ePeriod = (int) $ePeriodStr;
            if (!is_array($slotEntries)) {
                continue;
            }
            $defaultSlot = $otherPeriods[(string) $ePeriod] ?? ['start' => '', 'end' => ''];

            foreach ($slotEntries as $entry) {
                $eStart = (string) ($entry['start'] ?? $defaultSlot['start'] ?? '');
                $eEnd = (string) ($entry['end'] ?? $defaultSlot['end'] ?? '');
                $eSMin = ttTimeToMinutes($eStart);
                $eEMin = ttTimeToMinutes($eEnd);
                $timeOverlaps = ($ePeriod === $period)
                    || ($candSMin >= 0 && $candEMin > $candSMin && $eSMin >= 0 && $eEMin > $eSMin && $candSMin < $eEMin && $candEMin > $eSMin);
                if (!$timeOverlaps) {
                    continue;
                }

                $eStaff = strtoupper((string) ($entry['staff_id'] ?? ''));
                $eRoom = strtoupper((string) ($entry['room_code'] ?? ''));
                $eBatch = strtoupper((string) ($entry['batch'] ?? 'ALL'));
                $classLabel = ($parts[1] ?? '') . '-S' . ($parts[2] ?? '') . ' (' . ($parts[3] ?? 'A') . ')';
                $timeDesc = ($eStart !== '' && $eEnd !== '') ? "P{$ePeriod} ({$eStart}–{$eEnd})" : "Period {$ePeriod}";

                if ($ttKey === $targetKey) {
                    if ($ePeriod !== $period) {
                        $conflicts[] = "Class timing conflict: {$classLabel} already has {$entry['subject_code']} scheduled in overlapping {$timeDesc} on {$dayName}.";
                    } elseif ($eBatch !== $batchCode) {
                        if ($eBatch === 'ALL' || $batchCode === 'ALL') {
                            $conflicts[] = "Class {$classLabel} already has batch {$eBatch} scheduled in {$dayName} {$timeDesc}.";
                        } else {
                            if ($staffId !== '' && strcasecmp($eStaff, $staffId) === 0) {
                                $conflicts[] = "Teacher conflict: {$staffLabel} is already assigned to batch {$eBatch} of {$classLabel} during {$dayName} {$timeDesc}.";
                            }
                            if ($roomCode !== '' && strcasecmp($eRoom, $roomCode) === 0) {
                                $conflicts[] = "Classroom conflict: Room {$roomCode} is already occupied by batch {$eBatch} of {$classLabel} during {$dayName} {$timeDesc}.";
                            }
                        }
                    }
                    continue;
                }

                if ($staffId !== '' && strcasecmp($eStaff, $staffId) === 0) {
                    $conflicts[] = "Teacher conflict: {$staffLabel} is already assigned to {$classLabel} ({$entry['subject_code']}) on {$dayName} during {$timeDesc}.";
                }
                if ($roomCode !== '' && strcasecmp($eRoom, $roomCode) === 0) {
                    $conflicts[] = "Classroom conflict: Room {$roomCode} is already occupied by {$classLabel} ({$entry['teacher_name']}) on {$dayName} during {$timeDesc}.";
                }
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
    $startTimeIn = trim((string) ($input['start_time'] ?? ''));
    $endTimeIn = trim((string) ($input['end_time'] ?? ''));

    if ($subCode === '' || $staffId === '') {
        return ['ok' => false, 'error' => 'Subject and Teacher are required to schedule a period.'];
    }

    $ttStore = loadTimetableStore();
    $effPeriods = getEffectivePeriodsAndBreaks($ttStore, formatStudyYearNumber($sem))['periods'];
    $slotStart = $startTimeIn !== '' ? $startTimeIn : (string) ($effPeriods[(string) $period]['start'] ?? '');
    $slotEnd = $endTimeIn !== '' ? $endTimeIn : (string) ($effPeriods[(string) $period]['end'] ?? '');

    $chk = detectTimetableSlotConflict($ttStore, $year, $dept, $sem, $div, $day, $period, $staffId, $roomCode, $batchCode, $subCode, $users, $academics, $startTimeIn, $endTimeIn);
    if (!$chk['ok']) {
        return ['ok' => false, 'error' => implode(' ', $chk['conflicts'])];
    }

    $subMeta = findSubjectMeta($dept, $subCode, $academics);
    $subName = (string) ($subMeta['name'] ?? $subCode);
    $subType = (string) ($subMeta['type'] ?? 'Theory');
    $teacherName = $staffId;
    $matchedTeacher = null;
    foreach ($users['teachers'] ?? [] as $t) {
        if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
            $teacherName = (string) ($t['full_name'] ?? $t['name'] ?? $staffId);
            $matchedTeacher = $t;
            break;
        }
    }

    $key = makeTimetableKey($year, $dept, $sem, $div);
    storeUpdate('timetables_v2', static function (array $store) use (
        $key, $year, $dept, $sem, $div, $day, $period, $slotStart, $slotEnd, $subCode, $subName, $subType, $staffId, $teacherName, $roomCode, $batchCode, $actorId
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
            'start' => $slotStart,
            'end' => $slotEnd,
            'updated_by' => $actorId,
        ];
        $store['timetables'][$key]['slots'][(string) $day][(string) $period] = $entries;
        $store['timetables'][$key]['updated_at'] = date('c');
        return $store;
    }, $ttStore);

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

    dbRunSync(static function (PDO $pdo) use ($matchedTeacher, $staffId, $dept, $sem, $day, $period, $subCode, $subName, $roomCode, $year, $div, $batchCode, $slotStart, $slotEnd): void {
        if (is_array($matchedTeacher)) {
            dbSyncTeacher($pdo, $matchedTeacher);
        }
        dbSyncTimetableSlot($pdo, $staffId, $dept, $sem, (string) $day, $period, $subCode, $subName, $roomCode, $year, $div, $batchCode, $slotStart, $slotEnd);
    });

    $timeTxt = ($slotStart !== '' && $slotEnd !== '') ? " ({$slotStart}–{$slotEnd})" : '';
    return [
        'ok' => true,
        'error' => '',
        'warnings' => $chk['warnings'],
        'message' => "Scheduled {$subCode} ({$teacherName}" . ($roomCode !== '' ? " · {$roomCode}" : '') . ") for {$dept} S{$sem} ({$div}) on " . (ttDayNames()[$day] ?? "Day {$day}") . " P{$period}{$timeTxt}.",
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

    $parts = explode('|', $key);
    if (count($parts) === 4) {
        dbRunSync(static function (PDO $pdo) use ($parts, $day, $period, $batch): void {
            dbDeleteTimetableSlot($pdo, $parts[0], $parts[1], (int) $parts[2], $parts[3], $day, $period, $batch);
        });
    }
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

    $parts = explode('|', $key);
    if (count($parts) === 4) {
        dbRunSync(static function (PDO $pdo) use ($parts, $publish, $actorId): void {
            dbSyncTimetablePublishState($pdo, $parts[0], $parts[1], (int) $parts[2], $parts[3], $publish, $actorId);
        });
    }
}

function publishTeacherTimetables(string $staffId, string $academicYear, bool $publish, string $actorId): int
{
    $ttStore = loadTimetableStore();
    $affected = [];
    foreach ($ttStore['timetables'] ?? [] as $k => $obj) {
        if ($academicYear !== '' && ($obj['academic_year'] ?? '') !== $academicYear) {
            continue;
        }
        $hasTeacher = false;
        foreach ($obj['slots'] ?? [] as $pMap) {
            foreach ($pMap as $entries) {
                foreach ($entries as $e) {
                    if (strcasecmp((string) ($e['staff_id'] ?? ''), $staffId) === 0) {
                        $hasTeacher = true;
                        break 3;
                    }
                }
            }
        }
        if ($hasTeacher) {
            $affected[] = (string) $k;
        }
    }
    foreach ($affected as $tk) {
        setMasterTimetablePublishStatus($tk, $publish, $actorId);
    }
    return count($affected);
}

function deleteMasterTimetable(string $key): void
{
    storeUpdate('timetables_v2', static function (array $store) use ($key): array {
        unset($store['timetables'][$key]);
        return $store;
    }, loadTimetableStore());

    $parts = explode('|', $key);
    if (count($parts) === 4) {
        dbRunSync(static function (PDO $pdo) use ($parts): void {
            dbDeleteTimetableHeader($pdo, $parts[0], $parts[1], (int) $parts[2], $parts[3]);
        });
    }
}

/**
 * Determine current day, active period number, remaining minutes, and period timeline from live clock.
 */
function getLiveClockPeriodState(array $ttStore, ?DateTimeImmutable $now = null, int $studyYear = 0): array
{
    $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
    $dow = (int) $now->format('N');
    $nowMin = ((int) $now->format('H') * 60) + (int) $now->format('i');
    $workingDays = $ttStore['working_days'] ?? [1, 2, 3, 4, 5];
    $effective = getEffectivePeriodsAndBreaks($ttStore, $studyYear);
    $periods = $effective['periods'];
    $breaks = $effective['breaks'];
    ksort($periods, SORT_NUMERIC);

    $isWorkingDay = in_array($dow, $workingDays, true);
    $currentPeriod = null;
    $remainingMins = 0;
    $nextPeriod = null;
    $minutesToNextPeriod = 0;
    $activeBreak = null;
    $nextBreak = null;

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
                $minutesToNextPeriod = $sMin - $nowMin;
            }
        }
        foreach ($breaks as $bk) {
            $bS = ttTimeToMinutes((string) ($bk['start'] ?? ''));
            $bE = ttTimeToMinutes((string) ($bk['end'] ?? ''));
            if ($bS < 0 || $bE <= $bS) {
                continue;
            }
            if ($nowMin >= $bS && $nowMin < $bE) {
                $activeBreak = [
                    'label' => (string) ($bk['label'] ?? 'Break'),
                    'start' => (string) ($bk['start'] ?? ''),
                    'end' => (string) ($bk['end'] ?? ''),
                    'remaining_minutes' => $bE - $nowMin,
                ];
            } elseif ($nowMin < $bS && $nextBreak === null) {
                $nextBreak = [
                    'label' => (string) ($bk['label'] ?? 'Break'),
                    'start' => (string) ($bk['start'] ?? ''),
                    'end' => (string) ($bk['end'] ?? ''),
                    'minutes_until' => $bS - $nowMin,
                ];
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
        'minutes_to_next_period' => $minutesToNextPeriod,
        'active_break' => $activeBreak,
        'next_break' => $nextBreak,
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
    $draftSlotCount = 0;

    foreach ($workingDays as $d) {
        $weekly[$d] = [];
    }

    foreach ($ttStore['timetables'] ?? [] as $ttKey => $ttObj) {
        if (($ttObj['academic_year'] ?? '') !== $year) {
            continue;
        }
        $isDraft = ($ttObj['status'] ?? 'draft') !== 'published';
        if ($publishedOnly && $isDraft) {
            foreach ($ttObj['slots'] ?? [] as $pMapTmp) {
                foreach ($pMapTmp as $entriesTmp) {
                    foreach ($entriesTmp as $eTmp) {
                        if (strcasecmp((string) ($eTmp['staff_id'] ?? ''), $staffId) === 0) {
                            $draftSlotCount++;
                        }
                    }
                }
            }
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
                    $effStart = (string) ($e['start'] ?? $slotInfo['start'] ?? '');
                    $effEnd = (string) ($e['end'] ?? $slotInfo['end'] ?? '');
                    $studyYrNum = formatStudyYearNumber($sem);
                    $studyYrLbl = formatStudyYearLabel($sem);
                    $item = [
                        'day' => $d,
                        'period' => $p,
                        'start' => $effStart,
                        'end' => $effEnd,
                        'department' => $dept,
                        'semester' => $sem,
                        'study_year' => $studyYrNum,
                        'study_year_label' => $studyYrLbl,
                        'division' => $div,
                        'class_label' => $classLabel,
                        'batch' => (string) ($e['batch'] ?? 'ALL'),
                        'subject_code' => (string) ($e['subject_code'] ?? ''),
                        'subject_name' => (string) ($e['subject_name'] ?? ''),
                        'room_code' => (string) ($e['room_code'] ?? 'TBD'),
                        'type' => (string) ($e['type'] ?? 'Theory'),
                        'status' => (string) ($ttObj['status'] ?? 'draft'),
                        'tt_key' => (string) $ttKey,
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

    $currentClass = null;
    if ($clock['is_working_day']) {
        foreach ($todayClasses as $tcItem) {
            $sMin = ttTimeToMinutes((string) ($tcItem['start'] ?? ''));
            $eMin = ttTimeToMinutes((string) ($tcItem['end'] ?? ''));
            if ($sMin >= 0 && $eMin > $sMin && $clock['now_min'] >= $sMin && $clock['now_min'] < $eMin) {
                $tcItem['remaining_minutes'] = $eMin - $clock['now_min'];
                $currentClass = $tcItem;
                break;
            }
        }
        if ($currentClass === null && $clock['current_period'] !== null && isset($todayClasses[$clock['current_period']])) {
            $currentClass = $todayClasses[$clock['current_period']];
            $currentClass['remaining_minutes'] = $clock['remaining_minutes'];
        }
    }

    $completedToday = [];
    $upcomingToday = [];
    $freePeriodsToday = [];
    $nextClass = null;
    $nextClassMinutesUntil = 0;

    if ($clock['is_working_day']) {
        foreach ($periods as $pStr => $slotMeta) {
            $pNum = (int) $pStr;
            if (isset($todayClasses[$pNum])) {
                $tc = $todayClasses[$pNum];
                $sMin = ttTimeToMinutes((string) ($tc['start'] ?: ($slotMeta['start'] ?? '')));
                $eMin = ttTimeToMinutes((string) ($tc['end'] ?: ($slotMeta['end'] ?? '')));
                if ($eMin > 0 && $eMin <= $clock['now_min']) {
                    $completedToday[] = $tc;
                } elseif (!$currentClass || (int) $currentClass['period'] !== $pNum) {
                    $upcomingToday[] = $tc;
                    if ($nextClass === null && $sMin > $clock['now_min']) {
                        $nextClass = $tc;
                        $nextClassMinutesUntil = $sMin - $clock['now_min'];
                    }
                }
            } else {
                $freePeriodsToday[] = array_merge($slotMeta, ['period' => $pNum]);
            }
        }
    }

    $weeklyFree = [];
    $totalWeeklyPeriods = 0;
    $yearsTaught = [];
    foreach ($workingDays as $d) {
        $weeklyFree[$d] = [];
        foreach ($weekly[$d] ?? [] as $wItem) {
            $totalWeeklyPeriods++;
            $yearsTaught[(int) ($wItem['study_year'] ?? 1)] = (string) ($wItem['study_year_label'] ?? 'First Year');
        }
        foreach (array_keys($periods) as $pStr) {
            $pNum = (int) $pStr;
            if (!isset($weekly[$d][$pNum])) {
                $weeklyFree[$d][] = $pNum;
            }
        }
    }
    ksort($yearsTaught, SORT_NUMERIC);

    $breaks = $ttStore['breaks'] ?? [];
    return [
        'academic_year' => $year,
        'periods' => $periods,
        'breaks' => $breaks,
        'timeline' => buildDailyTimelineWithBreaks($periods, $breaks),
        'working_days' => $workingDays,
        'weekly' => $weekly,
        'weekly_free' => $weeklyFree,
        'monthly' => buildMonthlyTimetableGrid($ttStore, $weekly, $yearMonth),
        'assigned_subjects' => array_values($assignedSubjects),
        'assigned_classes' => array_values($assignedClasses),
        'academic_years_taught' => array_values($yearsTaught),
        'total_weekly_periods' => $totalWeeklyPeriods,
        'overlaps' => $overlaps,
        'clock' => $clock,
        'today_classes' => $todayClasses,
        'current_class' => $currentClass,
        'next_class' => $nextClass,
        'next_class_minutes_until' => $nextClassMinutesUntil,
        'completed_today' => $completedToday,
        'upcoming_today' => $upcomingToday,
        'free_periods_today' => $freePeriodsToday,
        'draft_slot_count' => $draftSlotCount,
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
                    $effStart = (string) ($e['start'] ?? $slotMeta['start'] ?? '');
                    $effEnd = (string) ($e['end'] ?? $slotMeta['end'] ?? '');
                    $studyYrLbl = formatStudyYearLabel($sem);
                    if ($clock['is_working_day'] && $clock['current_period'] !== null && $d === $clock['dow'] && $p === $clock['current_period']) {
                        $liveRunningClasses[] = array_merge($e, [
                            'class_label' => $classLabel,
                            'semester' => $sem,
                            'study_year_label' => $studyYrLbl,
                            'division' => $div,
                            'period' => $p,
                            'start' => $effStart,
                            'end' => $effEnd,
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
                        'timetable_key' => (string) $ttKey,
                        'academic_year' => $year,
                        'study_year_label' => $studyYrLbl,
                        'department' => $normDept,
                        'semester' => $sem,
                        'division' => $div,
                        'class_label' => $classLabel,
                        'day' => $d,
                        'day_name' => ttDayNames()[$d] ?? "Day {$d}",
                        'period' => $p,
                        'time' => ($effStart ?: '') . ' – ' . ($effEnd ?: ''),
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
    $teacherLiveStatus = [];
    foreach ($deptTeachers as $dt) {
        $sid = strtoupper((string) ($dt['staff_id'] ?? ''));
        if (!isset($busyTeachers[$sid])) {
            $freeTeachersNow[] = $dt;
        }
        $tb = $sid !== '' ? getTeacherTimetableBundle($sid, $year, '', false) : null;
        $teacherLiveStatus[] = [
            'teacher' => $dt,
            'current_class' => $tb['current_class'] ?? null,
            'next_class' => $tb['next_class'] ?? null,
            'weekly_periods' => (int) ($tb['total_weekly_periods'] ?? 0),
            'assigned_classes' => $tb['assigned_classes'] ?? [],
            'assigned_subjects' => $tb['assigned_subjects'] ?? [],
        ];
    }

    $unscheduledClassesNow = [];
    $yearSummary = [
        'First Year' => ['label' => 'First Year (S1–S2)', 'classes' => 0, 'periods' => 0],
        'Second Year' => ['label' => 'Second Year (S3–S4)', 'classes' => 0, 'periods' => 0],
        'Third Year' => ['label' => 'Third Year (S5–S6)', 'classes' => 0, 'periods' => 0],
    ];
    foreach ($classTimetables as $ttObj) {
        $cSem = (int) ($ttObj['semester'] ?? 1);
        $yKey = formatStudyYearLabel($cSem);
        $yearSummary[$yKey]['classes']++;
        foreach ($ttObj['slots'] ?? [] as $pMap) {
            foreach ($pMap as $entries) {
                $yearSummary[$yKey]['periods'] += count($entries);
            }
        }
        $lbl = $normDept . '-S' . $cSem . ' (' . ($ttObj['division'] ?? 'A') . ')';
        if (!isset($scheduledClassesNow[$lbl])) {
            $unscheduledClassesNow[] = $lbl;
        }
    }

    $breaks = $ttStore['breaks'] ?? [];
    return [
        'department' => $normDept,
        'academic_year' => $year,
        'periods' => $periods,
        'breaks' => $breaks,
        'timeline' => buildDailyTimelineWithBreaks($periods, $breaks),
        'working_days' => $workingDays,
        'clock' => $clock,
        'dept_teachers' => $deptTeachers,
        'teacher_live_status' => $teacherLiveStatus,
        'year_summary' => $yearSummary,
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
function getStudentPublishedTimetable(string $deptCode, int $sem, string $division = 'A', string $yearMonth = '', string $batchCode = ''): array
{
    $normDept = normalizeDeptCode($deptCode);
    $div = strtoupper(trim($division)) ?: 'A';
    $ttStore = loadTimetableStore();
    $year = $ttStore['active_year'] ?? '2026-2027';
    $studyYear = formatStudyYearNumber($sem);
    $effective = getEffectivePeriodsAndBreaks($ttStore, $studyYear);
    $periods = $effective['periods'];
    $workingDays = $ttStore['working_days'] ?? [1, 2, 3, 4, 5];
    ksort($periods, SORT_NUMERIC);

    $key = makeTimetableKey($year, $normDept, $sem, $div);
    $ttObj = $ttStore['timetables'][$key] ?? null;
    $isPublished = $ttObj && (($ttObj['status'] ?? 'draft') === 'published');

    $weekly = [];
    $wantedBatch = strtoupper(trim($batchCode));
    foreach ($workingDays as $d) {
        $weekly[$d] = [];
        if ($isPublished) {
            foreach ($ttObj['slots'][(string) $d] ?? [] as $pStr => $entries) {
                $p = (int) $pStr;
                // Parallel lab batches share one period slot: pick the entry of
                // this student's batch first, then "ALL", then the first entry.
                $chosen = null;
                $fallbackAll = null;
                foreach ((array) $entries as $entry) {
                    $eBatch = strtoupper(trim((string) ($entry['batch'] ?? 'ALL'))) ?: 'ALL';
                    if ($wantedBatch !== '' && $wantedBatch !== 'ALL' && $eBatch === $wantedBatch && $chosen === null) {
                        $chosen = $entry;
                    }
                    if ($eBatch === 'ALL' && $fallbackAll === null) {
                        $fallbackAll = $entry;
                    }
                }
                $first = $chosen ?? $fallbackAll ?? ($entries[0] ?? null);
                if ($first) {
                    $slotInfo = $periods[(string) $p] ?? ['start' => '', 'end' => ''];
                    $weekly[$d][$p] = [
                        'period' => $p,
                        'start' => (string) ($first['start'] ?? $slotInfo['start'] ?? ''),
                        'end' => (string) ($first['end'] ?? $slotInfo['end'] ?? ''),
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

    $clock = getLiveClockPeriodState($ttStore, null, $studyYear);
    $breaks = $effective['breaks'];
    return [
        'published' => $isPublished,
        'academic_year' => $year,
        'study_year_label' => formatStudyYearLabel($sem),
        'periods' => $periods,
        'breaks' => $breaks,
        'timeline' => buildDailyTimelineWithBreaks($periods, $breaks),
        'working_days' => $workingDays,
        'weekly' => $weekly,
        'monthly' => buildMonthlyTimetableGrid($ttStore, $weekly, $yearMonth),
        'clock' => $clock,
        'today_classes' => $clock['is_working_day'] ? ($weekly[$clock['dow']] ?? []) : [],
    ];
}
