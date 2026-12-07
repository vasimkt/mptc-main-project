<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Workshop Labs | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #f5f7f6; --card: #fff; --ink: #1a1a1a;
            --muted: #5c6b64; --line: #dde5e1; --accent: #1a5c45;
            --accent-dark: #0f3d2e; --accent-soft: #e7f2ec;
            --orange: #e67e22; --shadow: 0 4px 20px rgba(0,0,0,.06);
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter',system-ui,sans-serif; background: var(--bg); color: var(--ink); line-height: 1.6; }
        .top-bar { background: var(--accent-dark); color: #d4e8df; font-size: 13px; padding: 8px 5vw; display:flex; justify-content:space-between; flex-wrap:wrap; gap:8px; }
        .top-bar a { color:#d4e8df; text-decoration:none; }
        .navbar { background:#fff; border-bottom:1px solid var(--line); padding:0 5vw; min-height:74px; display:flex; align-items:center; justify-content:space-between; gap:20px; position:sticky; top:0; z-index:100; box-shadow:0 2px 12px rgba(0,0,0,.05); }
        .nav-brand { display:flex; align-items:center; gap:12px; text-decoration:none; color:var(--ink); font-weight:700; }
        .nav-brand img { width:50px; height:50px; object-fit:contain; border-radius:50%; border:1px solid var(--line); padding:3px; background:#fff; }
        .nav-brand small { display:block; font-size:12px; font-weight:500; color:var(--accent); }
        .nav-links { display:flex; list-style:none; gap:4px; align-items:center; flex-wrap:wrap; }
        .nav-links a { display:block; padding:10px 13px; font-size:14px; font-weight:500; color:#333; text-decoration:none; border-radius:8px; }
        .nav-links a:hover { background:var(--accent-soft); color:var(--accent); }
        .page-hero { background:linear-gradient(120deg,rgba(15,61,46,.96),rgba(26,92,69,.88)),url("../assets/college-building.webp") center/cover; color:#fff; padding:76px 5vw; }
        .hero-inner,.content { max-width:1100px; margin:0 auto; }
        .eyebrow { color:#a8d4c0; font-size:13px; font-weight:700; letter-spacing:.12em; text-transform:uppercase; margin-bottom:12px; }
        .page-hero h1 { font-family:'Instrument Serif',Georgia,serif; font-size:clamp(36px,5vw,58px); line-height:1.1; margin-bottom:16px; }
        .page-hero p { max-width:680px; color:#d7e9e0; font-size:16px; }
        .content { padding:56px 5vw 70px; }
        .intro { background:#fff; border:1px solid var(--line); border-radius:16px; padding:28px; box-shadow:var(--shadow); margin-bottom:30px; }
        .section-title { font-family:'Instrument Serif',Georgia,serif; color:var(--accent-dark); font-size:32px; margin-bottom:10px; }
        .intro p,.info-card p { color:var(--muted); font-size:14.5px; }
        .info-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:22px; margin-top:24px; }
        .info-card { background:var(--card); border:1px solid var(--line); border-radius:15px; padding:24px; box-shadow:var(--shadow); }
        .icon { width:48px; height:48px; display:grid; place-items:center; border-radius:12px; background:var(--accent-soft); color:var(--accent); font-size:23px; margin-bottom:16px; }
        .info-card h3 { font-size:17px; margin-bottom:8px; }
        .notice { margin-top:28px; padding:18px 20px; border-left:4px solid var(--orange); background:#fff8ef; color:#6c4b2c; border-radius:8px; font-size:13.5px; }
        .back-link { display:inline-block; margin-top:28px; color:var(--accent); font-weight:700; text-decoration:none; }
        .back-link:hover { text-decoration:underline; }
        footer { background:var(--accent-dark); color:#c5d4cd; padding:28px 5vw; text-align:center; font-size:13px; }
        @media(max-width:800px) { .info-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } .navbar { align-items:flex-start; flex-direction:column; padding:12px 5vw; } }
        @media(max-width:560px) { .info-grid { grid-template-columns:1fr; } .page-hero { padding:56px 5vw; } .intro { padding:22px; } .nav-links a { padding:8px 9px; } }
    </style>
</head>
<body>
    <div class="top-bar">
        <div>Institute of Human Resources Development (Govt. of Kerala)</div>
        <div><a href="tel:04962524920">☎ 0496-2524920</a> | <a href="mailto:mptvadakara.ihrd@gmail.com">✉ mptvadakara.ihrd@gmail.com</a></div>
    </div>

    <nav class="navbar">
        <a href="../index.html" class="nav-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo">
            <span>Model Polytechnic College<small>Vadakara</small></span>
        </a>
        <ul class="nav-links">
            <li><a href="../index.html">Home</a></li>
            <li><a href="../index.html#departments">Departments</a></li>
            <li><a href="../contact/">Contact Us</a></li>
            <li><a href="../about/">About Us</a></li>
        </ul>
    </nav>

    <header class="page-hero">
        <div class="hero-inner">
            <p class="eyebrow">Model Polytechnic College · Vadakara</p>
            <h1>Workshop Labs</h1>
            <p>Practical learning, technical skills and hands-on experience are important parts of engineering education.</p>
        </div>
    </header>

    <main class="content">
        <section class="intro">
            <h2 class="section-title">About Workshop Labs</h2>
            <p>Workshop learning helps students connect classroom concepts with practical work. It introduces students to tools, equipment, safe working practices, measurement, fabrication and basic maintenance skills. The activities and facilities available at the college may vary according to the programme and academic schedule.</p>
        </section>

        <h2 class="section-title">Practical Learning Areas</h2>
        <div class="info-grid">
            <article class="info-card"><div class="icon" aria-hidden="true">⚙</div><h3>Machine and Tool Practice</h3><p>Introduction to workshop tools, machine operations, measurement and basic manufacturing concepts.</p></article>
            <article class="info-card"><div class="icon" aria-hidden="true">🔧</div><h3>Fitting and Assembly</h3><p>Practice with hand tools, marking, measuring, fitting operations and component assembly.</p></article>
            <article class="info-card"><div class="icon" aria-hidden="true">⚡</div><h3>Electrical Practice</h3><p>Basic electrical connections, wiring concepts, testing procedures and electrical safety.</p></article>
            <article class="info-card"><div class="icon" aria-hidden="true">🛠</div><h3>Fabrication Skills</h3><p>Understanding fabrication methods, materials, workshop processes and safe tool handling.</p></article>
            <article class="info-card"><div class="icon" aria-hidden="true">📏</div><h3>Measurement and Inspection</h3><p>Using measuring instruments and learning accuracy, dimensions, tolerances and inspection basics.</p></article>
            <article class="info-card"><div class="icon" aria-hidden="true">🦺</div><h3>Workshop Safety</h3><p>Learning personal protective equipment, safe operating procedures, housekeeping and hazard awareness.</p></article>
        </div>

        <div class="notice"><strong>Workshop Curriculum:</strong> First-year and core diploma laboratory batches rotate across Mechanical Fitting, Machining, Smithy/Foundry, Carpentry, Electrical Wiring, and Metrology workstations under certified instructors and workshop safety supervision.</div>
        <a class="back-link" href="../index.html#departments">← Back to Departments</a>
    </main>

    <footer>© <?= date('Y') ?> Model Polytechnic College, Vadakara · Managed by IHRD, Government of Kerala</footer>
</body>
</html>
