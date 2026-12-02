$i = @'
<?php
$pageTitle = 'Model Polytechnic College, Vadakara';
$active    = 'home';

$departments = [
    ['code' => 'BME', 'name' => 'Biomedical Engineering', 'img' => 'bme',
     'desc' => 'Bridging engineering principles with medical instrumentation, clinical equipment maintenance, and healthcare technology.',
     'link' => 'departments/bme.php'],
    ['code' => 'CE',  'name' => 'Computer Engineering', 'img' => 'ce',
     'desc' => 'Core software development, databases, operating systems, computer networks, mobile computing, and AI fundamentals.',
     'link' => 'departments/ce.php'],
    ['code' => 'CHE', 'name' => 'Computer Hardware Engineering', 'img' => 'che',
     'desc' => 'Computer architecture, microprocessor systems, hardware maintenance, networking infrastructure, and embedded computing.',
     'link' => 'departments/che.php'],
    ['code' => 'ELE', 'name' => 'Electronics Engineering', 'img' => 'ele',
     'desc' => 'Analog & digital electronics, communication systems, VLSI, microcontrollers, and industrial automation.',
     'link' => 'departments/ele.php'],
    ['code' => 'EEE', 'name' => 'Electrical & Electronics Engg', 'img' => 'eee',
     'desc' => 'Power systems, electrical machines, power electronics, control systems, and renewable energy applications.',
     'link' => 'departments/eee.php'],
];

include 'includes/header.php';
?>

<!-- HERO -->
<section class="hero" id="hero">
    <div class="hero-bg">
        <img src="assets/college-building.webp" alt="College Building" class="left">
        <img src="assets/college-courtyard.png" alt="College Courtyard" class="right">
    </div>
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <p class="eyebrow">Model Polytechnic College · Vadakara</p>
        <h1>Welcome to Model Polytechnic College</h1>
        <p class="sub">Affiliated to Board of Technical Education, Kerala.<br>Cherusseri Road, Nut Street PO, Vadakara – 673104</p>
        <div class="hero-cta">
            <a href="#departments" class="btn btn-primary">Explore Departments</a>
            <a href="departments/workshop-labs.php" class="btn btn-ghost">Workshops &amp; Labs</a>
        </div>
    </div>
    <div class="floating-buildings" aria-hidden="true">
        <div class="float-card"><img src="assets/college-building.webp" alt=""></div>
        <div class="float-card"><img src="assets/college-courtyard.png" alt=""></div>
        <div class="float-card"><img src="assets/image.png" alt=""></div>
        <div class="float-card"><img src="assets/image%20copy.png" alt=""></div>
    </div>
</section>

<!-- STATS -->
<div class="stats reveal">
    <div class="stat"><b>5</b><span>Diploma Programmes</span></div>
    <div class="stat"><b>4+</b><span>Workshops &amp; Labs</span></div>
    <div class="stat"><b>IHRD</b><span>Govt. of Kerala</span></div>
    <div class="stat"><b>BTE</b><span>Kerala Affiliated</span></div>
</div>

<!-- DEPARTMENTS -->
<section class="section" id="departments">
    <div class="section-header">
        <h2>Our Departments</h2>
        <p>Explore the diploma programmes offered at Model Polytechnic College, Vadakara</p>
    </div>

    <div class="dept-grid">
        <?php foreach ($departments as $d): ?>
        <a href="<?= $d['link'] ?>" class="dept-card reveal">
            <div class="dept-image">
                <img src="departments/<?= $d['img'] ?>-image.webp" alt="<?= htmlspecialchars($d['name']) ?>"
                     loading="lazy" onerror="this.onerror=null;this.src='departments/<?= $d['img'] ?>-image.jpg'">
                <span class="dept-badge"><?= $d['code'] ?></span>
            </div>
            <div class="dept-body">
                <h3><?= htmlspecialchars($d['name']) ?></h3>
                <p><?= htmlspecialchars($d['desc']) ?></p>
                <span class="dept-link">View Department &amp; Faculty →</span>
            </div>
        </a>
        <?php endforeach; ?>

        <!-- WORKSHOPS & LABS (right of EEE) -->
        <a href="departments/workshop-labs.php" class="dept-card lab-card reveal">
            <div class="lab-mosaic" aria-hidden="true">
                <div><i>🎨</i>Graphics Lab</div>
                <div><i>💻</i>Computer Lab</div>
                <div><i>🪚</i>Carpentry</div>
                <div><i>🔌</i>Electronics &amp; IoT</div>
            </div>
            <div class="dept-body">
                <span class="dept-badge">LABS</span>
                <h3>Workshops &amp; Labs</h3>
                <p>High-quality, hands-on labs for every student: graphics, computer, carpentry and electronics (IoT, microcontrollers, digital computing fundamentals).</p>
                <span class="dept-link">Explore Workshops &amp; Labs →</span>
            </div>
        </a>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
'@
[IO.File]::WriteAllText("$PWD\index.php", $i, (New-Object Text.UTF8Encoding $false))