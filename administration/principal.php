<?php
$pageTitle = 'Principal';
$pageDesc = 'Principal\'s Office and message at Model Polytechnic College, Vadakara.';
$basePath = '../';
$currentNav = 'administration';
$currentSubNav = 'principal';

require __DIR__ . '/../includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="../index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li><a href="./">Administration</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Principal</li>
        </ol>
        <p class="eyebrow">Administration · Leadership</p>
        <h1>Office of the Principal</h1>
        <p>Academic leadership, institutional governance, and student development at Model Polytechnic College, Vadakara.</p>
    </div>
</header>

<?php require __DIR__ . '/../includes/admin-subnav.php'; ?>

<main class="content" id="main-content">
    <section class="section-block principal-layout" aria-label="Principal profile and message">
        <aside class="profile-card">
            <div class="avatar-placeholder" aria-hidden="true">👤</div>
            <h2 style="font-size:20px; color:var(--ink);">The Principal</h2>
            <span class="profile-role">Head of Institution</span>
            <p class="muted-text" style="margin-top:14px; font-size:13.5px;">
                Model Polytechnic College, Vadakara<br>
                Managed by IHRD, Govt. of Kerala
            </p>
            <hr style="border:0; border-top:1px solid var(--line); margin:16px 0;">
            <p style="font-size:13.5px; color:var(--muted);">
                <strong>Office Phone:</strong><br>
                <a href="tel:04962524920" style="color:var(--accent-dark); text-decoration:none; font-weight:600;">0496-2524920</a>
            </p>
            <p style="font-size:13.5px; color:var(--muted); margin-top:8px;">
                <strong>Email:</strong><br>
                <a href="mailto:mptvadakara.ihrd@gmail.com" style="color:var(--accent-dark); text-decoration:none; font-weight:600;">mptvadakara.ihrd@gmail.com</a>
            </p>
        </aside>

        <article class="card">
            <h2 class="section-title">Principal's Message</h2>
            <p class="muted-text">
                Welcome to Model Polytechnic College, Vadakara. Established in 1988 under the Institute of Human
                Resources Development (IHRD), Government of Kerala, our institution is committed to delivering accessible,
                practice-oriented technical education that empowers diploma students to build rewarding careers.
            </p>
            <p class="muted-text">
                Across our five diploma programmes and workshop laboratories, we emphasize strong engineering
                fundamentals, hands-on laboratory training, ethical conduct, and continuous engagement with evolving
                technologies. Together with our dedicated faculty, staff, and parents, we strive to create a supportive
                campus environment where students grow both technically and personally.
            </p>
            <p class="muted-text">
                We welcome prospective students, parents, alumni, and industry partners to connect with our departments
                and administrative office.
            </p>
        </article>
    </section>

    <section class="section-block" aria-labelledby="responsibilities-heading">
        <h2 class="section-title" id="responsibilities-heading">Key Responsibilities</h2>
        <p class="section-subtitle">Core academic and administrative functions overseen by the Principal's Office.</p>
        <div class="grid-3">
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">📘</div>
                <h3>Academic Oversight</h3>
                <p>Coordinating curriculum delivery, laboratory training, and BTE Kerala academic schedules across all five departments.</p>
            </article>
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">⚖</div>
                <h3>IHRD &amp; Regulatory Compliance</h3>
                <p>Liaising with IHRD headquarters, Directorate of Technical Education (DTE), and AICTE on institutional standards.</p>
            </article>
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">🤝</div>
                <h3>Student Welfare &amp; Campus Bodies</h3>
                <p>Serving as President of the PTA, guiding student support cells, placement activities, and campus governance.</p>
            </article>
        </div>
    </section>

    <div class="notice">
        <strong>Note:</strong> Update this page with the current incumbent Principal's name, academic qualifications, and official portrait verified by the college office before publishing live.
    </div>
    <a class="back-link" href="./">← Back to Administration</a>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
