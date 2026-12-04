<?php
require_once __DIR__ . '/layout.php';

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $name = trim($_POST['name'] ?? '');
            $shortName = trim($_POST['short_name'] ?? '');
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($code === '' || $name === '') {
                throw new RuntimeException('Code and Name are required.');
            }

            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE departments SET code = :code, name = :name, short_name = :short_name, is_active = :active WHERE id = :id");
                $stmt->execute(['code' => $code, 'name' => $name, 'short_name' => $shortName ?: null, 'active' => $isActive, 'id' => $id]);
                $msg = 'Department updated.';
            } else {
                $stmt = $pdo->prepare("INSERT INTO departments (code, name, short_name, is_active) VALUES (:code, :name, :short_name, :active)");
                $stmt->execute(['code' => $code, 'name' => $name, 'short_name' => $shortName ?: null, 'active' => $isActive]);
                $msg = 'Department added.';
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM departments WHERE id = :id")->execute(['id' => $id]);
            $msg = 'Department deleted.';
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = :id");
    $stmt->execute(['id' => (int)$_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$departments = $pdo->query("SELECT * FROM departments ORDER BY code ASC")->fetchAll();
?>
<?php if ($msg): ?><div class="alert alert-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>

<div class="card">
    <h2><?= $editing ? 'Edit Department' : 'Add Department' ?></h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
        <div class="form-grid">
            <div>
                <label>Code *</label>
                <input type="text" name="code" required value="<?= h($editing['code'] ?? '') ?>" placeholder="e.g. CT">
            </div>
            <div>
                <label>Department Name *</label>
                <input type="text" name="name" required value="<?= h($editing['name'] ?? '') ?>">
            </div>
            <div>
                <label>Short Name</label>
                <input type="text" name="short_name" value="<?= h($editing['short_name'] ?? '') ?>">
            </div>
            <div style="display:flex;align-items:flex-end;padding-bottom:8px;">
                <label style="margin:0;display:flex;align-items:center;gap:6px;">
                    <input type="checkbox" name="is_active" style="width:auto;" <?= (!isset($editing) || (int)$editing['is_active'] === 1) ? 'checked' : '' ?>>
                    Active
                </label>
            </div>
        </div>
        <div class="mt-12">
            <button class="btn" type="submit"><?= $editing ? 'Update Department' : 'Add Department' ?></button>
            <?php if ($editing): ?><a class="btn btn-secondary" href="departments.php">Cancel</a><?php endif; ?>
        </div>
    </form>
</div>

<div class="card mt-20">
    <h3>All Departments</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>ID</th><th>Code</th><th>Name</th><th>Short Name</th><th>Active</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($departments as $d): ?>
                <tr>
                    <td><?= (int)$d['id'] ?></td>
                    <td><?= h($d['code']) ?></td>
                    <td><?= h($d['name']) ?></td>
                    <td><?= h($d['short_name']) ?></td>
                    <td><?= (int)$d['is_active'] === 1 ? 'Yes' : 'No' ?></td>
                    <td class="actions">
                        <a class="btn btn-sm btn-secondary" href="departments.php?edit=<?= (int)$d['id'] ?>">Edit</a>
                        <form method="post" onsubmit="return confirm('Delete this department?');">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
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