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
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $name = trim($_POST['name'] ?? '');
            $deptId = (int)($_POST['department_id'] ?? 0);
            $sem = max(1, min(6, (int)($_POST['semester'] ?? 1)));
            $credits = (float)($_POST['credits'] ?? 3.0);
            $type = $_POST['type'] ?? 'Theory';
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($code === '' || $name === '' || $deptId <= 0) {
                throw new RuntimeException('Subject Code, Name, and Department are required.');
            }

            if ($id > 0) {
                $stmt = $pdo->prepare("
                    UPDATE subjects SET code = :code, name = :name, department_id = :dept,
                        semester = :sem, credits = :credits, type = :type, is_active = :active
                    WHERE id = :id
                ");
                $stmt->execute([
                    'code' => $code, 'name' => $name, 'dept' => $deptId, 'sem' => $sem,
                    'credits' => $credits, 'type' => $type, 'active' => $isActive, 'id' => $id,
                ]);
                $msg = 'Subject updated.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO subjects (code, name, department_id, semester, credits, type, is_active)
                    VALUES (:code, :name, :dept, :sem, :credits, :type, :active)
                ");
                $stmt->execute([
                    'code' => $code, 'name' => $name, 'dept' => $deptId, 'sem' => $sem,
                    'credits' => $credits, 'type' => $type, 'active' => $isActive,
                ]);
                $msg = 'Subject added.';
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM subjects WHERE id = :id")->execute(['id' => $id]);
            $msg = 'Subject deleted.';
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM subjects WHERE id = :id");
    $stmt->execute(['id' => (int)$_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$subjects = $pdo->query("
    SELECT sub.*, d.code AS dept_code
    FROM subjects sub
    JOIN departments d ON d.id = sub.department_id
    ORDER BY d.code, sub.semester, sub.code
")->fetchAll();
?>
<?php if ($msg): ?><div class="alert alert-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>

<div class="card">
    <h2><?= $editing ? 'Edit Subject' : 'Add Subject' ?></h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
        <div class="form-grid">
            <div><label>Code *</label><input type="text" name="code" required value="<?= h($editing['code'] ?? '') ?>"></div>
            <div><label>Subject Name *</label><input type="text" name="name" required value="<?= h($editing['name'] ?? '') ?>"></div>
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
            <div><label>Semester (1–6) *</label><input type="number" name="semester" min="1" max="6" required value="<?= h($editing['semester'] ?? '1') ?>"></div>
            <div><label>Credits</label><input type="number" step="0.5" name="credits" value="<?= h($editing['credits'] ?? '3.0') ?>"></div>
            <div>
                <label>Type</label>
                <select name="type">
                    <?php foreach (['Theory','Practical','Lab','Project','Seminar'] as $tp): ?>
                        <option value="<?= $tp ?>" <?= (($editing['type'] ?? 'Theory') === $tp) ? 'selected' : '' ?>><?= $tp ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:flex;align-items:flex-end;padding-bottom:8px;">
                <label style="margin:0;display:flex;align-items:center;gap:6px;">
                    <input type="checkbox" name="is_active" style="width:auto;" <?= (!isset($editing) || (int)$editing['is_active'] === 1) ? 'checked' : '' ?>>
                    Active
                </label>
            </div>
        </div>
        <div class="mt-12">
            <button class="btn" type="submit"><?= $editing ? 'Update Subject' : 'Add Subject' ?></button>
            <?php if ($editing): ?><a class="btn btn-secondary" href="subjects.php">Cancel</a><?php endif; ?>
        </div>
    </form>
</div>

<div class="card mt-20">
    <h3>Subjects List</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Dept</th><th>Sem</th><th>Code</th><th>Name</th><th>Credits</th><th>Type</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($subjects as $sub): ?>
                <tr>
                    <td><?= h($sub['dept_code']) ?></td>
                    <td><?= (int)$sub['semester'] ?></td>
                    <td><?= h($sub['code']) ?></td>
                    <td><?= h($sub['name']) ?></td>
                    <td><?= h($sub['credits']) ?></td>
                    <td><?= h($sub['type']) ?></td>
                    <td class="actions">
                        <a class="btn btn-sm btn-secondary" href="subjects.php?edit=<?= (int)$sub['id'] ?>">Edit</a>
                        <form method="post" onsubmit="return confirm('Delete this subject?');">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$sub['id'] ?>">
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