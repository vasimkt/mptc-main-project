<?php
/**
 * Centralized MySQL synchronization helper for MPTC Vadakara (`mptc_vadakara`).
 * Bridges portal actions and flat-file stores (`data/*.json.php`) with the
 * relational schema in `database/schema.sql`.
 */

require_once __DIR__ . '/store.php';

function dbSyncGetPdo(?string &$errorOut = null): ?PDO
{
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
        return mptc_get_pdo(true, $errorOut);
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
            'UPDATE students SET full_name = :name, email = :email, department_id = :dept, current_semester = :sem, photo_path = COALESCE(:photo, photo_path), status = :st WHERE id = :id'
        )->execute([
            'name'  => $name,
            'email' => $email,
            'dept'  => $deptId,
            'sem'   => $semNum,
            'photo' => $photo,
            'st'    => $status,
            'id'    => (int)$row['id'],
        ]);
        return (int)$row['id'];
    }

    $pdo->beginTransaction();
    try {
        $userId = dbEnsureUniqueUserAccount($pdo, $regNo, $email, $hash, 'student', $active, 'stu');
        $ins = $pdo->prepare(
            'INSERT INTO students (
                user_id, register_number, full_name, date_of_birth, gender, email, mobile,
                parent_name, parent_relationship, parent_phone, department_id, current_semester,
                admission_year, photo_path, status
            ) VALUES (
                :uid, :reg, :name, :dob, :gender, :email, :mobile,
                :pname, :prel, :pphone, :dept, :sem,
                :ayear, :photo, :status
            )'
        );
        $ins->execute([
            'uid'    => $userId,
            'reg'    => $regNo,
            'name'   => $name,
            'dob'    => '2000-01-01',
            'gender' => 'Other',
            'email'  => $email,
            'mobile' => '0000000000',
            'pname'  => 'Guardian',
            'prel'   => 'Guardian',
            'pphone' => '0000000000',
            'dept'   => $deptId,
            'sem'    => $semNum,
            'ayear'  => $admYear,
            'photo'  => $photo,
            'status' => $status,
        ]);
        $studentId = (int)$pdo->lastInsertId();
        $pdo->commit();
        return $studentId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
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
    $designation = trim((string)($teacher['role'] ?? $teacher['designation'] ?? 'Subject Teacher'));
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
            'UPDATE teachers SET full_name = :name, email = :email, mobile = :mob, department_id = :dept, designation = :desig, assigned_class = :aclass, photo_path = COALESCE(:photo, photo_path), is_active = :act WHERE id = :id'
        )->execute([
            'name'   => $fullName,
            'email'  => $email,
            'mob'    => substr($mobile, 0, 15),
            'dept'   => $deptId,
            'desig'  => substr($designation, 0, 80),
            'aclass' => $assignedClass ? substr($assignedClass, 0, 40) : null,
            'photo'  => $photo,
            'act'    => $active,
            'id'     => $teacherId,
        ]);
    } else {
        $pdo->beginTransaction();
        try {
            $userId = dbEnsureUniqueUserAccount($pdo, $staffId, $email, $hash, 'teacher', $active, 'tch');
            $ins = $pdo->prepare(
                'INSERT INTO teachers (
                    user_id, staff_id, full_name, email, mobile, department_id,
                    designation, assigned_class, photo_path, is_active, joined_date
                ) VALUES (
                    :uid, :sid, :name, :email, :mob, :dept,
                    :desig, :aclass, :photo, :act, :jdate
                )'
            );
            $ins->execute([
                'uid'    => $userId,
                'sid'    => $staffId,
                'name'   => $fullName,
                'email'  => $email,
                'mob'    => substr($mobile, 0, 15),
                'dept'   => $deptId,
                'desig'  => substr($designation, 0, 80),
                'aclass' => $assignedClass ? substr($assignedClass, 0, 40) : null,
                'photo'  => $photo,
                'act'    => $active,
                'jdate'  => date('Y-m-d'),
            ]);
            $teacherId = (int)$pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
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
            $pdo->prepare(
                'INSERT IGNORE INTO teacher_subjects (teacher_id, subject_id, semester, academic_year, is_active) VALUES (:tid, :subid, :sem, :ayear, 1)'
            )->execute([
                'tid'   => $teacherId,
                'subid' => (int)$subRow['id'],
                'sem'   => (int)$subRow['semester'],
                'ayear' => '2026-2027',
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

    $dayShort = date('D', strtotime($attDate));
    $validDays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'];
    $isWeekday = in_array($dayShort, $validDays, true);

    $fallbackSubId = dbResolveFallbackSubjectId($pdo, $deptId, $sem);
    $fallbackTeacherId = dbResolveFallbackTeacherId($pdo, $deptId, $staffId);

    $statusMap = [
        'P' => 'Present',
        'A' => 'Absent',
        'L' => 'Late',
    ];

    $ttStmt = $pdo->prepare(
        'SELECT subject_id, teacher_id FROM teacher_timetables WHERE department_id = :dept AND semester = :sem AND day_of_week = :dow AND period_no = :p AND is_active = 1 LIMIT 1'
    );
    $delPeriodStmt = $pdo->prepare(
        'DELETE FROM attendance WHERE student_id = :sid AND attendance_date = :adate AND period = :p'
    );
    $insStmt = $pdo->prepare(
        'INSERT INTO attendance (student_id, subject_id, teacher_id, attendance_date, status, period)
         VALUES (:sid, :subid, :tid, :adate, :status, :p)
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

        if ($isWeekday) {
            $ttStmt->execute(['dept' => $deptId, 'sem' => $sem, 'dow' => $dayShort, 'p' => $periodNo]);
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

function dbSyncInternalMarks(PDO $pdo, string $regNo, string $subCode, int $s1, int $s2, int $assign, ?string $staffId = null): void
{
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

    $upsert = $pdo->prepare(
        'INSERT INTO marks (student_id, subject_id, teacher_id, exam_type, marks_obtained, max_marks, academic_year, remarks)
         VALUES (:sid, :subid, :tid, :etype, :mobs, :mmax, :ayear, :rem)
         ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), marks_obtained = VALUES(marks_obtained), max_marks = VALUES(max_marks), remarks = VALUES(remarks)'
    );

    $rows = [
        ['Series 1', (float)$s1, 20.00, 'Series Test 1'],
        ['Series 2', (float)$s2, 20.00, 'Series Test 2'],
        ['Internal', (float)$assign, 10.00, 'Assignment / Internal'],
    ];

    foreach ($rows as [$etype, $obs, $max, $rem]) {
        $upsert->execute([
            'sid'   => $studentId,
            'subid' => $subjectId,
            'tid'   => $teacherId,
            'etype' => $etype,
            'mobs'  => $obs,
            'mmax'  => $max,
            'ayear' => '2026-2027',
            'rem'   => $rem,
        ]);
    }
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
    $marksObs = 0.0;
    if (preg_match('/(\d+(?:\.\d+)?)\s*%?/', $gradeStr, $gm)) {
        $marksObs = min(100.0, max(0.0, (float)$gm[1]));
    }
    $remarks = sprintf(
        '%s | %s | %s | %s',
        (string)($exam['exam_date'] ?? ''),
        (string)($exam['session'] ?? ''),
        $gradeStr,
        (string)($exam['status'] ?? 'Scheduled')
    );

    $pdo->prepare(
        'INSERT INTO marks (student_id, subject_id, teacher_id, exam_type, marks_obtained, max_marks, academic_year, remarks)
         VALUES (:sid, :subid, :tid, \'Semester\', :mobs, 100.00, \'2026-2027\', :rem)
         ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), marks_obtained = VALUES(marks_obtained), remarks = VALUES(remarks)'
    )->execute([
        'sid'   => $studentId,
        'subid' => $subjectId,
        'tid'   => $teacherId,
        'mobs'  => $marksObs,
        'rem'   => substr($remarks, 0, 255),
    ]);
}

function dbDeleteExamRecord(PDO $pdo, string $regNo, string $subCode): void
{
    $sStmt = $pdo->prepare('SELECT id, department_id FROM students WHERE register_number = :reg LIMIT 1');
    $sStmt->execute(['reg' => strtoupper(trim($regNo))]);
    $stu = $sStmt->fetch();
    if (!$stu || $subCode === '') {
        return;
    }

    $pdo->prepare(
        'DELETE m FROM marks m
         JOIN subjects sub ON sub.id = m.subject_id
         WHERE m.student_id = :sid AND sub.code = :code AND m.exam_type = \'Semester\''
    )->execute(['sid' => (int)$stu['id'], 'code' => strtoupper(trim($subCode))]);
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
    string $roomVal
): void {
    $dayMap = [
        'Monday'    => 'Mon',
        'Tuesday'   => 'Tue',
        'Wednesday' => 'Wed',
        'Thursday'  => 'Thu',
        'Friday'    => 'Fri',
        'Mon'       => 'Mon',
        'Tue'       => 'Tue',
        'Wed'       => 'Wed',
        'Thu'       => 'Thu',
        'Fri'       => 'Fri',
    ];
    $dow = $dayMap[$dayVal] ?? null;
    if (!$dow || $periodVal < 1 || $periodVal > 7) {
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
    $subjectId = dbResolveSubjectByCodeForStudent($pdo, $deptId, $sem, $subCode, $subName);

    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'DELETE FROM teacher_timetables
             WHERE academic_year = \'2026-2027\' AND day_of_week = :dow AND period_no = :p
               AND (teacher_id = :tid OR (department_id = :dept AND semester = :sem))'
        )->execute([
            'dow'  => $dow,
            'p'    => $periodVal,
            'tid'  => $teacherId,
            'dept' => $deptId,
            'sem'  => $sem,
        ]);

        $pdo->prepare(
            'INSERT INTO teacher_timetables (teacher_id, department_id, subject_id, semester, day_of_week, period_no, room_no, academic_year, is_active)
             VALUES (:tid, :dept, :subid, :sem, :dow, :p, :room, \'2026-2027\', 1)'
        )->execute([
            'tid'   => $teacherId,
            'dept'  => $deptId,
            'subid' => $subjectId,
            'sem'   => $sem,
            'dow'   => $dow,
            'p'     => $periodVal,
            'room'  => $roomVal !== '' ? substr($roomVal, 0, 40) : null,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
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
 * Full idempotent sync from JSON stores into `mptc_vadakara`.
 * Returns counts of synced records.
 */
function dbSyncAllFromStores(?PDO $pdo = null): array
{
    $pdo = $pdo ?? dbSyncGetPdo();
    if (!$pdo) {
        return ['ok' => false, 'counts' => []];
    }

    $counts = [
        'admins'     => 0,
        'subjects'   => 0,
        'teachers'   => 0,
        'students'   => 0,
        'parents'    => 0,
        'timetables' => 0,
        'attendance' => 0,
        'marks'      => 0,
        'requests'   => 0,
        'notices'    => 0,
    ];

    $users = storeRead('users', ['admins' => [], 'students' => [], 'teachers' => [], 'parents' => []]);
    $academics = storeRead('academics', []);
    $comms = storeRead('communications', ['notes' => [], 'requests' => []]);
    $timetables = storeRead('teacher_timetables', []);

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

    foreach ($users['students'] ?? [] as $stu) {
        if (dbSyncStudent($pdo, $stu) !== null) {
            $counts['students']++;
        }
    }

    foreach ($users['parents'] ?? [] as $par) {
        dbSyncParent($pdo, $par);
        $counts['parents']++;
    }

    foreach ($timetables as $staffId => $slots) {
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
                (int)($m['series1'] ?? 0),
                (int)($m['series2'] ?? 0),
                (int)($m['assignment'] ?? 0)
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

    foreach ($comms['requests'] ?? [] as $req) {
        if (is_array($req)) {
            dbSyncLeaveRequest($pdo, $req);
            $counts['requests']++;
        }
    }

    foreach ($comms['notes'] ?? [] as $note) {
        if (is_array($note)) {
            dbSyncNotice($pdo, $note);
            $counts['notices']++;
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
