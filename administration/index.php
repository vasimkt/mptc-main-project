<?php
$pageTitle = 'Administration';
$pageDesc = 'Administration of Model Polytechnic College, Vadakara — Principal, Organization Chart, PTA, Staff Club, and IHRD governance.';
$basePath = '../';
$currentNav = 'administration';
$currentSubNav = 'overview';

$sections = [
    [
        'icon' => '🏛',
        'title' => 'Principal',
        'href' => 'principal.php',
        'desc' => 'Message from the Principal, academic leadership, and administrative oversight of the college.',
    ],
    [
        'icon' => '🗂',
        'title' => 'Organization Chart',
        'href' => 'organization-chart.php',
        'desc' => 'Institutional hierarchy connecting IHRD governance, the Principal, academic departments, and office units.',
    ],
    [
        'icon' => '🤝',
        'title' => 'Parents & Teachers Association',
        'href' => 'pta.php',
        'desc' => 'Collaborative partnership between parents and faculty supporting student welfare and campus growth.',
    ],
    [
        'icon' => '🌟',
        'title' => 'Staff Club',
        'href' => 'staff-club.php',
        'desc' => 'Faculty and non-teaching staff association fostering fellowship, welfare, and cultural activities.',
    ],
    [
        'icon' => '🏢',
        'title' => 'About IHRD',
        'href' => 'about-ihrd.php',
        'desc' => 'Learn about the Institute of Human Resources Development (Government of Kerala), our managing body.',
    ],
];

require __DIR__ . '/../includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="../index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Administration</li>
        </ol>
        <p class="eyebrow">Model Polytechnic College · Vadakara</p>
        <h1>College Administration</h1>
        <p>Governance, leadership, and institutional bodies guiding Model Polytechnic College, Vadakara under IHRD.</p>
    </div>
</header>

<?php require __DIR__ . '/../includes/admin-subnav.php'; ?>

<main class="content" id="main-content">
    <section class="section-block card" aria-labelledby="admin-overview-heading">
        <h2 class="section-title" id="admin-overview-heading">Administrative Framework</h2>
        <p class="muted-text">
            Model Polytechnic College, Vadakara functions under the administrative control of the
            <strong>Institute of Human Resources Development (IHRD)</strong>, an autonomous body established by the
            Government of Kerala. Academic standards, examinations, and diploma certifications follow the norms of the
            <strong>Board of Technical Education (BTE), Kerala</strong> and <strong>AICTE</strong>.
        </p>
        <p class="muted-text">
            Day-to-day academic and administrative operations are led by the Principal, supported by Heads of
            Departments, teaching and workshop staff, ministerial office personnel, and institutional committees.
        </p>
    </section>

    <section class="section-block" aria-labelledby="admin-sections-heading">
        <h2 class="section-title" id="admin-sections-heading">Administrative Sections</h2>
        <p class="section-subtitle">Select a section to view institutional structure, committees, and governance details.</p>
        <div class="grid-3">
            <?php foreach ($sections as $sec): ?>
                <a class="info-card info-card-link" href="<?= htmlspecialchars($sec['href'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="icon-badge" aria-hidden="true"><?= $sec['icon'] ?></div>
                    <h3><?= htmlspecialchars($sec['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p><?= htmlspecialchars($sec['desc'], ENT_QUOTES, 'UTF-8') ?></p>
                    <span class="card-cta">View Details →</span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section-block card" aria-labelledby="office-contact-heading">
        <h2 class="section-title" id="office-contact-heading">Administrative Office Contact</h2>
        <p class="muted-text">
            For official certificates, bonafide requests, fee enquiries, or administrative correspondence, contact the
            college office at <a href="tel:04962524920" style="color:var(--accent-dark); font-weight:600;">0496-2524920</a>
            or <a href="mailto:mptvadakara.ihrd@gmail.com" style="color:var(--accent-dark); font-weight:600;">mptvadakara.ihrd@gmail.com</a>.
        </p>
        <div style="margin-top:16px;">
            <a class="btn btn-primary" href="../contact/">Go to Contact Page</a>
        </div>
    </section>

    <a class="back-link" href="../index.html">← Back to Home</a>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
