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
            $staffId = trim($_POST['staff_id'] ?? '');
            $fullName = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $mobile = trim($_POST['mobile'] ?? '');
            $deptId = ($_POST['department_id'] ?? '') !== '' ? (int)$_POST['department_id'] : null;
            $designation = trim($_POST['designation'] ?? '') ?: null;
            $joinedDate = ($_POST['joined_date'] ?? '') ?: null;
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($staffId === '' || $fullName === '' || $email === '' || $mobile === '') {
                throw new RuntimeException('Staff ID, Name, Email, and Mobile are required.');
            }

            $pdo->beginTransaction();
            if ($id > 0) {
                $stmt = $pdo->prepare("
                    UPDATE teachers SET
                        staff_id = :sid, full_name = :name, email = :email, mobile = :mobile,
                        department_id = :dept, designation = :desig, joined_date = :jdate, is_active = :active
                    WHERE id = :id
                ");
                $stmt->execute([
                    'sid' => $staffId, 'name' => $fullName, 'email' => $email, 'mobile' => $mobile,
                    'dept' => $deptId, 'desig' => $designation, 'jdate' => $joinedDate, 'active' => $isActive, 'id' => $id,
                ]);
                $msg = 'Teacher updated.';
            } else {
                $username = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '_', $staffId));
                $rawPass = $_POST['password'] ?: 'Teacher@123';
                $uStmt = $pdo->prepare("
                    INSERT INTO users (username, email, password_hash, role, is_active)
                    VALUES (:u, :e, :p, 'teacher', :active)
                ");
                $uStmt->execute([
                    'u' => $username, 'e' => $email,
                    'p' => password_hash($rawPass, PASSWORD_DEFAULT), 'active' => $isActive,
                ]);
                $userId = (int)$pdo->lastInsertId();

                $tStmt = $pdo->prepare("
                    INSERT INTO teachers (user_id, staff_id, full_name, email, mobile, department_id, designation, is_active, joined_date)
                    VALUES (:uid, :sid, :name, :email, :mobile, :dept, :desig, :active, :jdate)
                ");
                $tStmt->execute([
                    'uid' => $userId, 'sid' => $staffId, 'name' => $fullName, 'email' => $email,
                    'mobile' => $mobile, 'dept' => $deptId, 'desig' => $designation,
                    'active' => $isActive, 'jdate' => $joinedDate,
                ]);
                $msg = "Teacher added (username: {$username}).";
            }
            $pdo->commit();
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT user_id FROM teachers WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $uid = $stmt->fetchColumn();
            if ($uid) {
                $pdo->prepare("DELETE FROM users WHERE id = :uid")->execute(['uid' => $uid]);
            }
            $msg = 'Teacher deleted.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $err = $e->getMessage();
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM teachers WHERE id = :id");
    $stmt->execute(['id' => (int)$_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$teachers = $pdo->query("
    SELECT t.*, d.code AS dept_code
    FROM teachers t
    LEFT JOIN departments d ON d.id = t.department_id
    ORDER BY t.id DESC
")->fetchAll();
?>
<?php if ($msg): ?><div class="alert alert-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>

<div class="card">
    <h2><?= $editing ? 'Edit Teacher' : 'Add Teacher' ?></h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
        <div class="form-grid">
            <div><label>Staff ID *</label><input type="text" name="staff_id" required value="<?= h($editing['staff_id'] ?? '') ?>"></div>
            <div><label>Full Name *</label><input type="text" name="full_name" required value="<?= h($editing['full_name'] ?? '') ?>"></div>
            <div><label>Email *</label><input type="email" name="email" required value="<?= h($editing['email'] ?? '') ?>"></div>
            <div><label>Mobile *</label><input type="text" name="mobile" required value="<?= h($editing['mobile'] ?? '') ?>"></div>
            <div>
                <label>Department</label>
                <select name="department_id">
                    <option value="">— None —</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= ((int)($editing['department_id'] ?? 0) === (int)$d['id']) ? 'selected' : '' ?>>
                            <?= h($d['code'] . ' - ' . $d['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label>Designation</label><input type="text" name="designation" value="<?= h($editing['designation'] ?? '') ?>"></div>
            <div><label>Joined Date</label><input type="date" name="joined_date" value="<?= h($editing['joined_date'] ?? '') ?>"></div>
            <?php if (!$editing): ?>
                <div><label>Initial Password</label><input type="text" name="password" value="Teacher@123"></div>
            <?php endif; ?>
            <div style="display:flex;align-items:flex-end;padding-bottom:8px;">
                <label style="margin:0;display:flex;align-items:center;gap:6px;">
                    <input type="checkbox" name="is_active" style="width:auto;" <?= (!isset($editing) || (int)$editing['is_active'] === 1) ? 'checked' : '' ?>>
                    Active
                </label>
            </div>
        </div>
        <div class="mt-12">
            <button class="btn" type="submit"><?= $editing ? 'Update Teacher' : 'Add Teacher' ?></button>
            <?php if ($editing): ?><a class="btn btn-secondary" href="teachers.php">Cancel</a><?php endif; ?>
        </div>
    </form>
</div>

<div class="card mt-20">
    <h3>Teachers List</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Staff ID</th><th>Name</th><th>Dept</th><th>Designation</th><th>Mobile</th><th>Active</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($teachers as $t): ?>
                <tr>
                    <td><?= h($t['staff_id']) ?></td>
                    <td><?= h($t['full_name']) ?></td>
                    <td><?= h($t['dept_code'] ?? '-') ?></td>
                    <td><?= h($t['designation'] ?? '-') ?></td>
                    <td><?= h($t['mobile']) ?></td>
                    <td><?= (int)$t['is_active'] === 1 ? 'Yes' : 'No' ?></td>
                    <td class="actions">
                        <a class="btn btn-sm btn-secondary" href="teachers.php?edit=<?= (int)$t['id'] ?>">Edit</a>
                        <form method="post" onsubmit="return confirm('Delete this teacher?');">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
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