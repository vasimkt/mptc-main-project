<?php
/**
 * Automated Examination Creation, Multi-Source Candidate Intake,
 * Intelligent Seating Arrangement Generator, Versioned Audit Logs, and Student Slip Service.
 */

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/academics.php';
require_once __DIR__ . '/timetable_service.php';

function loadExaminationsStore(): array
{
    $store = storeRead('examinations', []);
    if (!isset($store['exams']) || !is_array($store['exams'])) {
        $store['exams'] = [];
    }
    return $store;
}

function appendExamAuditLog(array &$exam, string $actorId, string $action, string $details): void
{
    $logs = $exam['audit_logs'] ?? [];
    array_unshift($logs, [
        'time' => date('c'),
        'actor' => $actorId,
        'action' => $action,
        'details' => $details,
    ]);
    $exam['audit_logs'] = array_slice($logs, 0, 200);
}

function saveExaminationRecord(array $input, string $actorId): array
{
    $examUid = trim((string) ($input['exam_uid'] ?? ''));
    $name = trim((string) ($input['exam_name'] ?? ''));
    $type = trim((string) ($input['exam_type'] ?? 'Internal')) ?: 'Internal';
    $year = trim((string) ($input['academic_year'] ?? '2026-2027')) ?: '2026-2027';
    $dept = trim((string) ($input['department'] ?? 'ALL'));
    $semRaw = trim((string) ($input['semester'] ?? '5'));
    $date = trim((string) ($input['exam_date'] ?? date('Y-m-d')));
    $session = strtoupper(trim((string) ($input['session'] ?? 'FN'))) === 'AN' ? 'AN' : 'FN';
    $subCode = strtoupper(trim((string) ($input['subject_code'] ?? '')));
    $subName = trim((string) ($input['subject_name'] ?? ''));
    $startTime = trim((string) ($input['start_time'] ?? '09:30'));
    $endTime = trim((string) ($input['end_time'] ?? '11:30'));
    $batches = trim((string) ($input['applicable_batches'] ?? 'ALL'));
    $semesters = trim((string) ($input['applicable_semesters'] ?? ('S' . $semRaw)));
    $instructions = trim((string) ($input['instructions'] ?? ''));

    if (strlen($name) < 3) {
        return ['ok' => false, 'error' => 'Please enter a descriptive examination name.', 'exam_uid' => ''];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return ['ok' => false, 'error' => 'Invalid examination date.', 'exam_uid' => ''];
    }
    $sMin = ttTimeToMinutes($startTime);
    $eMin = ttTimeToMinutes($endTime);
    if ($sMin < 0 || $eMin <= $sMin) {
        return ['ok' => false, 'error' => 'Examination end time must be after start time.', 'exam_uid' => ''];
    }
    $durationMins = $eMin - $sMin;

    $isNew = ($examUid === '');
    if ($isNew) {
        $examUid = 'EX-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    storeUpdate('examinations', static function (array $store) use (
        $isNew, $examUid, $name, $type, $year, $dept, $semRaw, $date, $session,
        $subCode, $subName, $startTime, $endTime, $durationMins, $batches, $semesters, $instructions, $actorId
    ): array {
        $existing = $store['exams'][$examUid] ?? [
            'exam_uid' => $examUid,
            'students' => [],
            'schedule_rows' => [],
            'versions' => [],
            'published_version_id' => '',
            'audit_logs' => [],
            'created_by' => $actorId,
            'created_at' => date('c'),
        ];

        $existing['exam_name'] = $name;
        $existing['exam_type'] = $type;
        $existing['academic_year'] = $year;
        $existing['department'] = $dept;
        $existing['semester'] = $semRaw;
        $existing['exam_date'] = $date;
        $existing['session'] = $session;
        $existing['subject_code'] = $subCode;
        $existing['subject_name'] = $subName;
        $existing['start_time'] = $startTime;
        $existing['end_time'] = $endTime;
        $existing['duration_minutes'] = $durationMins;
        $existing['applicable_batches'] = $batches;
        $existing['applicable_semesters'] = $semesters;
        $existing['instructions'] = $instructions;
        $existing['updated_at'] = date('c');

        if ($subCode !== '' && empty($existing['schedule_rows'])) {
            $existing['schedule_rows'][] = [
                'id' => 'es-' . bin2hex(random_bytes(3)),
                'department' => $dept,
                'semester' => $semRaw,
                'subject_code' => $subCode,
                'subject_name' => $subName !== '' ? $subName : $subCode,
                'exam_date' => $date,
                'session' => $session,
                'start_time' => $startTime,
                'end_time' => $endTime,
            ];
        }

        appendExamAuditLog($existing, $actorId, $isNew ? 'EXAM_CREATED' : 'EXAM_UPDATED', "Saved examination {$name} ({$date} {$session}).");
        $store['exams'][$examUid] = $existing;
        return $store;
    }, loadExaminationsStore());

    return ['ok' => true, 'error' => '', 'exam_uid' => $examUid];
}

function addExaminationScheduleRow(string $examUid, array $row, string $actorId): array
{
    $date = trim((string) ($row['exam_date'] ?? ''));
    $session = strtoupper(trim((string) ($row['session'] ?? 'FN'))) === 'AN' ? 'AN' : 'FN';
    $dept = trim((string) ($row['department'] ?? 'ALL'));
    $sem = trim((string) ($row['semester'] ?? '5'));
    $subCode = strtoupper(trim((string) ($row['subject_code'] ?? '')));
    $subName = trim((string) ($row['subject_name'] ?? ''));
    $start = trim((string) ($row['start_time'] ?? '09:30'));
    $end = trim((string) ($row['end_time'] ?? '11:30'));

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $subCode === '') {
        return ['ok' => false, 'error' => 'Valid date and subject code are required for an exam schedule entry.'];
    }
    if (ttTimeToMinutes($end) <= ttTimeToMinutes($start)) {
        return ['ok' => false, 'error' => 'End time must be after start time.'];
    }

    storeUpdate('examinations', static function (array $store) use ($examUid, $date, $session, $dept, $sem, $subCode, $subName, $start, $end, $actorId): array {
        if (!isset($store['exams'][$examUid])) {
            return $store;
        }
        $store['exams'][$examUid]['schedule_rows'][] = [
            'id' => 'es-' . bin2hex(random_bytes(3)),
            'department' => $dept,
            'semester' => $sem,
            'subject_code' => $subCode,
            'subject_name' => $subName !== '' ? $subName : $subCode,
            'exam_date' => $date,
            'session' => $session,
            'start_time' => $start,
            'end_time' => $end,
        ];
        appendExamAuditLog($store['exams'][$examUid], $actorId, 'SCHEDULE_ADDED', "Added {$subCode} ({$date} {$session}).");
        return $store;
    }, loadExaminationsStore());

    return ['ok' => true, 'error' => ''];
}

function deleteExaminationRecord(string $examUid): void
{
    storeUpdate('examinations', static function (array $store) use ($examUid): array {
        unset($store['exams'][$examUid]);
        return $store;
    }, loadExaminationsStore());
}

function normalizeCandidateRow(array $raw, string $defaultYear = '2026-2027'): ?array
{
    $reg = strtoupper(preg_replace('/[^A-Z0-9\-_]/', '', trim((string) ($raw['reg_no'] ?? ''))));
    $name = trim((string) ($raw['name'] ?? ''));
    $dept = normalizeDeptCode((string) ($raw['department'] ?? 'CT'));
    $semNum = parseSemesterNumber((string) ($raw['semester'] ?? '5')) ?: 5;
    $div = strtoupper(trim((string) ($raw['division'] ?? 'A'))) ?: 'A';
    $batch = strtoupper(trim((string) ($raw['batch'] ?? 'B1'))) ?: 'B1';
    $year = trim((string) ($raw['academic_year'] ?? $defaultYear)) ?: $defaultYear;

    if ($reg === '' || strlen($reg) < 2 || strlen($name) < 2) {
        return null;
    }

    return [
        'reg_no' => $reg,
        'name' => $name,
        'department' => $dept,
        'semester' => $semNum,
        'division' => $div,
        'batch' => $batch,
        'academic_year' => $year,
    ];
}

function mergeCandidatesIntoExam(string $examUid, array $candidates, string $actorId, string $sourceLabel): array
{
    $added = 0;
    $skippedDup = 0;
    $invalid = 0;

    storeUpdate('examinations', static function (array $store) use ($examUid, $candidates, $actorId, $sourceLabel, &$added, &$skippedDup, &$invalid): array {
        if (!isset($store['exams'][$examUid])) {
            return $store;
        }
        $exam = &$store['exams'][$examUid];
        $existingMap = [];
        foreach ($exam['students'] ?? [] as $s) {
            $existingMap[strtoupper((string) ($s['reg_no'] ?? ''))] = true;
        }

        $year = (string) ($exam['academic_year'] ?? '2026-2027');
        foreach ($candidates as $raw) {
            $norm = normalizeCandidateRow($raw, $year);
            if ($norm === null) {
                $invalid++;
                continue;
            }
            if (isset($existingMap[$norm['reg_no']])) {
                $skippedDup++;
                continue;
            }
            $existingMap[$norm['reg_no']] = true;
            $exam['students'][] = $norm;
            $added++;
        }

        usort($exam['students'], static fn($a, $b) => strcmp($a['reg_no'], $b['reg_no']));
        appendExamAuditLog($exam, $actorId, 'CANDIDATES_IMPORTED', "{$sourceLabel}: added {$added}, duplicate skipped {$skippedDup}, invalid {$invalid}.");
        return $store;
    }, loadExaminationsStore());

    return ['added' => $added, 'duplicates' => $skippedDup, 'invalid' => $invalid];
}

function importExamCandidatesFromDatabase(string $examUid, array $filters, array $allStudents, string $actorId): array
{
    $fDept = strtoupper(trim((string) ($filters['department'] ?? 'ALL')));
    if ($fDept !== '' && $fDept !== 'ALL') {
        $fDept = normalizeDeptCode($fDept);
    }
    $fSem = (int) ($filters['semester'] ?? 0);
    $fBatch = strtoupper(trim((string) ($filters['batch'] ?? 'ALL')));
    $startReg = strtoupper(trim((string) ($filters['start_reg'] ?? '')));
    $endReg = strtoupper(trim((string) ($filters['end_reg'] ?? '')));

    $matched = [];
    foreach ($allStudents as $stu) {
        if (empty($stu['active'])) {
            continue;
        }
        $reg = strtoupper(trim((string) ($stu['reg_no'] ?? '')));
        $sDept = normalizeDeptCode((string) ($stu['department'] ?? ''));
        $sSem = parseSemesterNumber((string) ($stu['semester'] ?? ''));
        $sBatch = strtoupper(trim((string) ($stu['batch'] ?? 'B1')));

        if ($fDept !== '' && $fDept !== 'ALL' && $sDept !== $fDept) {
            continue;
        }
        if ($fSem > 0 && $sSem !== $fSem) {
            continue;
        }
        if ($fBatch !== '' && $fBatch !== 'ALL' && $sBatch !== $fBatch) {
            continue;
        }
        if ($startReg !== '' && strcmp($reg, $startReg) < 0) {
            continue;
        }
        if ($endReg !== '' && strcmp($reg, $endReg) > 0) {
            continue;
        }

        $matched[] = [
            'reg_no' => $reg,
            'name' => (string) ($stu['name'] ?? ''),
            'department' => $sDept,
            'semester' => $sSem ?: 5,
            'division' => (string) ($stu['division'] ?? 'A'),
            'batch' => $sBatch,
        ];
    }

    return mergeCandidatesIntoExam($examUid, $matched, $actorId, 'Database Intake');
}

function parseSpreadsheetOrCsvRows(string $rawText, ?string $uploadedTmpPath = null, string $fileName = ''): array
{
    $rows = [];

    // Try pure-PHP deflated/stored XLSX extraction when .xlsx uploaded (no ZipArchive dependency)
    if ($uploadedTmpPath !== null && is_file($uploadedTmpPath) && preg_match('/\.xlsx$/i', $fileName)) {
        $bin = file_get_contents($uploadedTmpPath);
        if (is_string($bin)) {
            $parsed = extractBasicXlsxRows($bin);
            if (!empty($parsed)) {
                return $parsed;
            }
        }
    }

    if ($uploadedTmpPath !== null && is_file($uploadedTmpPath) && $rawText === '') {
        $rawText = (string) file_get_contents($uploadedTmpPath);
    }

    $lines = preg_split('/\r\n|\r|\n/', trim($rawText)) ?: [];
    foreach ($lines as $idx => $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $delim = str_contains($line, "\t") ? "\t" : ',';
        $cols = str_getcsv($line, $delim, '"', '\\');
        if (count($cols) < 2) {
            continue;
        }
        // Skip header line
        if ($idx === 0 && preg_match('/reg|prn|roll/i', (string) $cols[0]) && preg_match('/name/i', (string) ($cols[1] ?? ''))) {
            continue;
        }
        $rows[] = [
            'reg_no' => trim((string) ($cols[0] ?? '')),
            'name' => trim((string) ($cols[1] ?? '')),
            'department' => trim((string) ($cols[2] ?? 'CT')),
            'semester' => trim((string) ($cols[3] ?? '5')),
            'division' => trim((string) ($cols[4] ?? 'A')),
            'academic_year' => trim((string) ($cols[5] ?? '2026-2027')),
        ];
    }
    return $rows;
}

/**
 * Pure-PHP local-file-header ZIP scanner to extract sheet1 + sharedStrings from standard .xlsx files.
 */
function extractBasicXlsxRows(string $zipBinary): array
{
    $files = [];
    $offset = 0;
    $len = strlen($zipBinary);
    while ($offset + 30 <= $len) {
        if (substr($zipBinary, $offset, 4) !== "PK\x03\x04") {
            break;
        }
        $hdr = unpack('vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($zipBinary, $offset + 4, 26));
        $nameStart = $offset + 30;
        $fname = substr($zipBinary, $nameStart, $hdr['namelen']);
        $dataStart = $nameStart + $hdr['namelen'] + $hdr['extralen'];
        $compData = substr($zipBinary, $dataStart, $hdr['csize']);
        if ($hdr['csize'] === 0 && ($hdr['flag'] & 0x08)) {
            break; // Data descriptor streaming xlsx not matched; CSV fallback handles cleanly
        }
        if ($fname === 'xl/sharedStrings.xml' || $fname === 'xl/worksheets/sheet1.xml') {
            $rawXml = $hdr['method'] === 0 ? $compData : ($hdr['method'] === 8 ? @gzinflate($compData) : false);
            if (is_string($rawXml)) {
                $files[$fname] = $rawXml;
            }
        }
        $offset = $dataStart + $hdr['csize'];
    }

    if (empty($files['xl/worksheets/sheet1.xml'])) {
        return [];
    }
    $shared = [];
    if (!empty($files['xl/sharedStrings.xml'])) {
        $sx = @simplexml_load_string($files['xl/sharedStrings.xml']);
        if ($sx) {
            foreach ($sx->si as $si) {
                $txt = '';
                if (isset($si->t)) {
                    $txt = (string) $si->t;
                } elseif (isset($si->r)) {
                    foreach ($si->r as $r) {
                        $txt .= (string) $r->t;
                    }
                }
                $shared[] = $txt;
            }
        }
    }

    $sheet = @simplexml_load_string($files['xl/worksheets/sheet1.xml']);
    if (!$sheet || !isset($sheet->sheetData->row)) {
        return [];
    }

    $rows = [];
    foreach ($sheet->sheetData->row as $rIdx => $rowNode) {
        $cols = [];
        foreach ($rowNode->c as $cell) {
            $tAttr = (string) ($cell['t'] ?? '');
            $val = isset($cell->v) ? (string) $cell->v : '';
            if ($tAttr === 's' && isset($shared[(int) $val])) {
                $val = $shared[(int) $val];
            } elseif ($tAttr === 'inlineStr' && isset($cell->is->t)) {
                $val = (string) $cell->is->t;
            }
            $cols[] = trim($val);
        }
        if (count($cols) < 2) {
            continue;
        }
        if (empty($rows) && preg_match('/reg|prn/i', $cols[0]) && preg_match('/name/i', $cols[1])) {
            continue;
        }
        $rows[] = [
            'reg_no' => $cols[0] ?? '',
            'name' => $cols[1] ?? '',
            'department' => $cols[2] ?? 'CT',
            'semester' => $cols[3] ?? '5',
            'division' => $cols[4] ?? 'A',
            'academic_year' => $cols[5] ?? '2026-2027',
        ];
    }
    return $rows;
}

function removeExamCandidate(string $examUid, string $regNo, string $actorId): void
{
    storeUpdate('examinations', static function (array $store) use ($examUid, $regNo, $actorId): array {
        if (!isset($store['exams'][$examUid])) {
            return $store;
        }
        $exam = &$store['exams'][$examUid];
        $exam['students'] = array_values(array_filter(
            $exam['students'] ?? [],
            static fn($s) => strcasecmp((string) ($s['reg_no'] ?? ''), $regNo) !== 0
        ));
        appendExamAuditLog($exam, $actorId, 'CANDIDATE_REMOVED', "Removed candidate {$regNo}.");
        return $store;
    }, loadExaminationsStore());
}

/**
 * Intelligent Seating Arrangement Generator with strict capacity & uniqueness invariants.
 */
function generateExamSeatingArrangement(string $examUid, array $roomIds, string $strategy, string $actorId, string $versionLabel = ''): array
{
    $store = loadExaminationsStore();
    if (!isset($store['exams'][$examUid])) {
        return ['ok' => false, 'error' => 'Examination not found.'];
    }
    $exam = $store['exams'][$examUid];
    $candidates = array_values($exam['students'] ?? []);

    // Deduplicate safety check by reg_no
    $seenRegs = [];
    $uniqueCandidates = [];
    foreach ($candidates as $c) {
        $reg = strtoupper((string) ($c['reg_no'] ?? ''));
        if ($reg !== '' && !isset($seenRegs[$reg])) {
            $seenRegs[$reg] = true;
            $uniqueCandidates[] = $c;
        }
    }

    if (empty($uniqueCandidates)) {
        return ['ok' => false, 'error' => 'No eligible candidates added to this examination yet.'];
    }

    $allRooms = getClassrooms(true);
    $selectedRooms = [];
    foreach ($allRooms as $rm) {
        if (empty($roomIds) || in_array($rm['id'], $roomIds, true)) {
            $selectedRooms[] = $rm;
        }
    }

    if (empty($selectedRooms)) {
        return ['ok' => false, 'error' => 'Select at least one available examination hall/classroom.'];
    }

    $totalCapacity = 0;
    foreach ($selectedRooms as $rm) {
        $totalCapacity += (int) ($rm['total_seats'] ?? 0);
    }
    $totalStudents = count($uniqueCandidates);

    if ($totalStudents > $totalCapacity) {
        $shortfall = $totalStudents - $totalCapacity;
        return [
            'ok' => false,
            'error' => "Insufficient seating capacity: {$totalStudents} students require {$shortfall} additional seat(s). Available seats: {$totalCapacity}.",
        ];
    }

    // Prepare ordering according to allocation strategy
    $strategy = in_array($strategy, ['sequential', 'department', 'mixed_dept', 'mixed_sem', 'custom'], true) ? $strategy : 'sequential';
    $ordered = $uniqueCandidates;

    if ($strategy === 'sequential') {
        usort($ordered, static fn($a, $b) => strcmp($a['reg_no'], $b['reg_no']));
    } elseif ($strategy === 'department') {
        usort($ordered, static fn($a, $b) => [$a['department'], $a['semester'], $a['reg_no']] <=> [$b['department'], $b['semester'], $b['reg_no']]);
    } elseif ($strategy === 'mixed_dept' || $strategy === 'mixed_sem') {
        $groupKey = $strategy === 'mixed_dept' ? 'department' : 'semester';
        $buckets = [];
        foreach ($uniqueCandidates as $c) {
            $k = (string) ($c[$groupKey] ?? 'GEN');
            $buckets[$k][] = $c;
        }
        foreach ($buckets as &$bk) {
            usort($bk, static fn($a, $b) => strcmp($a['reg_no'], $b['reg_no']));
        }
        unset($bk);
        ksort($buckets);
        $ordered = [];
        $bucketKeys = array_keys($buckets);
        $remaining = $totalStudents;
        while ($remaining > 0) {
            foreach ($bucketKeys as $bkKey) {
                if (!empty($buckets[$bkKey])) {
                    $ordered[] = array_shift($buckets[$bkKey]);
                    $remaining--;
                }
            }
        }
    } elseif ($strategy === 'custom') {
        // Interleave departments AND spread fairly across rooms
        usort($ordered, static fn($a, $b) => [$a['semester'], $a['department'], $a['reg_no']] <=> [$b['semester'], $b['department'], $b['reg_no']]);
    }

    // Fair room distribution quotas when multiple rooms selected
    $numRooms = count($selectedRooms);
    $roomQuotas = [];
    if ($strategy === 'custom' && $numRooms > 1) {
        $idealPerRoom = (int) ceil($totalStudents / $numRooms);
        $left = $totalStudents;
        foreach ($selectedRooms as $idx => $rm) {
            $cap = (int) $rm['total_seats'];
            $alloc = min($cap, $idealPerRoom, $left);
            $roomQuotas[$idx] = $alloc;
            $left -= $alloc;
        }
        // Assign any spillover to rooms with spare capacity
        foreach ($selectedRooms as $idx => $rm) {
            if ($left <= 0) {
                break;
            }
            $spare = (int) $rm['total_seats'] - $roomQuotas[$idx];
            if ($spare > 0) {
                $add = min($spare, $left);
                $roomQuotas[$idx] += $add;
                $left -= $add;
            }
        }
    } else {
        $left = $totalStudents;
        foreach ($selectedRooms as $idx => $rm) {
            $cap = (int) $rm['total_seats'];
            $alloc = min($cap, $left);
            $roomQuotas[$idx] = $alloc;
            $left -= $alloc;
        }
    }

    // Allocate exact row/col/seat positions
    $assignments = [];
    $studentCursor = 0;
    $occupiedSeatsCheck = [];
    $allocatedRegsCheck = [];

    foreach ($selectedRooms as $rIdx => $rm) {
        $quota = $roomQuotas[$rIdx] ?? 0;
        if ($quota <= 0) {
            continue;
        }
        $rows = max(1, (int) ($rm['rows'] ?? 5));
        $cols = max(1, (int) ($rm['cols'] ?? 6));
        $perBench = max(1, (int) ($rm['seats_per_row'] ?? 1));
        $rmCode = (string) ($rm['room_code'] ?? '');
        $seatNo = 0;
        $placedInRoom = 0;

        for ($r = 1; $r <= $rows && $placedInRoom < $quota && $studentCursor < $totalStudents; $r++) {
            for ($c = 1; $c <= $cols && $placedInRoom < $quota && $studentCursor < $totalStudents; $c++) {
                for ($b = 1; $b <= $perBench && $placedInRoom < $quota && $studentCursor < $totalStudents; $b++) {
                    $seatNo++;
                    if ($seatNo > (int) $rm['total_seats']) {
                        break 3;
                    }
                    $stu = $ordered[$studentCursor++];
                    $reg = (string) $stu['reg_no'];
                    $seatCoord = "{$rmCode}|{$r}|{$c}|{$b}";
                    if (isset($allocatedRegsCheck[$reg]) || isset($occupiedSeatsCheck[$seatCoord])) {
                        return ['ok' => false, 'error' => 'Internal allocation invariant check failed (duplicate seat/student).'];
                    }
                    $allocatedRegsCheck[$reg] = true;
                    $occupiedSeatsCheck[$seatCoord] = true;

                    $assignments[] = [
                        'reg_no' => $reg,
                        'student_name' => (string) $stu['name'],
                        'department' => (string) $stu['department'],
                        'semester' => (int) ($stu['semester'] ?? 5),
                        'division' => (string) ($stu['division'] ?? 'A'),
                        'room_id' => (string) $rm['id'],
                        'room_code' => $rmCode,
                        'room_name' => (string) ($rm['room_name'] ?? $rmCode),
                        'building_name' => (string) ($rm['building_name'] ?? ''),
                        'floor_number' => (string) ($rm['floor_number'] ?? ''),
                        'row' => $r,
                        'col' => $c,
                        'bench_slot' => $b,
                        'seat_no' => $seatNo,
                    ];
                    $placedInRoom++;
                }
            }
        }
    }

    if (count($assignments) !== $totalStudents) {
        return ['ok' => false, 'error' => 'Could not allocate all candidates inside selected room grids. Verify row × col dimensions match room capacities.'];
    }

    $versionId = 'ver-' . date('YmdHis') . '-' . bin2hex(random_bytes(2));
    storeUpdate('examinations', static function (array $store) use (
        $examUid, $versionId, $versionLabel, $strategy, $selectedRooms, $totalStudents, $totalCapacity, $assignments, $actorId
    ): array {
        $exam = &$store['exams'][$examUid];
        $nextNo = count($exam['versions'] ?? []) + 1;
        $label = trim($versionLabel) !== '' ? trim($versionLabel) : ("Version {$nextNo} (" . strtoupper(str_replace('_', ' ', $strategy)) . ")");
        $exam['versions'][] = [
            'version_id' => $versionId,
            'version_no' => $nextNo,
            'version_label' => $label,
            'strategy' => $strategy,
            'rooms_snapshot' => array_values($selectedRooms),
            'total_students' => $totalStudents,
            'total_capacity' => $totalCapacity,
            'is_published' => false,
            'assignments' => $assignments,
            'created_by' => $actorId,
            'created_at' => date('c'),
        ];
        $exam['latest_version_id'] = $versionId;
        appendExamAuditLog($exam, $actorId, 'SEATING_GENERATED', "Generated {$label}: {$totalStudents} students across " . count($selectedRooms) . " rooms.");
        return $store;
    }, $store);

    return ['ok' => true, 'error' => '', 'version_id' => $versionId];
}

function setExamVersionPublishState(string $examUid, string $versionId, bool $publish, string $actorId): void
{
    storeUpdate('examinations', static function (array $store) use ($examUid, $versionId, $publish, $actorId): array {
        if (!isset($store['exams'][$examUid])) {
            return $store;
        }
        $exam = &$store['exams'][$examUid];
        foreach ($exam['versions'] as &$ver) {
            if (($ver['version_id'] ?? '') === $versionId) {
                $ver['is_published'] = $publish;
            } elseif ($publish) {
                $ver['is_published'] = false;
            }
        }
        unset($ver);
        $exam['published_version_id'] = $publish ? $versionId : '';
        appendExamAuditLog($exam, $actorId, $publish ? 'SEATING_PUBLISHED' : 'SEATING_UNPUBLISHED', ($publish ? 'Published' : 'Unpublished') . " seating arrangement {$versionId}.");
        return $store;
    }, loadExaminationsStore());
}

function moveOrSwapExamSeat(string $examUid, string $versionId, string $regNo, string $targetRoomCode, int $targetRow, int $targetCol, string $actorId): array
{
    $error = '';
    storeUpdate('examinations', static function (array $store) use ($examUid, $versionId, $regNo, $targetRoomCode, $targetRow, $targetCol, $actorId, &$error): array {
        if (!isset($store['exams'][$examUid])) {
            $error = 'Examination not found.';
            return $store;
        }
        $exam = &$store['exams'][$examUid];
        foreach ($exam['versions'] as &$ver) {
            if (($ver['version_id'] ?? '') !== $versionId) {
                continue;
            }
            $roomMeta = null;
            foreach ($ver['rooms_snapshot'] ?? [] as $rm) {
                if (strcasecmp((string) ($rm['room_code'] ?? ''), $targetRoomCode) === 0) {
                    $roomMeta = $rm;
                    break;
                }
            }
            if (!$roomMeta) {
                foreach (getClassrooms(true) as $rm) {
                    if (strcasecmp((string) ($rm['room_code'] ?? ''), $targetRoomCode) === 0) {
                        $roomMeta = $rm;
                        $ver['rooms_snapshot'][] = $rm;
                        break;
                    }
                }
            }
            if (!$roomMeta) {
                $error = "Target room {$targetRoomCode} not found or unavailable.";
                return $store;
            }
            $maxR = max(1, (int) ($roomMeta['rows'] ?? 5));
            $maxC = max(1, (int) ($roomMeta['cols'] ?? 6));
            if ($targetRow < 1 || $targetRow > $maxR || $targetCol < 1 || $targetCol > $maxC) {
                $error = "Seat coordinate Row {$targetRow}, Col {$targetCol} is outside {$targetRoomCode} ({$maxR}×{$maxC}).";
                return $store;
            }

            $srcIdx = null;
            $dstIdx = null;
            foreach ($ver['assignments'] as $idx => $a) {
                if (strcasecmp((string) ($a['reg_no'] ?? ''), $regNo) === 0) {
                    $srcIdx = $idx;
                }
                if (strcasecmp((string) ($a['room_code'] ?? ''), $targetRoomCode) === 0 && (int) $a['row'] === $targetRow && (int) $a['col'] === $targetCol) {
                    $dstIdx = $idx;
                }
            }
            if ($srcIdx === null) {
                $error = "Student {$regNo} is not allocated in this version.";
                return $store;
            }

            $srcOld = $ver['assignments'][$srcIdx];
            $newSeatNo = (($targetRow - 1) * $maxC) + $targetCol;
            if ($dstIdx !== null && $dstIdx !== $srcIdx) {
                // Swap seats atomically
                $ver['assignments'][$srcIdx]['room_id'] = (string) $roomMeta['id'];
                $ver['assignments'][$srcIdx]['room_code'] = (string) $roomMeta['room_code'];
                $ver['assignments'][$srcIdx]['room_name'] = (string) $roomMeta['room_name'];
                $ver['assignments'][$srcIdx]['building_name'] = (string) ($roomMeta['building_name'] ?? '');
                $ver['assignments'][$srcIdx]['floor_number'] = (string) ($roomMeta['floor_number'] ?? '');
                $ver['assignments'][$srcIdx]['row'] = $targetRow;
                $ver['assignments'][$srcIdx]['col'] = $targetCol;
                $ver['assignments'][$srcIdx]['seat_no'] = $newSeatNo;

                $ver['assignments'][$dstIdx]['room_id'] = $srcOld['room_id'];
                $ver['assignments'][$dstIdx]['room_code'] = $srcOld['room_code'];
                $ver['assignments'][$dstIdx]['room_name'] = $srcOld['room_name'];
                $ver['assignments'][$dstIdx]['building_name'] = $srcOld['building_name'];
                $ver['assignments'][$dstIdx]['floor_number'] = $srcOld['floor_number'];
                $ver['assignments'][$dstIdx]['row'] = $srcOld['row'];
                $ver['assignments'][$dstIdx]['col'] = $srcOld['col'];
                $ver['assignments'][$dstIdx]['seat_no'] = $srcOld['seat_no'];
                appendExamAuditLog($exam, $actorId, 'SEAT_SWAPPED', "Swapped {$regNo} with {$ver['assignments'][$dstIdx]['reg_no']} -> {$targetRoomCode} R{$targetRow}C{$targetCol}.");
            } else {
                // Move to empty seat
                $ver['assignments'][$srcIdx]['room_id'] = (string) $roomMeta['id'];
                $ver['assignments'][$srcIdx]['room_code'] = (string) $roomMeta['room_code'];
                $ver['assignments'][$srcIdx]['room_name'] = (string) $roomMeta['room_name'];
                $ver['assignments'][$srcIdx]['building_name'] = (string) ($roomMeta['building_name'] ?? '');
                $ver['assignments'][$srcIdx]['floor_number'] = (string) ($roomMeta['floor_number'] ?? '');
                $ver['assignments'][$srcIdx]['row'] = $targetRow;
                $ver['assignments'][$srcIdx]['col'] = $targetCol;
                $ver['assignments'][$srcIdx]['seat_no'] = $newSeatNo;
                appendExamAuditLog($exam, $actorId, 'SEAT_MOVED', "Moved {$regNo} to {$targetRoomCode} R{$targetRow}C{$targetCol} (Seat {$newSeatNo}).");
            }
            break;
        }
        return $store;
    }, loadExaminationsStore());

    return ['ok' => ($error === ''), 'error' => $error];
}

function buildExamSeatingReports(array $version): array
{
    $assignments = $version['assignments'] ?? [];
    $roomsSnap = $version['rooms_snapshot'] ?? [];
    $byStudent = $assignments;
    usort($byStudent, static fn($a, $b) => strcmp((string) $a['reg_no'], (string) $b['reg_no']));

    $byRoom = [];
    foreach ($roomsSnap as $rm) {
        $code = (string) ($rm['room_code'] ?? '');
        $byRoom[$code] = [
            'meta' => $rm,
            'occupied' => 0,
            'available' => (int) ($rm['total_seats'] ?? 0),
            'students' => [],
            'grid' => [],
        ];
    }
    foreach ($assignments as $a) {
        $rc = (string) ($a['room_code'] ?? '');
        if (!isset($byRoom[$rc])) {
            continue;
        }
        $byRoom[$rc]['students'][] = $a;
        $byRoom[$rc]['occupied']++;
        $byRoom[$rc]['available'] = max(0, (int) ($byRoom[$rc]['meta']['total_seats'] ?? 0) - $byRoom[$rc]['occupied']);
        $byRoom[$rc]['grid'][(int) $a['row']][(int) $a['col']][] = $a;
    }

    $byDept = [];
    foreach ($assignments as $a) {
        $d = (string) ($a['department'] ?? 'GEN');
        $byDept[$d][] = $a;
    }
    ksort($byDept);

    return [
        'student_list' => $byStudent,
        'room_map' => $byRoom,
        'dept_map' => $byDept,
    ];
}

function getStudentPublishedExamSeating(string $regNo, string $deptCode, int $semNum): array
{
    $store = loadExaminationsStore();
    $normDept = normalizeDeptCode($deptCode);
    $schedules = [];
    $mySeats = [];

    foreach ($store['exams'] ?? [] as $exam) {
        $exDept = strtoupper(trim((string) ($exam['department'] ?? 'ALL')));
        $exSem = parseSemesterNumber((string) ($exam['semester'] ?? '0'));
        $isCand = false;
        foreach ($exam['students'] ?? [] as $st) {
            if (strcasecmp((string) ($st['reg_no'] ?? ''), $regNo) === 0) {
                $isCand = true;
                break;
            }
        }
        $matchesClass = ($exDept === 'ALL' || normalizeDeptCode($exDept) === $normDept) && ($exSem === 0 || $exSem === $semNum);

        if ($isCand || $matchesClass) {
            $schedules[] = $exam;
        }

        $pubId = (string) ($exam['published_version_id'] ?? '');
        if ($pubId !== '') {
            foreach ($exam['versions'] ?? [] as $ver) {
                if (($ver['version_id'] ?? '') === $pubId && !empty($ver['is_published'])) {
                    foreach ($ver['assignments'] ?? [] as $a) {
                        if (strcasecmp((string) ($a['reg_no'] ?? ''), $regNo) === 0) {
                            $mySeats[] = [
                                'exam' => $exam,
                                'seat' => $a,
                            ];
                            break;
                        }
                    }
                }
            }
        }
    }

    return ['schedules' => $schedules, 'published_seats' => $mySeats];
}
