<?php
/**
 * Shared page header, navigation bar, and optional administration sub-navigation.
 *
 * Expected variables before including:
 * - string $pageTitle      Page `<title>` prefix
 * - string $pageDesc       Meta description text
 * - string $basePath       Relative path prefix to project root (e.g. '../')
 * - string $currentNav     Active top-level nav key ('home'|'administration'|'departments'|'login'|'contact'|'about')
 * - string $currentSubNav  Optional active subnav key for administration dropdown/pills
 */

$pageTitle = $pageTitle ?? 'Model Polytechnic College, Vadakara';
$pageDesc = $pageDesc ?? 'Model Polytechnic College, Vadakara — Managed by IHRD, Government of Kerala.';
$basePath = $basePath ?? '../';
$currentNav = $currentNav ?? '';
$currentSubNav = $currentSubNav ?? '';

$adminLinks = [
    'overview' => ['label' => 'Overview', 'href' => $basePath . 'administration/'],
    'principal' => ['label' => 'Principal', 'href' => $basePath . 'administration/principal.php'],
    'org-chart' => ['label' => 'Organization Chart', 'href' => $basePath . 'administration/organization-chart.php'],
    'pta' => ['label' => 'Parents & Teachers Association', 'href' => $basePath . 'administration/pta.php'],
    'staff-club' => ['label' => 'Staff Club', 'href' => $basePath . 'administration/staff-club.php'],
    'about-ihrd' => ['label' => 'About IHRD', 'href' => $basePath . 'administration/about-ihrd.php'],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= htmlspecialchars($pageDesc, ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | Model Polytechnic College, Vadakara</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>assets/pages.css">
</head>

<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>

    <div class="top-bar">
        <div>Institute of Human Resources Development (Govt. of Kerala)</div>
        <div>
            <a href="tel:04962524920">📞 0496-2524920</a> &nbsp;|&nbsp;
            <a href="mailto:mptvadakara.ihrd@gmail.com">✉ mptvadakara.ihrd@gmail.com</a>
        </div>
    </div>

    <header class="site-header">
        <nav class="navbar" aria-label="Primary navigation">
            <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>index.html" class="nav-brand">
                <img src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>assets/college-logo.png" alt="MPTC Vadakara Logo">
                <span>Model Polytechnic College<small>Vadakara</small></span>
            </a>

            <button class="menu-toggle" type="button" id="menu-toggle" aria-expanded="false" aria-controls="primary-nav-list">
                <span aria-hidden="true">☰</span> Menu
            </button>

            <ul class="nav-links" id="primary-nav-list">
                <li>
                    <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>index.html" <?= $currentNav === 'home' ? 'aria-current="page"' : '' ?>>Home</a>
                </li>

                <li>
                    <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>administration/" <?= $currentNav === 'administration' ? 'aria-current="page"' : '' ?>>Administration ▾</a>
                    <div class="dropdown">
                        <?php foreach ($adminLinks as $key => $item): ?>
                            <?php if ($key === 'overview') continue; ?>
                            <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>" <?= $currentSubNav === $key ? 'aria-current="page"' : '' ?>>
                                <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </li>

                <li>
                    <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/" <?= $currentNav === 'departments' ? 'aria-current="page"' : '' ?>>Departments ▾</a>
                    <div class="dropdown">
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/">All Departments</a>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/ce.php">Computer Engineering (CT)</a>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/bme.php">Biomedical Engineering (BM)</a>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/che.php">Computer Hardware (CG)</a>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/eee.php">Electrical &amp; Electronics (EE)</a>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/ele.php">Electronics Engineering (EL)</a>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/workshop-lab.php">Workshop Labs</a>
                    </div>
                </li>

                <li>
                    <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>resources.php" <?= $currentNav === 'resources' ? 'aria-current="page"' : '' ?>>Q-Banks &amp; Notes</a>
                </li>

                <li>
                    <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>login/student-login.php" <?= $currentNav === 'login' ? 'aria-current="page"' : '' ?>>Portals ▾</a>
                    <div class="dropdown">
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>login/student-login.php">Student Portal</a>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>login/teacher-login.php">Faculty (HOD / Sub HOD / Teacher)</a>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>login/parent-login.php">Parent Portal</a>
                        <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>admin/login.php">Admin Control Panel</a>
                    </div>
                </li>

                <li>
                    <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>contact/" <?= $currentNav === 'contact' ? 'aria-current="page"' : '' ?>>Contact Us</a>
                </li>
                <li>
                    <a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>about/" <?= $currentNav === 'about' ? 'aria-current="page"' : '' ?>>About Us</a>
                </li>
            </ul>
        </nav>
    </header>
