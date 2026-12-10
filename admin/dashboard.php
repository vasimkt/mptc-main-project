<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/admin_timetable_exam_ui.php';
require_once __DIR__ . '/../includes/portal_components.php';
require_once __DIR__ . '/../includes/db_sync.php';

ensureSeedData();
$auth = requireAuth('admin', 'login.php');
$pdo = dbSyncGetPdo();
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

function getMptcFiveDepartments(): array
{
    $depts = getDepartmentNames();
    foreach (array_keys($depts) as $code) {
        if (strcasecmp((string) $code, 'WORKSHOP') === 0) {
            unset($depts[$code]);
        }
    }
    return $depts;
}

function getFacultyRoleCapabilities(string $role): array
{
    $norm = normalizeFacultyRole($role);
    $map = [
        'HOD' => [
            'label' => 'HOD (Department Control)',
            'tabs' => ['overview', 'timetable', 'dept_timetable', 'attendance', 'marks', 'lessons', 'materials', 'reports', 'structure'],
        ],
        'Sub HOD' => [
            'label' => 'Sub HOD (Dept Operations Under HOD)',
            'tabs' => ['overview', 'timetable', 'attendance', 'marks', 'lessons', 'materials', 'reports', 'structure'],
        ],
        'Class Tutor' => [
            'label' => 'Class Tutor (Assigned Class Reports & Teaching)',
            'tabs' => ['overview', 'timetable', 'attendance', 'marks', 'lessons', 'materials', 'reports'],
        ],
        'Lab Assistant' => [
            'label' => 'Lab Assistant (Assigned Labs, Practicals & Attendance)',
            'tabs' => ['overview', 'timetable', 'attendance', 'marks', 'lessons', 'materials'],
        ],
        'Teacher' => [
            'label' => 'Teacher (Assigned Classes, Attendance & Marks)',
            'tabs' => ['overview', 'timetable', 'attendance', 'marks', 'lessons', 'materials'],
        ],
    ];

    return $map[$norm] ?? $map['Teacher'];
}

function detectUploadedImageMime(string $tmpPath): string
{
    if ($tmpPath === '' || !is_file($tmpPath)) {
        return '';
    }
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        if ($mime !== '') {
            return $mime;
        }
    }
    if (function_exists('mime_content_type')) {
        $mime = (string) @mime_content_type($tmpPath);
        if ($mime !== '') {
            return $mime;
        }
    }
    $info = @getimagesize($tmpPath);
    if (is_array($info) && !empty($info['mime'])) {
        return (string) $info['mime'];
    }
    return '';
}

function handleRegistrationPhotoUpload(string $fieldName, string $subFolder, string &$errorOut): ?string
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return null;
    }
    $errCode = (int) ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $errorOut = 'Photo upload failed (error code ' . $errCode . ').';
        return null;
    }
    $tmpPath = (string) ($_FILES[$fieldName]['tmp_name'] ?? '');
    $size = (int) ($_FILES[$fieldName]['size'] ?? 0);
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        $errorOut = 'Photo must be smaller than 2 MB.';
        return null;
    }
    $mime = detectUploadedImageMime($tmpPath);
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowedMimes[$mime])) {
        $errorOut = 'Only JPG, PNG, and WEBP photos are allowed.';
        return null;
    }
    $ext = $allowedMimes[$mime];
    $safeSub = preg_replace('/[^a-zA-Z0-9_-]/', '', $subFolder) ?: 'profiles';
    $targetDir = __DIR__ . '/../uploads/' . $safeSub;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
        $errorOut = 'Could not create upload directory for photos.';
        return null;
    }
    $fileName = $safeSub . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = $targetDir . '/' . $fileName;
    if (!move_uploaded_file($tmpPath, $destPath)) {
        $errorOut = 'Failed to save uploaded photo on server.';
        return null;
    }
    return '../uploads/' . $safeSub . '/' . $fileName;
}

function deleteLocalPhoto(?string $photoPath): void
{
    if (!$photoPath) {
        return;
    }
    $cleanRel = ltrim(str_replace('\\', '/', $photoPath), '/');
    if (str_starts_with($cleanRel, '../uploads/')) {
        $cleanRel = substr($cleanRel, 3);
    }
    if (!str_starts_with($cleanRel, 'uploads/')) {
        return;
    }
    $fullPath = realpath(__DIR__ . '/../' . $cleanRel);
    $uploadsRoot = realpath(__DIR__ . '/../uploads');
    if ($fullPath && $uploadsRoot && str_starts_with($fullPath, $uploadsRoot . DIRECTORY_SEPARATOR) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}

// Curriculum helper getDefaultMptcCurriculum() is provided by includes/academics.php

storeUpdate('academics', static function (array $acad): array {
    $defaults = getDefaultMptcCurriculum();
    if (empty($acad['subjects']) || !is_array($acad['subjects'])) {
        $acad['subjects'] = $defaults;
    } else {
        foreach ($defaults as $deptCode => $items) {
            if (empty($acad['subjects'][$deptCode])) {
                $acad['subjects'][$deptCode] = $items;
            }
        }
    }
    return $acad;
});

$validTabs = ['overview', 'subjects', 'timetables', 'exams', 'students', 'teachers', 'surveys', 'security'];
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $validTabs, true)) {
    $tab = 'overview';
}

handleAdminTimetableExamExport($tab);

$flashSuccess = '';
$flashError = '';

// The starter admin password is public knowledge in older copies of this
// project: block every action except the password change until it is replaced.
$mustChangeStarterPw = false;
foreach (storeRead('users', ['admins' => []])['admins'] ?? [] as $admEarly) {
    if (($admEarly['username'] ?? '') === ($auth['identifier'] ?? '')) {
        $mustChangeStarterPw = !empty($admEarly['must_change_password']);
        break;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($mustChangeStarterPw && $action !== 'change_admin_password') {
            $flashError = 'For security, change the starter admin password first (Security & Audit tab).';
            $action = '';
            $tab = 'security';
        }

        if ($action === 'add_subject') {
            $tab = 'subjects';
            $deptCode = strtoupper(trim((string) ($_POST['department'] ?? '')));
            $semNum = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
            $subCode = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $subName = trim((string) ($_POST['name'] ?? ''));
            $subType = in_array($_POST['type'] ?? '', ['Theory', 'Lab', 'Practical', 'Project', 'Seminar'], true)
                ? $_POST['type']
                : 'Theory';
            $credits = max(0.5, min(10.0, (float) ($_POST['credits'] ?? 3.0)));
            $depts = getMptcFiveDepartments();

            if (!array_key_exists($deptCode, $depts)) {
                $flashError = 'Invalid department selected.';
            } elseif ($subCode === '' || strlen($subName) < 2) {
                $flashError = 'Please enter a valid subject/lab code and name.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($deptCode, $semNum, $subCode, $subName, $subType, $credits): array {
                    $acad['subjects'][$deptCode][] = [
                        'code' => $subCode,
                        'name' => $subName,
                        'semester' => $semNum,
                        'type' => $subType,
                        'credits' => $credits,
                    ];
                    return $acad;
                });

                dbRunSync(static function (PDO $pdo) use ($deptCode, $semNum, $subCode, $subName, $subType, $credits): void {
                    dbSyncSubject($pdo, $deptCode, [
                        'code' => $subCode,
                        'name' => $subName,
                        'semester' => $semNum,
                        'type' => $subType,
                        'credits' => $credits,
                    ]);
                });

                recordSecurityEvent('SUBJECT_ADDED', $auth['identifier'], "Added {$subType} {$subCode} ({$subName}) to {$deptCode} Sem {$semNum}.");
                $flashSuccess = "Added {$subType} {$subCode} — {$subName} to {$deptCode} (Semester {$semNum}).";
            }
        } elseif ($action === 'edit_subject') {
            $tab = 'subjects';
            $deptCode = strtoupper(trim((string) ($_POST['department'] ?? '')));
            $origCode = strtoupper(trim((string) ($_POST['orig_code'] ?? '')));
            $origSem = max(1, min(6, (int) ($_POST['orig_semester'] ?? 1)));
            $semNum = max(1, min(6, (int) ($_POST['semester'] ?? $origSem)));
            $subCode = strtoupper(trim((string) ($_POST['code'] ?? $origCode)));
            $subName = trim((string) ($_POST['name'] ?? ''));
            $subType = in_array($_POST['type'] ?? '', ['Theory', 'Lab', 'Practical', 'Project', 'Seminar'], true)
                ? $_POST['type']
                : 'Theory';
            $credits = max(0.5, min(10.0, (float) ($_POST['credits'] ?? 3.0)));
            $depts = getMptcFiveDepartments();

            if (!array_key_exists($deptCode, $depts) || $origCode === '' || $subCode === '' || strlen($subName) < 2) {
                $flashError = 'Valid department, code, and subject name are required.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($deptCode, $origCode, $origSem, $semNum, $subCode, $subName, $subType, $credits): array {
                    $list = $acad['subjects'][$deptCode] ?? [];
                    foreach ($list as &$item) {
                        if (strcasecmp((string) ($item['code'] ?? ''), $origCode) === 0 && (int) ($item['semester'] ?? 0) === $origSem) {
                            $item['code'] = $subCode;
                            $item['name'] = $subName;
                            $item['semester'] = $semNum;
                            $item['type'] = $subType;
                            $item['credits'] = $credits;
                            break;
                        }
                    }
                    $acad['subjects'][$deptCode] = $list;
                    return $acad;
                });
                dbRunSync(static function (PDO $pdo) use ($deptCode, $origCode, $origSem, $subCode, $subName, $semNum, $subType, $credits): void {
                    if ($origCode !== $subCode || $origSem !== $semNum) {
                        dbDeleteSubject($pdo, $deptCode, $origCode, $origSem);
                    }
                    dbSyncSubject($pdo, $deptCode, [
                        'code' => $subCode,
                        'name' => $subName,
                        'semester' => $semNum,
                        'type' => $subType,
                        'credits' => $credits,
                    ]);
                });
                recordSecurityEvent('SUBJECT_UPDATED', $auth['identifier'], "Updated subject {$subCode} ({$subName}) in {$deptCode}.");
                $flashSuccess = "Updated {$subCode} — {$subName} in {$deptCode}.";
            }
        } elseif ($action === 'delete_subject') {
            $tab = 'subjects';
            $deptCode = strtoupper(trim((string) ($_POST['department'] ?? '')));
            $subCode = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $semNum = (int) ($_POST['semester'] ?? 0);

            if ($deptCode === '' || $subCode === '') {
                $flashError = 'Invalid subject selected for deletion.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($deptCode, $subCode, $semNum): array {
                    $list = $acad['subjects'][$deptCode] ?? [];
                    $acad['subjects'][$deptCode] = array_values(array_filter(
                        $list,
                        static function (array $item) use ($subCode, $semNum): bool {
                            $sameCode = strcasecmp((string) ($item['code'] ?? ''), $subCode) === 0;
                            $sameSem = ($semNum <= 0) || ((int) ($item['semester'] ?? 0) === $semNum);
                            return !($sameCode && $sameSem);
                        }
                    ));
                    return $acad;
                });

                dbRunSync(static function (PDO $pdo) use ($deptCode, $subCode, $semNum): void {
                    // Scoped delete: never touch the same subject code in other departments/semesters.
                    dbDeleteSubject($pdo, $deptCode, $subCode, $semNum);
                });

                recordSecurityEvent('SUBJECT_DELETED', $auth['identifier'], "Deleted subject/lab {$subCode} from {$deptCode}.");
                $flashSuccess = "Removed {$subCode} from {$deptCode}.";
            }
        } elseif ($action === 'edit_student') {
            $tab = 'students';
            $origReg = strtoupper(trim((string) ($_POST['orig_reg_no'] ?? '')));
            $name = trim((string) ($_POST['name'] ?? ''));
            $dept = strtoupper(trim((string) ($_POST['department'] ?? 'CT')));
            $sem = trim((string) ($_POST['semester'] ?? 'Semester 2'));
            $batch = strtoupper(trim((string) ($_POST['batch'] ?? 'B1'))) ?: 'B1';
            $rollNo = (int) ($_POST['roll_no'] ?? 0);
            $email = trim((string) ($_POST['email'] ?? ''));
            $active = isset($_POST['active']) && $_POST['active'] === '1';
            $depts = getMptcFiveDepartments();

            if ($origReg === '' || strlen($name) < 2 || !array_key_exists($dept, $depts)) {
                $flashError = 'Valid Register Number, Name, and Department are required.';
            } else {
                $savedStu = null;
                storeUpdate('users', static function (array $users) use ($origReg, $name, $dept, $sem, $batch, $rollNo, $email, $active, &$savedStu): array {
                    $users['students'] = $users['students'] ?? [];
                    foreach ($users['students'] as &$stu) {
                        if (strcasecmp((string) ($stu['reg_no'] ?? ''), $origReg) === 0) {
                            $stu['name'] = $name;
                            $stu['department'] = $dept;
                            $stu['semester'] = $sem;
                            $stu['batch'] = $batch;
                            if ($rollNo > 0) {
                                $stu['roll_no'] = $rollNo;
                            }
                            if ($email !== '') {
                                $stu['email'] = $email;
                            }
                            $stu['active'] = $active;
                            $savedStu = $stu;
                            break;
                        }
                    }
                    return $users;
                });
                if ($savedStu) {
                    dbRunSync(static function (PDO $pdo) use ($savedStu): void {
                        dbSyncStudent($pdo, $savedStu);
                    });
                }
                recordSecurityEvent('STUDENT_UPDATED', $auth['identifier'], "Updated student {$origReg} ({$name}).");
                $flashSuccess = "Updated student {$name} ({$origReg}).";
            }
        } elseif ($action === 'add_student') {
            $tab = 'students';
            $regNo = strtoupper(trim((string) ($_POST['reg_no'] ?? '')));
            $name = trim((string) ($_POST['name'] ?? ''));
            $dept = strtoupper(trim((string) ($_POST['department'] ?? 'CT')));
            $sem = trim((string) ($_POST['semester'] ?? 'Semester 2'));
            $batch = strtoupper(trim((string) ($_POST['batch'] ?? 'B1'))) ?: 'B1';
            $pw = (string) ($_POST['password'] ?? '');
            $depts = getMptcFiveDepartments();
            $uploadErr = '';
            $photoPath = handleRegistrationPhotoUpload('student_photo', 'students', $uploadErr);

            if ($uploadErr !== '') {
                $flashError = $uploadErr;
            } elseif (!preg_match('/^[A-Z0-9]{4,16}$/', $regNo)) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Register number must be 4–16 alphanumeric characters.';
            } elseif (strlen($name) < 2) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Please enter the student\'s full name.';
            } elseif (!array_key_exists($dept, $depts)) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Invalid department selected.';
            } elseif (strlen($pw) < 8) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Initial password must be at least 8 characters.';
            } else {
                $duplicate = false;
                $savedStu = null;
                storeUpdate('users', static function (array $users) use ($regNo, $name, $dept, $sem, $batch, $pw, $photoPath, &$duplicate, &$savedStu): array {
                    foreach ($users['students'] ?? [] as $stu) {
                        if (strcasecmp($stu['reg_no'], $regNo) === 0) {
                            $duplicate = true;
                            return $users;
                        }
                    }
                    $newStu = [
                        'id' => 'stu-' . bin2hex(random_bytes(4)),
                        'reg_no' => $regNo,
                        'name' => $name,
                        'department' => $dept,
                        'semester' => $sem,
                        'batch' => $batch,
                        'photo_path' => $photoPath ?? '',
                        'email' => strtolower($regNo) . '@mptc.local',
                        'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
                        'active' => true,
                        'created_at' => date('c'),
                    ];
                    $users['students'][] = $newStu;
                    $savedStu = $newStu;
                    return $users;
                });

                if ($duplicate) {
                    deleteLocalPhoto($photoPath);
                    $flashError = "A student with register number {$regNo} already exists.";
                } else {
                    if ($savedStu) {
                        dbRunSync(static function (PDO $pdo) use ($savedStu): void {
                            dbSyncStudent($pdo, $savedStu);
                        });
                    }
                    recordSecurityEvent('STUDENT_CREATED', $auth['identifier'], "Registered student {$regNo} ({$dept}).");
                    $flashSuccess = "Student {$name} ({$regNo}) registered successfully.";
                }
            }
        } elseif ($action === 'delete_student') {
            $tab = 'students';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            if ($regNo === '') {
                $flashError = 'Invalid student selected for deletion.';
            } else {
                $removedPhoto = '';
                storeUpdate('users', static function (array $users) use ($regNo, &$removedPhoto): array {
                    $kept = [];
                    foreach ($users['students'] ?? [] as $stu) {
                        if (strcasecmp((string) ($stu['reg_no'] ?? ''), $regNo) === 0) {
                            $removedPhoto = (string) ($stu['photo_path'] ?? '');
                        } else {
                            $kept[] = $stu;
                        }
                    }
                    $users['students'] = $kept;
                    return $users;
                });
                deleteLocalPhoto($removedPhoto);
                storeUpdate('academics', static function (array $acad) use ($regNo): array {
                    unset($acad['attendance'][$regNo], $acad['internals'][$regNo], $acad['exams'][$regNo]);
                    return $acad;
                });
                dbRunSync(static function (PDO $pdo) use ($regNo): void {
                    dbDeleteStudentByRegNo($pdo, $regNo);
                });
                recordSecurityEvent('STUDENT_DELETED', $auth['identifier'], "Deleted student {$regNo} and academic records.");
                $flashSuccess = "Deleted student {$regNo}.";
            }
        } elseif ($action === 'reset_student_password') {
            $tab = 'students';
            $regRaw = (string) (($_POST['reg_no'] ?? '') !== '' ? $_POST['reg_no'] : ($_POST['reg_no_select'] ?? ''));
            $regNo = strtoupper(trim($regRaw));
            $newPw = (string) ($_POST['new_password'] ?? '');
            if ($regNo === '' || strlen($newPw) < 8) {
                $flashError = 'Enter or select a valid Student Register Number and a new password (min 8 characters).';
            } else {
                $matchedStu = null;
                $newHash = password_hash($newPw, PASSWORD_DEFAULT);
                storeUpdate('users', static function (array $users) use ($regNo, $newHash, &$matchedStu): array {
                    foreach ($users['students'] as &$stu) {
                        if (strcasecmp((string) ($stu['reg_no'] ?? ''), $regNo) === 0) {
                            $stu['password_hash'] = $newHash;
                            $matchedStu = $stu;
                            break;
                        }
                    }
                    unset($stu);
                    return $users;
                });
                if (!$matchedStu) {
                    $flashError = "Student {$regNo} not found. Choose from the autofill suggestions.";
                } else {
                    dbRunSync(static function (PDO $pdo) use ($matchedStu, $newHash): void {
                        dbSyncStudent($pdo, $matchedStu);
                        dbUpdateStudentPassword($pdo, (string) ($matchedStu['reg_no'] ?? ''), $newHash);
                    });
                    $stuDept = (string) ($matchedStu['department'] ?? '');
                    $stuName = (string) ($matchedStu['name'] ?? $regNo);
                    recordSecurityEvent('STUDENT_PASSWORD_RESET', $auth['identifier'], "Admin reset password for student {$regNo} ({$stuName}, {$stuDept}).");
                    $flashSuccess = "Password reset & synced to database for {$stuName} ({$regNo} · {$stuDept}).";
                }
            }
        } elseif ($action === 'toggle_student') {
            $tab = 'students';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $syncedStu = null;
            storeUpdate('users', static function (array $users) use ($regNo, &$syncedStu): array {
                foreach ($users['students'] as &$stu) {
                    if (strcasecmp((string) ($stu['reg_no'] ?? ''), $regNo) === 0) {
                        $stu['active'] = empty($stu['active']);
                        $syncedStu = $stu;
                    }
                }
                return $users;
            });
            if ($syncedStu) {
                dbRunSync(static function (PDO $pdo) use ($syncedStu): void {
                    dbSyncStudent($pdo, $syncedStu);
                });
            }
            recordSecurityEvent('STUDENT_STATUS_TOGGLED', $auth['identifier'], "Toggled active status for {$regNo}.");
            $flashSuccess = "Updated account status for {$regNo}.";
        } elseif ($action === 'promote_cohort') {
            $tab = 'students';
            $targetDept = strtoupper(trim((string) ($_POST['department'] ?? 'ALL')));
            $fromSem = max(1, min(6, (int) ($_POST['from_sem'] ?? 5)));
            $toSem = max(1, min(6, (int) ($_POST['to_sem'] ?? 6)));
            if ($fromSem === $toSem) {
                $flashError = 'Source and target semesters must differ.';
            } else {
                $moved = [];
                storeUpdate('users', static function (array $users) use ($targetDept, $fromSem, $toSem, &$moved): array {
                    $users['students'] = $users['students'] ?? [];
                    foreach ($users['students'] as &$stu) {
                        $sDept = normalizeDeptCode((string) ($stu['department'] ?? ''));
                        if (($targetDept === 'ALL' || $sDept === $targetDept) && parseSemesterNumber((string) ($stu['semester'] ?? '')) === $fromSem) {
                            $stu['semester'] = 'Semester ' . $toSem;
                            $moved[] = $stu;
                        }
                    }
                    return $users;
                });
                if (!empty($moved)) {
                    dbRunSync(static function (PDO $pdo) use ($moved): void {
                        foreach ($moved as $ms) {
                            dbSyncStudent($pdo, $ms);
                        }
                    });
                }
                $cnt = count($moved);
                $scopeLbl = $targetDept === 'ALL' ? 'all departments' : $targetDept;
                recordSecurityEvent('ADMIN_COHORT_PROMOTED', $auth['identifier'], "Promoted {$cnt} students in {$scopeLbl} S{$fromSem}->S{$toSem}.");
                $flashSuccess = "Promoted {$cnt} student(s) in {$scopeLbl} from Semester {$fromSem} to Semester {$toSem}.";
            }
        } elseif ($action === 'add_teacher') {
            $tab = 'teachers';
            $staffId = strtoupper(trim((string) ($_POST['staff_id'] ?? '')));
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $dept = strtoupper(trim((string) ($_POST['department'] ?? 'CT')));
            $role = trim((string) ($_POST['role'] ?? 'Teacher'));
            $designation = trim((string) ($_POST['designation'] ?? ''));
            $classSem = trim((string) ($_POST['assigned_class'] ?? ''));
            $subjectsRaw = trim((string) ($_POST['subjects_assigned'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $mobile = trim((string) ($_POST['mobile'] ?? ''));
            $depts = getMptcFiveDepartments();
            $safeRole = normalizeFacultyRole($role);
            $safeDesig = $designation !== '' ? $designation : $safeRole;
            $assignedSubs = $subjectsRaw !== ''
                ? array_values(array_unique(array_filter(
                    array_map(static fn($c) => strtoupper(trim($c)), explode(',', $subjectsRaw)),
                    static fn($c) => $c !== ''
                )))
                : [];
            $uploadErr = '';
            $photoPath = handleRegistrationPhotoUpload('teacher_photo', 'teachers', $uploadErr);

            if ($uploadErr !== '') {
                $flashError = $uploadErr;
            } elseif ($staffId === '' || strlen($fullName) < 2 || !array_key_exists($dept, $depts)) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Please enter a valid Staff ID, Name, and Department.';
            } elseif (strlen($password) < 8) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Teacher password must be at least 8 characters.';
            } else {
                $dupTeacher = false;
                $savedTeacher = null;
                $pwHash = password_hash($password, PASSWORD_DEFAULT);
                storeUpdate('users', static function (array $users) use ($staffId, $fullName, $dept, $safeRole, $safeDesig, $classSem, $assignedSubs, $pwHash, $mobile, $photoPath, &$dupTeacher, &$savedTeacher): array {
                    $users['teachers'] = $users['teachers'] ?? [];
                    foreach ($users['teachers'] as $t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                            $dupTeacher = true;
                            return $users;
                        }
                    }
                    $rec = [
                        'id' => 'tch-' . bin2hex(random_bytes(4)),
                        'staff_id' => $staffId,
                        'full_name' => $fullName,
                        'name' => $fullName,
                        'department' => $dept,
                        'role' => $safeRole,
                        'designation' => $safeDesig,
                        'assigned_class' => $classSem,
                        'subjects' => $assignedSubs,
                        'password_hash' => $pwHash,
                        'mobile' => $mobile,
                        'photo_path' => $photoPath ?? '',
                        'active' => true,
                        'created_at' => date('c'),
                    ];
                    $users['teachers'][] = $rec;
                    $savedTeacher = $rec;
                    return $users;
                });

                if (!$dupTeacher) {
                    $semNum = parseSemesterNumber($classSem);
                    storeUpdate('academics', static function (array $acad) use ($staffId, $dept, $semNum, $safeRole, $assignedSubs): array {
                        if ($safeRole === 'Class Tutor' && $semNum >= 1) {
                            $cId = makeClassId($dept, $semNum);
                            $acad['classes'][$cId]['tutor_staff_id'] = $staffId;
                        }
                        foreach ($assignedSubs as $subCode) {
                            $meta = findSubjectMeta($dept, $subCode, $acad);
                            $subSem = (int) ($meta['semester'] ?? ($semNum >= 1 ? $semNum : 1));
                            $id = 'ta-' . substr(md5("{$staffId}|{$dept}|{$subSem}|{$subCode}|ALL"), 0, 8);
                            $acad['teacher_assignments'][] = [
                                'id' => $id,
                                'staff_id' => $staffId,
                                'department' => $dept,
                                'semester' => $subSem,
                                'class_id' => makeClassId($dept, $subSem),
                                'subject_code' => $subCode,
                                'batch' => 'ALL',
                                'assigned_by' => 'admin',
                                'created_at' => date('c'),
                            ];
                        }
                        return $acad;
                    });
                    if ($savedTeacher) {
                        dbRunSync(static function (PDO $pdo) use ($savedTeacher): void {
                            dbSyncTeacher($pdo, $savedTeacher);
                        });
                    }
                }

                if ($dupTeacher) {
                    deleteLocalPhoto($photoPath);
                    $flashError = "A teacher with Staff ID {$staffId} already exists.";
                } else {
                    recordSecurityEvent('TEACHER_ADDED', $auth['identifier'], "Registered {$safeRole} {$staffId} ({$fullName}, {$dept}).");
                    $flashSuccess = "Registered {$safeRole} {$fullName} ({$staffId}) in {$dept}.";
                }
            }
        } elseif ($action === 'reset_teacher_password') {
            $tab = 'teachers';
            $staffRaw = (string) (($_POST['staff_id'] ?? '') !== '' ? $_POST['staff_id'] : ($_POST['staff_id_select'] ?? ''));
            $staffId = strtoupper(trim($staffRaw));
            $newPw = (string) ($_POST['new_password'] ?? '');
            if ($staffId === '' || strlen($newPw) < 8) {
                $flashError = 'Enter or select a valid Staff ID and enter a new password (min 8 characters).';
            } else {
                $syncedTch = null;
                $newHash = password_hash($newPw, PASSWORD_DEFAULT);
                storeUpdate('users', static function (array $users) use ($staffId, $newHash, &$syncedTch): array {
                    foreach ($users['teachers'] as &$t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                            $t['password_hash'] = $newHash;
                            $syncedTch = $t;
                            break;
                        }
                    }
                    unset($t);
                    return $users;
                });
                if (!$syncedTch) {
                    $flashError = "Faculty account {$staffId} not found. Choose from the autofill suggestions.";
                } else {
                    dbRunSync(static function (PDO $pdo) use ($syncedTch, $newHash): void {
                        dbSyncTeacher($pdo, $syncedTch);
                        dbUpdateTeacherPassword($pdo, (string) ($syncedTch['staff_id'] ?? ''), $newHash);
                    });
                    $tPerms = getFacultyRolePermissions($syncedTch, storeRead('academics', []));
                    $tName = (string) ($syncedTch['full_name'] ?? $syncedTch['name'] ?? $staffId);
                    $tDept = (string) ($syncedTch['department'] ?? '');
                    recordSecurityEvent('TEACHER_PASSWORD_RESET', $auth['identifier'], "Admin reset password for teacher {$staffId} ({$tName}, {$tDept}, {$tPerms['role']} P{$tPerms['priority']}).");
                    $flashSuccess = "Password updated & synced to database for {$tName} ({$staffId} · {$tPerms['role']} Priority {$tPerms['priority']}).";
                }
            }
        } elseif ($action === 'edit_teacher') {
            $tab = 'teachers';
            $origStaffId = strtoupper(trim((string) ($_POST['orig_staff_id'] ?? '')));
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $dept = strtoupper(trim((string) ($_POST['department'] ?? 'CT')));
            $role = trim((string) ($_POST['role'] ?? 'Teacher'));
            $designation = trim((string) ($_POST['designation'] ?? ''));
            $classSem = trim((string) ($_POST['assigned_class'] ?? ''));
            $subjectsRaw = trim((string) ($_POST['subjects_assigned'] ?? ''));
            $mobile = trim((string) ($_POST['mobile'] ?? ''));
            $newPw = (string) ($_POST['new_password'] ?? '');
            $active = isset($_POST['active']) && $_POST['active'] === '1';
            $depts = getMptcFiveDepartments();
            $safeRole = normalizeFacultyRole($role);
            $assignedSubs = $subjectsRaw !== ''
                ? array_values(array_unique(array_filter(
                    array_map(static fn($c) => strtoupper(trim($c)), explode(',', $subjectsRaw)),
                    static fn($c) => $c !== ''
                )))
                : [];

            if ($origStaffId === '' || strlen($fullName) < 2 || !array_key_exists($dept, $depts)) {
                $flashError = 'Valid Staff ID, Full Name, and Department are required.';
            } elseif ($newPw !== '' && strlen($newPw) < 8) {
                $flashError = 'New faculty password must be at least 8 characters if provided.';
            } else {
                $syncedTch = null;
                storeUpdate('users', static function (array $users) use ($origStaffId, $fullName, $dept, $safeRole, $designation, $classSem, $assignedSubs, $mobile, $newPw, $active, &$syncedTch): array {
                    $users['teachers'] = $users['teachers'] ?? [];
                    foreach ($users['teachers'] as &$t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $origStaffId) === 0) {
                            $t['full_name'] = $fullName;
                            $t['name'] = $fullName;
                            $t['department'] = $dept;
                            $t['role'] = $safeRole;
                            $t['designation'] = $designation !== '' ? $designation : $safeRole;
                            $t['assigned_class'] = $classSem;
                            $t['subjects'] = $assignedSubs;
                            $t['mobile'] = $mobile;
                            $t['active'] = $active;
                            if (strlen($newPw) >= 8) {
                                $t['password_hash'] = password_hash($newPw, PASSWORD_DEFAULT);
                            }
                            $syncedTch = $t;
                            break;
                        }
                    }
                    return $users;
                });

                if ($safeRole === 'Class Tutor' && ($semNum = parseSemesterNumber($classSem)) >= 1) {
                    storeUpdate('academics', static function (array $acad) use ($origStaffId, $dept, $semNum): array {
                        $cId = makeClassId($dept, $semNum);
                        $acad['classes'][$cId] = [
                            'id' => $cId,
                            'department' => $dept,
                            'semester' => $semNum,
                            'semester_label' => 'Semester ' . $semNum,
                            'year_label' => formatSemesterAndYear($semNum),
                            'tutor_staff_id' => $origStaffId,
                            'academic_year' => '2026-2027',
                        ];
                        return $acad;
                    });
                }
                if ($syncedTch) {
                    dbRunSync(static function (PDO $pdo) use ($syncedTch): void {
                        dbSyncTeacher($pdo, $syncedTch);
                    });
                }

                recordSecurityEvent('TEACHER_UPDATED', $auth['identifier'], "Updated faculty {$origStaffId} ({$fullName}, {$safeRole}, {$dept}).");
                $flashSuccess = "Updated {$fullName} ({$origStaffId}) as {$safeRole}.";
            }
        } elseif ($action === 'toggle_teacher') {
            $tab = 'teachers';
            $staffId = strtoupper(trim((string) ($_POST['staff_id'] ?? '')));
            if ($staffId !== '') {
                $syncedTch = null;
                storeUpdate('users', static function (array $users) use ($staffId, &$syncedTch): array {
                    $users['teachers'] = $users['teachers'] ?? [];
                    foreach ($users['teachers'] as &$t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                            $t['active'] = !($t['active'] ?? true);
                            $syncedTch = $t;
                            break;
                        }
                    }
                    return $users;
                });
                if ($syncedTch) {
                    dbRunSync(static function (PDO $pdo) use ($syncedTch): void {
                        dbSyncTeacher($pdo, $syncedTch);
                    });
                }
                recordSecurityEvent('TEACHER_TOGGLED', $auth['identifier'], "Toggled status for faculty {$staffId}.");
                $flashSuccess = "Updated status for faculty {$staffId}.";
            }
        } elseif ($action === 'delete_teacher') {
            $tab = 'teachers';
            $staffId = trim((string) ($_POST['staff_id'] ?? ''));
            if ($staffId === '') {
                $flashError = 'Invalid teacher selected for deletion.';
            } else {
                $removedPhoto = '';
                storeUpdate('users', static function (array $users) use ($staffId, &$removedPhoto): array {
                    $kept = [];
                    foreach ($users['teachers'] ?? [] as $t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                            $removedPhoto = (string) ($t['photo_path'] ?? '');
                        } else {
                            $kept[] = $t;
                        }
                    }
                    $users['teachers'] = $kept;
                    return $users;
                });
                deleteLocalPhoto($removedPhoto);
                dbRunSync(static function (PDO $pdo) use ($staffId): void {
                    dbDeleteTeacherByStaffId($pdo, $staffId);
                });
                recordSecurityEvent('TEACHER_DELETED', $auth['identifier'], "Deleted teacher {$staffId}.");
                $flashSuccess = "Deleted teacher {$staffId}.";
            }
        } elseif ($action === 'admin_assign_class_tutor') {
            $tab = 'subjects';
            $dept = normalizeDeptCode((string) ($_POST['department'] ?? 'CT'));
            $sem = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
            $tutorId = strtoupper(trim((string) ($_POST['tutor_staff_id'] ?? '')));
            if ($tutorId === '') {
                $flashError = 'Select a faculty member to assign as Class Tutor.';
            } else {
                $classId = makeClassId($dept, $sem);
                storeUpdate('academics', static function (array $acad) use ($classId, $dept, $sem, $tutorId): array {
                    $acad['classes'][$classId] = [
                        'id' => $classId,
                        'department' => $dept,
                        'semester' => $sem,
                        'semester_label' => 'Semester ' . $sem,
                        'year_label' => formatSemesterAndYear($sem),
                        'tutor_staff_id' => $tutorId,
                        'academic_year' => '2026-2027',
                    ];
                    return $acad;
                });
                $syncedTch = null;
                storeUpdate('users', static function (array $users) use ($tutorId, $sem, &$syncedTch): array {
                    $users['teachers'] = $users['teachers'] ?? [];
                    foreach ($users['teachers'] as &$t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $tutorId) === 0) {
                            $t['assigned_class'] = 'Semester ' . $sem;
                            $curRole = normalizeFacultyRole((string) ($t['role'] ?? 'Teacher'));
                            if ($curRole === 'Teacher' || $curRole === 'Lab Assistant') {
                                $t['role'] = 'Class Tutor';
                            }
                            $syncedTch = $t;
                        }
                    }
                    return $users;
                });
                if ($syncedTch) {
                    dbRunSync(static function (PDO $pdo) use ($syncedTch, $dept, $sem, $tutorId): void {
                        dbSyncTeacher($pdo, $syncedTch);
                        dbSyncClassTutor($pdo, $dept, $sem, $tutorId);
                    });
                } else {
                    dbRunSync(static function (PDO $pdo) use ($dept, $sem, $tutorId): void {
                        dbSyncClassTutor($pdo, $dept, $sem, $tutorId);
                    });
                }
                recordSecurityEvent('ADMIN_TUTOR_ASSIGNED', $auth['identifier'], "Assigned {$tutorId} as Class Tutor for {$classId}.");
                $flashSuccess = "Assigned {$tutorId} as Class Tutor for {$classId}.";
            }
        } elseif ($action === 'admin_save_lab') {
            $tab = 'subjects';
            $editLabId = trim((string) ($_POST['edit_lab_id'] ?? ''));
            $dept = normalizeDeptCode((string) ($_POST['department'] ?? 'CT'));
            $sem = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
            $code = strtoupper(trim((string) ($_POST['lab_code'] ?? '')));
            $name = trim((string) ($_POST['lab_name'] ?? ''));
            $room = trim((string) ($_POST['room_no'] ?? ''));
            $cap = max(5, min(120, (int) ($_POST['capacity'] ?? 30)));
            $incharge = strtoupper(trim((string) ($_POST['incharge_staff_id'] ?? '')));
            $assistIds = array_values(array_unique(array_filter(
                array_map(static fn($x) => strtoupper(trim((string) $x)), explode(',', (string) ($_POST['assistant_staff_ids'] ?? ''))),
                static fn($x) => $x !== '' && $x !== $incharge
            )));
            if ($code === '' || strlen($name) < 2) {
                $flashError = 'Lab code and Lab name are required.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($editLabId, $dept, $sem, $code, $name, $room, $cap, $incharge, $assistIds): array {
                    $labs = $acad['labs'] ?? [];
                    $id = $editLabId !== '' ? $editLabId : ('lab-' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $dept . '-' . $code)));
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
                        'assistant_staff_ids' => $assistIds,
                        'batch_codes' => 'B1,B2,B3',
                        'active' => true,
                    ];
                    $acad['labs'] = $labs;
                    return $acad;
                });
                dbRunSync(static function (PDO $pdo) use ($dept, $sem, $code, $name, $room, $cap, $incharge): void {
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
                recordSecurityEvent('ADMIN_LAB_SAVED', $auth['identifier'], "Saved lab {$code} ({$name}) in {$dept} with incharge {$incharge}.");
                $flashSuccess = "Saved Lab {$code} — {$name} ({$dept}).";
            }
        } elseif ($action === 'admin_delete_lab') {
            $tab = 'subjects';
            $labId = trim((string) ($_POST['lab_id'] ?? ''));
            if ($labId !== '') {
                $removedLab = null;
                storeUpdate('academics', static function (array $acad) use ($labId, &$removedLab): array {
                    $acad['labs'] = array_values(array_filter($acad['labs'] ?? [], static function ($l) use ($labId, &$removedLab): bool {
                        if (($l['id'] ?? '') === $labId) {
                            $removedLab = $l;
                            return false;
                        }
                        return true;
                    }));
                    return $acad;
                });
                if ($removedLab) {
                    dbRunSync(static function (PDO $pdo) use ($removedLab): void {
                        dbDeleteLabByCode($pdo, (string) ($removedLab['department'] ?? 'CT'), (string) ($removedLab['code'] ?? ''));
                    });
                }
                $flashSuccess = 'Laboratory record removed.';
            }
        } elseif ($action === 'admin_assign_subject_teacher') {
            $tab = 'subjects';
            $targetStaffId = strtoupper(trim((string) ($_POST['target_staff_id'] ?? '')));
            $dept = normalizeDeptCode((string) ($_POST['department'] ?? 'CT'));
            $sem = max(1, min(6, (int) ($_POST['semester'] ?? 2)));
            $subCode = strtoupper(trim((string) ($_POST['subject_code'] ?? '')));
            $batch = strtoupper(trim((string) ($_POST['batch'] ?? 'ALL'))) ?: 'ALL';
            if ($targetStaffId === '' || $subCode === '') {
                $flashError = 'Select a faculty member and a subject/lab.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($targetStaffId, $dept, $sem, $subCode, $batch, $auth): array {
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
                        'assigned_by' => $auth['identifier'],
                        'created_at' => date('c'),
                    ];
                    $acad['teacher_assignments'] = $list;
                    return $acad;
                });
                $syncedTch = null;
                storeUpdate('users', static function (array $u) use ($targetStaffId, $subCode, &$syncedTch): array {
                    $u['teachers'] = $u['teachers'] ?? [];
                    foreach ($u['teachers'] as &$t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $targetStaffId) === 0) {
                            $subs = (array) ($t['subjects'] ?? []);
                            if (!in_array($subCode, $subs, true)) {
                                $subs[] = $subCode;
                                $t['subjects'] = $subs;
                            }
                            $syncedTch = $t;
                        }
                    }
                    return $u;
                });
                if ($syncedTch) {
                    dbRunSync(static function (PDO $pdo) use ($syncedTch, $targetStaffId, $dept, $sem, $subCode, $batch): void {
                        dbSyncTeacher($pdo, $syncedTch);
                        dbSyncTeacherSubjectAssignment($pdo, [
                            'staff_id' => $targetStaffId,
                            'department' => $dept,
                            'semester' => $sem,
                            'subject_code' => $subCode,
                            'batch' => $batch,
                        ]);
                    });
                } else {
                    dbRunSync(static function (PDO $pdo) use ($targetStaffId, $dept, $sem, $subCode, $batch): void {
                        dbSyncTeacherSubjectAssignment($pdo, [
                            'staff_id' => $targetStaffId,
                            'department' => $dept,
                            'semester' => $sem,
                            'subject_code' => $subCode,
                            'batch' => $batch,
                        ]);
                    });
                }
                recordSecurityEvent('ADMIN_SUB_ASSIGNED', $auth['identifier'], "Assigned {$subCode} ({$dept} S{$sem} {$batch}) to {$targetStaffId}.");
                $flashSuccess = "Assigned {$subCode} ({$dept} S{$sem} · {$batch}) to {$targetStaffId}.";
            }
        } elseif ($action === 'admin_remove_subject_assignment') {
            $tab = 'subjects';
            $asgId = trim((string) ($_POST['assignment_id'] ?? ''));
            $removedTarget = null;
            storeUpdate('academics', static function (array $acad) use ($asgId, &$removedTarget): array {
                $acad['teacher_assignments'] = array_values(array_filter(
                    $acad['teacher_assignments'] ?? [],
                    static function (array $a) use ($asgId, &$removedTarget): bool {
                        if (($a['id'] ?? '') === $asgId) {
                            $removedTarget = $a;
                            return false;
                        }
                        return true;
                    }
                ));
                return $acad;
            });
            if ($removedTarget) {
                dbRunSync(static function (PDO $pdo) use ($removedTarget): void {
                    dbDeleteTeacherSubjectAssignment($pdo, $removedTarget);
                });
            }
            $flashSuccess = $removedTarget ? 'Removed subject assignment.' : 'Assignment not found.';
        } elseif ($action === 'create_survey') {
            $tab = 'surveys';
            $title = trim((string) ($_POST['title'] ?? ''));
            $desc = trim((string) ($_POST['description'] ?? ''));
            if (strlen($title) < 4 || strlen($desc) < 8) {
                $flashError = 'Please provide a descriptive survey title and description.';
            } else {
                storeUpdate('surveys', static function (array $sData) use ($title, $desc): array {
                    $sData['surveys'][] = [
                        'id' => 'srv-' . bin2hex(random_bytes(3)),
                        'title' => $title,
                        'description' => $desc,
                        'active' => true,
                        'created_at' => date('c'),
                    ];
                    return $sData;
                });
                recordSecurityEvent('SURVEY_CREATED', $auth['identifier'], "Published survey: {$title}");
                $flashSuccess = 'New student survey published.';
            }
        } elseif ($action === 'toggle_survey') {
            $tab = 'surveys';
            $surveyId = trim((string) ($_POST['survey_id'] ?? ''));
            storeUpdate('surveys', static function (array $sData) use ($surveyId): array {
                foreach ($sData['surveys'] as &$srv) {
                    if ($srv['id'] === $surveyId) {
                        $srv['active'] = empty($srv['active']);
                    }
                }
                return $sData;
            });
            $flashSuccess = 'Survey status updated.';
        } elseif ($action === 'delete_survey') {
            $tab = 'surveys';
            $surveyId = trim((string) ($_POST['survey_id'] ?? ''));
            if ($surveyId === '') {
                $flashError = 'Invalid survey selected for deletion.';
            } else {
                storeUpdate('surveys', static function (array $sData) use ($surveyId): array {
                    $sData['surveys'] = array_values(array_filter(
                        $sData['surveys'] ?? [],
                        static fn(array $srv): bool => (string) ($srv['id'] ?? '') !== $surveyId
                    ));
                    $sData['responses'] = array_values(array_filter(
                        $sData['responses'] ?? [],
                        static fn(array $resp): bool => (string) ($resp['survey_id'] ?? '') !== $surveyId
                    ));
                    return $sData;
                });
                recordSecurityEvent('SURVEY_DELETED', $auth['identifier'], "Deleted survey {$surveyId}.");
                $flashSuccess = 'Survey deleted.';
            }
        } elseif ($action === 'change_admin_password') {
            $tab = 'security';
            $currentPw = (string) ($_POST['current_password'] ?? '');
            $newPw = (string) ($_POST['new_password'] ?? '');
            $confirmPw = (string) ($_POST['confirm_password'] ?? '');

            $usersData = storeRead('users', ['admins' => []]);
            $adminRow = null;
            foreach ($usersData['admins'] as $adm) {
                if ($adm['username'] === $auth['identifier']) {
                    $adminRow = $adm;
                    break;
                }
            }

            if (!$adminRow || !password_verify($currentPw, $adminRow['password_hash'])) {
                $flashError = 'Current admin password is incorrect.';
            } elseif (strlen($newPw) < 10) {
                $flashError = 'New admin password must be at least 10 characters.';
            } elseif ($newPw !== $confirmPw) {
                $flashError = 'New password and confirmation do not match.';
            } else {
                $updatedAdmin = null;
                storeUpdate('users', static function (array $users) use ($auth, $newPw, &$updatedAdmin): array {
                    foreach ($users['admins'] as &$adm) {
                        if ($adm['username'] === $auth['identifier']) {
                            $adm['password_hash'] = password_hash($newPw, PASSWORD_DEFAULT);
                            $adm['must_change_password'] = false;
                            $updatedAdmin = $adm;
                        }
                    }
                    return $users;
                });
                if ($updatedAdmin) {
                    dbRunSync(static function (PDO $pdo) use ($updatedAdmin): void {
                        dbSyncAdmin($pdo, $updatedAdmin);
                    });
                }
                session_regenerate_id(true);
                rotateCsrfToken();
                recordSecurityEvent('ADMIN_PASSWORD_CHANGED', $auth['identifier'], 'Admin password updated securely.');
                $flashSuccess = 'Admin password updated and session ID rotated.';
            }
        } elseif ($action === 'clear_lockouts') {
            $tab = 'security';
            storeWrite('rate_limits', ['buckets' => []]);
            recordSecurityEvent('LOCKOUTS_CLEARED', $auth['identifier'], 'Cleared all login rate-limit lockouts.');
            $flashSuccess = 'All temporary login lockouts have been cleared.';
        } elseif ($action === 'sync_database_now') {
            $tab = 'security';
            $syncRes = dbSyncAllFromStores();
            if (!empty($syncRes['ok'])) {
                $c = $syncRes['counts'] ?? [];
                $summary = sprintf(
                    'Synced MySQL database cleanly: %d students, %d teachers, %d subjects, %d labs, %d timetables, %d exams, %d attendance days, %d marks, %d lesson plans, %d study materials.',
                    (int) ($c['students'] ?? 0),
                    (int) ($c['teachers'] ?? 0),
                    (int) ($c['subjects'] ?? 0),
                    (int) ($c['labs'] ?? 0),
                    (int) ($c['timetables'] ?? 0),
                    (int) ($c['exams'] ?? 0),
                    (int) ($c['attendance'] ?? 0),
                    (int) ($c['marks'] ?? 0),
                    (int) ($c['lessons'] ?? 0),
                    (int) ($c['materials'] ?? 0)
                );
                recordSecurityEvent('DB_FULL_SYNC', $auth['identifier'], $summary);
                $flashSuccess = $summary;
            } else {
                $flashError = 'Could not connect to MySQL server. Ensure MySQL is running and configured in admin/includes/db.php.';
            }
        } else {
            $ttUsers = storeRead('users', ['students' => [], 'teachers' => []]);
            $ttAcad = storeRead('academics', []);
            $handled = handleAdminTimetableExamPost((string) $action, (string) $auth['identifier'], $ttUsers, $ttAcad);
            if ($handled !== null) {
                $tab = $handled['tab'];
                $flashSuccess = $handled['success'];
                $flashError = $handled['error'];
                if (!empty($handled['exam_uid'])) {
                    $_GET['exam'] = $handled['exam_uid'];
                }
                if (!empty($handled['ver_id'])) {
                    $_GET['ver'] = $handled['ver_id'];
                }
            }
        }
    }
}

$users = storeRead('users', ['admins' => [], 'students' => [], 'teachers' => []]);
$academics = storeRead('academics', []);
$surveyData = storeRead('surveys', ['surveys' => [], 'responses' => []]);
$auditData = storeRead('audit_log', ['events' => []]);
$rateLimits = storeRead('rate_limits', ['buckets' => []]);
$students = $users['students'] ?? [];
$teachers = $users['teachers'] ?? [];

$depts = getMptcFiveDepartments();
$csrf = getCsrfToken();

$currentAdmin = null;
foreach ($users['admins'] ?? [] as $adm) {
    if ($adm['username'] === $auth['identifier']) {
        $currentAdmin = $adm;
        break;
    }
}
// Force the Security tab until the publicly-known starter password is changed.
if (!empty($currentAdmin['must_change_password'])
    && $tab !== 'security'
    && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    header('Location: dashboard.php?tab=security');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css?v=<?= @filemtime(__DIR__ . '/../assets/portal.css') ?: '2' ?>">
    <style nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
        .avatar-thumb {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid #96a89f;
            background: #eef3f0;
        }
        .avatar-placeholder {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #e6eee9;
            color: #2f483b;
            font-weight: 700;
            font-size: 12px;
            border: 1px solid #96a89f;
        }
    </style>
</head>

<body>
    <header class="portal-topbar portal-topbar--compact">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="Model Polytechnic College, Vadakara Logo" width="38" height="38">
            <div>
                <strong>MPTC Admin Control Panel</strong>
                <small>Model Polytechnic College, Vadakara</small>
            </div>
        </a>
        <div class="portal-userbar">
            <span class="user-chip"><?= htmlspecialchars((string) $auth['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $auth['identifier'], ENT_QUOTES, 'UTF-8') ?>)</span>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <div class="train-nav-shell no-print" id="train-nav-shell">
        <div class="train-nav-inner">
            <button type="button" class="train-rail-btn train-rail-btn--prev" id="train-rail-prev" aria-label="Scroll modules left">&lsaquo;</button>
            <nav class="train-nav" id="admin-train-nav" aria-label="Admin dashboard modules">
                <a class="train-car" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>><span class="train-car-icon" aria-hidden="true">📊</span><span class="train-car-label">Dashboard</span></a>
                <a class="train-car" href="?tab=subjects" <?= $tab === 'subjects' ? 'aria-current="page"' : '' ?>><span class="train-car-icon" aria-hidden="true">📚</span><span class="train-car-label">Subjects &amp; Labs</span></a>
                <a class="train-car" href="?tab=timetables" <?= $tab === 'timetables' ? 'aria-current="page"' : '' ?>><span class="train-car-icon" aria-hidden="true">🕒</span><span class="train-car-label">Master Timetable</span></a>
                <a class="train-car" href="?tab=exams" <?= $tab === 'exams' ? 'aria-current="page"' : '' ?>><span class="train-car-icon" aria-hidden="true">🪑</span><span class="train-car-label">Exams &amp; Seating</span></a>
                <a class="train-car" href="?tab=students" <?= $tab === 'students' ? 'aria-current="page"' : '' ?>><span class="train-car-icon" aria-hidden="true">🎓</span><span class="train-car-label">Students</span></a>
                <a class="train-car" href="?tab=teachers" <?= $tab === 'teachers' ? 'aria-current="page"' : '' ?>><span class="train-car-icon" aria-hidden="true">👩‍🏫</span><span class="train-car-label">Teachers</span></a>
                <a class="train-car" href="?tab=surveys" <?= $tab === 'surveys' ? 'aria-current="page"' : '' ?>><span class="train-car-icon" aria-hidden="true">📋</span><span class="train-car-label">Surveys</span></a>
                <a class="train-car" href="?tab=security" <?= $tab === 'security' ? 'aria-current="page"' : '' ?>><span class="train-car-icon" aria-hidden="true">🛡</span><span class="train-car-label">Security &amp; Audit</span></a>
            </nav>
            <button type="button" class="train-rail-btn train-rail-btn--next" id="train-rail-next" aria-label="Scroll modules right">&rsaquo;</button>
        </div>
    </div>

    <div class="portal-layout portal-layout--topnav">
        <main class="portal-main">
        <?php if (!empty($currentAdmin['must_change_password'])): ?>
            <div class="alert alert-warning" role="status">
                <strong>Security Reminder:</strong> You are still using the default starter password. Please update it in the
                <a href="?tab=security" style="color:inherit; font-weight:700;">Security &amp; Audit</a> tab.
            </div>
        <?php endif; ?>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success" role="status"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error" role="alert"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($tab === 'overview'): ?>
            <h1 class="section-heading">Administration Overview</h1>
            <p class="section-sub">Institution management across diploma departments, faculty roles, student records, academic timetables, exam seating, and surveys.</p>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Registered Students</div>
                    <div class="kpi-val"><?= count($students) ?></div>
                    <div class="kpi-note"><a href="?tab=students" style="color:var(--accent-dark); font-weight:600;">Manage Students →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Diploma Departments</div>
                    <div class="kpi-val"><?= count($depts) ?></div>
                    <div class="kpi-note"><a href="?tab=subjects" style="color:var(--accent-dark); font-weight:600;">Subjects &amp; Labs →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Faculty / Teachers</div>
                    <div class="kpi-val"><?= count($teachers) ?></div>
                    <div class="kpi-note"><a href="?tab=teachers" style="color:var(--accent-dark); font-weight:600;">Manage Teachers →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Survey Responses</div>
                    <div class="kpi-val"><?= count($surveyData['responses'] ?? []) ?></div>
                    <div class="kpi-note"><a href="?tab=surveys" style="color:var(--accent-dark); font-weight:600;">Open Surveys →</a></div>
                </div>
            </div>

            <div class="panel filterable-table-panel">
                <h2 class="panel-title">Registered Students &amp; Branch Overview</h2>
                <p class="panel-sub">Search, filter by department, or click any column header to sort.</p>

                <div class="filter-toolbar">
                    <input type="search" class="stu-search-input table-search-input" placeholder="Search reg no or name..." aria-label="Search students">
                    <select class="stu-dept-select table-dept-select" aria-label="Filter by department">
                        <option value="">All Departments (<?= count($depts) ?>)</option>
                        <?php foreach ($depts as $code => $label): ?>
                            <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="table-wrapper" tabindex="0" role="region" aria-label="Registered students overview">
                    <table class="portal-table sortable-student-table">
                        <thead>
                            <tr>
                                <th scope="col" data-sort="0">Reg. No ↕</th>
                                <th scope="col" data-sort="1">Name ↕</th>
                                <th scope="col" data-sort="2">Department ↕</th>
                                <th scope="col" data-sort="3">Batch ↕</th>
                                <th scope="col" data-sort="4">Status ↕</th>
                                <th scope="col" class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $stu): ?>
                                <tr data-dept="<?= htmlspecialchars((string) $stu['department'], ENT_QUOTES, 'UTF-8') ?>">
                                    <td style="white-space:nowrap;"><strong><?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) $stu['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td style="white-space:nowrap;"><?= htmlspecialchars((string) $stu['department'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string) ($stu['semester'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td style="white-space:nowrap;"><?= htmlspecialchars((string) ($stu['batch'] ?? 'B1'), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <span class="badge <?= !empty($stu['active']) ? 'badge-p' : 'badge-a' ?>">
                                            <?= !empty($stu['active']) ? 'Active' : 'Disabled' ?>
                                        </span>
                                    </td>
                                    <td class="col-actions">
                                        <div class="action-group">
                                            <a class="btn btn-secondary btn-sm" href="?tab=students&amp;edit_stu=<?= urlencode((string) $stu['reg_no']) ?>">Edit Student</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'subjects'):
            $defaultDept = array_key_first($depts) ?? 'CT';
            $filterDept = $_GET['sub_dept'] ?? $defaultDept;
            if (!array_key_exists($filterDept, $depts)) {
                $filterDept = $defaultDept;
            }
            $deptSubjects = $academics['subjects'][$filterDept] ?? [];
            $semBuckets = [1 => [], 2 => [], 3 => [], 4 => [], 5 => [], 6 => []];
            foreach ($deptSubjects as $subItem) {
                $sNum = (int) ($subItem['semester'] ?? 1);
                if ($sNum < 1 || $sNum > 6) {
                    $sNum = 1;
                }
                $semBuckets[$sNum][] = $subItem;
            }
            $editSubCode = strtoupper(trim((string) ($_GET['edit_sub'] ?? '')));
            $editSubSem = (int) ($_GET['edit_sem'] ?? 0);
            $editingSubject = null;
            if ($editSubCode !== '') {
                foreach ($deptSubjects as $subItem) {
                    if (strcasecmp((string) ($subItem['code'] ?? ''), $editSubCode) === 0 && ($editSubSem <= 0 || (int) ($subItem['semester'] ?? 0) === $editSubSem)) {
                        $editingSubject = $subItem;
                        break;
                    }
                }
            }
        ?>
            <h1 class="section-heading">Semester-Wise Subjects &amp; Labs (All Departments)</h1>
            <p class="section-sub">Semesters 1–6 subjects and labs — add, edit, or delete entries anytime.</p>

            <div class="grid-2 grid-2--directory">
                <div class="panel">
                    <?php if ($editingSubject): ?>
                        <h2 class="panel-title">Edit Subject / Lab (<?= htmlspecialchars((string) $editingSubject['code'], ENT_QUOTES, 'UTF-8') ?>)</h2>
                        <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="edit_subject">
                            <input type="hidden" name="department" value="<?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="orig_code" value="<?= htmlspecialchars((string) $editingSubject['code'], ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="orig_semester" value="<?= (int) ($editingSubject['semester'] ?? 1) ?>">
                            <div class="field">
                                <label for="esub-sem">Semester (1–6)</label>
                                <select id="esub-sem" name="semester">
                                    <?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?>
                                        <option value="<?= $s ?>" <?= (int) ($editingSubject['semester'] ?? 2) === $s ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="esub-type">Type</label>
                                <select id="esub-type" name="type">
                                    <?php foreach (['Theory', 'Lab', 'Practical', 'Project', 'Seminar'] as $tp): ?>
                                        <option value="<?= $tp ?>" <?= ($editingSubject['type'] ?? 'Theory') === $tp ? 'selected' : '' ?>><?= $tp ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="esub-code">Subject / Lab Code</label>
                                <input type="text" id="esub-code" name="code" value="<?= htmlspecialchars((string) ($editingSubject['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="field">
                                <label for="esub-name">Subject / Lab Name</label>
                                <input type="text" id="esub-name" name="name" value="<?= htmlspecialchars((string) ($editingSubject['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="field">
                                <label for="esub-credits">Credits</label>
                                <input type="number" id="esub-credits" name="credits" step="0.5" min="0.5" max="10" value="<?= htmlspecialchars((string) ($editingSubject['credits'] ?? '3.0'), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div style="display:flex; gap:8px;">
                                <button type="submit" class="btn btn-primary">Update Subject</button>
                                <a class="btn btn-secondary" href="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>">Cancel</a>
                            </div>
                        </form>
                    <?php else: ?>
                    <h2 class="panel-title">Add Subject or Lab to Semester</h2>
                    <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="add_subject">

                        <div class="field">
                            <label for="sub-dept">Department</label>
                            <select id="sub-dept" name="department">
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $filterDept === $code ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label for="sub-sem">Semester (Even Semesters Ongoing)</label>
                            <select id="sub-sem" name="semester">
                                <?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?>
                                    <option value="<?= $s ?>" <?= $s === 2 ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label for="sub-type">Type</label>
                            <select id="sub-type" name="type">
                                <option value="Theory">Theory</option>
                                <option value="Lab">Lab</option>
                                <option value="Practical">Practical</option>
                                <option value="Project">Project</option>
                                <option value="Seminar">Seminar</option>
                            </select>
                        </div>

                        <div class="field">
                            <label for="sub-code">Subject / Lab Code</label>
                            <input type="text" id="sub-code" name="code" placeholder="e.g. 4131 or 4137" required>
                        </div>

                        <div class="field">
                            <label for="sub-name">Subject / Lab Name</label>
                            <input type="text" id="sub-name" name="name" placeholder="e.g. Object Oriented Programming Lab" required>
                        </div>

                        <div class="field">
                            <label for="sub-credits">Credits</label>
                            <input type="number" id="sub-credits" name="credits" step="0.5" min="0.5" max="10" value="3.0" required>
                        </div>

                        <button type="submit" class="btn btn-primary">Add Subject / Lab</button>
                    </form>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Semesters 1–6 Curriculum</h2>
                    <form method="GET" action="" class="form-grid-inline" style="margin-bottom:16px;">
                        <input type="hidden" name="tab" value="subjects">
                        <div class="field" style="margin:0;">
                            <label for="view-sub-dept">Department</label>
                            <select id="view-sub-dept" name="sub_dept">
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $filterDept === $code ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <button type="submit" class="btn btn-secondary">Load Department</button>
                        </div>
                    </form>

                    <?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?>
                        <details <?= isOngoingSemester($s) ? 'open' : '' ?> style="margin-bottom:12px; border:1px solid var(--line); border-radius:10px; padding:10px 14px;">
                            <summary style="cursor:pointer; font-weight:600;">
                                <?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?> (<?= count($semBuckets[$s]) ?>)
                            </summary>
                            <?php if (empty($semBuckets[$s])): ?>
                                <p style="color:var(--muted); margin:8px 0 0; font-size:13.5px;">No subjects or labs recorded for Semester <?= $s ?>.</p>
                            <?php else: ?>
                                <div class="table-wrapper" style="margin-top:10px;">
                                    <table class="portal-table">
                                        <thead>
                                            <tr>
                                                <th scope="col">Code</th>
                                                <th scope="col">Subject / Lab</th>
                                                <th scope="col">Type</th>
                                                <th scope="col">Credits</th>
                                                <th scope="col" class="col-actions">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($semBuckets[$s] as $row): ?>
                                                <tr>
                                                    <td style="white-space:nowrap;"><strong><?= htmlspecialchars((string) ($row['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                                    <td><?= htmlspecialchars((string) ($row['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td><span class="badge badge-info"><?= htmlspecialchars((string) ($row['type'] ?? 'Theory'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                                    <td style="white-space:nowrap;"><?= htmlspecialchars((string) ($row['credits'] ?? '3.0'), ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td class="col-actions">
                                                        <div class="action-group">
                                                            <a class="btn btn-secondary btn-sm" href="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>&amp;edit_sub=<?= urlencode((string) ($row['code'] ?? '')) ?>&amp;edit_sem=<?= $s ?>">Edit</a>
                                                            <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>" data-confirm="Delete this subject/lab?">
                                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                                <input type="hidden" name="action" value="delete_subject">
                                                                <input type="hidden" name="department" value="<?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?>">
                                                                <input type="hidden" name="semester" value="<?= $s ?>">
                                                                <input type="hidden" name="code" value="<?= htmlspecialchars((string) ($row['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </details>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php
            $adminDeptTeachers = array_values(array_filter(
                $teachers,
                static fn($t) => normalizeDeptCode((string) ($t['department'] ?? '')) === $filterDept || ($t['department'] ?? '') === 'WORKSHOP'
            ));
            $adminDeptLabs = getDepartmentLabs($filterDept, $academics);
            $adminDeptAssignments = array_values(array_filter(
                $academics['teacher_assignments'] ?? [],
                static fn($a) => normalizeDeptCode((string) ($a['department'] ?? '')) === $filterDept
            ));
            $editAdminLabId = trim((string) ($_GET['edit_lab'] ?? ''));
            $editingAdminLab = null;
            if ($editAdminLabId !== '') {
                foreach ($adminDeptLabs as $alr) {
                    if (($alr['id'] ?? '') === $editAdminLabId) {
                        $editingAdminLab = $alr;
                        break;
                    }
                }
            }
            $allTeacherNames = [];
            foreach ($teachers as $tr) {
                $allTeacherNames[strtoupper((string) ($tr['staff_id'] ?? ''))] = (string) ($tr['full_name'] ?? $tr['name'] ?? '');
            }
            ?>
            <div class="grid-2 grid-2--directory" style="margin-top:20px;">
                <div class="panel">
                    <h2 class="panel-title">Assign Class Teachers (Class Tutors · <?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?>)</h2>
                    <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>" class="form-grid-inline" style="margin-bottom:14px;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="admin_assign_class_tutor">
                        <input type="hidden" name="department" value="<?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="field" style="margin:0;">
                            <label for="act-sem">Semester</label>
                            <select id="act-sem" name="semester">
                                <?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?>
                                    <option value="<?= $s ?>" <?= $s === 2 ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field" style="margin:0;">
                            <label for="act-tch">Faculty Member</label>
                            <select id="act-tch" name="tutor_staff_id" required>
                                <?php foreach ($adminDeptTeachers as $dt): ?>
                                    <option value="<?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars(($dt['full_name'] ?? $dt['name'] ?? '') . ' (' . ($dt['staff_id'] ?? '') . ' · ' . normalizeFacultyRole((string) ($dt['role'] ?? 'Teacher')) . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="display:flex; align-items:flex-end;">
                            <button type="submit" class="btn btn-primary btn-sm">Assign Class Tutor</button>
                        </div>
                    </form>
                    <div class="table-wrapper">
                        <table class="portal-table">
                            <thead><tr><th>Class</th><th>Current Class Tutor</th></tr></thead>
                            <tbody>
                                <?php foreach ([2, 4, 6, 1, 3, 5] as $s):
                                    $ctId = getClassTutorStaffId($filterDept, $s, $academics, $teachers);
                                    $ctName = $ctId !== '' ? ($allTeacherNames[strtoupper($ctId)] ?? $ctId) : '';
                                ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($filterDept . '-S' . $s, ENT_QUOTES, 'UTF-8') ?></strong> <?= isOngoingSemester($s) ? '<span class="badge badge-p">Ongoing</span>' : '' ?></td>
                                        <td><?= $ctId !== '' ? htmlspecialchars("{$ctName} ({$ctId})", ENT_QUOTES, 'UTF-8') : '<span style="color:var(--muted);">Unassigned</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Assign Subjects / Labs to Faculty (<?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?>)</h2>
                    <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="admin_assign_subject_teacher">
                        <input type="hidden" name="department" value="<?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="ast-adm-tch">Faculty / Lab Assistant</label>
                                <select id="ast-adm-tch" name="target_staff_id" required>
                                    <?php foreach ($adminDeptTeachers as $dt): ?>
                                        <option value="<?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                            <?= htmlspecialchars(($dt['full_name'] ?? $dt['name'] ?? '') . ' (' . ($dt['staff_id'] ?? '') . ' · ' . normalizeFacultyRole((string) ($dt['role'] ?? 'Teacher')) . ')', ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="ast-adm-sem">Semester</label>
                                <select id="ast-adm-sem" name="semester">
                                    <?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?>
                                        <option value="<?= $s ?>" <?= $s === 2 ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="ast-adm-bat">Batch</label>
                                <select id="ast-adm-bat" name="batch">
                                    <option value="ALL">Entire Class (ALL)</option>
                                    <option value="B1">Batch B1</option>
                                    <option value="B2">Batch B2</option>
                                    <option value="B3">Batch B3</option>
                                </select>
                            </div>
                        </div>
                        <div class="field">
                            <label for="ast-adm-sub">Subject / Lab</label>
                            <select id="ast-adm-sub" name="subject_code" required>
                                <?php foreach ($deptSubjects as $dsRow): ?>
                                    <option value="<?= htmlspecialchars((string) ($dsRow['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        S<?= (int) ($dsRow['semester'] ?? 2) ?> · <?= htmlspecialchars((string) ($dsRow['code'] ?? '') . ' — ' . ($dsRow['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">Assign Subject / Lab</button>
                    </form>

                    <div class="table-wrapper" style="margin-top:14px; max-height:220px; overflow:auto;">
                        <table class="portal-table">
                            <thead><tr><th>Faculty</th><th>Class</th><th>Subject</th><th>Batch</th><th class="col-actions">Remove</th></tr></thead>
                            <tbody>
                                <?php if (empty($adminDeptAssignments)): ?>
                                    <tr><td colspan="5" style="color:var(--muted);">No subject assignments in <?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?> yet.</td></tr>
                                <?php else: foreach ($adminDeptAssignments as $asgRow): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) ($asgRow['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) ($asgRow['class_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($asgRow['subject_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="badge badge-info"><?= htmlspecialchars((string) ($asgRow['batch'] ?? 'ALL'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td class="col-actions">
                                            <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="admin_remove_subject_assignment">
                                                <input type="hidden" name="assignment_id" value="<?= htmlspecialchars((string) ($asgRow['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="panel" style="margin-top:20px;">
                <h2 class="panel-title"><?= $editingAdminLab ? ('Edit Lab &amp; Assistants (' . htmlspecialchars((string) ($editingAdminLab['code'] ?? ''), ENT_QUOTES, 'UTF-8') . ')') : ('Laboratories &amp; Lab Assistants Assignment (' . htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') . ')') ?></h2>
                <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>" style="margin-bottom:16px;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="admin_save_lab">
                    <input type="hidden" name="department" value="<?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?>">
                    <?php if ($editingAdminLab): ?>
                        <input type="hidden" name="edit_lab_id" value="<?= htmlspecialchars((string) ($editingAdminLab['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <div class="form-grid-inline">
                        <div class="field">
                            <label for="alb-sem">Semester</label>
                            <select id="alb-sem" name="semester">
                                <?php $alSem = (int) ($editingAdminLab['semester'] ?? 2); ?>
                                <?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?>
                                    <option value="<?= $s ?>" <?= $alSem === $s ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="alb-code">Lab Code</label>
                            <input type="text" id="alb-code" name="lab_code" value="<?= htmlspecialchars((string) ($editingAdminLab['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. CT-LAB1" required>
                        </div>
                        <div class="field">
                            <label for="alb-name">Lab Name</label>
                            <input type="text" id="alb-name" name="lab_name" value="<?= htmlspecialchars((string) ($editingAdminLab['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. Web & OOP Lab" required>
                        </div>
                        <div class="field">
                            <label for="alb-room">Room</label>
                            <input type="text" id="alb-room" name="room_no" value="<?= htmlspecialchars((string) ($editingAdminLab['room_no'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Block 105">
                        </div>
                        <div class="field">
                            <label for="alb-cap">Cap</label>
                            <input type="number" id="alb-cap" name="capacity" value="<?= (int) ($editingAdminLab['capacity'] ?? 30) ?>" min="5" max="120">
                        </div>
                    </div>
                    <div class="form-grid-inline">
                        <div class="field">
                            <label for="alb-incharge">Primary Lab In-Charge / Lab Assistant</label>
                            <select id="alb-incharge" name="incharge_staff_id">
                                <option value="">-- Select Faculty / Lab Assistant --</option>
                                <?php foreach ($adminDeptTeachers as $dt): ?>
                                    <option value="<?= htmlspecialchars((string) ($dt['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string) ($editingAdminLab['incharge_staff_id'] ?? ''), (string) ($dt['staff_id'] ?? '')) === 0 ? 'selected' : '' ?>>
                                        <?= htmlspecialchars(($dt['full_name'] ?? $dt['name'] ?? '') . ' (' . ($dt['staff_id'] ?? '') . ' · ' . normalizeFacultyRole((string) ($dt['role'] ?? 'Teacher')) . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="alb-assist">Additional Lab Assistants (comma Staff IDs)</label>
                            <input type="text" id="alb-assist" name="assistant_staff_ids" value="<?= htmlspecialchars(implode(', ', (array) ($editingAdminLab['assistant_staff_ids'] ?? [])), ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. CT06, CT07">
                        </div>
                        <div style="display:flex; gap:8px; align-items:flex-end;">
                            <button type="submit" class="btn btn-primary btn-sm"><?= $editingAdminLab ? 'Update Lab' : 'Save Lab' ?></button>
                            <?php if ($editingAdminLab): ?><a class="btn btn-secondary btn-sm" href="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>">Cancel</a><?php endif; ?>
                        </div>
                    </div>
                </form>
                <div class="table-wrapper">
                    <table class="portal-table">
                        <thead><tr><th>Code</th><th>Lab Name</th><th>Sem</th><th>Lab In-Charge &amp; Assistants</th><th>Room</th><th class="col-actions">Actions</th></tr></thead>
                        <tbody>
                            <?php if (empty($adminDeptLabs)): ?>
                                <tr><td colspan="6" style="color:var(--muted);">No labs configured for <?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?>.</td></tr>
                            <?php else: foreach ($adminDeptLabs as $alRow):
                                $lIn = strtoupper((string) ($alRow['incharge_staff_id'] ?? ''));
                                $lAss = array_filter((array) ($alRow['assistant_staff_ids'] ?? []));
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) ($alRow['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) ($alRow['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>S<?= (int) ($alRow['semester'] ?? 2) ?></td>
                                    <td><?= $lIn !== '' ? htmlspecialchars($lIn, ENT_QUOTES, 'UTF-8') : '<span style="color:var(--muted);">Unassigned</span>' ?><?= !empty($lAss) ? (' · Asst: ' . htmlspecialchars(implode(', ', $lAss), ENT_QUOTES, 'UTF-8')) : '' ?></td>
                                    <td><?= htmlspecialchars((string) ($alRow['room_no'] ?? '-'), ENT_QUOTES, 'UTF-8') ?> (<?= (int) ($alRow['capacity'] ?? 30) ?>)</td>
                                    <td class="col-actions">
                                        <div class="action-group">
                                            <a class="btn btn-secondary btn-sm" href="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>&amp;edit_lab=<?= urlencode((string) ($alRow['id'] ?? '')) ?>">Edit</a>
                                            <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>" data-confirm="Delete this lab?">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="admin_delete_lab">
                                                <input type="hidden" name="lab_id" value="<?= htmlspecialchars((string) ($alRow['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'students'):
            $editStuReg = strtoupper(trim((string) ($_GET['edit_stu'] ?? '')));
            $editingStudent = null;
            if ($editStuReg !== '') {
                foreach ($students as $sRow) {
                    if (strcasecmp((string) ($sRow['reg_no'] ?? ''), $editStuReg) === 0) {
                        $editingStudent = $sRow;
                        break;
                    }
                }
            }
        ?>
            <h1 class="section-heading">Student Registration &amp; Accounts</h1>
            <p class="section-sub">Add, edit, enable/disable, reset passwords, or delete student accounts across all departments.</p>

            <div class="grid-2 grid-2--directory">
                <div class="panel">
                    <?php if ($editingStudent): ?>
                        <h2 class="panel-title">Edit Student (<?= htmlspecialchars((string) $editingStudent['reg_no'], ENT_QUOTES, 'UTF-8') ?>)</h2>
                        <form method="POST" action="?tab=students">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="edit_student">
                            <input type="hidden" name="orig_reg_no" value="<?= htmlspecialchars((string) $editingStudent['reg_no'], ENT_QUOTES, 'UTF-8') ?>">
                            <div class="field">
                                <label for="estu-name">Full Name</label>
                                <input type="text" id="estu-name" name="name" value="<?= htmlspecialchars((string) ($editingStudent['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="field">
                                <label for="estu-dept">Department</label>
                                <select id="estu-dept" name="department">
                                    <?php foreach ($depts as $code => $label): ?>
                                        <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= ($editingStudent['department'] ?? '') === $code ? 'selected' : '' ?>><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="estu-sem">Semester</label>
                                <select id="estu-sem" name="semester">
                                    <?php foreach ([2, 4, 6, 1, 3, 5] as $s): $semOpt = "Semester {$s}"; ?>
                                        <option value="<?= $semOpt ?>" <?= ($editingStudent['semester'] ?? '') === $semOpt ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="estu-batch">Internal Batch</label>
                                <select id="estu-batch" name="batch">
                                    <?php foreach (['B1', 'B2', 'B3'] as $bOpt): ?>
                                        <option value="<?= $bOpt ?>" <?= strtoupper((string) ($editingStudent['batch'] ?? 'B1')) === $bOpt ? 'selected' : '' ?>>Batch <?= $bOpt ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="estu-roll">Roll No.</label>
                                <input type="number" id="estu-roll" name="roll_no" min="1" value="<?= (int) ($editingStudent['roll_no'] ?? 0) ?>">
                            </div>
                            <div class="field">
                                <label for="estu-email">Email</label>
                                <input type="email" id="estu-email" name="email" value="<?= htmlspecialchars((string) ($editingStudent['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="estu-active">Status</label>
                                <select id="estu-active" name="active">
                                    <option value="1" <?= !empty($editingStudent['active']) ? 'selected' : '' ?>>Active</option>
                                    <option value="0" <?= empty($editingStudent['active']) ? 'selected' : '' ?>>Disabled</option>
                                </select>
                            </div>
                            <div style="display:flex; gap:8px;">
                                <button type="submit" class="btn btn-primary">Update Student</button>
                                <a class="btn btn-secondary" href="?tab=students">Cancel</a>
                            </div>
                        </form>
                    <?php else: ?>
                    <h2 class="panel-title">Register New Student</h2>
                    <form method="POST" action="?tab=students" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="add_student">

                        <div class="field">
                            <label for="stu-reg">Register Number</label>
                            <input type="text" id="stu-reg" name="reg_no" placeholder="e.g. 24CT015" required>
                        </div>
                        <div class="field">
                            <label for="stu-name">Full Name</label>
                            <input type="text" id="stu-name" name="name" required>
                        </div>
                        <div class="field">
                            <label for="stu-dept">Department</label>
                            <select id="stu-dept" name="department">
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="stu-sem">Semester (Ongoing Even Semesters Default)</label>
                            <select id="stu-sem" name="semester">
                                <?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?>
                                    <option value="Semester <?= $s ?>" <?= $s === 2 ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="stu-batch">Internal Batch</label>
                            <select id="stu-batch" name="batch">
                                <option value="B1">Batch B1</option>
                                <option value="B2">Batch B2</option>
                                <option value="B3">Batch B3</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="stu-photo">Student Registration Photo (JPG, PNG, WEBP — max 2 MB)</label>
                            <input type="file" id="stu-photo" name="student_photo" accept="image/jpeg,image/png,image/webp">
                        </div>
                        <div class="field">
                            <label for="stu-pw">Initial Password (min 8 chars)</label>
                            <input type="password" id="stu-pw" name="password" minlength="8" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Register Student</button>
                    </form>
                    <?php endif; ?>

                    <hr style="border:0; border-top:1px solid var(--line); margin:22px 0;">
                    <?php
                    $admStuCaps = getActorPasswordResetCapabilities('admin', null, $academics);
                    renderPasswordResetAutofillPanel([
                        'id_prefix' => 'adm-rst-stu',
                        'heading' => 'Reset Student Password',
                        'form_action_url' => '?tab=students',
                        'action_name' => 'reset_student_password',
                        'target_type' => 'student',
                        'field_name' => 'reg_no',
                        'csrf' => $csrf,
                        'submit_label' => 'Reset Student Password',
                        'actor_priority' => (int) $admStuCaps['actor_priority'],
                        'scope_summary' => $admStuCaps['summary'],
                        'departments' => $depts,
                        'allow_all_depts' => true,
                        'candidates' => getResettableStudentsForActor('admin', null, $students, $academics),
                        'embedded' => true,
                    ]);
                    ?>

                    <hr style="border:0; border-top:1px solid var(--line); margin:22px 0;">
                    <h2 class="panel-title">Promote Semester Cohort (Odd → Even Ongoing)</h2>
                    <form method="POST" action="?tab=students">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="promote_cohort">
                        <div class="field">
                            <label for="adm-pr-dept">Department Scope</label>
                            <select id="adm-pr-dept" name="department">
                                <option value="ALL">All Departments (BM, CT, CG, EL, EE)</option>
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-grid-inline">
                            <div class="field">
                                <label for="adm-pr-from">From</label>
                                <select id="adm-pr-from" name="from_sem">
                                    <?php for ($s = 1; $s <= 6; $s++): ?><option value="<?= $s ?>" <?= $s === 5 ? 'selected' : '' ?>>Semester <?= $s ?></option><?php endfor; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="adm-pr-to">Promote To</label>
                                <select id="adm-pr-to" name="to_sem">
                                    <?php foreach ([2, 4, 6, 1, 3, 5] as $s): ?><option value="<?= $s ?>" <?= $s === 6 ? 'selected' : '' ?>><?= htmlspecialchars(formatSemesterOptionLabel($s, true), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm" data-confirm="Promote selected student cohort to target semester?">Promote Cohort</button>
                    </form>
                </div>

                <div class="panel filterable-table-panel">
                    <h2 class="panel-title">Registered Students Directory</h2>
                    <div class="filter-toolbar">
                        <input type="search" class="stu-search-input table-search-input" placeholder="Search reg no or name..." aria-label="Search student directory">
                        <select class="stu-dept-select table-dept-select" aria-label="Filter student directory by department">
                            <option value="">All Departments (<?= count($depts) ?>)</option>
                            <?php foreach ($depts as $code => $label): ?>
                                <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Student accounts table">
                        <table class="portal-table sortable-student-table">
                            <thead>
                                <tr>
                                    <th scope="col">Photo</th>
                                    <th scope="col" data-sort="1">Reg. No ↕</th>
                                    <th scope="col" data-sort="2">Name ↕</th>
                                    <th scope="col" data-sort="3">Dept ↕</th>
                                    <th scope="col" data-sort="4">Status ↕</th>
                                    <th scope="col" class="col-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $stu):
                                    $pPath = trim((string) ($stu['photo_path'] ?? ''));
                                ?>
                                    <tr data-dept="<?= htmlspecialchars((string) $stu['department'], ENT_QUOTES, 'UTF-8') ?>">
                                        <td>
                                            <?php if ($pPath !== ''): ?>
                                                <img class="avatar-thumb" src="<?= htmlspecialchars($pPath, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string) $stu['name'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?php else: ?>
                                                <span class="avatar-placeholder"><?= htmlspecialchars(strtoupper(substr((string) ($stu['name'] ?? 'S'), 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="white-space:nowrap;"><strong><?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) $stu['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td style="white-space:nowrap;"><?= htmlspecialchars((string) $stu['department'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <span class="badge <?= !empty($stu['active']) ? 'badge-p' : 'badge-a' ?>">
                                                <?= !empty($stu['active']) ? 'Active' : 'Disabled' ?>
                                            </span>
                                        </td>
                                        <td class="col-actions">
                                            <div class="action-group">
                                                <a class="btn btn-secondary btn-sm" href="?tab=students&amp;edit_stu=<?= urlencode((string) $stu['reg_no']) ?>">Edit</a>
                                                <form method="POST" action="?tab=students">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="toggle_student">
                                                    <input type="hidden" name="reg_no" value="<?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-secondary btn-sm">
                                                        <?= !empty($stu['active']) ? 'Disable' : 'Enable' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" action="?tab=students" data-confirm="Delete student <?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>?">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="delete_student">
                                                    <input type="hidden" name="reg_no" value="<?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'teachers'):
            $editTchId = strtoupper(trim((string) ($_GET['edit_tch'] ?? '')));
            $editingTeacher = null;
            if ($editTchId !== '') {
                foreach ($teachers as $tRow) {
                    if (strcasecmp((string) ($tRow['staff_id'] ?? ''), $editTchId) === 0) {
                        $editingTeacher = $tRow;
                        break;
                    }
                }
            }
        ?>
            <h1 class="section-heading">Faculty Management &amp; Role Access</h1>
            <p class="section-sub">Add, edit, disable, reset passwords, or delete HOD, Sub HOD, Class Tutor, Lecturer, Demonstrator, and Tradesman accounts.</p>

            <div class="grid-2 grid-2--directory">
                <div class="panel">
                    <?php if ($editingTeacher): ?>
                        <h2 class="panel-title">Edit Faculty (<?= htmlspecialchars((string) $editingTeacher['staff_id'], ENT_QUOTES, 'UTF-8') ?>)</h2>
                        <form method="POST" action="?tab=teachers">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="edit_teacher">
                            <input type="hidden" name="orig_staff_id" value="<?= htmlspecialchars((string) $editingTeacher['staff_id'], ENT_QUOTES, 'UTF-8') ?>">
                            <div class="field">
                                <label for="etch-name">Full Name</label>
                                <input type="text" id="etch-name" name="full_name" value="<?= htmlspecialchars((string) ($editingTeacher['full_name'] ?? $editingTeacher['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                            <div class="field">
                                <label for="etch-dept">Department</label>
                                <select id="etch-dept" name="department">
                                    <?php foreach ($depts as $code => $label): ?>
                                        <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= ($editingTeacher['department'] ?? '') === $code ? 'selected' : '' ?>><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="etch-role">Role &amp; Access Level</label>
                                <select id="etch-role" name="role">
                                    <?php $curRole = normalizeFacultyRole((string) ($editingTeacher['role'] ?? 'Teacher')); ?>
                                    <?php foreach (getFacultyRoleChoices() as $rOpt => $rDesc): ?>
                                        <option value="<?= htmlspecialchars($rOpt, ENT_QUOTES, 'UTF-8') ?>" <?= $curRole === $rOpt ? 'selected' : '' ?>><?= htmlspecialchars($rDesc, ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field">
                                <label for="etch-desig">Designation</label>
                                <input type="text" id="etch-desig" name="designation" value="<?= htmlspecialchars((string) ($editingTeacher['designation'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. Lecturer / Demonstrator / Tradesman">
                            </div>
                            <div class="field">
                                <label for="etch-class">Assigned Class / Semester</label>
                                <input type="text" id="etch-class" name="assigned_class" value="<?= htmlspecialchars((string) ($editingTeacher['assigned_class'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. Semester 2 / Semester 4 / Semester 6">
                            </div>
                            <div class="field">
                                <label for="etch-subs">Subject / Lab Codes (comma-separated)</label>
                                <input type="text" id="etch-subs" name="subjects_assigned" value="<?= htmlspecialchars(implode(', ', (array) ($editingTeacher['subjects'] ?? [])), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="etch-mob">Mobile</label>
                                <input type="text" id="etch-mob" name="mobile" value="<?= htmlspecialchars((string) ($editingTeacher['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field">
                                <label for="etch-pw">New Password (Optional, min 8 chars)</label>
                                <input type="password" id="etch-pw" name="new_password" minlength="8" autocomplete="new-password" placeholder="Leave blank to keep existing">
                            </div>
                            <div class="field">
                                <label for="etch-active">Status</label>
                                <select id="etch-active" name="active">
                                    <option value="1" <?= ($editingTeacher['active'] ?? true) ? 'selected' : '' ?>>Active</option>
                                    <option value="0" <?= !($editingTeacher['active'] ?? true) ? 'selected' : '' ?>>Disabled</option>
                                </select>
                            </div>
                            <div style="display:flex; gap:8px;">
                                <button type="submit" class="btn btn-primary">Update Faculty</button>
                                <a class="btn btn-secondary" href="?tab=teachers">Cancel</a>
                            </div>
                        </form>
                    <?php else: ?>
                    <h2 class="panel-title">Register Teacher</h2>
                    <form method="POST" action="?tab=teachers" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="add_teacher">

                        <div class="field">
                            <label for="tch-id">Staff ID</label>
                            <input type="text" id="tch-id" name="staff_id" placeholder="e.g. STF101" required>
                        </div>
                        <div class="field">
                            <label for="tch-name">Full Name</label>
                            <input type="text" id="tch-name" name="full_name" required>
                        </div>
                        <div class="field">
                            <label for="tch-dept">Department</label>
                            <select id="tch-dept" name="department">
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="tch-role">Role &amp; Access Level</label>
                            <select id="tch-role" name="role">
                                <?php foreach (getFacultyRoleChoices() as $rOpt => $rDesc): ?>
                                    <option value="<?= htmlspecialchars($rOpt, ENT_QUOTES, 'UTF-8') ?>" <?= $rOpt === 'Teacher' ? 'selected' : '' ?>><?= htmlspecialchars($rDesc, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="tch-desig">Designation (Optional)</label>
                            <input type="text" id="tch-desig" name="designation" placeholder="e.g. Lecturer / Demonstrator / Tradesman">
                        </div>
                        <div class="field">
                            <label for="tch-class">Assigned Class / Semester (Optional)</label>
                            <input type="text" id="tch-class" name="assigned_class" placeholder="e.g. Semester 2 or Semester 4">
                        </div>
                        <div class="field">
                            <label for="tch-subs">Subject / Lab Codes (Optional comma-separated)</label>
                            <input type="text" id="tch-subs" name="subjects_assigned" placeholder="e.g. 4131, 4137">
                        </div>
                        <div class="field">
                            <label for="tch-pw">Password (min 8 chars)</label>
                            <input type="password" id="tch-pw" name="password" minlength="8" autocomplete="new-password" required>
                        </div>
                        <div class="field">
                            <label for="tch-mob">Mobile</label>
                            <input type="text" id="tch-mob" name="mobile" placeholder="10-digit mobile">
                        </div>
                        <div class="field">
                            <label for="tch-photo">Teacher Registration Photo (JPG, PNG, WEBP — max 2 MB)</label>
                            <input type="file" id="tch-photo" name="teacher_photo" accept="image/jpeg,image/png,image/webp">
                        </div>
                        <button type="submit" class="btn btn-primary">Register Teacher</button>
                    </form>
                    <?php endif; ?>

                    <hr style="border:0; border-top:1px solid var(--line); margin:22px 0;">
                    <?php
                    $admTchCaps = getActorPasswordResetCapabilities('admin', null, $academics);
                    renderPasswordResetAutofillPanel([
                        'id_prefix' => 'adm-rst-tch',
                        'heading' => 'Reset Teacher Password',
                        'form_action_url' => '?tab=teachers',
                        'action_name' => 'reset_teacher_password',
                        'target_type' => 'teacher',
                        'field_name' => 'staff_id',
                        'csrf' => $csrf,
                        'submit_label' => 'Update Teacher Password',
                        'actor_priority' => (int) $admTchCaps['actor_priority'],
                        'max_priority' => 4,
                        'scope_summary' => 'College Admin (Priority 5) — Filter by department & User Priority (P4 HOD → P1 Teacher / Lab Assistant), or type Staff ID with autofill.',
                        'departments' => $depts,
                        'allow_all_depts' => true,
                        'candidates' => getResettableTeachersForActor('admin', null, $teachers, $academics),
                        'embedded' => true,
                    ]);
                    ?>
                </div>

                <div class="panel filterable-table-panel">
                    <h2 class="panel-title">Teachers &amp; Role Access Directory</h2>
                    <div class="filter-toolbar">
                        <input type="search" class="table-search-input" placeholder="Search staff ID, name, or role..." aria-label="Search faculty directory">
                        <select class="table-dept-select" aria-label="Filter faculty directory by department">
                            <option value="">All Departments (<?= count($depts) ?>)</option>
                            <?php foreach ($depts as $code => $label): ?>
                                <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="table-wrapper">
                        <table class="portal-table sortable-student-table">
                            <thead>
                                <tr>
                                    <th scope="col">Photo</th>
                                    <th scope="col" data-sort="1">Staff ID ↕</th>
                                    <th scope="col" data-sort="2">Name &amp; Designation ↕</th>
                                    <th scope="col" data-sort="3">Dept ↕</th>
                                    <th scope="col" data-sort="4">Role ↕</th>
                                    <th scope="col" class="col-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teachers as $t):
                                    $tPhoto = trim((string) ($t['photo_path'] ?? ''));
                                    $tDisplayName = (string) ($t['full_name'] ?? $t['name'] ?? 'Teacher');
                                    $tRole = (string) ($t['role'] ?? $t['designation'] ?? 'Subject Teacher');
                                    $tDesig = (string) ($t['designation'] ?? '');
                                    $tDeptRaw = strtoupper(trim((string) ($t['department'] ?? '')));
                                    $tDeptLabel = $tDeptRaw === 'WORKSHOP' ? 'General / Workshop' : $tDeptRaw;
                                ?>
                                    <tr data-dept="<?= htmlspecialchars($tDeptRaw, ENT_QUOTES, 'UTF-8') ?>">
                                        <td>
                                            <?php if ($tPhoto !== ''): ?>
                                                <img class="avatar-thumb" src="<?= htmlspecialchars($tPhoto, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($tDisplayName, ENT_QUOTES, 'UTF-8') ?>">
                                            <?php else: ?>
                                                <span class="avatar-placeholder"><?= htmlspecialchars(strtoupper(substr($tDisplayName, 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="white-space:nowrap;"><strong><?= htmlspecialchars((string) ($t['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td>
                                            <?= htmlspecialchars($tDisplayName, ENT_QUOTES, 'UTF-8') ?>
                                            <?php if ($tDesig !== '' && $tDesig !== $tRole): ?>
                                                <div style="font-size:12px; color:var(--muted);"><?= htmlspecialchars($tDesig, ENT_QUOTES, 'UTF-8') ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td style="white-space:nowrap;"><?= htmlspecialchars($tDeptLabel, ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <span class="badge badge-info"><?= htmlspecialchars(normalizeFacultyRole((string) $tRole), ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="badge <?= ($t['active'] ?? true) ? 'badge-p' : 'badge-a' ?>"><?= ($t['active'] ?? true) ? 'Active' : 'Disabled' ?></span>
                                        </td>
                                        <td class="col-actions">
                                            <div class="action-group">
                                                <a class="btn btn-secondary btn-sm" href="?tab=teachers&amp;edit_tch=<?= urlencode((string) ($t['staff_id'] ?? '')) ?>">Edit Role</a>
                                                <form method="POST" action="?tab=teachers">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="toggle_teacher">
                                                    <input type="hidden" name="staff_id" value="<?= htmlspecialchars((string) ($t['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-secondary btn-sm"><?= ($t['active'] ?? true) ? 'Disable' : 'Enable' ?></button>
                                                </form>
                                                <form method="POST" action="?tab=teachers" data-confirm="Delete teacher <?= htmlspecialchars((string) ($t['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>?">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="delete_teacher">
                                                    <input type="hidden" name="staff_id" value="<?= htmlspecialchars((string) ($t['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'timetables'):
            renderAdminTimetablesTab($depts, $teachers, $academics, $csrf);
        ?>

        <?php elseif ($tab === 'exams'):
            renderAdminExamSeatingTab($depts, $students, $academics, $csrf);
        ?>

        <?php elseif ($tab === 'surveys'): ?>
            <h1 class="section-heading">Student Surveys &amp; Feedback</h1>
            <p class="section-sub">Publish campus or academic surveys, toggle status, or delete surveys.</p>

            <div class="grid-2 grid-2--directory">
                <div class="panel">
                    <h2 class="panel-title">Create New Survey</h2>
                    <form method="POST" action="?tab=surveys">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="create_survey">
                        <div class="field">
                            <label for="srv-title">Survey Title</label>
                            <input type="text" id="srv-title" name="title" required>
                        </div>
                        <div class="field">
                            <label for="srv-desc">Description / Prompt</label>
                            <textarea id="srv-desc" name="description" rows="4" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Publish Survey</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Active &amp; Published Surveys</h2>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Surveys list">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Survey</th>
                                    <th scope="col">Responses</th>
                                    <th scope="col">Avg Rating</th>
                                    <th scope="col" class="col-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($surveyData['surveys'] ?? [] as $srv):
                                    $srvResponses = array_values(array_filter($surveyData['responses'] ?? [], static fn($r) => ($r['survey_id'] ?? '') === ($srv['id'] ?? '')));
                                    $cnt = count($srvResponses);
                                    $avg = $cnt > 0 ? round(array_sum(array_column($srvResponses, 'rating')) / $cnt, 1) : 0;
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars((string) $srv['title'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                            <small style="color:var(--muted);"><?= htmlspecialchars((string) $srv['description'], ENT_QUOTES, 'UTF-8') ?></small>
                                        </td>
                                        <td style="white-space:nowrap;"><?= $cnt ?></td>
                                        <td style="white-space:nowrap;"><?= $cnt > 0 ? "{$avg} / 5" : '—' ?></td>
                                        <td class="col-actions">
                                            <div class="action-group">
                                                <form method="POST" action="?tab=surveys">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="toggle_survey">
                                                    <input type="hidden" name="survey_id" value="<?= htmlspecialchars((string) $srv['id'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-secondary btn-sm">
                                                        <?= !empty($srv['active']) ? 'Close' : 'Reopen' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" action="?tab=surveys" data-confirm="Delete this survey?">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="delete_survey">
                                                    <input type="hidden" name="survey_id" value="<?= htmlspecialchars((string) $srv['id'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'security'): ?>
            <h1 class="section-heading">Security Controls &amp; Audit Log</h1>
            <p class="section-sub">Password rotation, brute-force lockout controls, and live security event history.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Change Admin Password</h2>
                    <form method="POST" action="?tab=security">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="change_admin_password">
                        <div class="field">
                            <label for="cur-pw">Current Password</label>
                            <input type="password" id="cur-pw" name="current_password" autocomplete="current-password" required>
                        </div>
                        <div class="field">
                            <label for="new-pw">New Password (min 10 chars)</label>
                            <input type="password" id="new-pw" name="new_password" autocomplete="new-password" minlength="10" required>
                        </div>
                        <div class="field">
                            <label for="conf-pw">Confirm New Password</label>
                            <input type="password" id="conf-pw" name="confirm_password" autocomplete="new-password" minlength="10" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Update Admin Password</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Hardening Status &amp; Lockouts</h2>
                    <ul style="padding-inline-start:18px; color:var(--muted); font-size:13.5px; display:flex; flex-direction:column; gap:8px; margin-bottom:18px;">
                        <li><strong>Password Hashing:</strong> <code>PASSWORD_DEFAULT</code> (bcrypt/argon2)</li>
                        <li><strong>Session Protection:</strong> HttpOnly + SameSite=Lax + UA binding + 30m idle timeout + periodic ID rotation</li>
                        <li><strong>HTTP Security Headers:</strong> CSP with nonce, <code>X-Frame-Options: DENY</code>, <code>nosniff</code>, <code>no-store</code></li>
                        <li><strong>Brute-Force Defense:</strong> 5 failed attempts triggers 15-minute lockout</li>
                        <li><strong>Active Lockout Buckets:</strong> <?= count($rateLimits['buckets'] ?? []) ?></li>
                    </ul>
                    <form method="POST" action="?tab=security">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="clear_lockouts">
                        <button type="submit" class="btn btn-danger btn-sm">Clear All Lockout Buckets</button>
                    </form>
                </div>
            </div>

            <?php $dbHealth = dbGetDatabaseStatusSummary($pdo); ?>
            <div class="panel">
                <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; margin-bottom:14px;">
                    <div>
                        <h2 class="panel-title" style="margin-bottom:4px;">MySQL Database Connection &amp; Live Sync Status</h2>
                        <p style="font-size:13px; color:var(--muted); margin:0;">
                            Host: <code><?= htmlspecialchars((string) $dbHealth['host'] . ':' . $dbHealth['port'], ENT_QUOTES, 'UTF-8') ?></code> ·
                            Database: <code><?= htmlspecialchars((string) $dbHealth['database'], ENT_QUOTES, 'UTF-8') ?></code> ·
                            Status:
                            <span class="badge <?= !empty($dbHealth['connected']) ? 'badge-p' : 'badge-a' ?>">
                                <?= !empty($dbHealth['connected']) ? 'Connected' : 'Unavailable' ?>
                            </span>
                        </p>
                    </div>
                    <form method="POST" action="?tab=security">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="sync_database_now">
                        <button type="submit" class="btn btn-primary btn-sm">Sync All Website Data → MySQL Now</button>
                    </form>
                </div>
                <?php if (!empty($dbHealth['error'])): ?>
                    <div class="alert alert-warning" style="margin-bottom:12px;">
                        <?= htmlspecialchars((string) $dbHealth['error'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($dbHealth['tables'])): ?>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(155px, 1fr)); gap:10px;">
                        <?php foreach ($dbHealth['tables'] as $tblName => $tblCount): ?>
                            <div style="border:1px solid var(--line); border-radius:10px; padding:10px 12px; background:var(--bg);">
                                <div style="font-size:11px; color:var(--muted); font-weight:600; text-transform:uppercase;"><?= htmlspecialchars((string) $tblName, ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:20px; font-weight:700; color:var(--accent-dark);"><?= (int) $tblCount ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="panel">
                <h2 class="panel-title">Recent Security &amp; Audit Events</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Audit log">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Time</th>
                                <th scope="col">Event</th>
                                <th scope="col">Actor</th>
                                <th scope="col">IP</th>
                                <th scope="col">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($auditData['events'] ?? [], 0, 25) as $ev): ?>
                                <tr>
                                    <td style="white-space:nowrap;"><?= htmlspecialchars((string) $ev['time'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="badge badge-info"><?= htmlspecialchars((string) $ev['event'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><strong><?= htmlspecialchars((string) $ev['actor'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) $ev['ip'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $ev['details'], ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
        </main>
    </div>

    <script src="../assets/portal-ui.js?v=<?= @filemtime(__DIR__ . '/../assets/portal-ui.js') ?: '2' ?>" defer></script>
    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
    (() => {
        // Confirmation dialogs (CSP-safe replacement for inline onsubmit handlers)
        document.addEventListener('submit', (event) => {
            const form = event.target;
            const btn = event.submitter;
            const msg = (btn && btn.dataset && btn.dataset.confirm)
                || (form instanceof HTMLFormElement ? form.dataset.confirm : '');
            if (msg && !window.confirm(msg)) {
                event.preventDefault();
            }
        }, true);
        document.querySelectorAll('.filterable-table-panel').forEach((panel) => {
            const table = panel.querySelector('.sortable-student-table');
            if (!table) return;
            const tbody = table.querySelector('tbody');
            const searchInput = panel.querySelector('.table-search-input');
            const deptSelect = panel.querySelector('.table-dept-select');
            const headers = table.querySelectorAll('th[data-sort]');
            let sortCol = null;
            let asc = true;

            function updateTable() {
                const q = (searchInput?.value || '').trim().toLowerCase();
                const dept = (deptSelect?.value || '').trim().toUpperCase();
                const rows = Array.from(tbody.querySelectorAll('tr'));

                rows.forEach((tr) => {
                    const text = tr.textContent.toLowerCase();
                    const rowDept = (tr.dataset.dept || '').toUpperCase();
                    const matchesQuery = !q || text.includes(q);
                    const matchesDept = !dept || rowDept === dept;
                    tr.style.display = (matchesQuery && matchesDept) ? '' : 'none';
                });

                if (sortCol !== null) {
                    rows.sort((a, b) => {
                        const av = a.children[sortCol]?.innerText.trim() || '';
                        const bv = b.children[sortCol]?.innerText.trim() || '';
                        const numA = parseFloat(av.replace(/[^0-9.-]/g, ''));
                        const numB = parseFloat(bv.replace(/[^0-9.-]/g, ''));
                        const bothNum = !Number.isNaN(numA) && !Number.isNaN(numB) && /\d/.test(av) && /\d/.test(bv);
                        const cmp = bothNum
                            ? (numA - numB)
                            : av.localeCompare(bv, undefined, { numeric: true, sensitivity: 'base' });
                        return asc ? cmp : -cmp;
                    });
                    rows.forEach((r) => tbody.appendChild(r));
                }
            }

            headers.forEach((th) => {
                th.style.cursor = 'pointer';
                th.addEventListener('click', () => {
                    const idx = Number(th.dataset.sort);
                    asc = (sortCol === idx) ? !asc : true;
                    sortCol = idx;
                    updateTable();
                });
            });

            searchInput?.addEventListener('input', updateTable);
            deptSelect?.addEventListener('change', updateTable);
        });
    })();
    document.querySelectorAll('.btn-print-trigger').forEach((btn) => {
        btn.addEventListener('click', () => window.print());
    });
    </script>
</body>

</html>