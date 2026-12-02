<?php
$pageTitle = 'Organization Chart';
$pageDesc = 'Institutional organization chart of Model Polytechnic College, Vadakara under IHRD, Government of Kerala.';
$basePath = '../';
$currentNav = 'administration';
$currentSubNav = 'org-chart';

require __DIR__ . '/../includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="../index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li><a href="./">Administration</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Organization Chart</li>
        </ol>
        <p class="eyebrow">Administration · Governance Structure</p>
        <h1>Organization Chart</h1>
        <p>Reporting hierarchy and operational structure of Model Polytechnic College, Vadakara.</p>
    </div>
</header>

<?php require __DIR__ . '/../includes/admin-subnav.php'; ?>

<main class="content" id="main-content">
    <section class="section-block" aria-labelledby="org-chart-heading">
        <h2 class="section-title" id="org-chart-heading">Institutional Hierarchy</h2>
        <p class="section-subtitle">Academic, administrative, and student-support divisions functioning under the Principal.</p>

        <div class="org-tree">
            <div class="org-level">
                <div class="org-node org-node-top">
                    <h3>Government of Kerala &amp; IHRD</h3>
                    <p>Director, Institute of Human Resources Development (Thiruvananthapuram) • BTE Kerala / AICTE Norms</p>
                </div>
                <div class="org-connector" aria-hidden="true"></div>
                <div class="org-node">
                    <h3>Principal</h3>
                    <p>Head of Institution — Academic &amp; Administrative Authority</p>
                </div>
                <div class="org-connector" aria-hidden="true"></div>
            </div>

            <div class="org-branches">
                <section class="org-node" aria-label="Academic Departments">
                    <h3>Academic Wing</h3>
                    <p>Heads of Departments (HoDs)</p>
                    <ul class="org-branch-list">
                        <li>Computer Engineering (CE)</li>
                        <li>Biomedical Engineering (BME)</li>
                        <li>Computer Hardware Engineering (CHE)</li>
                        <li>Electrical &amp; Electronics Engg (EEE)</li>
                        <li>Electronics Engineering (ELE)</li>
                        <li>Central Workshop &amp; General Sections</li>
                    </ul>
                </section>

                <section class="org-node" aria-label="Administrative Office and Facilities">
                    <h3>Administrative &amp; Support Office</h3>
                    <p>Ministerial &amp; Facility Operations</p>
                    <ul class="org-branch-list">
                        <li>College Office &amp; Accounts Section</li>
                        <li>Student Records &amp; Scholarships</li>
                        <li>Central Library &amp; Reading Room</li>
                        <li>Campus Infrastructure &amp; Maintenance</li>
                    </ul>
                </section>

                <section class="org-node" aria-label="Committees and Student Support">
                    <h3>Committees &amp; Associations</h3>
                    <p>Institutional Bodies &amp; Welfare</p>
                    <ul class="org-branch-list">
                        <li>Parents &amp; Teachers Association (PTA)</li>
                        <li>Training &amp; Placement Cell</li>
                        <li>Staff Club</li>
                        <li>Student Grievance &amp; Anti-Ragging Cells</li>
                    </ul>
                </section>
            </div>
        </div>
    </section>

    <div class="notice">
        <strong>Note:</strong> This chart outlines the standard functional structure of the polytechnic college. Confirm exact committee names, office-in-charge designations, and current Heads of Departments with the college office before publishing.
    </div>
    <a class="back-link" href="./">← Back to Administration</a>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>
