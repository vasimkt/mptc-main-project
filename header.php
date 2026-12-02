$h = @'
<?php
$pageTitle = $pageTitle ?? 'Model Polytechnic College, Vadakara';
$active    = $active ?? '';
$pageDesc  = $pageDesc ?? 'Model Polytechnic College, Vadakara – IHRD, Government of Kerala. Diploma programmes in Computer, Electronics, Electrical, Biomedical and Hardware Engineering.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php if (!empty($baseHref)) echo '<base href="' . htmlspecialchars($baseHref) . '">'; ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <meta name="description" content="<?= htmlspecialchars($pageDesc) ?>">
    <meta name="theme-color" content="#0f3d2e">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<div class="top-bar">
    <div>Institute of Human Resources Development (Govt. of Kerala)</div>
    <div>
        <a href="tel:04962524920">📞 0496-2524920</a> &nbsp;|&nbsp;
        <a href="mailto:mptvadakara.ihrd@gmail.com">✉ mptvadakara.ihrd@gmail.com</a>
    </div>
</div>

<nav class="navbar" aria-label="Main navigation">
    <a href="index.php" class="nav-brand">
        <img src="assets/college-logo.png" alt="MPTC Logo">
        <span>Model Polytechnic College<small>Vadakara</small></span>
    </a>

    <button class="nav-toggle" id="navToggle" aria-label="Toggle menu" aria-expanded="false">☰</button>

    <ul class="nav-links" id="navLinks">
        <li><a href="index.php" class="<?= $active === 'home' ? 'active' : '' ?>">Home</a></li>

        <li>
            <a href="administration/">Administration ▾</a>
            <div class="dropdown">
                <a href="administration/principal.php">Principal</a>
                <a href="administration/organization-chart.php">Organization Chart</a>
                <a href="administration/pta.php">Parents &amp; Teachers Association</a>
                <a href="administration/staff-club.php">Staff Club</a>
                <a href="administration/about-ihrd.php">About IHRD</a>
            </div>
        </li>

        <li>
            <a href="departments/">Department ▾</a>
            <div class="dropdown">
                <a href="departments/ce.php">Computer Engineering (CE)</a>
                <a href="departments/bme.php">Biomedical Engineering (BME)</a>
                <a href="departments/che.php">Computer Hardware (CHE)</a>
                <a href="departments/eee.php">Electrical &amp; Electronics (EEE)</a>
                <a href="departments/ele.php">Electronics Engineering (ELE)</a>
                <a href="departments/workshop-labs.php">Workshops &amp; Labs</a>
            </div>
        </li>

        <li>
            <a href="login/">Login ▾</a>
            <div class="dropdown">
                <a href="login/student-login.php">Student Login</a>
                <a href="login/teacher-login.php">Teacher Login</a>
                <a href="login/parent-login.php">Parent Login</a>
            </div>
        </li>

        <li><a href="contact/">Contact Us</a></li>
        <li><a href="about/">About Us</a></li>
    </ul>
</nav>
'@