<?php
$pageTitle = 'Staff Club';
$pageDesc = 'Staff Club at Model Polytechnic College, Vadakara — fellowship, welfare activities, and campus community events.';
$basePath = '../';
$currentNav = 'administration';
$currentSubNav = 'staff-club';

require __DIR__ . '/../includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="../index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li><a href="./">Administration</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Staff Club</li>
        </ol>
        <p class="eyebrow">Administration · Staff Community</p>
        <h1>Staff Club</h1>
        <p>Promoting fellowship, mutual support, and cultural vitality among teaching and non-teaching staff.</p>
    </div>
</header>

<?php require __DIR__ . '/../includes/admin-subnav.php'; ?>

<main class="content" id="main-content">
    <section class="section-block card" aria-labelledby="staff-club-about-heading">
        <h2 class="section-title" id="staff-club-about-heading">About the Staff Club</h2>
        <p class="muted-text">
            The Staff Club of Model Polytechnic College, Vadakara brings together faculty members, workshop instructors,
            and administrative staff across all departments. It serves as a collegial platform to strengthen workplace
            camaraderie, organize cultural gatherings, and coordinate staff welfare initiatives.
        </p>
        <p class="muted-text">
            By nurturing a collaborative and supportive campus culture, the Staff Club contributes to a positive
            environment for both staff and students.
        </p>
    </section>

    <section class="section-block" aria-labelledby="staff-activities-heading">
        <h2 class="section-title" id="staff-activities-heading">Activities &amp; Initiatives</h2>
        <p class="section-subtitle">Regular programmes coordinated by the Staff Club committee.</p>
        <div class="grid-3">
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">🎉</div>
                <h3>Cultural &amp; Festive Gatherings</h3>
                <p>Organizing Onam, annual staff get-togethers, and campus celebrations that unite all departments.</p>
            </article>
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">💐</div>
                <h3>Felicitations &amp; Farewells</h3>
                <p>Honouring retiring colleagues, welcoming new faculty and staff, and celebrating academic milestones.</p>
            </article>
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">🤍</div>
                <h3>Staff Welfare &amp; Recreation</h3>
                <p>Coordinating staff welfare support, excursions, and friendly sports or recreational events.</p>
            </article>
        </div>
    </section>

    <section class="section-block" aria-labelledby="staff-committee-heading">
        <h2 class="section-title" id="staff-committee-heading">Office Bearers Structure</h2>
        <div class="table-wrap">
            <table class="data-table">
                <caption>Staff Club Committee Roles</caption>
                <thead>
                    <tr>
                        <th scope="col">Position</th>
                        <th scope="col">Role Summary</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>President</strong></td>
                        <td>Leads meetings and oversees Staff Club initiatives alongside the Principal and senior staff.</td>
                    </tr>
                    <tr>
                        <td><strong>Secretary</strong></td>
                        <td>Coordinates events, circulars, and communication across teaching and non-teaching wings.</td>
                    </tr>
                    <tr>
                        <td><strong>Joint Secretary</strong></td>
                        <td>Assists in event logistics, hospitality, and departmental coordination.</td>
                    </tr>
                    <tr>
                        <td><strong>Treasurer</strong></td>
                        <td>Maintains club membership records and transparent accounts for Staff Club programmes.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <div class="notice">
        <strong>Note:</strong> Update this page with the current academic year's Staff Club office bearers and upcoming event notices from the college office.
    </div>
    <a class="back-link" href="./">← Back to Administration</a>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
