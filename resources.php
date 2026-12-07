<?php
require_once __DIR__ . '/includes/academics.php';

ensureSeedData();
$academics = storeRead('academics', []);
$depts = getDepartmentNames($academics);
$driveLinks = getDriveHubLinks();

$selDept = !empty($_GET['dept']) ? normalizeDeptCode((string) $_GET['dept']) : '';
$selSem = (int) ($_GET['sem'] ?? 0);
$selType = trim((string) ($_GET['type'] ?? ''));
$query = trim((string) ($_GET['q'] ?? ''));

$materials = getStudyMaterials([
    'department' => $selDept,
    'semester' => $selSem,
    'type' => $selType,
    'q' => $query,
]);

$pageTitle = 'Question Banks & Study Notes';
$pageDesc = 'Browse and download BTE Kerala diploma question banks, lecture notes, and lab manuals for Model Polytechnic College, Vadakara via Google Drive and OneDrive.';
$basePath = './';
$currentNav = 'resources';

require __DIR__ . '/includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Question Banks &amp; Notes</li>
        </ol>
        <p class="eyebrow">Academic Resource Sharing · Google Drive &amp; OneDrive</p>
        <h1>Question Banks &amp; Study Notes</h1>
        <p>Department-wise lecture notes, BTE previous question papers, and lab manuals shared by MPTC Vadakara faculty. Students can view and download materials anytime.</p>
        <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:20px;">
            <a class="btn btn-primary" href="<?= htmlspecialchars($driveLinks['google_drive'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" style="background:#fff; color:#0f3d2e;">
                Open Google Drive Repository ↗
            </a>
            <a class="btn btn-secondary" href="<?= htmlspecialchars($driveLinks['onedrive'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" style="background:rgba(255,255,255,0.14); color:#fff; border:1px solid rgba(255,255,255,0.35);">
                Open OneDrive Repository ↗
            </a>
            <a class="btn btn-secondary" href="login/teacher-login.php" style="background:rgba(230,126,34,0.92); color:#fff; border:none;">
                Faculty: Upload Materials →
            </a>
        </div>
    </div>
</header>

<main class="content" id="main-content">
    <section class="section-block card" aria-labelledby="filter-heading">
        <h2 class="section-title" id="filter-heading">Filter Study Materials</h2>
        <search>
            <form method="GET" action="resources.php" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px; align-items:end;">
                <div>
                    <label for="res-dept" style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;">Department</label>
                    <select id="res-dept" name="dept" style="width:100%; min-height:44px; padding:8px 10px; border:1.5px solid #96a89f; border-radius:10px; font:inherit;">
                        <option value="">All Departments</option>
                        <?php foreach ($depts as $code => $name): ?>
                            <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $selDept === $code ? 'selected' : '' ?>>
                                <?= htmlspecialchars($code . ' — ' . $name, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="res-sem" style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;">Semester</label>
                    <select id="res-sem" name="sem" style="width:100%; min-height:44px; padding:8px 10px; border:1.5px solid #96a89f; border-radius:10px; font:inherit;">
                        <option value="0">All Semesters</option>
                        <?php for ($s = 1; $s <= 6; $s++): ?>
                            <option value="<?= $s ?>" <?= $selSem === $s ? 'selected' : '' ?>>Semester <?= $s ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div>
                    <label for="res-type" style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;">Material Type</label>
                    <select id="res-type" name="type" style="width:100%; min-height:44px; padding:8px 10px; border:1.5px solid #96a89f; border-radius:10px; font:inherit;">
                        <option value="">All Types</option>
                        <?php foreach (['Question Bank', 'Study Notes', 'Lab Manual', 'Solved Paper'] as $tOpt): ?>
                            <option value="<?= $tOpt ?>" <?= $selType === $tOpt ? 'selected' : '' ?>><?= $tOpt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="res-q" style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;">Keyword / Subject Code</label>
                    <input type="search" id="res-q" name="q" value="<?= htmlspecialchars($query, ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 6131C, DBMS..." style="width:100%; min-height:44px; padding:8px 12px; border:1.5px solid #96a89f; border-radius:10px; font:inherit;">
                </div>
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn btn-primary" style="min-height:44px;">Search</button>
                    <a class="btn btn-secondary" href="resources.php" style="min-height:44px; display:inline-flex; align-items:center;">Reset</a>
                </div>
            </form>
        </search>
    </section>

    <section class="section-block" aria-labelledby="materials-list-heading">
        <h2 class="section-title" id="materials-list-heading">Available Question Banks &amp; Notes (<?= count($materials) ?>)</h2>
        <p class="section-subtitle">Click View / Download to open the shared Google Drive or OneDrive document.</p>

        <?php if (empty($materials)): ?>
            <div class="card">
                <p class="muted-text">No study materials match your current filter. Try clearing the filters or open the main Google Drive / OneDrive folders above.</p>
            </div>
        <?php else: ?>
            <div class="grid-3">
                <?php foreach ($materials as $mat): ?>
                    <article class="info-card" style="display:flex; flex-direction:column; justify-content:space-between; gap:14px;">
                        <div>
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                                <span style="font-size:11.5px; font-weight:700; padding:3px 9px; border-radius:999px; background:var(--accent-soft); color:var(--accent-dark);">
                                    <?= htmlspecialchars((string) ($mat['type'] ?? 'Notes'), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                                <span style="font-size:11.5px; font-weight:600; padding:3px 9px; border-radius:999px; background:#eff6ff; color:#1d4ed8;">
                                    <?= htmlspecialchars((string) ($mat['provider'] ?? 'Google Drive'), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                            <h3 style="margin-bottom:6px;"><?= htmlspecialchars((string) ($mat['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h3>
                            <p style="font-size:12.5px; font-weight:600; color:var(--accent); margin-bottom:8px;">
                                <?= htmlspecialchars(($mat['department'] ?? '') . ' · Semester ' . ($mat['semester'] ?? '') . (!empty($mat['subject_code']) ? ' · ' . $mat['subject_code'] : ''), ENT_QUOTES, 'UTF-8') ?>
                            </p>
                            <?php if (!empty($mat['description'])): ?>
                                <p style="font-size:13.5px; color:var(--muted); margin-bottom:10px;"><?= htmlspecialchars((string) $mat['description'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                            <div style="font-size:12px; font-weight:600; color:var(--accent-dark); background:var(--accent-soft); padding:6px 10px; border-radius:8px; border:1px solid #cce0d5;">
                                👩‍🏫 <?= htmlspecialchars(formatStudyMaterialUploaderRemark($mat), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; border-top:1px solid var(--line); padding-top:12px;">
                            <small style="color:var(--muted);"><?= htmlspecialchars(substr((string) ($mat['created_at'] ?? ''), 0, 10) ?: 'Shared Resource', ENT_QUOTES, 'UTF-8') ?></small>
                            <a class="btn btn-primary" href="<?= htmlspecialchars((string) ($mat['url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" style="padding:8px 14px; font-size:13px;">
                                View / Download ↗
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
