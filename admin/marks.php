<?php
require_once __DIR__ . '/layout.php';

$msg = '';
$err = '';

$students = $pdo->query("SELECT id, register_number, full_name FROM students ORDER BY register_number ASC")->fetchAll();
$subjects = $pdo->query("SELECT id, code, name, semester FROM subjects ORDER BY code ASC")->fetchAll();
$teachers = $pdo->query("SELECT id, full_name FROM teachers ORDER BY full_name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $studentId = (int)($_POST['student_id'] ?? 0);
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $teacherId = ($_POST['teacher_id'] ?? '') !== '' ? (int)$_POST['teacher_id'] : null;
            $examType = $_POST['exam_type'] ?? 'Internal';
            $marksObtained = (float)($_POST['marks_obtained'] ?? 0);
            $maxMarks = (float)($_POST['max_marks'] ?? 50);
            $academicYear = trim($_POST['academic_year'] ?? '2026-2027');
            $remarks = trim($_POST['remarks'] ?? '') ?: null;

            if ($studentId <= 0 || $subjectId <= 0 || $maxMarks <= 0 || $academicYear === '') {
                throw new RuntimeException('Student, Subject, Max Marks, and Academic Year are required.');
            }

            if ($id > 0) {
                $stmt = $pdo->prepare("
                    UPDATE marks SET
                        student_id = :sid, subject_id = :subid, teacher_id = :tid,
                        exam_type = :etype, marks_obtained = :mobs, max_marks = :mmax,
                        academic_year = :ayear, remarks = :remarks
                    WHERE id = :id
                ");
                $stmt->execute([
                    'sid' => $studentId, 'subid' => $subjectId, 'tid' => $teacherId,
                    'etype' => $examType, 'mobs' => $marksObtained, 'mmax' => $maxMarks,
                    'ayear' => $academicYear, 'remarks' => $remarks, 'id' => $id,
                ]);
                $msg = 'Marks updated.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO marks (student_id, subject_id, teacher_id, exam_type, marks_obtained, max_marks, academic_year, remarks)
                    VALUES (:sid, :subid, :tid, :etype, :mobs, :mmax, :ayear, :remarks)
                    ON DUPLICATE KEY UPDATE
                        teacher_id = VALUES(teacher_id),
                        marks_obtained = VALUES(marks_obtained),
                        max_marks = VALUES(max_marks),
                        remarks = VALUES(remarks)
                ");
                $stmt->execute([
                    'sid' => $studentId, 'subid' => $subjectId, 'tid' => $teacherId,
                    'etype' => $examType, 'mobs' => $marksObtained, 'mmax' => $maxMarks,
                    'ayear' => $academicYear, 'remarks' => $remarks,
                ]);
                $msg = 'Marks saved.';
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM marks WHERE id = :id")->execute(['id' => $id]);
            $msg = 'Marks entry deleted.';
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM marks WHERE id = :id");
    $stmt->execute(['id' => (int)$_GET['edit']]);
    $editing = $stmt->fetch() ?: null;
}

$marksRows = $pdo->query("
    SELECT m.*, st.register_number, st.full_name AS student_name,
           sub.code AS subject_code, t.full_name AS teacher_name
    FROM marks m
    JOIN students st ON st.id = m.student_id
    JOIN subjects sub ON sub.id = m.subject_id
    LEFT JOIN teachers t ON t.id = m.teacher_id
    ORDER BY m.id DESC
")->fetchAll();
?>
<?php if ($msg): ?><div class="alert alert-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-err"><?= h($err) ?></div><?php endif; ?>

<div class="card">
    <h2><?= $editing ? 'Edit Marks' : 'Add / Edit Marks' ?></h2>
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
                <label>Teacher</label>
                <select name="teacher_id">
                    <option value="">— Optional —</option>
                    <?php foreach ($teachers as $t): ?>
                        <option value="<?= (int)$t['id'] ?>" <?= ((int)($editing['teacher_id'] ?? 0) === (int)$t['id']) ? 'selected' : '' ?>>
                            <?= h($t['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Exam Type *</label>
                <select name="exam_type">
                    <?php foreach (['Series 1','Series 2','Internal','Practical','Model','Semester'] as $ex): ?>
                        <option value="<?= $ex ?>" <?= (($editing['exam_type'] ?? 'Internal') === $ex) ? 'selected' : '' ?>><?= $ex ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><label>Marks Obtained *</label><input type="number" step="0.01" name="marks_obtained" required value="<?= h($editing['marks_obtained'] ?? '') ?>"></div>
            <div><label>Max Marks *</label><input type="number" step="0.01" name="max_marks" required value="<?= h($editing['max_marks'] ?? '50.00') ?>"></div>
            <div><label>Academic Year *</label><input type="text" name="academic_year" required value="<?= h($editing['academic_year'] ?? '2026-2027') ?>"></div>
            <div><label>Remarks</label><input type="text" name="remarks" value="<?= h($editing['remarks'] ?? '') ?>"></div>
        </div>
        <div class="mt-12">
            <button class="btn" type="submit"><?= $editing ? 'Update Marks' : 'Save Marks' ?></button>
            <?php if ($editing): ?><a class="btn btn-secondary" href="marks.php">Cancel</a><?php endif; ?>
        </div>
    </form>
</div>

<div class="card mt-20">
    <h3>Marks Entries</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Student</th><th>Subject</th><th>Exam</th><th>Score</th><th>Year</th><th>Teacher</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($marksRows as $m): ?>
                <tr>
                    <td><?= h($m['register_number'] . ' - ' . $m['student_name']) ?></td>
                    <td><?= h($m['subject_code']) ?></td>
                    <td><?= h($m['exam_type']) ?></td>
                    <td><?= h($m['marks_obtained'] . ' / ' . $m['max_marks']) ?></td>
                    <td><?= h($m['academic_year']) ?></td>
                    <td><?= h($m['teacher_name'] ?? '-') ?></td>
                    <td class="actions">
                        <a class="btn btn-sm btn-secondary" href="marks.php?edit=<?= (int)$m['id'] ?>">Edit</a>
                        <form method="post" onsubmit="return confirm('Delete this marks entry?');">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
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