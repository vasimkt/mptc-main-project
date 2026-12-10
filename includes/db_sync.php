<?php
/**
 * Centralized MySQL synchronization helper for MPTC Vadakara (`mptc_vadakara`).
 * Bridges portal actions and flat-file stores (`data/*.json.php`) with the
 * relational schema in `database/schema.sql`.
 */

require_once __DIR__ . '/store.php';

function dbSyncGetPdo(?string &$errorOut = null): ?PDO
{
    static $bootstrapSynced = false;
    if (!defined('MPTC_DB_NONFATAL')) {
        define('MPTC_DB_NONFATAL', true);
    }
    $dbFile = __DIR__ . '/../admin/includes/db.php';
    if (!file_exists($dbFile)) {
        $errorOut = 'Missing admin/includes/db.php';
        return null;
    }
    require_once $dbFile;
    if (function_exists('mptc_get_pdo')) {
        $pdo = mptc_get_pdo(true, $errorOut);
        if ($pdo instanceof PDO && !$bootstrapSynced) {
            $bootstrapSynced = true;
            try {
                $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
                if ($userCount === 0) {
                    dbSyncAllFromStores($pdo);
                }
            } catch (Throwable $ignored) {
                // Schema bootstrap may not have completed under custom permissions
                error_log('[MPTC DB] Initial data sync failed: ' . $ignored->getMessage());
            }
        }
        return $pdo;
    }
    return null;
}

function dbNormalizeDeptCode(string $code): string
{
    $c = strtoupper(trim($code));
    $map = [
        'CE'  => 'CT',
        'BME' => 'BM',
        'CHE' => 'CG',
        'ELE' => 'EL',
        'EEE' => 'EE',
    ];
    return $map[$c] ?? $c;
}

function dbParseSemesterNumber(string $semStr, int $default = 1): int
{
    if (preg_match('/(\d+)/', $semStr, $m)) {
        return max(1, min(6, (int)$m[1]));
    }
    return max(1, min(6, $default));
}

/**
 * Currently active academic year (e.g. 2026-2027).
 * Uses the configured active year from the timetable store when present,
 * otherwise derives it from today's date (college year starts in June).
 */
function dbAcademicYear(): string
{
    static $year = null;
    if ($year !== null) {
        return $year;
    }
    $store = storeRead('timetables_v2', []);
    $active = trim((string) ($store['active_year'] ?? ''));
    if ($active !== '') {
        $year = $active;
        return $year;
    }
    $month = (int) date('n');
    $current = (int) date('Y');
    $year = $month >= 6 ? ($current . '-' . ($current + 1)) : (($current - 1) . '-' . $current);
    return $year;
}

function dbResolveDepartmentId(PDO $pdo, string $deptCode): ?int
{
    $norm = dbNormalizeDeptCode($deptCode);
    if ($norm === '') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id FROM departments WHERE code = :code LIMIT 1');
    $stmt->execute(['code' => $norm]);
    $id = $stmt->fetchColumn();
    if ($id) {
        return (int)$id;
    }

    $names = [
        'BM' => ['Biomedical Engineering', 'Biomedical'],
        'CT' => ['Computer Engineering', 'Computer Engg'],
        'CG' => ['Computer Science and Technology', 'Computer Science'],
        'EL' => ['Electronics Engineering', 'Electronics'],
        'EE' => ['Electrical & Electronics Engineering', 'Electrical'],
    ];
    $fullName = $names[$norm][0] ?? ($norm . ' Department');
    $shortName = $names[$norm][1] ?? $norm;
    $ins = $pdo->prepare('INSERT IGNORE INTO departments (code, name, short_name, is_active) VALUES (:code, :name, :short, 1)');
    $ins->execute(['code' => $norm, 'name' => $fullName, 'short' => $shortName]);

    $stmt->execute(['code' => $norm]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

/**
 * Allocate a unique username & email pair in `users` for a given role/identifier.
 */
function dbEnsureUniqueUserAccount(
    PDO $pdo,
    string $preferredUsername,
    string $preferredEmail,
    string $passwordHash,
    string $role,
    int $isActive,
    string $rolePrefix
): int {
    $cleanUser = strtolower(preg_replace('/[^a-zA-Z0-9_.\-]/', '_', trim($preferredUsername)));
    if ($cleanUser === '') {
        $cleanUser = $rolePrefix . '_' . bin2hex(random_bytes(3));
    }
    $cleanEmail = strtolower(trim($preferredEmail));
    if ($cleanEmail === '') {
        $cleanEmail = $cleanUser . '@mptc.local';
    }

    // Check if username or email is already taken by another user
    $chk = $pdo->prepare('SELECT id, role FROM users WHERE username = :u OR email = :e LIMIT 1');
    $chk->execute(['u' => $cleanUser, 'e' => $cleanEmail]);
    $existing = $chk->fetch();
    if ($existing) {
        if ($existing['role'] === $role) {
            $upd = $pdo->prepare('UPDATE users SET password_hash = :ph, is_active = :act WHERE id = :id');
            $upd->execute(['ph' => $passwordHash, 'act' => $isActive, 'id' => (int)$existing['id']]);
            return (int)$existing['id'];
        }
        // Collision with another role (e.g. student 0001 vs teacher 0001)
        $cleanUser = $rolePrefix . '_' . $cleanUser;
        $cleanEmail = $cleanUser . '@mptc.local';

        $chk2 = $pdo->prepare('SELECT id FROM users WHERE username = :u OR email = :e LIMIT 1');
        $chk2->execute(['u' => $cleanUser, 'e' => $cleanEmail]);
        $existing2 = $chk2->fetchColumn();
        if ($existing2) {
            $upd = $pdo->prepare('UPDATE users SET password_hash = :ph, is_active = :act WHERE id = :id');
            $upd->execute(['ph' => $passwordHash, 'act' => $isActive, 'id' => (int)$existing2]);
            return (int)$existing2;
        }
    }

    $ins = $pdo->prepare(
        'INSERT INTO users (username, email, password_hash, role, is_active) VALUES (:u, :e, :ph, :r, :act)'
    );
    $ins->execute([
        'u'   => substr($cleanUser, 0, 50),
        'e'   => substr($cleanEmail, 0, 120),
        'ph'  => $passwordHash,
        'r'   => $role,
        'act' => $isActive,
    ]);
    return (int)$pdo->lastInsertId();
}

function dbSyncAdmin(PDO $pdo, array $admin): void
{
    $username = trim((string)($admin['username'] ?? ''));
    $hash = (string)($admin['password_hash'] ?? '');
    if ($username === '' || $hash === '') {
        return;
    }
    $active = !empty($admin['active']) ? 1 : 0;
    dbEnsureUniqueUserAccount(
        $pdo,
        $username,
        strtolower($username) . '@mptc.local',
        $hash,
        'admin',
        $active,
        'adm'
    );
}

function dbEnsureClassId(PDO $pdo, int $deptId, int $sem, string $year = ''): int
{
    if ($year === '') {
        $year = dbAcademicYear();
    }
    $stmt = $pdo->prepare('SELECT id FROM classes WHERE department_id = :dept AND semester = :sem AND academic_year = :yr LIMIT 1');
    $stmt->execute(['dept' => $deptId, 'sem' => $sem, 'yr' => $year]);
    $id = $stmt->fetchColumn();
    if ($id) {
        return (int)$id;
    }

    $dCode = (string)($pdo->query('SELECT code FROM departments WHERE id = ' . (int)$deptId . ' LIMIT 1')->fetchColumn() ?: 'CT');
    $classCode = $dCode . '-S' . $sem . '-' . substr($year, 0, 4);
    $pdo->prepare(
        'INSERT IGNORE INTO classes (class_code, department_id, semester, academic_year, is_active) VALUES (:cc, :dept, :sem, :yr, 1)'
    )->execute(['cc' => $classCode, 'dept' => $deptId, 'sem' => $sem, 'yr' => $year]);

    $stmt->execute(['dept' => $deptId, 'sem' => $sem, 'yr' => $year]);
    return (int)$stmt->fetchColumn();
}

function dbSyncStudent(PDO $pdo, array $student): ?int
{
    $regNo = strtoupper(trim((string)($student['reg_no'] ?? '')));
    $name = trim((string)($student['name'] ?? ''));
    $deptCode = (string)($student['department'] ?? 'CT');
    $semNum = dbParseSemesterNumber((string)($student['semester'] ?? '1'));
    $hash = (string)($student['password_hash'] ?? password_hash('Student@123', PASSWORD_DEFAULT));
    $active = !empty($student['active']) ? 1 : 0;
    $email = trim((string)($student['email'] ?? (strtolower($regNo) . '@mptc.local')));
    $photo = trim((string)($student['photo_path'] ?? '')) ?: null;

    if ($regNo === '' || $name === '') {
        return null;
    }

    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return null;
    }
    $classId = dbEnsureClassId($pdo, $deptId, $semNum);

    $stmt = $pdo->prepare('SELECT id, user_id FROM students WHERE register_number = :reg LIMIT 1');
    $stmt->execute(['reg' => $regNo]);
    $row = $stmt->fetch();

    $status = $active ? 'approved' : 'pending';
    $admYear = (int)date('Y');
    if (!empty($student['created_at']) && preg_match('/^(\d{4})/', (string)$student['created_at'], $ym)) {
        $admYear = max(1990, min(2155, (int)$ym[1]));
    }

    if ($row) {
        $userId = (int)$row['user_id'];
        $pdo->prepare('UPDATE users SET password_hash = :ph, is_active = :act WHERE id = :uid')
            ->execute(['ph' => $hash, 'act' => $active, 'uid' => $userId]);

        $pdo->prepare(
            'UPDATE students SET full_name = :name, email = :email, department_id = :dept, class_id = COALESCE(:cid, class_id), current_semester = :sem, photo_path = COALESCE(:photo, photo_path), status = :st WHERE id = :id'
        )->execute([
            'name'  => $name,
            'email' => $email,
            'dept'  => $deptId,
            'cid'   => $classId ?: null,
            'sem'   => $semNum,
            'photo' => $photo,
            'st'    => $status,
            'id'    => (int)$row['id'],
        ]);
        return (int)$row['id'];
    }

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $userId = dbEnsureUniqueUserAccount($pdo, $regNo, $email, $hash, 'student', $active, 'stu');
        $ins = $pdo->prepare(
            'INSERT INTO students (
                user_id, register_number, full_name, date_of_birth, gender, email, mobile,
                department_id, class_id, current_semester, admission_year, photo_path, status
            ) VALUES (
                :uid, :reg, :name, :dob, :gender, :email, :mobile,
                :dept, :cid, :sem, :ayear, :photo, :status
            )'
        );
        $ins->execute([
            'uid'    => $userId,
            'reg'    => $regNo,
            'name'   => $name,
            'dob'    => '2007-01-01',
            'gender' => 'Male',
            'email'  => $email,
            'mobile' => '0000000000',
            'dept'   => $deptId,
            'cid'    => $classId ?: null,
            'sem'    => $semNum,
            'ayear'  => $admYear,
            'photo'  => $photo,
            'status' => $status,
        ]);
        $studentId = (int)$pdo->lastInsertId();
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->commit();
        }
        return $studentId;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[MPTC DB] Student sync failed: ' . $e->getMessage());
        return null;
    }
}

function dbDeleteStudentByRegNo(PDO $pdo, string $regNo): void
{
    $stmt = $pdo->prepare('SELECT user_id FROM students WHERE register_number = :reg LIMIT 1');
    $stmt->execute(['reg' => strtoupper(trim($regNo))]);
    $uid = $stmt->fetchColumn();
    if ($uid) {
        $pdo->prepare('DELETE FROM users WHERE id = :uid')->execute(['uid' => (int)$uid]);
    }
}

function dbUpdateStudentPassword(PDO $pdo, string $regNo, string $hash): void
{
    $stmt = $pdo->prepare('SELECT user_id FROM students WHERE register_number = :reg LIMIT 1');
    $stmt->execute(['reg' => strtoupper(trim($regNo))]);
    $uid = $stmt->fetchColumn();
    if ($uid) {
        $pdo->prepare('UPDATE users SET password_hash = :ph WHERE id = :uid')->execute(['ph' => $hash, 'uid' => (int)$uid]);
    }
}

function dbSetStudentActive(PDO $pdo, string $regNo, bool $active): void
{
    $stmt = $pdo->prepare('SELECT id, user_id FROM students WHERE register_number = :reg LIMIT 1');
    $stmt->execute(['reg' => strtoupper(trim($regNo))]);
    $row = $stmt->fetch();
    if ($row) {
        $pdo->prepare('UPDATE users SET is_active = :act WHERE id = :uid')
            ->execute(['act' => $active ? 1 : 0, 'uid' => (int)$row['user_id']]);
        $pdo->prepare('UPDATE students SET status = :st WHERE id = :id')
            ->execute(['st' => $active ? 'approved' : 'pending', 'id' => (int)$row['id']]);
    }
}

function dbSyncTeacher(PDO $pdo, array $teacher): ?int
{
    $staffId = strtoupper(trim((string)($teacher['staff_id'] ?? '')));
    $fullName = trim((string)($teacher['full_name'] ?? $teacher['name'] ?? ''));
    $deptCode = (string)($teacher['department'] ?? 'CT');
    $facRole = function_exists('normalizeFacultyRole')
        ? normalizeFacultyRole((string)($teacher['role'] ?? 'Teacher'))
        : 'Teacher';
    $designation = trim((string)($teacher['designation'] ?? '')) ?: $facRole;
    $assignedClass = trim((string)($teacher['assigned_class'] ?? '')) ?: null;
    $mobile = trim((string)($teacher['mobile'] ?? '')) ?: '0000000000';
    $email = trim((string)($teacher['email'] ?? (strtolower($staffId) . '@mptc.local')));
    $photo = trim((string)($teacher['photo_path'] ?? '')) ?: null;
    $hash = (string)($teacher['password_hash'] ?? password_hash('Teacher@123', PASSWORD_DEFAULT));
    $active = !empty($teacher['active']) ? 1 : 0;

    if ($staffId === '' || $fullName === '') {
        return null;
    }

    $deptId = dbResolveDepartmentId($pdo, $deptCode);

    $stmt = $pdo->prepare('SELECT id, user_id FROM teachers WHERE staff_id = :sid LIMIT 1');
    $stmt->execute(['sid' => $staffId]);
    $row = $stmt->fetch();

    if ($row) {
        $teacherId = (int)$row['id'];
        $userId = (int)$row['user_id'];
        $pdo->prepare('UPDATE users SET password_hash = :ph, is_active = :act WHERE id = :uid')
            ->execute(['ph' => $hash, 'act' => $active, 'uid' => $userId]);
        $pdo->prepare(
            'UPDATE teachers SET full_name = :name, email = :email, mobile = :mob, department_id = :dept, faculty_role = :frole, designation = :desig, assigned_class = :aclass, photo_path = COALESCE(:photo, photo_path), is_active = :act WHERE id = :id'
        )->execute([
            'name'   => $fullName,
            'email'  => $email,
            'mob'    => substr($mobile, 0, 15),
            'dept'   => $deptId,
            'frole'  => $facRole,
            'desig'  => substr($designation, 0, 80),
            'aclass' => $assignedClass ? substr($assignedClass, 0, 40) : null,
            'photo'  => $photo,
            'act'    => $active,
            'id'     => $teacherId,
        ]);
    } else {
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        try {
            $userId = dbEnsureUniqueUserAccount($pdo, $staffId, $email, $hash, 'teacher', $active, 'tch');
            $ins = $pdo->prepare(
                'INSERT INTO teachers (
                    user_id, staff_id, full_name, email, mobile, department_id,
                    faculty_role, designation, assigned_class, photo_path, is_active, joined_date
                ) VALUES (
                    :uid, :sid, :name, :email, :mob, :dept,
                    :frole, :desig, :aclass, :photo, :act, :jdate
                )'
            );
            $ins->execute([
                'uid'    => $userId,
                'sid'    => $staffId,
                'name'   => $fullName,
                'email'  => $email,
                'mob'    => substr($mobile, 0, 15),
                'dept'   => $deptId,
                'frole'  => $facRole,
                'desig'  => substr($designation, 0, 80),
                'aclass' => $assignedClass ? substr($assignedClass, 0, 40) : null,
                'photo'  => $photo,
                'act'    => $active,
                'jdate'  => date('Y-m-d'),
            ]);
            $teacherId = (int)$pdo->lastInsertId();
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[MPTC DB] Teacher sync failed: ' . $e->getMessage());
            return null;
        }
    }

    // Sync teacher_subjects assignments if subject codes exist in subjects table
    $subCodes = is_array($teacher['subjects'] ?? null) ? $teacher['subjects'] : [];
    foreach ($subCodes as $sc) {
        $sc = strtoupper(trim((string)$sc));
        if ($sc === '') {
            continue;
        }
        $sStmt = $pdo->prepare(
            'SELECT id, semester FROM subjects WHERE code = :code AND (:dept IS NULL OR department_id = :dept2) LIMIT 1'
        );
        $sStmt->execute(['code' => $sc, 'dept' => $deptId, 'dept2' => $deptId]);
        $subRow = $sStmt->fetch();
        if (!$subRow) {
            $sStmt2 = $pdo->prepare('SELECT id, semester FROM subjects WHERE code = :code LIMIT 1');
            $sStmt2->execute(['code' => $sc]);
            $subRow = $sStmt2->fetch();
        }
        if ($subRow) {
            $cid = dbEnsureClassId($pdo, $deptId ?: 1, (int)$subRow['semester']);
            $pdo->prepare(
                'INSERT IGNORE INTO teacher_subjects (teacher_id, subject_id, class_id, academic_year, is_active) VALUES (:tid, :subid, :cid, :ayear, 1)'
            )->execute([
                'tid'   => $teacherId,
                'subid' => (int)$subRow['id'],
                'cid'   => $cid,
                'ayear' => dbAcademicYear(),
            ]);
        }
    }

    return $teacherId;
}

function dbDeleteTeacherByStaffId(PDO $pdo, string $staffId): void
{
    $stmt = $pdo->prepare('SELECT user_id FROM teachers WHERE staff_id = :sid LIMIT 1');
    $stmt->execute(['sid' => strtoupper(trim($staffId))]);
    $uid = $stmt->fetchColumn();
    if ($uid) {
        $pdo->prepare('DELETE FROM users WHERE id = :uid')->execute(['uid' => (int)$uid]);
    }
}

function dbUpdateTeacherPassword(PDO $pdo, string $staffId, string $hash): void
{
    $stmt = $pdo->prepare('SELECT user_id FROM teachers WHERE staff_id = :sid LIMIT 1');
    $stmt->execute(['sid' => strtoupper(trim($staffId))]);
    $uid = $stmt->fetchColumn();
    if ($uid) {
        $pdo->prepare('UPDATE users SET password_hash = :ph WHERE id = :uid')->execute(['ph' => $hash, 'uid' => (int)$uid]);
    }
}

function dbSyncSubject(PDO $pdo, string $deptCode, array $subject): ?int
{
    $code = strtoupper(trim((string)($subject['code'] ?? '')));
    $name = trim((string)($subject['name'] ?? ''));
    $sem = max(1, min(6, (int)($subject['semester'] ?? 1)));
    $credits = max(0.5, min(10.0, (float)($subject['credits'] ?? 3.0)));
    $typeRaw = (string)($subject['type'] ?? 'Theory');
    $allowedTypes = ['Theory', 'Practical', 'Lab', 'Project', 'Seminar'];
    $type = in_array($typeRaw, $allowedTypes, true) ? $typeRaw : 'Theory';

    if ($code === '' || $name === '') {
        return null;
    }

    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return null;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO subjects (code, name, department_id, semester, credits, type, is_active)
         VALUES (:code, :name, :dept, :sem, :credits, :type, 1)
         ON DUPLICATE KEY UPDATE name = VALUES(name), credits = VALUES(credits), type = VALUES(type), is_active = 1'
    );
    $stmt->execute([
        'code'    => substr($code, 0, 20),
        'name'    => substr($name, 0, 180),
        'dept'    => $deptId,
        'sem'     => $sem,
        'credits' => $credits,
        'type'    => $type,
    ]);

    $idStmt = $pdo->prepare('SELECT id FROM subjects WHERE department_id = :dept AND semester = :sem AND code = :code LIMIT 1');
    $idStmt->execute(['dept' => $deptId, 'sem' => $sem, 'code' => substr($code, 0, 20)]);
    $id = $idStmt->fetchColumn();
    return $id ? (int)$id : null;
}

function dbDeleteSubject(PDO $pdo, string $deptCode, string $subCode, int $semNum = 0): void
{
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    $code = strtoupper(trim($subCode));
    if ($code === '') {
        return;
    }
    if ($deptId && $semNum > 0) {
        $pdo->prepare('DELETE FROM subjects WHERE department_id = :dept AND code = :code AND semester = :sem')
            ->execute(['dept' => $deptId, 'code' => $code, 'sem' => $semNum]);
    } elseif ($deptId) {
        $pdo->prepare('DELETE FROM subjects WHERE department_id = :dept AND code = :code')
            ->execute(['dept' => $deptId, 'code' => $code]);
    } else {
        $pdo->prepare('DELETE FROM subjects WHERE code = :code')->execute(['code' => $code]);
    }
}

function dbResolveFallbackSubjectId(PDO $pdo, int $deptId, int $sem): int
{
    $s = $pdo->prepare('SELECT id FROM subjects WHERE department_id = :dept AND semester = :sem AND is_active = 1 ORDER BY id ASC LIMIT 1');
    $s->execute(['dept' => $deptId, 'sem' => $sem]);
    $id = $s->fetchColumn();
    if ($id) {
        return (int)$id;
    }

    $s2 = $pdo->prepare('SELECT id FROM subjects WHERE department_id = :dept AND is_active = 1 ORDER BY id ASC LIMIT 1');
    $s2->execute(['dept' => $deptId]);
    $id2 = $s2->fetchColumn();
    if ($id2) {
        return (int)$id2;
    }

    $pdo->prepare(
        'INSERT IGNORE INTO subjects (code, name, department_id, semester, credits, type, is_active) VALUES (:code, :name, :dept, :sem, 3.0, \'Theory\', 1)'
    )->execute(['code' => 'GEN101', 'name' => 'General Session', 'dept' => $deptId, 'sem' => $sem]);

    $s->execute(['dept' => $deptId, 'sem' => $sem]);
    return (int)$s->fetchColumn();
}

function dbResolveFallbackTeacherId(PDO $pdo, int $deptId, ?string $preferredStaffId = null): int
{
    if ($preferredStaffId !== null && $preferredStaffId !== '') {
        $t = $pdo->prepare('SELECT id FROM teachers WHERE staff_id = :sid LIMIT 1');
        $t->execute(['sid' => strtoupper(trim($preferredStaffId))]);
        $tid = $t->fetchColumn();
        if ($tid) {
            return (int)$tid;
        }
    }

    $t2 = $pdo->prepare('SELECT id FROM teachers WHERE department_id = :dept AND is_active = 1 ORDER BY id ASC LIMIT 1');
    $t2->execute(['dept' => $deptId]);
    $tid2 = $t2->fetchColumn();
    if ($tid2) {
        return (int)$tid2;
    }

    $tid3 = $pdo->query('SELECT id FROM teachers WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($tid3) {
        return (int)$tid3;
    }

    // Create a system attendance recorder teacher row so FK never blocks admin attendance
    $tid = dbSyncTeacher($pdo, [
        'staff_id'   => 'SYS_STAFF',
        'full_name'  => 'College Faculty',
        'department' => 'CT',
        'role'       => 'Class Teacher',
        'mobile'     => '0000000000',
        'active'     => true,
    ]);
    return $tid ?? 1;
}

function dbSyncAttendanceDay(PDO $pdo, string $regNo, string $attDate, array $periods, ?string $staffId = null): void
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
        return;
    }

    $sStmt = $pdo->prepare('SELECT id, department_id, current_semester FROM students WHERE register_number = :reg LIMIT 1');
    $sStmt->execute(['reg' => strtoupper(trim($regNo))]);
    $stu = $sStmt->fetch();
    if (!$stu) {
        return;
    }

    $studentId = (int)$stu['id'];
    $deptId = (int)$stu['department_id'];
    $sem = (int)$stu['current_semester'];
    $classId = dbEnsureClassId($pdo, $deptId, $sem);

    $dayNum = (int)date('N', strtotime($attDate));
    $fallbackSubId = dbResolveFallbackSubjectId($pdo, $deptId, $sem);
    $fallbackTeacherId = dbResolveFallbackTeacherId($pdo, $deptId, $staffId);

    $statusMap = [
        'P' => 'Present',
        'A' => 'Absent',
        'L' => 'Late',
    ];

    $ttStmt = $pdo->prepare(
        'SELECT tp.subject_id, tp.teacher_id
         FROM timetable_periods tp
         JOIN timetables t ON t.id = tp.timetable_id
         WHERE t.department_id = :dept AND t.semester = :sem AND tp.day_of_week = :dow AND tp.period_no = :p AND tp.is_active = 1
         LIMIT 1'
    );
    $delPeriodStmt = $pdo->prepare(
        'DELETE FROM attendance WHERE student_id = :sid AND attendance_date = :adate AND period = :p'
    );
    $insStmt = $pdo->prepare(
        'INSERT INTO attendance (student_id, class_id, subject_id, teacher_id, attendance_date, status, period)
         VALUES (:sid, :cid, :subid, :tid, :adate, :status, :p)
         ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), status = VALUES(status)'
    );

    foreach ($periods as $pKey => $code) {
        $periodNo = (int)$pKey;
        if ($periodNo < 1 || $periodNo > 7) {
            continue;
        }
        $short = strtoupper(trim((string)$code));
        $status = $statusMap[$short] ?? 'Present';

        $subjectId = $fallbackSubId;
        $teacherId = $fallbackTeacherId;

        if ($dayNum >= 1 && $dayNum <= 6) {
            $ttStmt->execute(['dept' => $deptId, 'sem' => $sem, 'dow' => $dayNum, 'p' => $periodNo]);
            $tt = $ttStmt->fetch();
            if ($tt) {
                $subjectId = (int)$tt['subject_id'];
                if ($staffId === null) {
                    $teacherId = (int)$tt['teacher_id'];
                }
            }
        }

        // Keep one clean record per student/date/period even if subject changed
        $delPeriodStmt->execute(['sid' => $studentId, 'adate' => $attDate, 'p' => $periodNo]);
        $insStmt->execute([
            'sid'    => $studentId,
            'cid'    => $classId,
            'subid'  => $subjectId,
            'tid'    => $teacherId,
            'adate'  => $attDate,
            'status' => $status,
            'p'      => $periodNo,
        ]);
    }
}

function dbDeleteAttendanceDay(PDO $pdo, string $regNo, string $attDate): void
{
    $sStmt = $pdo->prepare('SELECT id FROM students WHERE register_number = :reg LIMIT 1');
    $sStmt->execute(['reg' => strtoupper(trim($regNo))]);
    $studentId = $sStmt->fetchColumn();
    if ($studentId) {
        $pdo->prepare('DELETE FROM attendance WHERE student_id = :sid AND attendance_date = :adate')
            ->execute(['sid' => (int)$studentId, 'adate' => $attDate]);
    }
}

function dbResolveSubjectByCodeForStudent(PDO $pdo, int $deptId, int $sem, string $subCode, ?string $subName = null): int
{
    $code = strtoupper(trim($subCode));
    $stmt = $pdo->prepare('SELECT id FROM subjects WHERE department_id = :dept AND code = :code ORDER BY (semester = :sem) DESC, id ASC LIMIT 1');
    $stmt->execute(['dept' => $deptId, 'code' => $code, 'sem' => $sem]);
    $id = $stmt->fetchColumn();
    if ($id) {
        return (int)$id;
    }

    $pdo->prepare(
        'INSERT INTO subjects (code, name, department_id, semester, credits, type, is_active)
         VALUES (:code, :name, :dept, :sem, 3.0, \'Theory\', 1)
         ON DUPLICATE KEY UPDATE name = VALUES(name)'
    )->execute([
        'code' => substr($code, 0, 20),
        'name' => substr(trim((string)($subName ?: $code)), 0, 180),
        'dept' => $deptId,
        'sem'  => $sem,
    ]);

    $stmt->execute(['dept' => $deptId, 'code' => $code, 'sem' => $sem]);
    return (int)$stmt->fetchColumn();
}

function dbSyncInternalMarks(
    PDO $pdo,
    string $regNo,
    string $subCode,
    float|int $s1,
    float|int $s2,
    float|int $assign,
    ?string $staffId = null,
    ?float $schematic = null,
    ?float $explicitInternal = null,
    string $attMode = 'auto',
    float $attPct = 0.0,
    string $remarks = 'Series & Internal Marks'
): void {
    $sStmt = $pdo->prepare('SELECT id, department_id, current_semester FROM students WHERE register_number = :reg LIMIT 1');
    $sStmt->execute(['reg' => strtoupper(trim($regNo))]);
    $stu = $sStmt->fetch();
    if (!$stu) {
        return;
    }

    $studentId = (int)$stu['id'];
    $deptId = (int)$stu['department_id'];
    $sem = (int)$stu['current_semester'];
    $subjectId = dbResolveSubjectByCodeForStudent($pdo, $deptId, $sem, $subCode);

    $teacherId = null;
    if ($staffId !== null && $staffId !== '') {
        $tStmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_id = :sid LIMIT 1');
        $tStmt->execute(['sid' => strtoupper(trim($staffId))]);
        $tid = $tStmt->fetchColumn();
        $teacherId = $tid ? (int)$tid : null;
    }

    $testAvg = round(((float)$s1 + (float)$s2) / 2, 2);
    $schemVal = $schematic !== null ? round((float)$schematic, 2) : 0.0;
    $internal = $explicitInternal !== null ? round((float)$explicitInternal, 2) : round($testAvg + (float)$assign + $schemVal, 2);
    $modeClean = ($attMode === 'manual') ? 'manual' : 'auto';
    $pdo->prepare(
        'INSERT INTO marks (student_id, subject_id, teacher_id, internal_marks, assignment_marks, test_marks, series1_marks, series2_marks, schematic_marks, attendance_mode, attendance_pct, academic_year, remarks)
         VALUES (:sid, :subid, :tid, :im, :am, :tm, :s1, :s2, :sch, :amode, :apct, :ayear, :rem)
         ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), internal_marks = VALUES(internal_marks), assignment_marks = VALUES(assignment_marks), test_marks = VALUES(test_marks), series1_marks = VALUES(series1_marks), series2_marks = VALUES(series2_marks), schematic_marks = VALUES(schematic_marks), attendance_mode = VALUES(attendance_mode), attendance_pct = VALUES(attendance_pct), remarks = VALUES(remarks)'
    )->execute([
        'sid'   => $studentId,
        'subid' => $subjectId,
        'tid'   => $teacherId,
        'im'    => $internal,
        'am'    => round((float)$assign, 2),
        'tm'    => $testAvg,
        's1'    => round((float)$s1, 2),
        's2'    => round((float)$s2, 2),
        'sch'   => $schemVal,
        'amode' => $modeClean,
        'apct'  => round(max(0.0, min(100.0, $attPct)), 2),
        'ayear' => dbAcademicYear(),
        'rem'   => substr(trim($remarks) ?: 'Series & Internal Marks', 0, 255),
    ]);
}

function dbSyncExamRecord(PDO $pdo, string $regNo, array $exam, ?string $staffId = null): void
{
    $sStmt = $pdo->prepare('SELECT id, department_id, current_semester FROM students WHERE register_number = :reg LIMIT 1');
    $sStmt->execute(['reg' => strtoupper(trim($regNo))]);
    $stu = $sStmt->fetch();
    if (!$stu) {
        return;
    }

    $code = strtoupper(trim((string)($exam['code'] ?? '')));
    $subject = trim((string)($exam['subject'] ?? $code));
    if ($code === '') {
        return;
    }

    $studentId = (int)$stu['id'];
    $deptId = (int)$stu['department_id'];
    $sem = (int)$stu['current_semester'];
    $subjectId = dbResolveSubjectByCodeForStudent($pdo, $deptId, $sem, $code, $subject);

    $teacherId = null;
    if ($staffId !== null && $staffId !== '') {
        $tStmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_id = :sid LIMIT 1');
        $tStmt->execute(['sid' => strtoupper(trim($staffId))]);
        $tid = $tStmt->fetchColumn();
        $teacherId = $tid ? (int)$tid : null;
    }

    $gradeStr = (string)($exam['previous_sem_grade'] ?? 'Pending');
    $remarks = sprintf(
        '%s | %s | %s | %s',
        (string)($exam['exam_date'] ?? ''),
        (string)($exam['session'] ?? ''),
        $gradeStr,
        (string)($exam['status'] ?? 'Scheduled')
    );

    $pdo->prepare(
        'INSERT INTO marks (student_id, subject_id, teacher_id, academic_year, remarks)
         VALUES (:sid, :subid, :tid, :ayear, :rem)
         ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), remarks = VALUES(remarks)'
    )->execute([
        'sid'   => $studentId,
        'subid' => $subjectId,
        'tid'   => $teacherId,
        'ayear' => dbAcademicYear(),
        'rem'   => substr($remarks, 0, 255),
    ]);
}

function dbDeleteExamRecord(PDO $pdo, string $regNo, string $subCode): void
{
    $sStmt = $pdo->prepare('SELECT id FROM students WHERE register_number = :reg LIMIT 1');
    $sStmt->execute(['reg' => strtoupper(trim($regNo))]);
    $stu = $sStmt->fetch();
    if (!$stu || $subCode === '') {
        return;
    }

    $pdo->prepare(
        'UPDATE marks m
         JOIN subjects sub ON sub.id = m.subject_id
         SET m.remarks = NULL
         WHERE m.student_id = :sid AND sub.code = :code'
    )->execute(['sid' => (int)$stu['id'], 'code' => strtoupper(trim($subCode))]);
}

function dbSyncTimetableConfig(
    PDO $pdo,
    string $academicYear,
    array $workingDays,
    array $periods,
    array $breaks,
    string $updatedBy = 'admin',
    array $yearSchedules = []
): void {
    $yr = trim($academicYear) ?: dbAcademicYear();
    $daysCsv = implode(',', array_map('intval', $workingDays)) ?: '1,2,3,4,5';
    $slotsPayload = [
        'periods' => $periods,
        'year_schedules' => $yearSchedules,
    ];
    $slotsJson = json_encode($slotsPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    $breaksJson = json_encode(array_values($breaks), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';

    $pdo->prepare('INSERT IGNORE INTO academic_years (year_label, is_active) VALUES (:yr, 1)')->execute(['yr' => $yr]);
    $pdo->prepare(
        'INSERT INTO timetable_configs (academic_year, working_days, slots_json, breaks_json, updated_by)
         VALUES (:yr, :days, :slots, :breaks, :upd)
         ON DUPLICATE KEY UPDATE working_days = VALUES(working_days), slots_json = VALUES(slots_json), breaks_json = VALUES(breaks_json), updated_by = VALUES(updated_by)'
    )->execute([
        'yr'     => substr($yr, 0, 20),
        'days'   => substr($daysCsv, 0, 40),
        'slots'  => $slotsJson,
        'breaks' => $breaksJson,
        'upd'    => substr($updatedBy, 0, 60),
    ]);
}

function dbSyncTimetablePublishState(
    PDO $pdo,
    string $academicYear,
    string $deptCode,
    int $semVal,
    string $division,
    bool $published,
    string $actorId
): void {
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return;
    }
    $yr = trim($academicYear) ?: dbAcademicYear();
    $sem = max(1, min(6, $semVal));
    $div = strtoupper(preg_replace('/[^A-Z0-9]/', '', $division)) ?: 'A';
    $status = $published ? 'published' : 'draft';

    $pdo->prepare(
        'INSERT INTO timetables (academic_year, department_id, semester, division, status, published_by, published_at)
         VALUES (:yr, :dept, :sem, :div, :st, :pubby, :pubat)
         ON DUPLICATE KEY UPDATE status = VALUES(status), published_by = VALUES(published_by), published_at = VALUES(published_at)'
    )->execute([
        'yr'    => substr($yr, 0, 20),
        'dept'  => $deptId,
        'sem'   => $sem,
        'div'   => substr($div, 0, 15),
        'st'    => $status,
        'pubby' => $published ? substr($actorId, 0, 60) : null,
        'pubat' => $published ? date('Y-m-d H:i:s') : null,
    ]);
}

function dbDeleteTimetableSlot(
    PDO $pdo,
    string $academicYear,
    string $deptCode,
    int $semVal,
    string $division,
    int $dayVal,
    int $periodVal,
    string $batchCode = ''
): void {
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return;
    }
    $yr = trim($academicYear) ?: dbAcademicYear();
    $sem = max(1, min(6, $semVal));
    $div = strtoupper(preg_replace('/[^A-Z0-9]/', '', $division)) ?: 'A';

    $ttIdStmt = $pdo->prepare('SELECT id FROM timetables WHERE academic_year = :yr AND department_id = :dept AND semester = :sem AND division = :div LIMIT 1');
    $ttIdStmt->execute(['yr' => $yr, 'dept' => $deptId, 'sem' => $sem, 'div' => $div]);
    $ttId = (int)$ttIdStmt->fetchColumn();
    if ($ttId <= 0) {
        return;
    }

    if ($batchCode !== '') {
        $pdo->prepare('DELETE FROM timetable_periods WHERE timetable_id = :ttid AND day_of_week = :dow AND period_no = :p AND batch_code = :b')
            ->execute(['ttid' => $ttId, 'dow' => $dayVal, 'p' => $periodVal, 'b' => strtoupper($batchCode)]);
    } else {
        $pdo->prepare('DELETE FROM timetable_periods WHERE timetable_id = :ttid AND day_of_week = :dow AND period_no = :p')
            ->execute(['ttid' => $ttId, 'dow' => $dayVal, 'p' => $periodVal]);
    }
}

function dbDeleteTimetableHeader(
    PDO $pdo,
    string $academicYear,
    string $deptCode,
    int $semVal,
    string $division
): void {
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return;
    }
    $yr = trim($academicYear) ?: dbAcademicYear();
    $sem = max(1, min(6, $semVal));
    $div = strtoupper(preg_replace('/[^A-Z0-9]/', '', $division)) ?: 'A';
    $pdo->prepare('DELETE FROM timetables WHERE academic_year = :yr AND department_id = :dept AND semester = :sem AND division = :div')
        ->execute(['yr' => $yr, 'dept' => $deptId, 'sem' => $sem, 'div' => $div]);
}

function dbSyncTimetableSlot(
    PDO $pdo,
    string $staffId,
    string $deptCode,
    int $semVal,
    string $dayVal,
    int $periodVal,
    string $subCode,
    string $subName,
    string $roomVal,
    string $academicYear = '',
    string $division = 'A',
    string $batchCode = 'ALL',
    string $startTime = '',
    string $endTime = ''
): void {
    if ($academicYear === '') {
        $academicYear = dbAcademicYear();
    }
    $dayMap = [
        'Monday' => 1, 'Mon' => 1, '1' => 1,
        'Tuesday' => 2, 'Tue' => 2, '2' => 2,
        'Wednesday' => 3, 'Wed' => 3, '3' => 3,
        'Thursday' => 4, 'Thu' => 4, '4' => 4,
        'Friday' => 5, 'Fri' => 5, '5' => 5,
        'Saturday' => 6, 'Sat' => 6, '6' => 6,
    ];
    $dow = is_numeric($dayVal) ? (int)$dayVal : ($dayMap[$dayVal] ?? 0);
    if ($dow < 1 || $dow > 6 || $periodVal < 1 || $periodVal > 10) {
        return;
    }

    $tStmt = $pdo->prepare('SELECT id, department_id FROM teachers WHERE staff_id = :sid LIMIT 1');
    $tStmt->execute(['sid' => strtoupper(trim($staffId))]);
    $teacherRow = $tStmt->fetch();
    if (!$teacherRow) {
        return;
    }

    $teacherId = (int)$teacherRow['id'];
    $deptId = dbResolveDepartmentId($pdo, $deptCode) ?: (int)$teacherRow['department_id'];
    if (!$deptId) {
        return;
    }

    $sem = max(1, min(6, $semVal));
    $div = strtoupper(preg_replace('/[^A-Z0-9]/', '', $division)) ?: 'A';
    $batch = strtoupper(trim($batchCode)) ?: 'ALL';
    $subjectId = dbResolveSubjectByCodeForStudent($pdo, $deptId, $sem, $subCode, $subName);

    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare(
            'INSERT IGNORE INTO timetables (academic_year, department_id, semester, division, status) VALUES (:yr, :dept, :sem, :div, \'draft\')'
        )->execute(['yr' => $academicYear, 'dept' => $deptId, 'sem' => $sem, 'div' => $div]);

        $ttIdStmt = $pdo->prepare('SELECT id FROM timetables WHERE academic_year = :yr AND department_id = :dept AND semester = :sem AND division = :div LIMIT 1');
        $ttIdStmt->execute(['yr' => $academicYear, 'dept' => $deptId, 'sem' => $sem, 'div' => $div]);
        $ttId = (int)$ttIdStmt->fetchColumn();

        if ($ttId > 0) {
            $roomId = null;
            if ($roomVal !== '') {
                $rStmt = $pdo->prepare('SELECT id FROM classrooms WHERE room_code = :rc LIMIT 1');
                $rStmt->execute(['rc' => strtoupper(trim($roomVal))]);
                $rid = $rStmt->fetchColumn();
                $roomId = $rid ? (int)$rid : null;
            }
            $pdo->prepare(
                'INSERT INTO timetable_periods (timetable_id, academic_year, day_of_week, period_no, start_time, end_time, batch_code, subject_id, teacher_id, classroom_id, room_code, is_active)
                 VALUES (:ttid, :yr, :dow, :p, :st, :et, :batch, :subid, :tid, :cid, :room, 1)
                 ON DUPLICATE KEY UPDATE start_time = VALUES(start_time), end_time = VALUES(end_time), subject_id = VALUES(subject_id), teacher_id = VALUES(teacher_id), classroom_id = VALUES(classroom_id), room_code = VALUES(room_code), is_active = 1'
            )->execute([
                'ttid'  => $ttId,
                'yr'    => $academicYear,
                'dow'   => $dow,
                'p'     => $periodVal,
                'st'    => $startTime !== '' ? substr($startTime, 0, 10) : null,
                'et'    => $endTime !== '' ? substr($endTime, 0, 10) : null,
                'batch' => $batch,
                'subid' => $subjectId,
                'tid'   => $teacherId,
                'cid'   => $roomId,
                'room'  => $roomVal !== '' ? substr($roomVal, 0, 30) : null,
            ]);
        }
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[MPTC DB] Timetable slot sync failed: ' . $e->getMessage());
    }
}

function dbSyncClassroomRecord(PDO $pdo, array $room): void
{
    $code = strtoupper(trim((string)($room['room_code'] ?? '')));
    $name = trim((string)($room['room_name'] ?? ''));
    if ($code === '' || $name === '') {
        return;
    }
    $deptId = !empty($room['department']) ? dbResolveDepartmentId($pdo, (string)$room['department']) : null;
    $pdo->prepare(
        'INSERT INTO classrooms (room_code, room_name, building_name, floor_number, department_id, room_type, total_rows, total_cols, seats_per_row, total_seats, is_available)
         VALUES (:rc, :rn, :bld, :flr, :dept, :rt, :rws, :cls, :spr, :tot, :av)
         ON DUPLICATE KEY UPDATE room_name = VALUES(room_name), building_name = VALUES(building_name), floor_number = VALUES(floor_number),
           department_id = VALUES(department_id), room_type = VALUES(room_type), total_rows = VALUES(total_rows),
           total_cols = VALUES(total_cols), seats_per_row = VALUES(seats_per_row), total_seats = VALUES(total_seats), is_available = VALUES(is_available)'
    )->execute([
        'rc'   => substr($code, 0, 30),
        'rn'   => substr($name, 0, 120),
        'bld'  => substr((string)($room['building_name'] ?? 'Main Block'), 0, 120),
        'flr'  => substr((string)($room['floor_number'] ?? 'Ground Floor'), 0, 30),
        'dept' => $deptId,
        'rt'   => (string)($room['room_type'] ?? 'Classroom'),
        'rws'  => max(1, (int)($room['rows'] ?? 5)),
        'cls'  => max(1, (int)($room['cols'] ?? 6)),
        'spr'  => max(1, (int)($room['seats_per_row'] ?? 1)),
        'tot'  => max(1, (int)($room['total_seats'] ?? 30)),
        'av'   => !empty($room['available']) ? 1 : 0,
    ]);
}

function dbSyncDepartment(PDO $pdo, array $dept): ?int
{
    $code = dbNormalizeDeptCode((string)($dept['code'] ?? ''));
    $name = trim((string)($dept['name'] ?? ''));
    if ($code === '' || $name === '') {
        return null;
    }
    $short = trim((string)($dept['short_name'] ?? $name));
    $active = ($dept['active'] ?? true) ? 1 : 0;
    $pdo->prepare(
        'INSERT INTO departments (code, name, short_name, is_active)
         VALUES (:code, :name, :short, :act)
         ON DUPLICATE KEY UPDATE name = VALUES(name), short_name = VALUES(short_name), is_active = VALUES(is_active)'
    )->execute([
        'code'  => substr($code, 0, 10),
        'name'  => substr($name, 0, 120),
        'short' => substr($short, 0, 40),
        'act'   => $active,
    ]);
    $stmt = $pdo->prepare('SELECT id FROM departments WHERE code = :code LIMIT 1');
    $stmt->execute(['code' => $code]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

function dbSyncClassTutor(PDO $pdo, string $deptCode, int $semNum, string $tutorStaffId, string $year = ''): void
{
    if ($year === '') {
        $year = dbAcademicYear();
    }
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return;
    }
    $classId = dbEnsureClassId($pdo, $deptId, max(1, min(6, $semNum)), $year);
    $tutorId = null;
    if ($tutorStaffId !== '') {
        $tStmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_id = :sid LIMIT 1');
        $tStmt->execute(['sid' => strtoupper(trim($tutorStaffId))]);
        $tid = $tStmt->fetchColumn();
        $tutorId = $tid ? (int)$tid : null;
    }
    $pdo->prepare('UPDATE classes SET tutor_teacher_id = :tid WHERE id = :cid')
        ->execute(['tid' => $tutorId, 'cid' => $classId]);
}

function dbSyncLab(PDO $pdo, array $lab): ?int
{
    $code = strtoupper(trim((string)($lab['code'] ?? '')));
    $name = trim((string)($lab['name'] ?? ''));
    $deptCode = (string)($lab['department'] ?? 'CT');
    if ($code === '' || $name === '') {
        return null;
    }
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return null;
    }
    $inchargeId = null;
    $inStaff = strtoupper(trim((string)($lab['incharge_staff_id'] ?? '')));
    if ($inStaff !== '') {
        $tStmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_id = :sid LIMIT 1');
        $tStmt->execute(['sid' => $inStaff]);
        $tid = $tStmt->fetchColumn();
        $inchargeId = $tid ? (int)$tid : null;
    }
    $sem = isset($lab['semester']) ? max(1, min(6, (int)$lab['semester'])) : null;
    $pdo->prepare(
        'INSERT INTO labs (code, name, department_id, semester, room_no, capacity, incharge_teacher_id, is_active)
         VALUES (:code, :name, :dept, :sem, :room, :cap, :inc, :act)
         ON DUPLICATE KEY UPDATE name = VALUES(name), semester = VALUES(semester), room_no = VALUES(room_no), capacity = VALUES(capacity), incharge_teacher_id = VALUES(incharge_teacher_id), is_active = VALUES(is_active)'
    )->execute([
        'code' => substr($code, 0, 25),
        'name' => substr($name, 0, 160),
        'dept' => $deptId,
        'sem'  => $sem,
        'room' => !empty($lab['room_no']) ? substr((string)$lab['room_no'], 0, 40) : null,
        'cap'  => max(5, min(200, (int)($lab['capacity'] ?? 30))),
        'inc'  => $inchargeId,
        'act'  => ($lab['active'] ?? true) ? 1 : 0,
    ]);
    $stmt = $pdo->prepare('SELECT id FROM labs WHERE department_id = :dept AND code = :code LIMIT 1');
    $stmt->execute(['dept' => $deptId, 'code' => substr($code, 0, 25)]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

function dbDeleteLabByCode(PDO $pdo, string $deptCode, string $labCode): void
{
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId || $labCode === '') {
        return;
    }
    $pdo->prepare('DELETE FROM labs WHERE department_id = :dept AND code = :code')
        ->execute(['dept' => $deptId, 'code' => strtoupper(trim($labCode))]);
}

function dbSyncBatch(PDO $pdo, array $batch): ?int
{
    $deptId = dbResolveDepartmentId($pdo, (string)($batch['department'] ?? 'CT'));
    $sem = dbParseSemesterNumber((string)($batch['semester'] ?? '1'));
    $code = strtoupper(trim((string)($batch['code'] ?? '')));
    if (!$deptId || $code === '') {
        return null;
    }
    $classId = dbEnsureClassId($pdo, $deptId, $sem);
    $labId = null;
    $labCode = strtoupper(trim((string)($batch['lab_code'] ?? '')));
    if ($labCode !== '') {
        $lStmt = $pdo->prepare('SELECT id FROM labs WHERE department_id = :dept AND code = :code LIMIT 1');
        $lStmt->execute(['dept' => $deptId, 'code' => $labCode]);
        $lid = $lStmt->fetchColumn();
        $labId = $lid ? (int)$lid : null;
    }
    $pdo->prepare(
        'INSERT INTO batches (class_id, code, name, lab_id, is_active)
         VALUES (:cid, :code, :name, :lid, :act)
         ON DUPLICATE KEY UPDATE name = VALUES(name), lab_id = VALUES(lab_id), is_active = VALUES(is_active)'
    )->execute([
        'cid'  => $classId,
        'code' => substr($code, 0, 15),
        'name' => substr(trim((string)($batch['name'] ?? ("Batch {$code}"))), 0, 100),
        'lid'  => $labId,
        'act'  => ($batch['active'] ?? true) ? 1 : 0,
    ]);
    $stmt = $pdo->prepare('SELECT id FROM batches WHERE class_id = :cid AND code = :code LIMIT 1');
    $stmt->execute(['cid' => $classId, 'code' => substr($code, 0, 15)]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

function dbSyncStudentBatch(PDO $pdo, string $regNo, string $deptCode, int $semNum, string $batchCode): void
{
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId || $regNo === '') {
        return;
    }
    $batchId = dbSyncBatch($pdo, [
        'department' => $deptCode,
        'semester'   => $semNum,
        'code'       => $batchCode ?: 'B1',
        'name'       => 'Batch ' . ($batchCode ?: 'B1'),
        'active'     => true,
    ]);
    if ($batchId) {
        $pdo->prepare('UPDATE students SET batch_id = :bid WHERE register_number = :reg')
            ->execute(['bid' => $batchId, 'reg' => strtoupper(trim($regNo))]);
    }
}

function dbSyncTeacherSubjectAssignment(PDO $pdo, array $asg): void
{
    $staffId = strtoupper(trim((string)($asg['staff_id'] ?? '')));
    $deptCode = (string)($asg['department'] ?? 'CT');
    $sem = max(1, min(6, (int)($asg['semester'] ?? 1)));
    $subCode = strtoupper(trim((string)($asg['subject_code'] ?? '')));
    $batchCode = strtoupper(trim((string)($asg['batch'] ?? 'ALL')));
    if ($staffId === '' || $subCode === '') {
        return;
    }
    $tStmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_id = :sid LIMIT 1');
    $tStmt->execute(['sid' => $staffId]);
    $teacherId = (int)$tStmt->fetchColumn();
    if ($teacherId <= 0) {
        return;
    }
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return;
    }
    $classId = dbEnsureClassId($pdo, $deptId, $sem);
    $subjectId = dbResolveSubjectByCodeForStudent($pdo, $deptId, $sem, $subCode);
    $batchId = null;
    if ($batchCode !== '' && $batchCode !== 'ALL') {
        $batchId = dbSyncBatch($pdo, [
            'department' => $deptCode,
            'semester'   => $sem,
            'code'       => $batchCode,
            'name'       => 'Batch ' . $batchCode,
            'active'     => true,
        ]);
    }
    $chk = $pdo->prepare(
        'SELECT id FROM teacher_subjects WHERE teacher_id = :tid AND subject_id = :subid AND class_id = :cid AND (batch_id <=> :bid) AND academic_year = :ayear LIMIT 1'
    );
    $chk->execute(['tid' => $teacherId, 'subid' => $subjectId, 'cid' => $classId, 'bid' => $batchId, 'ayear' => dbAcademicYear()]);
    if ($chk->fetchColumn()) {
        return;
    }
    $pdo->prepare(
        'INSERT IGNORE INTO teacher_subjects (teacher_id, subject_id, class_id, batch_id, academic_year, is_active)
         VALUES (:tid, :subid, :cid, :bid, :ayear, 1)'
    )->execute([
        'tid'   => $teacherId,
        'subid' => $subjectId,
        'cid'   => $classId,
        'bid'   => $batchId,
        'ayear' => dbAcademicYear(),
    ]);
}

function dbDeleteTeacherSubjectAssignment(PDO $pdo, array $asg): void
{
    $staffId = strtoupper(trim((string)($asg['staff_id'] ?? '')));
    $deptCode = (string)($asg['department'] ?? 'CT');
    $sem = max(1, min(6, (int)($asg['semester'] ?? 1)));
    $subCode = strtoupper(trim((string)($asg['subject_code'] ?? '')));
    if ($staffId === '' || $subCode === '') {
        return;
    }
    $tStmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_id = :sid LIMIT 1');
    $tStmt->execute(['sid' => $staffId]);
    $teacherId = (int)$tStmt->fetchColumn();
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if ($teacherId <= 0 || !$deptId) {
        return;
    }
    $classId = dbEnsureClassId($pdo, $deptId, $sem);
    $sStmt = $pdo->prepare('SELECT id FROM subjects WHERE department_id = :dept AND code = :code ORDER BY (semester = :sem) DESC LIMIT 1');
    $sStmt->execute(['dept' => $deptId, 'code' => $subCode, 'sem' => $sem]);
    $subjectId = (int)$sStmt->fetchColumn();
    if ($subjectId > 0) {
        $pdo->prepare('DELETE FROM teacher_subjects WHERE teacher_id = :tid AND subject_id = :subid AND class_id = :cid')
            ->execute(['tid' => $teacherId, 'subid' => $subjectId, 'cid' => $classId]);
    }
}

function dbSyncLessonPlan(PDO $pdo, array $plan): void
{
    $staffId = strtoupper(trim((string)($plan['staff_id'] ?? '')));
    $deptCode = (string)($plan['department'] ?? 'CT');
    $sem = max(1, min(6, (int)($plan['semester'] ?? 1)));
    $subCode = strtoupper(trim((string)($plan['subject_code'] ?? '')));
    $unitNo = trim((string)($plan['unit_no'] ?? ''));
    $topic = trim((string)($plan['topic'] ?? ''));
    if ($staffId === '' || $subCode === '' || $topic === '') {
        return;
    }
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return;
    }
    $teacherId = dbResolveFallbackTeacherId($pdo, $deptId, $staffId);
    $classId = dbEnsureClassId($pdo, $deptId, $sem);
    $subjectId = dbResolveSubjectByCodeForStudent($pdo, $deptId, $sem, $subCode, (string)($plan['subject_name'] ?? ''));
    $status = in_array($plan['status'] ?? '', ['Planned', 'In Progress', 'Completed'], true) ? $plan['status'] : 'Planned';
    $plannedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($plan['planned_date'] ?? '')) ? $plan['planned_date'] : date('Y-m-d');
    $completedDate = !empty($plan['completed_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$plan['completed_date']) ? $plan['completed_date'] : null;

    $chk = $pdo->prepare('SELECT id FROM lesson_plans WHERE teacher_id = :tid AND class_id = :cid AND subject_id = :subid AND unit_no = :uno AND topic = :top LIMIT 1');
    $chk->execute(['tid' => $teacherId, 'cid' => $classId, 'subid' => $subjectId, 'uno' => substr($unitNo, 0, 20), 'top' => substr($topic, 0, 200)]);
    $existingId = (int)$chk->fetchColumn();

    if ($existingId > 0) {
        $pdo->prepare('UPDATE lesson_plans SET status = :st, completed_date = :cd, remarks = :rem WHERE id = :id')
            ->execute(['st' => $status, 'cd' => $completedDate, 'rem' => !empty($plan['remarks']) ? substr((string)$plan['remarks'], 0, 255) : null, 'id' => $existingId]);
        return;
    }

    $pdo->prepare(
        'INSERT INTO lesson_plans (teacher_id, class_id, subject_id, unit_no, topic, objectives, teaching_method, planned_date, hours, status, completed_date, remarks)
         VALUES (:tid, :cid, :subid, :uno, :top, :obj, :mth, :pd, :hrs, :st, :cd, :rem)'
    )->execute([
        'tid'   => $teacherId,
        'cid'   => $classId,
        'subid' => $subjectId,
        'uno'   => substr($unitNo, 0, 20),
        'top'   => substr($topic, 0, 200),
        'obj'   => !empty($plan['objectives']) ? (string)$plan['objectives'] : null,
        'mth'   => !empty($plan['teaching_method']) ? substr((string)$plan['teaching_method'], 0, 120) : null,
        'pd'    => $plannedDate,
        'hrs'   => max(0.5, min(12.0, (float)($plan['hours'] ?? 1.0))),
        'st'    => $status,
        'cd'    => $completedDate,
        'rem'   => !empty($plan['remarks']) ? substr((string)$plan['remarks'], 0, 255) : null,
    ]);
}

function dbDeleteLessonPlan(PDO $pdo, array $plan): void
{
    $staffId = strtoupper(trim((string) ($plan['staff_id'] ?? '')));
    $deptCode = (string) ($plan['department'] ?? 'CT');
    $sem = max(1, min(6, (int) ($plan['semester'] ?? 1)));
    $subCode = strtoupper(trim((string) ($plan['subject_code'] ?? '')));
    $unitNo = substr(trim((string) ($plan['unit_no'] ?? '')), 0, 20);
    $topic = substr(trim((string) ($plan['topic'] ?? '')), 0, 200);
    if ($staffId === '' || $subCode === '' || $topic === '') {
        return;
    }
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return;
    }
    $tStmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_id = :sid LIMIT 1');
    $tStmt->execute(['sid' => $staffId]);
    $teacherId = (int) $tStmt->fetchColumn();
    $sStmt = $pdo->prepare('SELECT id FROM subjects WHERE department_id = :dept AND code = :code ORDER BY (semester = :sem) DESC, id ASC LIMIT 1');
    $sStmt->execute(['dept' => $deptId, 'code' => $subCode, 'sem' => $sem]);
    $subjectId = (int) $sStmt->fetchColumn();
    if ($teacherId <= 0 || $subjectId <= 0) {
        return;
    }
    $classId = dbEnsureClassId($pdo, $deptId, $sem);
    $pdo->prepare(
        'DELETE FROM lesson_plans WHERE teacher_id = :tid AND class_id = :cid AND subject_id = :subid AND unit_no = :uno AND topic = :top'
    )->execute(['tid' => $teacherId, 'cid' => $classId, 'subid' => $subjectId, 'uno' => $unitNo, 'top' => $topic]);
}

function dbSyncStudyMaterial(PDO $pdo, array $mat): void
{
    $title = trim((string)($mat['title'] ?? ''));
    $url = trim((string)($mat['url'] ?? ''));
    $deptCode = (string)($mat['department'] ?? 'CT');
    if ($title === '' || $url === '') {
        return;
    }
    $deptId = dbResolveDepartmentId($pdo, $deptCode);
    if (!$deptId) {
        return;
    }
    $sem = max(1, min(6, (int)($mat['semester'] ?? 2)));
    $subId = null;
    $subCode = strtoupper(trim((string)($mat['subject_code'] ?? '')));
    if ($subCode !== '') {
        $subId = dbResolveSubjectByCodeForStudent($pdo, $deptId, $sem, $subCode, (string)($mat['subject_name'] ?? ''));
    }
    $upBy = null;
    $upStaff = strtoupper(trim((string)($mat['uploaded_by_id'] ?? '')));
    if ($upStaff !== '') {
        $tStmt = $pdo->prepare('SELECT id FROM teachers WHERE staff_id = :sid LIMIT 1');
        $tStmt->execute(['sid' => $upStaff]);
        $tid = $tStmt->fetchColumn();
        $upBy = $tid ? (int)$tid : null;
    }
    $type = in_array($mat['type'] ?? '', ['Question Bank', 'Study Notes', 'Lab Manual', 'Solved Paper'], true) ? $mat['type'] : 'Study Notes';
    $prov = in_array($mat['provider'] ?? '', ['Google Drive', 'OneDrive', 'External Link'], true) ? $mat['provider'] : 'Google Drive';

    $chk = $pdo->prepare('SELECT id FROM study_materials WHERE department_id = :dept AND title = :ttl AND share_url = :url LIMIT 1');
    $chk->execute(['dept' => $deptId, 'ttl' => substr($title, 0, 180), 'url' => substr($url, 0, 500)]);
    if ($chk->fetchColumn()) {
        return;
    }

    $pdo->prepare(
        'INSERT INTO study_materials (title, material_type, department_id, semester, subject_id, provider, share_url, description, uploaded_by)
         VALUES (:ttl, :tp, :dept, :sem, :subid, :prov, :url, :dsc, :up)'
    )->execute([
        'ttl'   => substr($title, 0, 180),
        'tp'    => $type,
        'dept'  => $deptId,
        'sem'   => $sem,
        'subid' => $subId,
        'prov'  => $prov,
        'url'   => substr($url, 0, 500),
        'dsc'   => !empty($mat['description']) ? substr((string)$mat['description'], 0, 400) : null,
        'up'    => $upBy,
    ]);
}

function dbDeleteStudyMaterialRow(PDO $pdo, string $title, string $url): void
{
    if ($title === '' && $url === '') {
        return;
    }
    $pdo->prepare('DELETE FROM study_materials WHERE title = :ttl AND share_url = :url')
        ->execute(['ttl' => substr($title, 0, 180), 'url' => substr($url, 0, 500)]);
}

function dbSyncExaminationFull(PDO $pdo, array $exam): void
{
    $uid = trim((string)($exam['exam_uid'] ?? ''));
    $name = trim((string)($exam['exam_name'] ?? ''));
    if ($uid === '' || $name === '') {
        return;
    }
    $deptRaw = strtoupper(trim((string)($exam['department'] ?? 'ALL')));
    $deptId = ($deptRaw !== '' && $deptRaw !== 'ALL') ? dbResolveDepartmentId($pdo, $deptRaw) : null;
    $semNum = dbParseSemesterNumber((string)($exam['semester'] ?? '5'), 5);
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($exam['exam_date'] ?? '')) ? $exam['exam_date'] : date('Y-m-d');
    $sess = strtoupper((string)($exam['session'] ?? 'FN')) === 'AN' ? 'AN' : 'FN';
    $yr = trim((string)($exam['academic_year'] ?? '')) ?: dbAcademicYear();
    $status = !empty($exam['published_version_id']) ? 'published' : 'draft';

    $pdo->prepare(
        'INSERT INTO examinations (exam_uid, exam_name, exam_type, academic_year, department_id, semester, exam_date, session_code, subject_code, subject_name, start_time, end_time, duration_minutes, applicable_batches, applicable_semesters, instructions, status, created_by)
         VALUES (:uid, :nm, :tp, :yr, :dept, :sem, :dt, :sc, :subc, :subn, :st, :et, :dur, :ab, :as, :inst, :stat, :cb)
         ON DUPLICATE KEY UPDATE exam_name = VALUES(exam_name), exam_type = VALUES(exam_type), academic_year = VALUES(academic_year), department_id = VALUES(department_id), semester = VALUES(semester), exam_date = VALUES(exam_date), session_code = VALUES(session_code), subject_code = VALUES(subject_code), subject_name = VALUES(subject_name), start_time = VALUES(start_time), end_time = VALUES(end_time), duration_minutes = VALUES(duration_minutes), applicable_batches = VALUES(applicable_batches), applicable_semesters = VALUES(applicable_semesters), instructions = VALUES(instructions), status = VALUES(status)'
    )->execute([
        'uid'  => substr($uid, 0, 40),
        'nm'   => substr($name, 0, 180),
        'tp'   => substr((string)($exam['exam_type'] ?? 'Internal'), 0, 50),
        'yr'   => substr($yr, 0, 20),
        'dept' => $deptId,
        'sem'  => $semNum,
        'dt'   => $date,
        'sc'   => $sess,
        'subc' => !empty($exam['subject_code']) ? substr((string)$exam['subject_code'], 0, 30) : null,
        'subn' => !empty($exam['subject_name']) ? substr((string)$exam['subject_name'], 0, 180) : null,
        'st'   => substr((string)($exam['start_time'] ?? '09:30'), 0, 8),
        'et'   => substr((string)($exam['end_time'] ?? '11:30'), 0, 8),
        'dur'  => max(1, (int)($exam['duration_minutes'] ?? 120)),
        'ab'   => !empty($exam['applicable_batches']) ? substr((string)$exam['applicable_batches'], 0, 100) : null,
        'as'   => !empty($exam['applicable_semesters']) ? substr((string)$exam['applicable_semesters'], 0, 100) : null,
        'inst' => !empty($exam['instructions']) ? (string)$exam['instructions'] : null,
        'stat' => $status,
        'cb'   => !empty($exam['created_by']) ? substr((string)$exam['created_by'], 0, 60) : null,
    ]);

    $exIdStmt = $pdo->prepare('SELECT id FROM examinations WHERE exam_uid = :uid LIMIT 1');
    $exIdStmt->execute(['uid' => substr($uid, 0, 40)]);
    $examId = (int)$exIdStmt->fetchColumn();
    if ($examId <= 0) {
        return;
    }

    // Sync schedule rows -> examination_subjects
    $pdo->prepare('DELETE FROM examination_subjects WHERE examination_id = :eid')->execute(['eid' => $examId]);
    $esStmt = $pdo->prepare(
        'INSERT INTO examination_subjects (examination_id, department_code, semester, subject_code, subject_name, exam_date, session_code, start_time, end_time)
         VALUES (:eid, :dc, :sem, :sc, :sn, :dt, :sess, :st, :et)'
    );
    foreach ($exam['schedule_rows'] ?? [] as $sr) {
        if (empty($sr['subject_code'])) {
            continue;
        }
        $esStmt->execute([
            'eid'  => $examId,
            'dc'   => substr((string)($sr['department'] ?? 'ALL'), 0, 15),
            'sem'  => dbParseSemesterNumber((string)($sr['semester'] ?? '5'), 5),
            'sc'   => substr((string)$sr['subject_code'], 0, 30),
            'sn'   => substr((string)($sr['subject_name'] ?? $sr['subject_code']), 0, 180),
            'dt'   => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($sr['exam_date'] ?? '')) ? $sr['exam_date'] : $date,
            'sess' => strtoupper((string)($sr['session'] ?? $sess)) === 'AN' ? 'AN' : 'FN',
            'st'   => substr((string)($sr['start_time'] ?? '09:30'), 0, 8),
            'et'   => substr((string)($sr['end_time'] ?? '11:30'), 0, 8),
        ]);
    }

    // Sync candidates -> examination_students
    $pdo->prepare('DELETE FROM examination_students WHERE examination_id = :eid')->execute(['eid' => $examId]);
    $findStuId = $pdo->prepare('SELECT id FROM students WHERE register_number = :reg LIMIT 1');
    $candIns = $pdo->prepare(
        'INSERT IGNORE INTO examination_students (examination_id, student_id, register_number, student_name, department_code, semester, division, batch_code, academic_year)
         VALUES (:eid, :sid, :reg, :sn, :dc, :sem, :div, :bat, :yr)'
    );
    foreach ($exam['students'] ?? [] as $cand) {
        $reg = strtoupper(trim((string)($cand['reg_no'] ?? '')));
        if ($reg === '') {
            continue;
        }
        $findStuId->execute(['reg' => $reg]);
        $sid = $findStuId->fetchColumn();
        $candIns->execute([
            'eid' => $examId,
            'sid' => $sid ? (int)$sid : null,
            'reg' => substr($reg, 0, 30),
            'sn'  => substr((string)($cand['name'] ?? $reg), 0, 150),
            'dc'  => substr((string)($cand['department'] ?? 'CT'), 0, 15),
            'sem' => dbParseSemesterNumber((string)($cand['semester'] ?? '5'), 5),
            'div' => substr((string)($cand['division'] ?? 'A'), 0, 15),
            'bat' => substr((string)($cand['batch'] ?? 'B1'), 0, 15),
            'yr'  => substr((string)($cand['academic_year'] ?? $yr), 0, 20),
        ]);
    }

    // Sync seating versions & seat grids
    $verUpsert = $pdo->prepare(
        'INSERT INTO examination_seating_versions (version_uid, examination_id, version_no, version_label, strategy, total_students, total_capacity, is_published, created_by)
         VALUES (:vuid, :eid, :vno, :vlbl, :strat, :ts, :tc, :pub, :cb)
         ON DUPLICATE KEY UPDATE version_label = VALUES(version_label), strategy = VALUES(strategy), total_students = VALUES(total_students), total_capacity = VALUES(total_capacity), is_published = VALUES(is_published)'
    );
    $verIdStmt = $pdo->prepare('SELECT id FROM examination_seating_versions WHERE version_uid = :vuid LIMIT 1');
    $findRoomId = $pdo->prepare('SELECT id FROM classrooms WHERE room_code = :rc LIMIT 1');
    $seatDel = $pdo->prepare('DELETE FROM examination_seating_arrangements WHERE version_id = :vid');
    $seatIns = $pdo->prepare(
        'INSERT IGNORE INTO examination_seating_arrangements (version_id, examination_id, register_number, student_name, department_code, semester, classroom_id, room_code, row_no, col_no, seat_no)
         VALUES (:vid, :eid, :reg, :sn, :dc, :sem, :cid, :rc, :rw, :cl, :seat)'
    );
    foreach ($exam['versions'] ?? [] as $ver) {
        $vuid = trim((string)($ver['version_id'] ?? ''));
        if ($vuid === '') {
            continue;
        }
        $verUpsert->execute([
            'vuid'  => substr($vuid, 0, 40),
            'eid'   => $examId,
            'vno'   => max(1, (int)($ver['version_no'] ?? 1)),
            'vlbl'  => substr((string)($ver['version_label'] ?? 'Plan'), 0, 100),
            'strat' => substr((string)($ver['strategy'] ?? 'sequential'), 0, 40),
            'ts'    => max(0, (int)($ver['total_students'] ?? 0)),
            'tc'    => max(0, (int)($ver['total_capacity'] ?? 0)),
            'pub'   => !empty($ver['is_published']) ? 1 : 0,
            'cb'    => !empty($ver['created_by']) ? substr((string)$ver['created_by'], 0, 60) : null,
        ]);
        $verIdStmt->execute(['vuid' => substr($vuid, 0, 40)]);
        $verId = (int)$verIdStmt->fetchColumn();
        if ($verId > 0) {
            $seatDel->execute(['vid' => $verId]);
            foreach ($ver['assignments'] ?? [] as $seat) {
                $rc = strtoupper(trim((string)($seat['room_code'] ?? '')));
                $reg = strtoupper(trim((string)($seat['reg_no'] ?? '')));
                if ($rc === '' || $reg === '') {
                    continue;
                }
                $findRoomId->execute(['rc' => $rc]);
                $cid = $findRoomId->fetchColumn();
                $seatIns->execute([
                    'vid'  => $verId,
                    'eid'  => $examId,
                    'reg'  => substr($reg, 0, 30),
                    'sn'   => substr((string)($seat['name'] ?? $reg), 0, 150),
                    'dc'   => substr((string)($seat['department'] ?? 'CT'), 0, 15),
                    'sem'  => dbParseSemesterNumber((string)($seat['semester'] ?? '5'), 5),
                    'cid'  => $cid ? (int)$cid : null,
                    'rc'   => substr($rc, 0, 30),
                    'rw'   => max(1, (int)($seat['row'] ?? 1)),
                    'cl'   => max(1, (int)($seat['col'] ?? 1)),
                    'seat' => max(1, (int)($seat['seat_no'] ?? 1)),
                ]);
            }
        }
    }
}

function dbDeleteExaminationByUid(PDO $pdo, string $examUid): void
{
    if ($examUid === '') {
        return;
    }
    $pdo->prepare('DELETE FROM examinations WHERE exam_uid = :uid')->execute(['uid' => substr($examUid, 0, 40)]);
}

function dbSyncPublicEnquiry(PDO $pdo, array $enq): void
{
    $uid = trim((string)($enq['id'] ?? ''));
    $fullName = trim((string)($enq['full_name'] ?? ''));
    $email = trim((string)($enq['email'] ?? ''));
    $message = trim((string)($enq['message'] ?? ''));
    if ($uid === '' || $fullName === '' || $email === '' || $message === '') {
        return;
    }
    $pdo->prepare(
        'INSERT IGNORE INTO public_enquiries (enquiry_uid, full_name, email, phone, topic, message)
         VALUES (:uid, :fn, :em, :ph, :tp, :msg)'
    )->execute([
        'uid' => substr($uid, 0, 40),
        'fn'  => substr($fullName, 0, 120),
        'em'  => substr($email, 0, 150),
        'ph'  => !empty($enq['phone']) ? substr((string)$enq['phone'], 0, 30) : null,
        'tp'  => substr((string)($enq['topic'] ?? 'General Enquiry'), 0, 120),
        'msg' => $message,
    ]);
}

function dbGetDatabaseStatusSummary(?PDO $pdo = null): array
{
    $err = null;
    $pdo = $pdo ?? dbSyncGetPdo($err);
    if (!$pdo) {
        return [
            'connected' => false,
            'host' => defined('DB_HOST') ? DB_HOST : '127.0.0.1',
            'port' => defined('DB_PORT') ? DB_PORT : '3306',
            'database' => defined('DB_NAME') ? DB_NAME : 'mptc_vadakara',
            'error' => (string) ($err ?? 'MySQL server unavailable'),
            'tables' => [],
        ];
    }
    $counts = [];
    $targetTables = [
        'departments', 'users', 'students', 'teachers', 'subjects', 'labs', 'batches',
        'teacher_subjects', 'classrooms', 'timetables', 'timetable_periods',
        'attendance', 'marks', 'lesson_plans', 'study_materials',
        'examinations', 'examination_seating_arrangements', 'public_enquiries',
    ];
    foreach ($targetTables as $tbl) {
        try {
            $counts[$tbl] = (int) $pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
        } catch (Throwable $ignored) {
            // Optional table not present yet
        }
    }
    return [
        'connected' => true,
        'host' => defined('DB_HOST') ? DB_HOST : '127.0.0.1',
        'port' => defined('DB_PORT') ? DB_PORT : '3306',
        'database' => defined('DB_NAME') ? DB_NAME : 'mptc_vadakara',
        'error' => '',
        'tables' => $counts,
    ];
}

function dbSyncLeaveRequest(PDO $pdo, array $req): void
{
    $regNo = strtoupper(trim((string)($req['reg_no'] ?? '')));
    if ($regNo === '') {
        return;
    }
    $sStmt = $pdo->prepare('SELECT user_id, department_id FROM students WHERE register_number = :reg LIMIT 1');
    $sStmt->execute(['reg' => $regNo]);
    $stu = $sStmt->fetch();
    if (!$stu) {
        return;
    }

    $fromDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($req['from_date'] ?? '')) ? $req['from_date'] : date('Y-m-d');
    $toDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($req['to_date'] ?? '')) ? $req['to_date'] : $fromDate;
    $leaveType = substr(trim((string)($req['type'] ?? 'Leave Request')), 0, 60);
    $reason = substr(trim((string)($req['reason'] ?? '')), 0, 500);
    $status = in_array($req['status'] ?? '', ['Pending', 'Approved', 'Rejected'], true) ? $req['status'] : 'Pending';

    $dup = $pdo->prepare(
        'SELECT id FROM leave_requests WHERE requester_user_id = :uid AND from_date = :fd AND to_date = :td AND reason = :rsn LIMIT 1'
    );
    $dup->execute(['uid' => (int)$stu['user_id'], 'fd' => $fromDate, 'td' => $toDate, 'rsn' => $reason]);
    if ($dup->fetchColumn()) {
        return;
    }

    $pdo->prepare(
        'INSERT INTO leave_requests (requester_user_id, role, department_id, from_date, to_date, leave_type, reason, status)
         VALUES (:uid, \'student\', :dept, :fd, :td, :ltype, :rsn, :st)'
    )->execute([
        'uid'   => (int)$stu['user_id'],
        'dept'  => (int)$stu['department_id'],
        'fd'    => $fromDate,
        'td'    => $toDate,
        'ltype' => $leaveType,
        'rsn'   => $reason,
        'st'    => $status,
    ]);
}

function dbSyncNotice(PDO $pdo, array $note): void
{
    $regNo = strtoupper(trim((string)($note['reg_no'] ?? '')));
    $senderRole = (string)($note['sender_role'] ?? 'teacher');
    $senderId = strtoupper(trim((string)($note['sender_id'] ?? '')));
    $category = substr(trim((string)($note['category'] ?? 'Academic Update')), 0, 60);
    $message = trim((string)($note['message'] ?? ''));
    if ($message === '') {
        return;
    }

    $targetStudentId = null;
    $deptId = null;
    $targetSem = null;
    if ($regNo !== '') {
        $sStmt = $pdo->prepare('SELECT id, department_id, current_semester FROM students WHERE register_number = :reg LIMIT 1');
        $sStmt->execute(['reg' => $regNo]);
        $stu = $sStmt->fetch();
        if ($stu) {
            $targetStudentId = (int)$stu['id'];
            $deptId = (int)$stu['department_id'];
            $targetSem = (int)$stu['current_semester'];
        }
    }

    $authorUserId = null;
    if ($senderRole === 'teacher' && $senderId !== '') {
        $tStmt = $pdo->prepare('SELECT user_id FROM teachers WHERE staff_id = :sid LIMIT 1');
        $tStmt->execute(['sid' => $senderId]);
        $uid = $tStmt->fetchColumn();
        $authorUserId = $uid ? (int)$uid : null;
    } elseif ($senderRole === 'parent' && $senderId !== '') {
        $uStmt = $pdo->prepare('SELECT id FROM users WHERE (username = :u1 OR username = :u2) AND role = \'parent\' LIMIT 1');
        $uStmt->execute(['u1' => strtolower($senderId), 'u2' => 'par_' . strtolower($senderId)]);
        $uid = $uStmt->fetchColumn();
        $authorUserId = $uid ? (int)$uid : null;
    }

    if (!$authorUserId) {
        $uid = $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();
        $authorUserId = $uid ? (int)$uid : null;
    }
    if (!$authorUserId) {
        return;
    }

    $title = substr($category . ($regNo !== '' ? " ({$regNo})" : ''), 0, 150);
    $dup = $pdo->prepare(
        'SELECT id FROM notices WHERE author_user_id = :uid AND title = :title AND message = :msg LIMIT 1'
    );
    $dup->execute(['uid' => $authorUserId, 'title' => $title, 'msg' => $message]);
    if ($dup->fetchColumn()) {
        return;
    }

    $pdo->prepare(
        'INSERT INTO notices (author_user_id, department_id, target_semester, target_student_id, category, title, message)
         VALUES (:uid, :dept, :sem, :sid, :cat, :title, :msg)'
    )->execute([
        'uid'   => $authorUserId,
        'dept'  => $deptId,
        'sem'   => $targetSem,
        'sid'   => $targetStudentId,
        'cat'   => $category,
        'title' => $title,
        'msg'   => $message,
    ]);
}

function dbSyncParent(PDO $pdo, array $parent): void
{
    $parentIdStr = strtoupper(trim((string)($parent['parent_id'] ?? '')));
    $hash = (string)($parent['password_hash'] ?? '');
    if ($parentIdStr === '' || $hash === '') {
        return;
    }
    $active = !empty($parent['active']) ? 1 : 0;
    $userId = dbEnsureUniqueUserAccount(
        $pdo,
        strtolower($parentIdStr),
        strtolower($parentIdStr) . '@mptc.local',
        $hash,
        'parent',
        $active,
        'par'
    );

    foreach ($parent['linked_students'] ?? [] as $regNo) {
        $sStmt = $pdo->prepare('SELECT id FROM students WHERE register_number = :reg LIMIT 1');
        $sStmt->execute(['reg' => strtoupper(trim((string)$regNo))]);
        $studentId = $sStmt->fetchColumn();
        if ($studentId) {
            $pdo->prepare(
                'INSERT IGNORE INTO parent_student (parent_user_id, student_id, relationship) VALUES (:puid, :sid, \'Parent\')'
            )->execute(['puid' => $userId, 'sid' => (int)$studentId]);
        }
    }
}

function dbRecordLoginTimestamp(PDO $pdo, string $role, string $identifier): void
{
    $clean = strtolower(trim($identifier));
    if ($role === 'student') {
        $pdo->prepare(
            'UPDATE users u JOIN students s ON s.user_id = u.id SET u.last_login = NOW() WHERE s.register_number = :id'
        )->execute(['id' => strtoupper($clean)]);
    } elseif ($role === 'teacher') {
        $pdo->prepare(
            'UPDATE users u JOIN teachers t ON t.user_id = u.id SET u.last_login = NOW() WHERE t.staff_id = :id'
        )->execute(['id' => strtoupper($clean)]);
    } else {
        $pdo->prepare(
            'UPDATE users SET last_login = NOW() WHERE role = :r AND (username = :u1 OR username = :u2)'
        )->execute(['r' => $role, 'u1' => $clean, 'u2' => ($role === 'parent' ? 'par_' . $clean : $clean)]);
    }
}

/**
 * Full idempotent sync from JSON stores into MySQL (`mptc_vadakara`).
 * Returns counts of synced records.
 */
function dbSyncAllFromStores(?PDO $pdo = null): array
{
    $pdo = $pdo ?? dbSyncGetPdo();
    if (!$pdo) {
        return ['ok' => false, 'counts' => []];
    }

    $counts = [
        'departments' => 0,
        'admins'      => 0,
        'subjects'    => 0,
        'labs'        => 0,
        'batches'     => 0,
        'teachers'    => 0,
        'students'    => 0,
        'parents'     => 0,
        'classrooms'  => 0,
        'timetables'  => 0,
        'attendance'  => 0,
        'marks'       => 0,
        'lessons'     => 0,
        'materials'   => 0,
        'exams'       => 0,
        'enquiries'   => 0,
    ];

    $users = storeRead('users', ['admins' => [], 'students' => [], 'teachers' => [], 'parents' => []]);
    $academics = storeRead('academics', []);
    $comms = storeRead('communications', ['notes' => [], 'requests' => [], 'enquiries' => []]);
    $timetablesV2 = storeRead('timetables_v2', []);
    $legacyTimetables = storeRead('teacher_timetables', []);
    $rooms = storeRead('rooms', []);
    $lessonPlans = storeRead('lesson_plans', ['plans' => []]);
    $materials = storeRead('materials', ['items' => []]);
    $examsStore = storeRead('examinations', ['exams' => []]);

    foreach ($academics['departments'] ?? [] as $dCode => $dInfo) {
        if (is_array($dInfo) && dbSyncDepartment($pdo, $dInfo) !== null) {
            $counts['departments']++;
        }
    }

    foreach ($academics['subjects'] ?? [] as $deptCode => $subList) {
        if (!is_array($subList)) {
            continue;
        }
        foreach ($subList as $sub) {
            if (is_array($sub) && dbSyncSubject($pdo, (string)$deptCode, $sub) !== null) {
                $counts['subjects']++;
            }
        }
    }

    foreach ($users['admins'] ?? [] as $adm) {
        dbSyncAdmin($pdo, $adm);
        $counts['admins']++;
    }

    foreach ($users['teachers'] ?? [] as $tch) {
        if (dbSyncTeacher($pdo, $tch) !== null) {
            $counts['teachers']++;
        }
    }

    foreach ($academics['labs'] ?? [] as $lab) {
        if (is_array($lab) && dbSyncLab($pdo, $lab) !== null) {
            $counts['labs']++;
        }
    }

    foreach ($academics['batches'] ?? [] as $bat) {
        if (is_array($bat) && dbSyncBatch($pdo, $bat) !== null) {
            $counts['batches']++;
        }
    }

    foreach ($academics['classes'] ?? [] as $cls) {
        if (!empty($cls['tutor_staff_id']) && !empty($cls['department']) && !empty($cls['semester'])) {
            dbSyncClassTutor($pdo, (string)$cls['department'], (int)$cls['semester'], (string)$cls['tutor_staff_id']);
        }
    }

    foreach ($academics['teacher_assignments'] ?? [] as $asg) {
        if (is_array($asg)) {
            dbSyncTeacherSubjectAssignment($pdo, $asg);
        }
    }

    foreach ($users['students'] ?? [] as $stu) {
        if (dbSyncStudent($pdo, $stu) !== null) {
            $counts['students']++;
            if (!empty($stu['batch'])) {
                $sSem = dbParseSemesterNumber((string)($stu['semester'] ?? '1'));
                dbSyncStudentBatch($pdo, (string)$stu['reg_no'], (string)($stu['department'] ?? 'CT'), $sSem, (string)$stu['batch']);
            }
        }
    }

    foreach ($users['parents'] ?? [] as $par) {
        try {
            dbSyncParent($pdo, $par);
            $counts['parents']++;
        } catch (Throwable $ignored) {
            // Optional legacy parent link table
            error_log('[MPTC DB] Parent link sync failed: ' . $ignored->getMessage());
        }
    }

    foreach ($rooms as $rm) {
        if (is_array($rm)) {
            dbSyncClassroomRecord($pdo, $rm);
            $counts['classrooms']++;
        }
    }

    if (!empty($timetablesV2['periods'])) {
        dbSyncTimetableConfig(
            $pdo,
            (string)($timetablesV2['active_year'] ?? dbAcademicYear()),
            (array)($timetablesV2['working_days'] ?? [1, 2, 3, 4, 5]),
            (array)$timetablesV2['periods'],
            (array)($timetablesV2['breaks'] ?? []),
            'sync',
            (array)($timetablesV2['year_schedules'] ?? [])
        );
    }

    foreach ($timetablesV2['timetables'] ?? [] as $ttObj) {
        if (!is_array($ttObj)) {
            continue;
        }
        $yr = (string)($ttObj['academic_year'] ?? dbAcademicYear());
        $dCode = (string)($ttObj['department'] ?? 'CT');
        $sem = (int)($ttObj['semester'] ?? 2);
        $div = (string)($ttObj['division'] ?? 'A');
        $isPub = (($ttObj['status'] ?? 'draft') === 'published');
        foreach ($ttObj['slots'] ?? [] as $dayKey => $perMap) {
            if (!is_array($perMap)) {
                continue;
            }
            foreach ($perMap as $pKey => $cell) {
                $entries = (is_array($cell) && isset($cell[0])) ? $cell : (is_array($cell) ? [$cell] : []);
                foreach ($entries as $entry) {
                    if (!is_array($entry) || empty($entry['staff_id'])) {
                        continue;
                    }
                    dbSyncTimetableSlot(
                        $pdo,
                        (string)$entry['staff_id'],
                        $dCode,
                        $sem,
                        (string)$dayKey,
                        (int)$pKey,
                        (string)($entry['subject_code'] ?? ''),
                        (string)($entry['subject_name'] ?? ''),
                        (string)($entry['room_code'] ?? ''),
                        $yr,
                        $div,
                        (string)($entry['batch'] ?? 'ALL'),
                        (string)($entry['start_time'] ?? $entry['start'] ?? ''),
                        (string)($entry['end_time'] ?? $entry['end'] ?? '')
                    );
                    $counts['timetables']++;
                }
            }
        }
        dbSyncTimetablePublishState($pdo, $yr, $dCode, $sem, $div, $isPub, (string)($ttObj['published_by'] ?? 'admin'));
    }

    foreach ($legacyTimetables as $staffId => $slots) {
        if (!is_array($slots)) {
            continue;
        }
        foreach ($slots as $slot) {
            if (!is_array($slot)) {
                continue;
            }
            $deptCode = 'CT';
            foreach ($users['teachers'] ?? [] as $tch) {
                if (strcasecmp((string)($tch['staff_id'] ?? ''), (string)$staffId) === 0) {
                    $deptCode = (string)($tch['department'] ?? 'CT');
                    break;
                }
            }
            dbSyncTimetableSlot(
                $pdo,
                (string)$staffId,
                $deptCode,
                (int)($slot['semester'] ?? 1),
                (string)($slot['day'] ?? 'Monday'),
                (int)($slot['period'] ?? 1),
                (string)($slot['subject_code'] ?? ''),
                (string)($slot['subject_name'] ?? ''),
                (string)($slot['room'] ?? '')
            );
            $counts['timetables']++;
        }
    }

    foreach ($academics['attendance'] ?? [] as $regNo => $dates) {
        if (!is_array($dates)) {
            continue;
        }
        foreach ($dates as $attDate => $periods) {
            if (is_array($periods)) {
                dbSyncAttendanceDay($pdo, (string)$regNo, (string)$attDate, $periods);
                $counts['attendance']++;
            }
        }
    }

    foreach ($academics['internals'] ?? [] as $regNo => $subs) {
        if (!is_array($subs)) {
            continue;
        }
        foreach ($subs as $subCode => $m) {
            if (!is_array($m)) {
                continue;
            }
            dbSyncInternalMarks(
                $pdo,
                (string)$regNo,
                (string)$subCode,
                (float)($m['series1'] ?? ($m['test'] ?? 0)),
                (float)($m['series2'] ?? ($m['test'] ?? 0)),
                (float)($m['assignment'] ?? 0),
                isset($m['updated_by']) ? (string)$m['updated_by'] : null,
                isset($m['schematic']) ? (float)$m['schematic'] : null,
                isset($m['internal']) ? (float)$m['internal'] : null,
                (string)($m['attendance_mode'] ?? 'auto'),
                (float)($m['attendance_pct'] ?? 0.0),
                (string)($m['remarks'] ?? 'Series & Internal Marks')
            );
            $counts['marks']++;
        }
    }

    foreach ($academics['exams'] ?? [] as $regNo => $examList) {
        if (!is_array($examList)) {
            continue;
        }
        foreach ($examList as $ex) {
            if (is_array($ex)) {
                dbSyncExamRecord($pdo, (string)$regNo, $ex);
                $counts['marks']++;
            }
        }
    }

    foreach ($lessonPlans['plans'] ?? [] as $plan) {
        if (is_array($plan)) {
            dbSyncLessonPlan($pdo, $plan);
            $counts['lessons']++;
        }
    }

    foreach ($materials['items'] ?? [] as $mat) {
        if (is_array($mat)) {
            dbSyncStudyMaterial($pdo, $mat);
            $counts['materials']++;
        }
    }

    foreach ($examsStore['exams'] ?? [] as $examObj) {
        if (is_array($examObj)) {
            dbSyncExaminationFull($pdo, $examObj);
            $counts['exams']++;
        }
    }

    foreach ($comms['enquiries'] ?? [] as $enq) {
        if (is_array($enq)) {
            dbSyncPublicEnquiry($pdo, $enq);
            $counts['enquiries']++;
        }
    }

    foreach ($comms['requests'] ?? [] as $req) {
        if (is_array($req)) {
            try {
                dbSyncLeaveRequest($pdo, $req);
            } catch (Throwable $ignored) {
                // Optional legacy table
                error_log('[MPTC DB] Leave request sync failed: ' . $ignored->getMessage());
            }
        }
    }

    foreach ($comms['notes'] ?? [] as $note) {
        if (is_array($note)) {
            try {
                dbSyncNotice($pdo, $note);
            } catch (Throwable $ignored) {
                // Optional legacy table
                error_log('[MPTC DB] Notice sync failed: ' . $ignored->getMessage());
            }
        }
    }

    return ['ok' => true, 'counts' => $counts];
}

/**
 * Safely run a DB sync callback without crashing portal UX on DB errors;
 * appends any error message into $errorOut if provided.
 */
function dbRunSync(callable $fn, ?string &$errorOut = null): bool
{
    $err = null;
    $pdo = dbSyncGetPdo($err);
    if (!$pdo) {
        $errorOut = $err;
        return false;
    }
    try {
        $fn($pdo);
        return true;
    } catch (Throwable $e) {
        $errorOut = $e->getMessage();
        return false;
    }
}
