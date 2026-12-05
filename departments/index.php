<?php
$pageTitle = 'Departments';
$pageDesc = 'Engineering diploma departments and workshop laboratories at Model Polytechnic College, Vadakara.';
$basePath = '../';
$currentNav = 'departments';

$departments = [
    [
        'code' => 'BME',
        'title' => 'Biomedical Engineering',
        'href' => 'bme.php',
        'img' => 'bme-image.webp',
        'desc' => 'Medical instrumentation, clinical equipment maintenance, biosignal processing, and healthcare technology.',
    ],
    [
        'code' => 'CE / CT',
        'title' => 'Computer Engineering',
        'href' => 'ce.php',
        'img' => 'ce-image.webp',
        'desc' => 'Software development, database management, operating systems, computer networks, and web technologies.',
    ],
    [
        'code' => 'CHE / CG',
        'title' => 'Computer Science & Hardware Engg',
        'href' => 'che.php',
        'img' => 'che-image.webp',
        'desc' => 'Computer architecture, microprocessor systems, hardware maintenance, networking, and embedded computing.',
    ],
    [
        'code' => 'ELE / EL',
        'title' => 'Electronics Engineering',
        'href' => 'ele.php',
        'img' => 'ele-image.webp',
        'desc' => 'Analog and digital electronics, communication systems, microcontrollers, PCB prototyping, and automation.',
    ],
    [
        'code' => 'EEE / EE',
        'title' => 'Electrical & Electronics Engineering',
        'href' => 'eee.php',
        'img' => 'eee-image.webp',
        'desc' => 'Electrical machines, power systems, power electronics, control systems, and renewable energy.',
    ],
    [
        'code' => 'WORKSHOP',
        'title' => 'Workshop & Central Labs',
        'href' => 'workshop-lab.php',
        'img' => 'workshop-lab-image.webp',
        'desc' => 'Hands-on training workshops, electrical & electronics benches, fitting, and engineering practice facilities.',
    ],
];

require __DIR__ . '/../includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="../index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Departments</li>
        </ol>
        <p class="eyebrow">Model Polytechnic College · Vadakara</p>
        <h1>Academic Departments &amp; Laboratories</h1>
        <p>Three-year AICTE-approved Engineering Diploma programmes affiliated to the Board of Technical Education, Kerala.</p>
    </div>
</header>

<main class="content" id="main-content">
    <section class="section-block" aria-labelledby="dept-dir-heading">
        <h2 class="section-title" id="dept-dir-heading">Diploma Programmes &amp; Labs</h2>
        <p class="section-subtitle">Explore department profiles, laboratories, curriculum focus, and question bank resources.</p>
        <div class="grid-3">
            <?php foreach ($departments as $dept): ?>
                <a class="info-card info-card-link" href="<?= htmlspecialchars($dept['href'], ENT_QUOTES, 'UTF-8') ?>">
                    <div style="height:150px; border-radius:10px; overflow:hidden; margin-bottom:14px; border:1px solid var(--line);">
                        <img src="<?= htmlspecialchars($dept['img'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($dept['title'], ENT_QUOTES, 'UTF-8') ?>" style="width:100%; height:100%; object-fit:cover;">
                    </div>
                    <span style="display:inline-block; font-size:11.5px; font-weight:700; color:var(--accent-dark); background:var(--accent-soft); padding:3px 9px; border-radius:999px; margin-bottom:8px;">
                        <?= htmlspecialchars($dept['code'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <h3><?= htmlspecialchars($dept['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p><?= htmlspecialchars($dept['desc'], ENT_QUOTES, 'UTF-8') ?></p>
                    <span class="card-cta">Explore Department →</span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section-block card" aria-labelledby="dept-res-heading">
        <h2 class="section-title" id="dept-res-heading">Study Notes &amp; Question Banks</h2>
        <p class="muted-text">
            Access department-wise lecture notes, BTE question banks, and lab manuals shared by Model Polytechnic College faculty via Google Drive and OneDrive.
        </p>
        <div style="margin-top:16px; display:flex; gap:12px; flex-wrap:wrap;">
            <a class="btn btn-primary" href="../resources.php">Browse Question Banks &amp; Notes →</a>
            <a class="btn btn-secondary" href="../login/student-login.php">Student Portal Sign In</a>
        </div>
    </section>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
