<?php
$pageTitle = 'About IHRD';
$pageDesc = 'About the Institute of Human Resources Development (IHRD), Government of Kerala — the managing body of Model Polytechnic College, Vadakara.';
$basePath = '../';
$currentNav = 'administration';
$currentSubNav = 'about-ihrd';

require __DIR__ . '/../includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="../index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li><a href="./">Administration</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">About IHRD</li>
        </ol>
        <p class="eyebrow">Administration · Governing Body</p>
        <h1>About IHRD</h1>
        <p>Institute of Human Resources Development — An autonomous institution established by the Government of Kerala.</p>
    </div>
</header>

<?php require __DIR__ . '/../includes/admin-subnav.php'; ?>

<main class="content" id="main-content">
    <section class="section-block card" aria-labelledby="ihrd-overview-heading">
        <h2 class="section-title" id="ihrd-overview-heading">Institute of Human Resources Development (IHRD)</h2>
        <p class="muted-text">
            The <strong>Institute of Human Resources Development (IHRD)</strong> is an autonomous educational
            organization established by the Government of Kerala in <strong>1987</strong>, with its headquarters in
            Thiruvananthapuram. IHRD was founded to advance quality education, research, and workforce readiness in
            electronics, computer technology, engineering, and applied sciences across the state.
        </p>
        <p class="muted-text">
            <strong>Model Polytechnic College, Vadakara</strong>—established in 1988—is one of the Model Polytechnic
            Colleges managed directly by IHRD, bringing AICTE-approved and Board of Technical Education (BTE) Kerala
            affiliated diploma programmes to students in North Kerala.
        </p>
    </section>

    <section class="section-block" aria-labelledby="ihrd-network-heading">
        <h2 class="section-title" id="ihrd-network-heading">Educational Network Across Kerala</h2>
        <p class="section-subtitle">IHRD operates a diverse network of technical and higher-education institutions across the state.</p>
        <div class="grid-3">
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">⚙</div>
                <h3>Model Polytechnic Colleges</h3>
                <p>Offering 3-year engineering diploma programmes focused on electronics, computers, biomedical, and electrical trades.</p>
            </article>
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">🏫</div>
                <h3>Engineering &amp; Applied Science Colleges</h3>
                <p>Operating undergraduate and postgraduate degree institutions across Kerala in engineering, IT, and management.</p>
            </article>
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">💻</div>
                <h3>Technical Schools &amp; Regional Centres</h3>
                <p>Running Technical Higher Secondary Schools, Extension Centres, and skill-development training programmes.</p>
            </article>
        </div>
    </section>

    <section class="section-block card" aria-labelledby="ihrd-link-heading">
        <h2 class="section-title" id="ihrd-link-heading">Official IHRD Resources</h2>
        <p class="muted-text">
            For statewide IHRD notifications, recruitment updates, institutional directories, and headquarters contact
            details, visit the official IHRD portal.
        </p>
        <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:18px;">
            <a class="btn btn-primary" href="https://ihrd.ac.in" target="_blank" rel="noopener noreferrer">Visit Official IHRD Website ↗</a>
            <a class="btn btn-secondary" href="../about/">About MPTC Vadakara</a>
        </div>
    </section>

    <a class="back-link" href="./">← Back to Administration</a>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
