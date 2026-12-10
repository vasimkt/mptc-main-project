<?php
/**
 * Automated Examination Creation, Multi-Source Candidate Intake,
 * Intelligent Seating Arrangement Generator, Versioned Audit Logs, and Student Slip Service.
 */

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/academics.php';
require_once __DIR__ . '/timetable_service.php';
require_once __DIR__ . '/db_sync.php';

function syncExaminationStoreRecordToDb(string $examUid): void
{
    $store = loadExaminationsStore();
    if (!isset($store['exams'][$examUid]) || !is_array($store['exams'][$examUid])) {
        return;
    }
    $examObj = $store['exams'][$examUid];
    dbRunSync(static function (PDO $pdo) use ($examObj): void {
        dbSyncExaminationFull($pdo, $examObj);
    });
}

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

    syncExaminationStoreRecordToDb($examUid);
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

    syncExaminationStoreRecordToDb($examUid);
    return ['ok' => true, 'error' => ''];
}

function deleteExaminationRecord(string $examUid): void
{
    storeUpdate('examinations', static function (array $store) use ($examUid): array {
        unset($store['exams'][$examUid]);
        return $store;
    }, loadExaminationsStore());
    dbRunSync(static function (PDO $pdo) use ($examUid): void {
        dbDeleteExaminationByUid($pdo, $examUid);
    });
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

    syncExaminationStoreRecordToDb($examUid);
    return ['added' => $added, 'duplicates' => $skippedDup, 'invalid' => $invalid];
}

function parseSemesterList(string $semRaw): array
{
    $out = [];
    if (preg_match_all('/\d+/', $semRaw, $matches)) {
        foreach ($matches[0] as $numStr) {
            $n = (int) $numStr;
            if ($n >= 1 && $n <= 6 && !in_array($n, $out, true)) {
                $out[] = $n;
            }
        }
    }
    return $out;
}

function areConsecutiveRegNumbers(string $regA, string $regB): bool
{
    $a = strtoupper(trim($regA));
    $b = strtoupper(trim($regB));
    if ($a === '' || $b === '' || $a === $b) {
        return false;
    }
    if (preg_match('/^(.*?)(\d+)$/', $a, $ma) && preg_match('/^(.*?)(\d+)$/', $b, $mb)) {
        if (strcasecmp($ma[1], $mb[1]) === 0) {
            return abs((int) $ma[2] - (int) $mb[2]) === 1;
        }
    }
    return false;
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
    $missingRegSkipped = 0;
    foreach ($allStudents as $stu) {
        if (empty($stu['active'])) {
            continue;
        }
        $reg = strtoupper(trim((string) ($stu['reg_no'] ?? '')));
        if ($reg === '') {
            $missingRegSkipped++;
            continue;
        }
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
        if ($startReg !== '' && strnatcasecmp($reg, $startReg) < 0) {
            continue;
        }
        if ($endReg !== '' && strnatcasecmp($reg, $endReg) > 0) {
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

    $res = mergeCandidatesIntoExam($examUid, $matched, $actorId, 'Database Intake');
    $res['invalid'] = ($res['invalid'] ?? 0) + $missingRegSkipped;
    return $res;
}

function parseSpreadsheetOrCsvRows(string $rawText, ?string $uploadedTmpPath = null, string $fileName = ''): array
{
    $rows = [];

    $isXlsx = $uploadedTmpPath !== null && preg_match('/\.xlsx$/i', $fileName) === 1;
    // Try pure-PHP deflated/stored XLSX extraction when .xlsx uploaded (no ZipArchive dependency)
    if ($isXlsx && is_file($uploadedTmpPath)) {
        $bin = file_get_contents($uploadedTmpPath);
        if (is_string($bin)) {
            $parsed = extractBasicXlsxRows($bin);
            if (!empty($parsed)) {
                return $parsed;
            }
        }
        // Never parse the binary .xlsx payload as CSV text - that imports garbage.
        return [];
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
        $appendIdx = 0;
        foreach ($rowNode->c as $cell) {
            $tAttr = (string) ($cell['t'] ?? '');
            $val = isset($cell->v) ? (string) $cell->v : '';
            if ($tAttr === 's' && isset($shared[(int) $val])) {
                $val = $shared[(int) $val];
            } elseif ($tAttr === 'inlineStr' && isset($cell->is->t)) {
                $val = (string) $cell->is->t;
            }
            // Honour the cell reference (e.g. r="C5") so empty cells in the
            // spreadsheet do not shift following columns to the left.
            $colIdx = $appendIdx;
            $ref = (string) ($cell['r'] ?? '');
            if ($ref !== '' && preg_match('/^([A-Za-z]+)/', $ref, $cm)) {
                $letters = strtoupper($cm[1]);
                $computed = 0;
                for ($li = 0; $li < strlen($letters); $li++) {
                    $computed = $computed * 26 + (ord($letters[$li]) - 64);
                }
                $colIdx = max(0, $computed - 1);
            }
            $cols[$colIdx] = trim($val);
            $appendIdx = $colIdx + 1;
        }
        if (empty($cols)) {
            continue;
        }
        $maxIdx = max(array_keys($cols));
        for ($ci = 0; $ci <= $maxIdx; $ci++) {
            if (!isset($cols[$ci])) {
                $cols[$ci] = '';
            }
        }
        ksort($cols);
        $cols = array_values($cols);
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
    syncExaminationStoreRecordToDb($examUid);
}

function parseExcludedRegList($raw): array
{
    if (is_array($raw)) {
        $tokens = $raw;
    } else {
        $tokens = preg_split('/[\s,;]+/', trim((string) $raw)) ?: [];
    }
    $out = [];
    foreach ($tokens as $tok) {
        $clean = strtoupper(preg_replace('/[^A-Z0-9\-_]/i', '', trim((string) $tok)));
        if ($clean !== '') {
            $out[$clean] = true;
        }
    }
    return array_keys($out);
}

function candidateGroupKey(array $stu, string $groupBy): string
{
    if ($groupBy === 'semester') {
        return 'S' . (int) ($stu['semester'] ?? 5);
    }
    return strtoupper(trim((string) ($stu['department'] ?? 'GEN'))) ?: 'GEN';
}

function scoreSeatPlacement(
    array $grid,
    int $r,
    int $c,
    int $b,
    array $candidate,
    array $rules,
    int $perBench = 1
): int {
    $groupBy = $rules['group_by'];
    $candGrp = candidateGroupKey($candidate, $groupBy);
    $candReg = (string) ($candidate['reg_no'] ?? '');
    $perBench = max(1, $perBench);
    $x = (($c - 1) * $perBench) + $b;
    $penalty = 0;

    $lookupPhys = static function (int $nr, int $nx) use ($grid, $perBench): ?array {
        if ($nr < 1 || $nx < 1) {
            return null;
        }
        $nc = intdiv($nx - 1, $perBench) + 1;
        $nb = (($nx - 1) % $perBench) + 1;
        return $grid[$nr][$nc][$nb] ?? null;
    };

    $checkNeighbor = static function (?array $nb, int $sameGrpWeight, bool $checkReg) use ($groupBy, $candGrp, $candReg, &$penalty): void {
        if ($nb === null) {
            return;
        }
        if ($sameGrpWeight > 0 && candidateGroupKey($nb, $groupBy) === $candGrp) {
            $penalty += $sameGrpWeight;
        }
        if ($checkReg && areConsecutiveRegNumbers($candReg, (string) ($nb['reg_no'] ?? ''))) {
            $penalty += 550;
        }
    };

    $hW = !empty($rules['avoid_horizontal']) ? 1000 : 0;
    $vW = !empty($rules['avoid_vertical']) ? 1000 : 0;
    $dW = !empty($rules['avoid_diagonal']) ? 800 : 0;
    $regChk = !empty($rules['separate_consecutive_reg']);

    foreach ([$x - 1, $x + 1] as $nx) {
        $checkNeighbor($lookupPhys($r, $nx), $hW, $regChk);
    }

    foreach ([$r - 1, $r + 1] as $nr) {
        $checkNeighbor($lookupPhys($nr, $x), $vW, $regChk);
    }

    if ($dW > 0 || $regChk) {
        foreach ([$r - 1, $r + 1] as $nr) {
            foreach ([$x - 1, $x + 1] as $nx) {
                $checkNeighbor($lookupPhys($nr, $nx), $dW, $regChk);
            }
        }
    }

    return $penalty;
}

function analyzeExamSeatingConstraints(array $assignments, array $selectedRooms, array $rules): array
{
    $groupBy = $rules['group_by'];
    $roomBenchMap = [];
    foreach ($selectedRooms as $rm) {
        $code = (string) ($rm['room_code'] ?? '');
        if ($code !== '') {
            $roomBenchMap[$code] = max(1, (int) ($rm['seats_per_row'] ?? 1));
        }
    }
    $roomMaxBenchSeen = [];
    foreach ($assignments as $a) {
        $rc = (string) ($a['room_code'] ?? '');
        $b = max(1, (int) ($a['bench_slot'] ?? 1));
        if (!isset($roomMaxBenchSeen[$rc]) || $b > $roomMaxBenchSeen[$rc]) {
            $roomMaxBenchSeen[$rc] = $b;
        }
    }

    $roomPhysGrids = [];
    $groupCounts = [];
    foreach ($assignments as $a) {
        $rc = (string) ($a['room_code'] ?? '');
        $perBench = $roomBenchMap[$rc] ?? ($roomMaxBenchSeen[$rc] ?? 1);
        $r = max(1, (int) ($a['row'] ?? 1));
        $c = max(1, (int) ($a['col'] ?? 1));
        $b = max(1, (int) ($a['bench_slot'] ?? 1));
        $x = (($c - 1) * $perBench) + $b;
        $roomPhysGrids[$rc][$r][$x] = $a;
        $g = candidateGroupKey($a, $groupBy);
        $groupCounts[$g] = ($groupCounts[$g] ?? 0) + 1;
    }

    $horizViolations = [];
    $vertViolations = [];
    $diagViolations = [];
    $regViolations = [];

    $pairSeen = [];
    $recordPair = static function (array &$bucket, string $rc, array $a, array $b, string $tag) use (&$pairSeen): void {
        $ra = (string) ($a['reg_no'] ?? '');
        $rb = (string) ($b['reg_no'] ?? '');
        $k = $tag . '|' . ($ra < $rb ? "{$ra}|{$rb}" : "{$rb}|{$ra}");
        if (isset($pairSeen[$k])) {
            return;
        }
        $pairSeen[$k] = true;
        $ba = (int) ($a['bench_slot'] ?? 1) > 1 ? 'B' . $a['bench_slot'] : '';
        $bb = (int) ($b['bench_slot'] ?? 1) > 1 ? 'B' . $b['bench_slot'] : '';
        $bucket[] = "{$rc}: R{$a['row']}C{$a['col']}{$ba} ({$ra}) & R{$b['row']}C{$b['col']}{$bb} ({$rb})";
    };

    foreach ($roomPhysGrids as $rc => $grid) {
        foreach ($grid as $r => $xMap) {
            foreach ($xMap as $x => $cur) {
                $curGrp = candidateGroupKey($cur, $groupBy);
                $curReg = (string) ($cur['reg_no'] ?? '');

                $right = $grid[$r][$x + 1] ?? null;
                if ($right !== null) {
                    if (candidateGroupKey($right, $groupBy) === $curGrp) {
                        $recordPair($horizViolations, $rc, $cur, $right, 'H');
                    }
                    if (areConsecutiveRegNumbers($curReg, (string) ($right['reg_no'] ?? ''))) {
                        $recordPair($regViolations, $rc, $cur, $right, 'R');
                    }
                }

                $down = $grid[$r + 1][$x] ?? null;
                if ($down !== null) {
                    if (candidateGroupKey($down, $groupBy) === $curGrp) {
                        $recordPair($vertViolations, $rc, $cur, $down, 'V');
                    }
                    if (areConsecutiveRegNumbers($curReg, (string) ($down['reg_no'] ?? ''))) {
                        $recordPair($regViolations, $rc, $cur, $down, 'R');
                    }
                }

                foreach ([$x - 1, $x + 1] as $dx) {
                    $diag = $grid[$r + 1][$dx] ?? null;
                    if ($diag !== null) {
                        if (candidateGroupKey($diag, $groupBy) === $curGrp) {
                            $recordPair($diagViolations, $rc, $cur, $diag, 'D');
                        }
                        if (!empty($rules['avoid_diagonal']) && areConsecutiveRegNumbers($curReg, (string) ($diag['reg_no'] ?? ''))) {
                            $recordPair($regViolations, $rc, $cur, $diag, 'R');
                        }
                    }
                }
            }
        }
    }

    arsort($groupCounts);
    $totalPlaced = count($assignments);
    $maxGrp = (string) (array_key_first($groupCounts) ?? 'GEN');
    $maxGrpCnt = (int) ($groupCounts[$maxGrp] ?? 0);
    $numGroups = count($groupCounts);

    $checks = [];
    $explanations = [];
    $allSatisfied = true;

    $ruleDefs = [
        ['key' => 'avoid_horizontal', 'label' => 'No same-group horizontal neighbors', 'violations' => $horizViolations],
        ['key' => 'avoid_vertical', 'label' => 'No same-group vertical neighbors', 'violations' => $vertViolations],
        ['key' => 'avoid_diagonal', 'label' => 'No same-group diagonal neighbors', 'violations' => $diagViolations],
        ['key' => 'separate_consecutive_reg', 'label' => 'Consecutive register numbers separated', 'violations' => $regViolations],
    ];

    foreach ($ruleDefs as $rd) {
        $enabled = !empty($rules[$rd['key']]);
        $vCount = count($rd['violations']);
        if (!$enabled) {
            $checks[] = ['key' => $rd['key'], 'label' => $rd['label'], 'status' => 'disabled', 'violations' => 0, 'samples' => []];
            continue;
        }
        $passed = ($vCount === 0);
        if (!$passed) {
            $allSatisfied = false;
            $sampleStr = implode('; ', array_slice($rd['violations'], 0, 3));
            if ($numGroups <= 1 && $rd['key'] !== 'separate_consecutive_reg') {
                $explanations[] = "{$rd['label']}: {$vCount} conflict(s) cannot be avoided because all {$totalPlaced} candidate(s) belong to a single group ({$maxGrp}). ({$sampleStr})";
            } elseif ($rd['key'] === 'avoid_diagonal' && $totalPlaced > 0 && $maxGrpCnt > (int) ceil($totalPlaced / 4)) {
                $explanations[] = "{$rd['label']}: {$vCount} diagonal conflict(s) unavoidable — dominant group '{$maxGrp}' ({$maxGrpCnt}/{$totalPlaced} seats) exceeds strict 4-neighbor grid independence capacity (~25%). ({$sampleStr})";
            } elseif (in_array($rd['key'], ['avoid_horizontal', 'avoid_vertical'], true) && $totalPlaced > 0 && $maxGrpCnt > (int) ceil($totalPlaced / 2)) {
                $explanations[] = "{$rd['label']}: {$vCount} conflict(s) unavoidable — dominant group '{$maxGrp}' ({$maxGrpCnt}/{$totalPlaced} seats, " . round(($maxGrpCnt / $totalPlaced) * 100, 1) . "%) exceeds the 50% bipartite checkerboard limit. ({$sampleStr})";
            } else {
                $explanations[] = "{$rd['label']}: {$vCount} neighbor conflict(s) occurred due to room dimensions or group size imbalance. ({$sampleStr})";
            }
        }
        $checks[] = [
            'key' => $rd['key'],
            'label' => $rd['label'],
            'status' => $passed ? 'pass' : 'violated',
            'violations' => $vCount,
            'samples' => array_slice($rd['violations'], 0, 5),
        ];
    }

    return [
        'satisfied' => $allSatisfied,
        'group_counts' => $groupCounts,
        'checks' => $checks,
        'explanations' => $explanations,
    ];
}

/**
 * Intelligent Seating Arrangement Generator with multi-constraint optimization & impossibility reporting.
 */
function generateExamSeatingArrangement(string $examUid, array $roomIds, string $strategy, string $actorId, string $versionLabel = '', array $options = []): array
{
    $store = loadExaminationsStore();
    if (!isset($store['exams'][$examUid])) {
        return ['ok' => false, 'error' => 'Examination not found.'];
    }
    $exam = $store['exams'][$examUid];
    $candidates = array_values($exam['students'] ?? []);

    $excludedRegs = parseExcludedRegList($options['excluded_regs'] ?? []);
    $excludedLookup = array_fill_keys($excludedRegs, true);
    $excludedApplied = [];

    $seenRegs = [];
    $uniqueCandidates = [];
    foreach ($candidates as $c) {
        $reg = strtoupper((string) ($c['reg_no'] ?? ''));
        if ($reg === '' || isset($seenRegs[$reg])) {
            continue;
        }
        $seenRegs[$reg] = true;
        if (isset($excludedLookup[$reg])) {
            $excludedApplied[] = $reg;
            continue;
        }
        $uniqueCandidates[] = $c;
    }

    if (empty($uniqueCandidates)) {
        return ['ok' => false, 'error' => 'No eligible candidates available after deduplication/exclusions.'];
    }

    $allRooms = getClassrooms(true);
    $selectedRooms = [];
    foreach ($allRooms as $rm) {
        if (empty($roomIds) || in_array($rm['id'], $roomIds, true)) {
            $rows = max(1, (int) ($rm['rows'] ?? 5));
            $cols = max(1, (int) ($rm['cols'] ?? 6));
            $perBench = max(1, (int) ($rm['seats_per_row'] ?? 1));
            $geomCap = $rows * $cols * $perBench;
            $rm['usable_seats'] = min((int) ($rm['total_seats'] ?? $geomCap), $geomCap);
            $selectedRooms[] = $rm;
        }
    }

    if (empty($selectedRooms)) {
        return ['ok' => false, 'error' => 'Select at least one available examination hall/classroom.'];
    }

    $totalCapacity = 0;
    foreach ($selectedRooms as $rm) {
        $totalCapacity += (int) ($rm['usable_seats'] ?? $rm['total_seats'] ?? 0);
    }
    $totalStudents = count($uniqueCandidates);

    if ($totalStudents > $totalCapacity) {
        $shortfall = $totalStudents - $totalCapacity;
        return [
            'ok' => false,
            'error' => "Insufficient seating capacity: {$totalStudents} eligible students require {$shortfall} additional seat(s). Usable seats in selected rooms: {$totalCapacity}.",
        ];
    }

    $strategy = in_array($strategy, ['sequential', 'department', 'mixed_dept', 'mixed_sem', 'strict_separation', 'custom'], true)
        ? $strategy
        : 'sequential';

    $isSequentialRaw = ($strategy === 'sequential' || $strategy === 'department');
    $groupBy = ($strategy === 'mixed_sem' || (($options['group_by'] ?? '') === 'semester')) ? 'semester' : 'department';
    $rules = [
        'group_by' => $groupBy,
        'avoid_horizontal' => array_key_exists('avoid_horizontal', $options) ? (bool) $options['avoid_horizontal'] : !$isSequentialRaw,
        'avoid_vertical' => array_key_exists('avoid_vertical', $options) ? (bool) $options['avoid_vertical'] : !$isSequentialRaw,
        'avoid_diagonal' => array_key_exists('avoid_diagonal', $options) ? (bool) $options['avoid_diagonal'] : ($strategy === 'strict_separation'),
        'separate_consecutive_reg' => array_key_exists('separate_consecutive_reg', $options) ? (bool) $options['separate_consecutive_reg'] : !$isSequentialRaw,
    ];
    $useConstraintPlacer = ($rules['avoid_horizontal'] || $rules['avoid_vertical'] || $rules['avoid_diagonal'] || $rules['separate_consecutive_reg']);

    $numRooms = count($selectedRooms);
    $roomQuotas = [];
    if ($numRooms > 1 && ($strategy === 'custom' || $strategy === 'strict_separation' || $useConstraintPlacer)) {
        $left = $totalStudents;
        $remRooms = $numRooms;
        foreach ($selectedRooms as $idx => $rm) {
            $cap = (int) $rm['usable_seats'];
            $ideal = (int) ceil($left / max(1, $remRooms));
            $alloc = min($cap, $ideal, $left);
            $roomQuotas[$idx] = $alloc;
            $left -= $alloc;
            $remRooms--;
        }
        foreach ($selectedRooms as $idx => $rm) {
            if ($left <= 0) break;
            $spare = (int) $rm['usable_seats'] - $roomQuotas[$idx];
            if ($spare > 0) {
                $add = min($spare, $left);
                $roomQuotas[$idx] += $add;
                $left -= $add;
            }
        }
    } else {
        $left = $totalStudents;
        foreach ($selectedRooms as $idx => $rm) {
            $cap = (int) $rm['usable_seats'];
            $alloc = min($cap, $left);
            $roomQuotas[$idx] = $alloc;
            $left -= $alloc;
        }
    }

    $ordered = $uniqueCandidates;
    if ($strategy === 'department') {
        usort($ordered, static fn($a, $b) => [$a['department'], $a['semester'], $a['reg_no']] <=> [$b['department'], $b['semester'], $b['reg_no']]);
    } else {
        usort($ordered, static fn($a, $b) => strnatcasecmp((string) $a['reg_no'], (string) $b['reg_no']));
    }

    $roomBuckets = array_fill(0, $numRooms, []);
    if ($useConstraintPlacer && $numRooms > 1) {
        $byGrp = [];
        foreach ($ordered as $c) {
            $byGrp[candidateGroupKey($c, $groupBy)][] = $c;
        }
        ksort($byGrp);
        $interleaved = [];
        $rem = $totalStudents;
        while ($rem > 0) {
            foreach ($byGrp as $gk => &$arr) {
                if (!empty($arr)) {
                    $interleaved[] = array_shift($arr);
                    $rem--;
                }
            }
            unset($arr);
        }
        $rPtr = 0;
        foreach ($interleaved as $cand) {
            $tries = 0;
            while (count($roomBuckets[$rPtr]) >= ($roomQuotas[$rPtr] ?? 0) && $tries < $numRooms) {
                $rPtr = ($rPtr + 1) % $numRooms;
                $tries++;
            }
            $roomBuckets[$rPtr][] = $cand;
            $rPtr = ($rPtr + 1) % $numRooms;
        }
    } else {
        $cursor = 0;
        foreach ($selectedRooms as $rIdx => $rm) {
            $q = $roomQuotas[$rIdx] ?? 0;
            $roomBuckets[$rIdx] = array_slice($ordered, $cursor, $q);
            $cursor += $q;
        }
    }

    $assignments = [];
    $occupiedSeatsCheck = [];
    $allocatedRegsCheck = [];

    foreach ($selectedRooms as $rIdx => $rm) {
        $roomCands = $roomBuckets[$rIdx] ?? [];
        if (empty($roomCands)) {
            continue;
        }
        $rows = max(1, (int) ($rm['rows'] ?? 5));
        $cols = max(1, (int) ($rm['cols'] ?? 6));
        $perBench = max(1, (int) ($rm['seats_per_row'] ?? 1));
        $rmCode = (string) ($rm['room_code'] ?? '');
        $usableCap = (int) ($rm['usable_seats'] ?? $rm['total_seats'] ?? ($rows * $cols * $perBench));

        $seatsList = [];
        $sNo = 0;
        for ($r = 1; $r <= $rows && count($seatsList) < count($roomCands); $r++) {
            for ($c = 1; $c <= $cols && count($seatsList) < count($roomCands); $c++) {
                for ($b = 1; $b <= $perBench && count($seatsList) < count($roomCands); $b++) {
                    $sNo++;
                    if ($sNo > $usableCap) {
                        break 3;
                    }
                    $seatsList[] = ['r' => $r, 'c' => $c, 'b' => $b, 'seat_no' => $sNo];
                }
            }
        }

        $grid = [];
        if ($useConstraintPlacer) {
            $queues = [];
            foreach ($roomCands as $cand) {
                $queues[candidateGroupKey($cand, $groupBy)][] = $cand;
            }
            foreach ($queues as $gk => &$qArr) {
                usort($qArr, static fn($a, $b) => strnatcasecmp((string) $a['reg_no'], (string) $b['reg_no']));
                $nQ = count($qArr);
                if ($nQ > 2 && !empty($rules['separate_consecutive_reg'])) {
                    $half = (int) ceil($nQ / 2);
                    $reord = [];
                    for ($i = 0; $i < $half; $i++) {
                        $reord[] = $qArr[$i];
                        if ($i + $half < $nQ) {
                            $reord[] = $qArr[$i + $half];
                        }
                    }
                    $qArr = $reord;
                }
            }
            unset($qArr);
            uksort($queues, static fn($ga, $gb) => count($queues[$gb]) <=> count($queues[$ga]));
            $groupOrder = array_keys($queues);

            foreach ($seatsList as $seat) {
                $r = $seat['r'];
                $c = $seat['c'];
                $b = $seat['b'];

                $bestKey = null;
                $bestScore = PHP_INT_MAX;
                $parity = ($r + (($c - 1) * $perBench) + ($b - 1)) % 2;

                foreach ($groupOrder as $gIdx => $gk) {
                    if (empty($queues[$gk])) {
                        continue;
                    }
                    $candPeek = $queues[$gk][0];
                    $sc = scoreSeatPlacement($grid, $r, $c, $b, $candPeek, $rules, $perBench);
                    $remBonus = min(45, count($queues[$gk]) * 3);
                    $parityBonus = ($gIdx % 2 === $parity) ? 10 : 0;
                    $net = $sc - $remBonus - $parityBonus;
                    if ($net < $bestScore) {
                        $bestScore = $net;
                        $bestKey = $gk;
                    }
                }

                if ($bestKey !== null) {
                    $pickedIdx = 0;
                    if (count($queues[$bestKey]) > 1 && !empty($rules['separate_consecutive_reg'])) {
                        $sc0 = scoreSeatPlacement($grid, $r, $c, $b, $queues[$bestKey][0], $rules, $perBench);
                        $sc1 = scoreSeatPlacement($grid, $r, $c, $b, $queues[$bestKey][1], $rules, $perBench);
                        if ($sc1 < $sc0) {
                            $pickedIdx = 1;
                        }
                    }
                    $chosen = array_splice($queues[$bestKey], $pickedIdx, 1)[0];
                    $grid[$r][$c][$b] = $chosen;
                }
            }

            $numSeats = count($seatsList);
            for ($pass = 0; $pass < 2; $pass++) {
                $improved = false;
                for ($i = 0; $i < $numSeats; $i++) {
                    $sa = $seatsList[$i];
                    $ca = $grid[$sa['r']][$sa['c']][$sa['b']] ?? null;
                    if (!$ca) continue;
                    $penA = scoreSeatPlacement($grid, $sa['r'], $sa['c'], $sa['b'], $ca, $rules, $perBench);
                    if ($penA === 0) continue;

                    for ($j = $i + 1; $j < $numSeats; $j++) {
                        $sb = $seatsList[$j];
                        $cb = $grid[$sb['r']][$sb['c']][$sb['b']] ?? null;
                        if (!$cb || candidateGroupKey($ca, $groupBy) === candidateGroupKey($cb, $groupBy)) {
                            continue;
                        }
                        $penB = scoreSeatPlacement($grid, $sb['r'], $sb['c'], $sb['b'], $cb, $rules, $perBench);
                        $grid[$sa['r']][$sa['c']][$sa['b']] = $cb;
                        $grid[$sb['r']][$sb['c']][$sb['b']] = $ca;
                        $newPen = scoreSeatPlacement($grid, $sa['r'], $sa['c'], $sa['b'], $cb, $rules, $perBench)
                                + scoreSeatPlacement($grid, $sb['r'], $sb['c'], $sb['b'], $ca, $rules, $perBench);
                        if ($newPen < ($penA + $penB)) {
                            $improved = true;
                            break;
                        }
                        $grid[$sa['r']][$sa['c']][$sa['b']] = $ca;
                        $grid[$sb['r']][$sb['c']][$sb['b']] = $cb;
                    }
                }
                if (!$improved) break;
            }
        } else {
            foreach ($seatsList as $idx => $seat) {
                $grid[$seat['r']][$seat['c']][$seat['b']] = $roomCands[$idx];
            }
        }

        foreach ($seatsList as $seat) {
            $r = $seat['r'];
            $c = $seat['c'];
            $b = $seat['b'];
            $stu = $grid[$r][$c][$b] ?? null;
            if (!$stu) {
                continue;
            }
            $reg = (string) $stu['reg_no'];
            $seatCoord = "{$rmCode}|{$r}|{$c}|{$b}";
            if (isset($allocatedRegsCheck[$reg]) || isset($occupiedSeatsCheck[$seatCoord])) {
                return ['ok' => false, 'error' => 'Internal allocation invariant check failed (duplicate seat/student).'];
            }
            $allocatedRegsCheck[$reg] = true;
            $occupiedSeatsCheck[$seatCoord] = true;

            $assignments[] = [
                'reg_no' => $reg,
                'student_name' => (string) ($stu['name'] ?? ''),
                'department' => (string) ($stu['department'] ?? 'CT'),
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
                'seat_no' => $seat['seat_no'],
            ];
        }
    }

    if (count($assignments) !== $totalStudents) {
        return ['ok' => false, 'error' => 'Could not allocate all candidates inside selected room grids. Verify row × col × seats-per-bench matches total_seats.'];
    }

    $constraintReport = analyzeExamSeatingConstraints($assignments, $selectedRooms, $rules);
    $versionId = 'ver-' . date('YmdHis') . '-' . bin2hex(random_bytes(2));

    storeUpdate('examinations', static function (array $store) use (
        $examUid, $versionId, $versionLabel, $strategy, $rules, $constraintReport, $excludedApplied,
        $selectedRooms, $totalStudents, $totalCapacity, $assignments, $actorId
    ): array {
        $exam = &$store['exams'][$examUid];
        $nextNo = count($exam['versions'] ?? []) + 1;
        $label = trim($versionLabel) !== '' ? trim($versionLabel) : ("Version {$nextNo} (" . strtoupper(str_replace('_', ' ', $strategy)) . ")");
        $exam['versions'][] = [
            'version_id' => $versionId,
            'version_no' => $nextNo,
            'version_label' => $label,
            'strategy' => $strategy,
            'rules' => $rules,
            'constraint_report' => $constraintReport,
            'excluded_regs' => $excludedApplied,
            'rooms_snapshot' => array_values($selectedRooms),
            'total_students' => $totalStudents,
            'total_capacity' => $totalCapacity,
            'is_published' => false,
            'assignments' => $assignments,
            'created_by' => $actorId,
            'created_at' => date('c'),
        ];
        $exam['latest_version_id'] = $versionId;
        $ruleSummary = $constraintReport['satisfied'] ? 'All enabled restrictions satisfied' : (count($constraintReport['explanations']) . ' restriction warning(s)');
        appendExamAuditLog($exam, $actorId, 'SEATING_GENERATED', "Generated {$label}: {$totalStudents} students across " . count($selectedRooms) . " rooms ({$ruleSummary}).");
        return $store;
    }, $store);

    syncExaminationStoreRecordToDb($examUid);
    return [
        'ok' => true,
        'error' => '',
        'version_id' => $versionId,
        'constraint_report' => $constraintReport,
        'excluded_count' => count($excludedApplied),
    ];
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
    syncExaminationStoreRecordToDb($examUid);
}

function moveOrSwapExamSeat(string $examUid, string $versionId, string $regNo, string $targetRoomCode, int $targetRow, int $targetCol, string $actorId, int $targetBench = 1): array
{
    $error = '';
    storeUpdate('examinations', static function (array $store) use ($examUid, $versionId, $regNo, $targetRoomCode, $targetRow, $targetCol, $targetBench, $actorId, &$error): array {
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
            $perBench = max(1, (int) ($roomMeta['seats_per_row'] ?? 1));
            $cleanBench = max(1, min($perBench, $targetBench));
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
                $aBench = max(1, (int) ($a['bench_slot'] ?? 1));
                if (strcasecmp((string) ($a['room_code'] ?? ''), $targetRoomCode) === 0 && (int) $a['row'] === $targetRow && (int) $a['col'] === $targetCol && $aBench === $cleanBench) {
                    $dstIdx = $idx;
                }
            }
            if ($srcIdx === null) {
                $error = "Student {$regNo} is not allocated in this version.";
                return $store;
            }

            $srcOld = $ver['assignments'][$srcIdx];
            $newSeatNo = ((($targetRow - 1) * $maxC) + ($targetCol - 1)) * $perBench + $cleanBench;
            $totalSeats = max(1, (int) ($roomMeta['total_seats'] ?? ($maxR * $maxC * $perBench)));
            if ($newSeatNo > $totalSeats) {
                $error = "Seat {$newSeatNo} is beyond {$targetRoomCode} capacity ({$totalSeats} seats).";
                return $store;
            }
            if ($dstIdx !== null && $dstIdx !== $srcIdx) {
                $ver['assignments'][$srcIdx]['room_id'] = (string) $roomMeta['id'];
                $ver['assignments'][$srcIdx]['room_code'] = (string) $roomMeta['room_code'];
                $ver['assignments'][$srcIdx]['room_name'] = (string) $roomMeta['room_name'];
                $ver['assignments'][$srcIdx]['building_name'] = (string) ($roomMeta['building_name'] ?? '');
                $ver['assignments'][$srcIdx]['floor_number'] = (string) ($roomMeta['floor_number'] ?? '');
                $ver['assignments'][$srcIdx]['row'] = $targetRow;
                $ver['assignments'][$srcIdx]['col'] = $targetCol;
                $ver['assignments'][$srcIdx]['bench_slot'] = $cleanBench;
                $ver['assignments'][$srcIdx]['seat_no'] = $newSeatNo;

                $ver['assignments'][$dstIdx]['room_id'] = $srcOld['room_id'];
                $ver['assignments'][$dstIdx]['room_code'] = $srcOld['room_code'];
                $ver['assignments'][$dstIdx]['room_name'] = $srcOld['room_name'];
                $ver['assignments'][$dstIdx]['building_name'] = $srcOld['building_name'];
                $ver['assignments'][$dstIdx]['floor_number'] = $srcOld['floor_number'];
                $ver['assignments'][$dstIdx]['row'] = $srcOld['row'];
                $ver['assignments'][$dstIdx]['col'] = $srcOld['col'];
                $ver['assignments'][$dstIdx]['bench_slot'] = $srcOld['bench_slot'] ?? 1;
                $ver['assignments'][$dstIdx]['seat_no'] = $srcOld['seat_no'];
                appendExamAuditLog($exam, $actorId, 'SEAT_SWAPPED', "Swapped {$regNo} with {$ver['assignments'][$dstIdx]['reg_no']} -> {$targetRoomCode} R{$targetRow}C{$targetCol}.");
            } else {
                $ver['assignments'][$srcIdx]['room_id'] = (string) $roomMeta['id'];
                $ver['assignments'][$srcIdx]['room_code'] = (string) $roomMeta['room_code'];
                $ver['assignments'][$srcIdx]['room_name'] = (string) $roomMeta['room_name'];
                $ver['assignments'][$srcIdx]['building_name'] = (string) ($roomMeta['building_name'] ?? '');
                $ver['assignments'][$srcIdx]['floor_number'] = (string) ($roomMeta['floor_number'] ?? '');
                $ver['assignments'][$srcIdx]['row'] = $targetRow;
                $ver['assignments'][$srcIdx]['col'] = $targetCol;
                $ver['assignments'][$srcIdx]['bench_slot'] = $cleanBench;
                $ver['assignments'][$srcIdx]['seat_no'] = $newSeatNo;
                appendExamAuditLog($exam, $actorId, 'SEAT_MOVED', "Moved {$regNo} to {$targetRoomCode} R{$targetRow}C{$targetCol} (Seat {$newSeatNo}).");
            }

            if (!empty($ver['rules']) && is_array($ver['rules'])) {
                $ver['constraint_report'] = analyzeExamSeatingConstraints($ver['assignments'], $ver['rooms_snapshot'] ?? [], $ver['rules']);
            }
            break;
        }
        return $store;
    }, loadExaminationsStore());

    if ($error === '') {
        syncExaminationStoreRecordToDb($examUid);
    }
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
        $exSems = parseSemesterList((string) ($exam['semester'] ?? '0'));
        $isCand = false;
        foreach ($exam['students'] ?? [] as $st) {
            if (strcasecmp((string) ($st['reg_no'] ?? ''), $regNo) === 0) {
                $isCand = true;
                break;
            }
        }
        $deptOk = ($exDept === 'ALL' || normalizeDeptCode($exDept) === $normDept);
        $semOk = (empty($exSems) || in_array($semNum, $exSems, true));
        $matchesClass = $deptOk && $semOk;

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
