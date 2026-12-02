<?php
$pageTitle = 'About Us';
$pageDesc = 'Learn about Model Polytechnic College, Vadakara — history, IHRD governance, AICTE approval, BTE Kerala affiliation, vision, mission, and diploma programmes.';
$basePath = '../';
$currentNav = 'about';

$programmes = [
    [
        'code' => 'BME',
        'title' => 'Biomedical Engineering',
        'href' => '../departments/bme.php',
        'desc' => 'Medical instrumentation, clinical equipment maintenance, and healthcare technology.',
    ],
    [
        'code' => 'CE',
        'title' => 'Computer Engineering',
        'href' => '../departments/ce.php',
        'desc' => 'Software development, databases, operating systems, computer networks, and computing fundamentals.',
    ],
    [
        'code' => 'CHE',
        'title' => 'Computer Hardware Engineering',
        'href' => '../departments/che.php',
        'desc' => 'Computer architecture, microprocessor systems, hardware maintenance, networking, and embedded systems.',
    ],
    [
        'code' => 'ELE',
        'title' => 'Electronics Engineering',
        'href' => '../departments/ele.php',
        'desc' => 'Analog & digital electronics, communication systems, microcontrollers, and industrial automation.',
    ],
    [
        'code' => 'EEE',
        'title' => 'Electrical & Electronics Engg',
        'href' => '../departments/eee.php',
        'desc' => 'Power systems, electrical machines, power electronics, control systems, and energy applications.',
    ],
    [
        'code' => 'WORKSHOP',
        'title' => 'Workshop Labs',
        'href' => '../departments/workshop-lab.php',
        'desc' => 'Hands-on technical training spaces for tools, measurement, fabrication, and workshop safety.',
    ],
];

require __DIR__ . '/../includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="../index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">About Us</li>
        </ol>
        <p class="eyebrow">Model Polytechnic College · Vadakara</p>
        <h1>About Our Institution</h1>
        <p>A premier Government of Kerala (IHRD) polytechnic institution advancing practical technical education since 1988.</p>
    </div>
</header>

<main class="content" id="main-content">
    <section class="section-block campus-split" aria-labelledby="overview-heading">
        <div class="card">
            <h2 class="section-title" id="overview-heading">Institution Overview</h2>
            <p class="muted-text">
                <strong>Model Polytechnic College, Vadakara</strong> was established in <strong>1988</strong> and is managed by the
                <strong>Institute of Human Resources Development (IHRD)</strong>, an autonomous organization founded by the
                Government of Kerala.
            </p>
            <p class="muted-text">
                Located at Cherusseri Road, Nut Street PO, Vadakara in Kozhikode district, the college offers three-year
                full-time Engineering Diploma programmes after SSLC/10th standard. The programmes are approved by the
                <strong>All India Council for Technical Education (AICTE)</strong>, New Delhi, and affiliated to the
                <strong>Board of Technical Education (BTE)</strong>, Kerala.
            </p>
            <p class="muted-text">
                With dedicated faculty, departmental laboratories, and technical workshops, the institution focuses on
                equipping students with strong theoretical foundations and industry-relevant practical skills.
            </p>
        </div>

        <figure class="campus-photo">
            <img src="../assets/college-building.webp" alt="Main academic building of Model Polytechnic College, Vadakara">
            <figcaption>Model Polytechnic College campus at Cherusseri Road, Vadakara.</figcaption>
        </figure>
    </section>

    <section class="section-block" aria-label="Key institutional facts">
        <div class="stats-strip">
            <div class="stat-box">
                <div class="stat-value">1988</div>
                <div class="stat-label">Year Established in Vadakara</div>
            </div>
            <div class="stat-box">
                <div class="stat-value">5</div>
                <div class="stat-label">3-Year Engineering Diploma Programmes</div>
            </div>
            <div class="stat-box">
                <div class="stat-value">IHRD</div>
                <div class="stat-label">Managed under Government of Kerala</div>
            </div>
            <div class="stat-box">
                <div class="stat-value">AICTE</div>
                <div class="stat-label">Approved &amp; BTE Kerala Affiliated</div>
            </div>
        </div>
    </section>

    <section class="section-block" aria-labelledby="vision-mission-heading">
        <h2 class="section-title" id="vision-mission-heading">Vision &amp; Mission</h2>
        <p class="section-subtitle">Guiding principles for technical education, student growth, and community impact.</p>
        <div class="grid-2">
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">🎯</div>
                <h3>Our Vision</h3>
                <p>
                    To develop competent, ethical, and socially responsible diploma engineers capable of contributing to
                    industry, healthcare technology, infrastructure, and sustainable technological progress.
                </p>
            </article>
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">🧭</div>
                <h3>Our Mission</h3>
                <ul class="bullet-list">
                    <li>Deliver quality technical education grounded in laboratory and workshop practice.</li>
                    <li>Foster analytical problem-solving, teamwork, and professional discipline.</li>
                    <li>Strengthen industry-institution interaction, career readiness, and lifelong learning.</li>
                </ul>
            </article>
        </div>
    </section>

    <section class="section-block" aria-labelledby="programmes-heading">
        <h2 class="section-title" id="programmes-heading">Diploma Programmes &amp; Training</h2>
        <p class="section-subtitle">Explore our five diploma departments and central workshop facilities.</p>
        <div class="grid-3">
            <?php foreach ($programmes as $prog): ?>
                <a class="info-card info-card-link" href="<?= htmlspecialchars($prog['href'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="icon-badge" aria-hidden="true">🎓</div>
                    <h3><?= htmlspecialchars($prog['title'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($prog['code'], ENT_QUOTES, 'UTF-8') ?>)</h3>
                    <p><?= htmlspecialchars($prog['desc'], ENT_QUOTES, 'UTF-8') ?></p>
                    <span class="card-cta">Explore →</span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section-block campus-split" aria-labelledby="campus-life-heading">
        <figure class="campus-photo">
            <img src="../assets/college-courtyard.png" alt="Courtyard view at Model Polytechnic College, Vadakara" loading="lazy">
            <figcaption>Campus courtyard and student activity area.</figcaption>
        </figure>

        <div class="card">
            <h2 class="section-title" id="campus-life-heading">Governance &amp; Campus Support</h2>
            <p class="muted-text">
                Admissions are conducted through the centralized polytechnic admission process of the Government of
                Kerala based on merit in the qualifying examination (SSLC/equivalent with Mathematics and Science).
            </p>
            <p class="muted-text">
                The campus is supported by an active Parents &amp; Teachers Association (PTA), Staff Club, Training &amp;
                Placement initiatives, and central administrative offices under IHRD.
            </p>
            <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:20px;">
                <a class="btn btn-primary" href="../administration/">Explore Administration</a>
                <a class="btn btn-secondary" href="../contact/">Contact College Office</a>
            </div>
        </div>
    </section>

    <div class="notice">
        <strong>Note:</strong> Official prospectus details, intake capacities, and admission schedules are published by the Directorate of Technical Education (DTE) Kerala and IHRD each academic year.
    </div>
    <a class="back-link" href="../index.html">← Back to Home</a>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
