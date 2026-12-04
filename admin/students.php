<?php
require_once __DIR__ . '/layout.php';

$msg = '';
$err = '';
$departments = $pdo->query("SELECT id, code, name FROM departments ORDER BY code ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $regNo = trim($_POST['register_number'] ?? '');
            $admNo = trim($_POST['admission_number'] ?? '') ?: null;
            $fullName = trim($_POST['full_name'] ?? '');
            $dob = $_POST['date_of_birth'] ?? '';
            $gender = $_POST['gender'] ?? 'Male';
            $email = trim($_POST['email'] ?? '');
            $mobile = trim($_POST['mobile'] ?? '');
            $parentName = trim($_POST['parent_name'] ?? '');
            $parentRel = trim($_POST['parent_relationship'] ?? 'Guardian');
            $parentPhone = trim($_POST['parent_phone'] ?? '');
            $deptId = (int)($_POST['department_id'] ?? 0);
            $sem = max(1, min(6, (int)($_POST['current_semester'] ?? 1)));
            $admYear = (int)($_POST['admission_year'] ?? date('Y'));
            $status = $_POST['status'] ?? 'pending';

            if ($regNo === '' || $fullName === '' || $dob === '' || $email === '' || $mobile === '' || $parentName === '' || $parentPhone === '' || $deptId <= 0) {
                throw new RuntimeException('Please fill all required student & parent fields.');
            }

            $pdo->beginTransaction();
            if ($id > 0) {
                $stmt = $pdo->prepare("
                    UPDATE students SET
                        register_number = :reg,
                        admission_number = :adm,
                        full_name = :name,
                        date_of_birth = :dob,
                        gender = :gender,
                        email = :email,
                        mobile = :mobile,
                        parent_name = :pname,
                        parent_relationship = :prel,
                        parent_phone = :pphone,
                        department_id = :dept,
                        current_semester = :sem,
                        admission_year = :ayear,
                        status = :status,
                        approved_by = IF(:status = 'approved', :admin_id, approved_by),
                        approved_at = IF(:status = 'approved' AND approved_at IS NULL, NOW(), approved_at)
                    WHERE id = :id
                ");
                $stmt->execute([
                    'reg' => $regNo, 'adm' => $admNo, 'name' => $fullName, 'dob' => $dob,
                    'gender' => $gender, 'email' => $email, 'mobile' => $mobile,
                    'pname' => $parentName, 'prel' => $parentRel, 'pphone' => $parentPhone,
                    'dept' => $deptId, 'sem' => $sem, 'ayear' => $admYear,
                    'status' => $status, 'admin_id' => $_SESSION['user_id'], 'id' => $id,
                ]);
                $msg = 'Student record updated.';
            } else {
                $username = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '_', $regNo));
                $rawPass = $_POST['password'] ?: 'Student@123';
                $uStmt = $pdo->prepare("
                    INSERT INTO users (username, email, password_hash, role, is_active)
                    VALUES (:u, :e, :p, 'student', :active)
                ");
                $uStmt->execute([
                    'u' => $username,
                    'e' => $email,
                    'p' => password_hash($rawPass, PASSWORD_DEFAULT),
                    'active' => ($status === 'approved') ? 1 : 0,
                ]);
                $userId = (int)$pdo->lastInsertId();

                $sStmt = $pdo->prepare("
                    INSERT INTO students (
                        user_id, register_number, admission_number, full_name, date_of_birth,
                        gender, email, mobile, parent_name, parent_relationship, parent_phone,
                        department_id, current_semester, admission_year, status, approved_by, approved_at
                    ) VALUES (
                        :uid, :reg, :adm, :name, :dob, :gender, :email, :mobile,
                        :pname, :prel, :pphone, :dept, :sem, :ayear, :status, :admin_id,
                        IF(:status2 = 'approved', NOW(), NULL)
                    )
                ");
                $sStmt->execute([
                    'uid' => $userId, 'reg' => $regNo, 'adm' => $admNo, 'name' => $fullName,
                    'dob' => $dob, 'gender' => $gender, 'email' => $email, 'mobile' => $mobile,
                    'pname' => $parentName, 'prel' => $parentRel, 'pphone' => $parentPhone,
                    'dept' => $deptId, 'sem' => $sem, 'ayear' => $admYear,
                    'status' => $status, 'status2' => $status, 'admin_id' => $_SESSION['user_id'],
                ]);
                $msg = "Student added (default login username: {$username}).";
            }
            $pdo->commit();
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT user_id FROM students WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $uid = $stmt->fetchColumn();
            if ($uid) {
                $pdo->prepare("DELETE FROM users WHERE id = :uid")->execute(['uid' => $uid]);
            }
            $msg = 'Student removed.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e->getMessage();
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM students WHERE id = :id");
    $stmt->execute(['id' => (int)$_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$students = $pdo->query("
    SELECT s.*, d.code AS dept_code
    FROM students s
    JOIN departments d ON d.id = s.department_id
    ORDER BY s.id DESC
")->fetchAll();
?>
<?php if ($msg): ?><div class="alert alert-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>

<div class="card">
    <h2><?= $editing ? 'Edit Student' : 'Add Student' ?></h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
        <div class="form-grid">
            <div><label>Register No *</label><input type="text" name="register_number" required value="<?= h($editing['register_number'] ?? '') ?>"></div>
            <div><label>Admission No</label><input type="text" name="admission_number" value="<?= h($editing['admission_number'] ?? '') ?>"></div>
            <div><label>Full Name *</label><input type="text" name="full_name" required value="<?= h($editing['full_name'] ?? '') ?>"></div>
            <div><label>Date of Birth *</label><input type="date" name="date_of_birth" required value="<?= h($editing['date_of_birth'] ?? '') ?>"></div>
            <div>
                <label>Gender *</label>
                <select name="gender">
                    <?php foreach (['Male','Female','Other'] as $g): ?>
                        <option value="<?= $g ?>" <?= (($editing['gender'] ?? 'Male') === $g) ? 'selected' : '' ?>><?= $g ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label>Email *</label><input type="email" name="email" required value="<?= h($editing['email'] ?? '') ?>"></div>
            <div><label>Mobile *</label><input type="text" name="mobile" required value="<?= h($editing['mobile'] ?? '') ?>"></div>
            <div><label>Parent / Guardian *</label><input type="text" name="parent_name" required value="<?= h($editing['parent_name'] ?? '') ?>"></div>
            <div><label>Relationship *</label><input type="text" name="parent_relationship" required value="<?= h($editing['parent_relationship'] ?? 'Father') ?>"></div>
            <div><label>Parent Phone *</label><input type="text" name="parent_phone" required value="<?= h($editing['parent_phone'] ?? '') ?>"></div>
            <div>
                <label>Department *</label>
                <select name="department_id" required>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= ((int)($editing['department_id'] ?? 0) === (int)$d['id']) ? 'selected' : '' ?>>
                            <?= h($d['code'] . ' - ' . $d['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label>Semester (1–6) *</label><input type="number" name="current_semester" min="1" max="6" required value="<?= h($editing['current_semester'] ?? '1') ?>"></div>
            <div><label>Admission Year *</label><input type="number" name="admission_year" min="2000" max="2099" required value="<?= h($editing['admission_year'] ?? date('Y')) ?>"></div>
            <div>
                <label>Status *</label>
                <select name="status">
                    <?php foreach (['pending','approved','rejected','alumni'] as $st): ?>
                        <option value="<?= $st ?>" <?= (($editing['status'] ?? 'approved') === $st) ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (!$editing): ?>
                <div><label>Initial Password</label><input type="text" name="password" value="Student@123"></div>
            <?php endif; ?>
        </div>
        <div class="mt-12">
            <button class="btn" type="submit"><?= $editing ? 'Update Student' : 'Add Student' ?></button>
            <?php if ($editing): ?><a class="btn btn-secondary" href="students.php">Cancel</a><?php endif; ?>
        </div>
    </form>
</div>

<div class="card mt-20">
    <h3>Students List</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Reg No</th><th>Name</th><th>Dept</th><th>Sem</th><th>Mobile</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($students as $s): ?>
                <tr>
                    <td><?= h($s['register_number']) ?></td>
                    <td><?= h($s['full_name']) ?></td>
                    <td><?= h($s['dept_code']) ?></td>
                    <td><?= (int)$s['current_semester'] ?></td>
                    <td><?= h($s['mobile']) ?></td>
                    <td><?= h($s['status']) ?></td>
                    <td class="actions">
                        <a class="btn btn-sm btn-secondary" href="students.php?edit=<?= (int)$s['id'] ?>">Edit</a>
                        <form method="post" onsubmit="return confirm('Delete this student?');">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</div></body></html>