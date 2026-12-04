<?php
require_once __DIR__ . '/layout.php';

$msg = '';
$err = '';

$students = $pdo->query("SELECT id, register_number, full_name FROM students ORDER BY register_number ASC")->fetchAll();
$subjects = $pdo->query("SELECT id, code, name, semester FROM subjects ORDER BY code ASC")->fetchAll();
$teachers = $pdo->query("SELECT id, staff_id, full_name FROM teachers ORDER BY full_name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $studentId = (int)($_POST['student_id'] ?? 0);
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $teacherId = (int)($_POST['teacher_id'] ?? 0);
            $attDate = $_POST['attendance_date'] ?? '';
            $status = $_POST['status'] ?? 'Present';
            $period = ($_POST['period'] ?? '') !== '' ? (int)$_POST['period'] : null;
            $remarks = trim($_POST['remarks'] ?? '') ?: null;

            if ($studentId <= 0 || $subjectId <= 0 || $teacherId <= 0 || $attDate === '') {
                throw new RuntimeException('Student, Subject, Teacher, and Date are required.');
            }

            if ($id > 0) {
                $stmt = $pdo->prepare("
                    UPDATE attendance SET
                        student_id = :sid, subject_id = :subid, teacher_id = :tid,
                        attendance_date = :adate, status = :status, period = :period, remarks = :remarks
                    WHERE id = :id
                ");
                $stmt->execute([
                    'sid' => $studentId, 'subid' => $subjectId, 'tid' => $teacherId,
                    'adate' => $attDate, 'status' => $status, 'period' => $period, 'remarks' => $remarks, 'id' => $id,
                ]);
                $msg = 'Attendance updated.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO attendance (student_id, subject_id, teacher_id, attendance_date, status, period, remarks)
                    VALUES (:sid, :subid, :tid, :adate, :status, :period, :remarks)
                    ON DUPLICATE KEY UPDATE
                        teacher_id = VALUES(teacher_id),
                        status = VALUES(status),
                        remarks = VALUES(remarks)
                ");
                $stmt->execute([
                    'sid' => $studentId, 'subid' => $subjectId, 'tid' => $teacherId,
                    'adate' => $attDate, 'status' => $status, 'period' => $period, 'remarks' => $remarks,
                ]);
                $msg = 'Attendance saved.';
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM attendance WHERE id = :id")->execute(['id' => $id]);
            $msg = 'Attendance record deleted.';
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM attendance WHERE id = :id");
    $stmt->execute(['id' => (int)$_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$records = $pdo->query("
    SELECT a.*, st.register_number, st.full_name AS student_name,
           sub.code AS subject_code, t.full_name AS teacher_name
    FROM attendance a
    JOIN students st ON st.id = a.student_id
    JOIN subjects sub ON sub.id = a.subject_id
    JOIN teachers t ON t.id = a.teacher_id
    ORDER BY a.attendance_date DESC, a.id DESC
    LIMIT 200
")->fetchAll();
?>
<?php if ($msg): ?><div class="alert alert-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>

<div class="card">
    <h2><?= $editing ? 'Edit Attendance' : 'Mark / Edit Attendance' ?></h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
        <div class="form-grid">
            <div>
                <label>Student *</label>
                <select name="student_id" required>
                    <?php foreach ($students as $st): ?>
                        <option value="<?= (int)$st['id'] ?>" <?= ((int)($editing['student_id'] ?? 0) === (int)$st['id']) ? 'selected' : '' ?>>
                            <?= h($st['register_number'] . ' - ' . $st['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Subject *</label>
                <select name="subject_id" required>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?= (int)$sub['id'] ?>" <?= ((int)($editing['subject_id'] ?? 0) === (int)$sub['id']) ? 'selected' : '' ?>>
                            <?= h($sub['code'] . ' - ' . $sub['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Teacher *</label>
                <select name="teacher_id" required>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= ((int)($editing['teacher_id'] ?? 0) === (int)$t['id']) ? 'selected' : '' ?>>
                            <?= h($t['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label>Date *</label><input type="date" name="attendance_date" required value="<?= h($editing['attendance_date'] ?? date('Y-m-d')) ?>"></div>
            <div>
                <label>Status *</label>
                <select name="status">
                    <?php foreach (['Present','Absent','Late','On Duty','Holiday'] as $stt): ?>
                        <option value="<?= $stt ?>" <?= (($editing['status'] ?? 'Present') === $stt) ? 'selected' : '' ?>><?= $stt ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label>Period</label><input type="number" name="period" min="1" max="10" value="<?= h($editing['period'] ?? '') ?>"></div>
            <div><label>Remarks</label><input type="text" name="remarks" value="<?= h($editing['remarks'] ?? '') ?>"></div>
        </div>
        <div class="mt-12">
            <button class="btn" type="submit"><?= $editing ? 'Update Attendance' : 'Save Attendance' ?></button>
            <?php if ($editing): ?><a class="btn btn-secondary" href="attendance.php">Cancel</a><?php endif; ?>
        </div>
    </form>
</div>

<div class="card mt-20">
    <h3>Attendance Records (Latest 200)</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date</th><th>Period</th><th>Student</th><th>Subject</th><th>Status</th><th>Teacher</th><th>Remarks</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($records as $r): ?>
                <tr>
                    <td><?= h($r['attendance_date']) ?></td>
                    <td><?= h($r['period'] ?? '-') ?></td>
                    <td><?= h($r['register_number'] . ' - ' . $r['student_name']) ?></td>
                    <td><?= h($r['subject_code']) ?></td>
                    <td><?= h($r['status']) ?></td>
                    <td><?= h($r['teacher_name']) ?></td>
                    <td><?= h($r['remarks'] ?? '-') ?></td>
                    <td class="actions">
                        <a class="btn btn-sm btn-secondary" href="attendance.php?edit=<?= (int)$r['id'] ?>">Edit</a>
                        <form method="post" onsubmit="return confirm('Delete this attendance record?');">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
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