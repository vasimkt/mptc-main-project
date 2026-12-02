<?php
$pageTitle = 'Parents & Teachers Association';
$pageDesc = 'Parents & Teachers Association (PTA) at Model Polytechnic College, Vadakara — objectives, committee structure, and collaboration.';
$basePath = '../';
$currentNav = 'administration';
$currentSubNav = 'pta';

$committeeRoles = [
    ['role' => 'President', 'designation' => 'Principal (Ex-officio)', 'status' => 'Confirm incumbent with college office'],
    ['role' => 'Vice President', 'designation' => 'Elected Parent Representative', 'status' => 'Updated annually at PTA General Body'],
    ['role' => 'Secretary', 'designation' => 'Faculty Representative', 'status' => 'Nominated / elected for current academic year'],
    ['role' => 'Joint Secretary', 'designation' => 'Parent / Faculty Representative', 'status' => 'Updated annually at PTA General Body'],
    ['role' => 'Treasurer', 'designation' => 'Faculty / Office Representative', 'status' => 'Updated annually at PTA General Body'],
    ['role' => 'Executive Members', 'designation' => 'Department Faculty &amp; Parent Representatives', 'status' => 'Representation across diploma programmes'],
];

require __DIR__ . '/../includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="../index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li><a href="./">Administration</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Parents &amp; Teachers Association</li>
        </ol>
        <p class="eyebrow">Administration · Campus Partnership</p>
        <h1>Parents &amp; Teachers Association (PTA)</h1>
        <p>Working together to support academic excellence, student welfare, and campus facilities at MPTC Vadakara.</p>
    </div>
</header>

<?php require __DIR__ . '/../includes/admin-subnav.php'; ?>

<main class="content" id="main-content">
    <section class="section-block card" aria-labelledby="pta-about-heading">
        <h2 class="section-title" id="pta-about-heading">About the PTA</h2>
        <p class="muted-text">
            The Parents &amp; Teachers Association (PTA) of Model Polytechnic College, Vadakara provides an active forum
            for parents and faculty members to collaborate on the academic progress, discipline, and overall well-being of
            students.
        </p>
        <p class="muted-text">
            Through periodic class-wise parent meetings and general body sessions, the PTA helps strengthen
            communication between families and departments while supporting co-curricular and student-friendly campus
            initiatives.
        </p>
    </section>

    <section class="section-block" aria-labelledby="pta-objectives-heading">
        <h2 class="section-title" id="pta-objectives-heading">Key Objectives</h2>
        <p class="section-subtitle">Core areas where the PTA collaborates with college leadership.</p>
        <div class="grid-3">
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">📈</div>
                <h3>Academic Monitoring</h3>
                <p>Encouraging regular attendance, internal assessment awareness, and constructive parent-faculty feedback.</p>
            </article>
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">🌱</div>
                <h3>Student Welfare</h3>
                <p>Supporting student mentoring, campus amenities, and recognition of academic and co-curricular achievements.</p>
            </article>
            <article class="info-card">
                <div class="icon-badge" aria-hidden="true">🏛</div>
                <h3>Campus Development</h3>
                <p>Partnering with the college administration to enhance shared student spaces and learning infrastructure.</p>
            </article>
        </div>
    </section>

    <section class="section-block" aria-labelledby="pta-committee-heading">
        <h2 class="section-title" id="pta-committee-heading">Executive Committee Structure</h2>
        <p class="section-subtitle">Standard office-bearer roles elected or nominated during the annual PTA General Body meeting.</p>

        <div class="table-wrap">
            <table class="data-table">
                <caption>PTA Executive Committee Roles</caption>
                <thead>
                    <tr>
                        <th scope="col">Office Role</th>
                        <th scope="col">Representation</th>
                        <th scope="col">Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($committeeRoles as $row): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['role'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= $row['designation'] ?></td>
                            <td><?= htmlspecialchars($row['status'], ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:24px;">
            <a class="btn btn-primary" href="../login/parent-login.php">Parent Portal Login</a>
            <a class="btn btn-secondary" href="../contact/">Contact PTA / College Office</a>
        </div>
    </section>

    <div class="notice">
        <strong>Note:</strong> Names and contact details of the current academic year's PTA Executive Committee members should be confirmed with the college office before publishing.
    </div>
    <a class="back-link" href="./">← Back to Administration</a>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
