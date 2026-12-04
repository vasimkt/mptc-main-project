<?php
require_once __DIR__ . '/../includes/db.php';
require_admin();

$currentPage = basename($_SERVER['PHP_SELF']);
$navItems = [
    'dashboard.php'   => 'Dashboard',
    'students.php'    => 'Students',
    'teachers.php'    => 'Teachers',
    'departments.php' => 'Departments',
    'subjects.php'    => 'Subjects',
    'attendance.php'  => 'Attendance',
    'marks.php'       => 'Marks',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel — MPTC Vadakara</title>
    <style>
        :root {
            --bg: #f4f6f5;
            --card: #ffffff;
            --ink: #19221e;
            --muted: #5d6d66;
            --line: #dce5e0;
            --accent: #1a5c45;
            --accent-dark: #0f3d2e;
            --accent-soft: #e7f2ec;
            --danger: #b91c1c;
            --danger-soft: #fee2e2;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--ink); }
        .topbar {
            background: var(--accent-dark);
            color: #fff;
            padding: 14px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }
        .topbar a { color: #d8eee4; text-decoration: none; font-size: 14px; }
        .nav {
            background: var(--card);
            border-bottom: 1px solid var(--line);
            padding: 0 24px;
            display: flex;
            gap: 6px;
            overflow-x: auto;
        }
        .nav a {
            padding: 13px 16px;
            text-decoration: none;
            color: var(--muted);
            font-weight: 500;
            font-size: 14px;
            border-bottom: 3px solid transparent;
            white-space: nowrap;
        }
        .nav a.active, .nav a:hover {
            color: var(--accent);
            border-bottom-color: var(--accent);
        }
        .container { max-width: 1280px; margin: 24px auto; padding: 0 20px 48px; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 20px; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
        }
        .card h2, .card h3 { margin-bottom: 14px; color: var(--accent-dark); }
        .stat-num { font-size: 28px; font-weight: 700; color: var(--accent); margin-top: 6px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; }
        label { display: block; font-size: 12.5px; font-weight: 600; color: var(--muted); margin-bottom: 4px; }
        input, select, textarea {
            width: 100%;
            padding: 9px 11px;
            border: 1px solid var(--line);
            border-radius: 8px;
            font-size: 14px;
            background: #fff;
        }
        .btn {
            display: inline-block;
            padding: 9px 16px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            background: var(--accent);
            color: #fff;
        }
        .btn:hover { background: var(--accent-dark); }
        .btn-sm { padding: 5px 10px; font-size: 12.5px; }
        .btn-danger { background: var(--danger); }
        .btn-secondary { background: #e5ece8; color: var(--ink); }
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 14px; }
        .alert-ok { background: var(--accent-soft); color: var(--accent-dark); border: 1px solid #b8d8c8; }
        .alert-err { background: var(--danger-soft); color: var(--danger); border: 1px solid #fecaca; }
        .table-wrap { overflow-x: auto; margin-top: 14px; }
        table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
        th, td { padding: 10px 12px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: middle; }
        th { background: #f8faf9; font-weight: 600; color: var(--accent-dark); }
        .actions { display: flex; gap: 6px; flex-wrap: wrap; }
        .mt-12 { margin-top: 12px; }
        .mt-20 { margin-top: 20px; }
    </style>
</head>
<body>
<div class="topbar">
    <div><strong>MPTC Vadakara</strong> — Admin Control Panel</div>
    <div>
        <span><?= h($_SESSION['username'] ?? 'admin') ?></span> &nbsp;|&nbsp;
        <a href="/index.html">Site Home</a> &nbsp;|&nbsp;
        <a href="/admin/logout.php">Logout</a>
    </div>
</div>
<nav class="nav">
    <?php foreach ($navItems as $file => $label): ?>
        <a href="<?= h($file) ?>" class="<?= $currentPage === $file ? 'active' : '' ?>"><?= h($label) ?></a>
    <?php endforeach; ?>
</nav>
<div class="container">