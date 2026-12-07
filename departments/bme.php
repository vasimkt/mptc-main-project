
<?php
$pageTitle = "Biomedical Engineering | Model Polytechnic College, Vadakara";
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>

    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --bg: #f5f7f6;
            --card: #ffffff;
            --ink: #1a1a1a;
            --muted: #5c6b64;
            --line: #dde5e1;
            --accent: #1a5c45;
            --accent-dark: #0f3d2e;
            --accent-soft: #e7f2ec;
            --orange: #e67e22;
            --shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', system-ui, sans-serif;
            background: var(--bg);
            color: var(--ink);
            line-height: 1.6;
        }

        /* TOP BAR */
        .top-bar {
            background: var(--accent-dark);
            color: #d4e8df;
            font-size: 13px;
            padding: 8px 5vw;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }

        .top-bar a {
            color: #d4e8df;
            text-decoration: none;
        }

        /* NAVBAR */
        .navbar {
            background: #fff;
            border-bottom: 1px solid var(--line);
            padding: 0 5vw;
            min-height: 74px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.05);
        }

        .nav-brand {
            text-decoration: none;
            color: var(--ink);
            font-weight: 700;
            font-size: 15.5px;
            line-height: 1.3;
        }

        .nav-brand small {
            display: block;
            font-size: 12px;
            font-weight: 500;
            color: var(--accent);
        }

        .nav-links {
            display: flex;
            list-style: none;
            gap: 4px;
            align-items: center;
        }

        .nav-links a {
            display: block;
            padding: 10px 14px;
            font-size: 14px;
            font-weight: 500;
            color: #333;
            text-decoration: none;
            border-radius: 8px;
            transition: 0.2s;
        }

        .nav-links a:hover {
            background: var(--accent-soft);
            color: var(--accent);
        }

        /* HERO */
        .hero {
            background: linear-gradient(110deg, #0f3d2e, #1a5c45);
            min-height: 330px;
            display: flex;
            align-items: center;
            padding: 60px 5vw;
            position: relative;
            overflow: hidden;
        }

        .hero::after {
            content: "";
            position: absolute;
            width: 350px;
            height: 350px;
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 50%;
            right: 8%;
            top: -100px;
            box-shadow: 0 0 0 35px rgba(255,255,255,0.025),
                        0 0 0 70px rgba(255,255,255,0.025);
        }

        .hero-content {
            max-width: 1200px;
            width: 100%;
            margin: auto;
            position: relative;
            z-index: 2;
        }

        .eyebrow {
            color: #a8d4c0;
            font-size: 13px;
            font-weight: 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            margin-bottom: 12px;
        }

        .hero h1 {
            font-family: 'Instrument Serif', Georgia, serif;
            font-size: clamp(38px, 5vw, 58px);
            color: #fff;
            margin-bottom: 14px;
            line-height: 1.15;
        }

        .hero p {
            color: #c5ddd1;
            max-width: 650px;
            font-size: 15.5px;
        }

        /* MAIN CONTENT */
        .container {
            max-width: 1200px;
            margin: auto;
            padding: 55px 5vw 70px;
        }

        .section {
            margin-bottom: 45px;
        }

        .section-heading {
            font-family: 'Instrument Serif', Georgia, serif;
            font-size: 30px;
            color: var(--accent-dark);
            margin-bottom: 18px;
            line-height: 1.2;
        }

        .section-heading::after {
            content: "";
            display: block;
            width: 55px;
            height: 3px;
            background: var(--orange);
            margin-top: 10px;
            border-radius: 5px;
        }

        .intro-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 28px;
            box-shadow: var(--shadow);
        }

        .intro-card p {
            color: var(--muted);
            font-size: 14.5px;
            line-height: 1.9;
            margin-bottom: 14px;
        }

        .intro-card p:last-child {
            margin-bottom: 0;
        }

        /* PHOTO GALLERY */
        .gallery {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .gallery-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 14px;
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: 0.25s;
        }

        .gallery-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 30px rgba(0,0,0,0.1);
        }

        .gallery-card img {
            width: 100%;
            height: 260px;
            display: block;
            object-fit: cover;
            transition: transform 0.4s;
        }

        .gallery-card:hover img {
            transform: scale(1.04);
        }

        .gallery-caption {
            padding: 14px 18px;
            color: var(--accent-dark);
            font-size: 14px;
            font-weight: 600;
        }

        /* OBJECTIVES */
        .objectives-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 28px;
            box-shadow: var(--shadow);
        }

        .objectives-list {
            list-style: none;
        }

        .objectives-list li {
            position: relative;
            padding: 12px 12px 12px 34px;
            color: var(--muted);
            font-size: 14px;
            border-bottom: 1px solid var(--line);
        }

        .objectives-list li:last-child {
            border-bottom: none;
        }

        .objectives-list li::before {
            content: "✓";
            position: absolute;
            left: 5px;
            top: 12px;
            color: var(--accent);
            font-weight: 700;
        }

        /* VISION AND MISSION */
        .vm-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 22px;
        }

        .vm-card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 28px;
            box-shadow: var(--shadow);
            border-top: 4px solid var(--accent);
        }

        .vm-card h3 {
            color: var(--accent-dark);
            font-size: 20px;
            margin-bottom: 14px;
            font-family: 'Instrument Serif', Georgia, serif;
        }

        .vm-card p {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.9;
        }

        .vm-card ul {
            padding-left: 20px;
            color: var(--muted);
            font-size: 14px;
        }

        .vm-card li {
            padding: 5px 0;
            line-height: 1.7;
        }

        /* FOOTER */
        footer {
            background: var(--accent-dark);
            color: #c5d4cd;
            padding: 25px 5vw;
            text-align: center;
            font-size: 13px;
        }

        footer a {
            color: #a8d4c0;
            text-decoration: none;
        }

        /* RESPONSIVE */
        @media (max-width: 700px) {
            .navbar {
                padding: 14px 5vw;
                align-items: flex-start;
                flex-direction: column;
                gap: 10px;
            }

            .nav-links {
                flex-wrap: wrap;
            }

            .nav-links a {
                padding: 8px 10px;
                font-size: 12px;
            }

            .hero {
                min-height: 280px;
                padding: 45px 5vw;
            }

            .gallery,
            .vm-grid {
                grid-template-columns: 1fr;
            }

            .gallery-card img {
                height: 230px;
            }

            .container {
                padding-top: 40px;
            }

            .intro-card,
            .objectives-card,
            .vm-card {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

    <!-- TOP BAR -->
    <div class="top-bar">
        <span>Model Polytechnic College, Vadakara</span>
        <span><a href="https://mptcvadakara.ac.in/">Official College Website</a></span>
    </div>

    <!-- NAVBAR -->
    <nav class="navbar">
        <a href="../index.html" class="nav-brand">
            MODEL POLYTECHNIC COLLEGE
            <small>Vadakara, Kerala</small>
        </a>

        <ul class="nav-links">
            <li><a href="../index.html">Home</a></li>
            <li><a href="../index.html#departments">Departments</a></li>
            <li><a href="../index.html#about">About</a></li>
            <li><a href="../index.html#contact">Contact</a></li>
        </ul>
    </nav>

    <!-- HERO -->
    <section class="hero">
        <div class="hero-content">
            <div class="eyebrow">Department of Engineering</div>
            <h1>Biomedical Engineering</h1>
            <p>
                Connecting engineering and medical science to improve healthcare
                through technology, innovation and research.
            </p>
        </div>
    </section>

    <main class="container">

        <!-- ABOUT DEPARTMENT -->
        <section class="section">
            <h2 class="section-heading">About the Department</h2>

            <div class="intro-card">
                <p>
                    In the beginning of the polytechnic, we had a Medical Electronics
                    branch. From 2015 onwards, the branch was renamed as Biomedical
                    Engineering, with a modification in the syllabus.
                </p>

                <p>
                    In this diploma course, students gain a strong foundation in
                    electronics. They study Basic Electronics, Electrical Engineering,
                    Electronic Circuits, Linear Integrated Circuits, Digital Electronics
                    and Communication Engineering.
                </p>

                <p>
                    The syllabus also includes various imaging technologies,
                    therapeutic equipment, diagnostic equipment, analytical equipment,
                    and the basics of hardware and networking.
                </p>

                <p>
                    Candidates completing this course can work as biomedical engineers
                    or service technicians in hospitals and biomedical equipment
                    agencies. Many Biomedical Engineering alumni are working in
                    organizations manufacturing biomedical equipment.
                </p>

                <p>
                    Like other diploma courses, short-term and long-term courses are
                    also available for Biomedical Engineering diploma holders.
                    Biomedical Engineering focuses on advances that improve human
                    health and healthcare at all levels.
                </p>
            </div>
        </section>

        <!-- LAB GALLERY -->
        <section class="section">
            <h2 class="section-heading">Biomedical Laboratories</h2>

            <div class="gallery">

                <div class="gallery-card">
                    <img src="https://mptcvadakara.ac.in/images/bio-1.jpg"
                         onerror="this.onerror=null;this.src='bme-image.webp';"
                         alt="Biomedical Lab 1" loading="lazy">
                    <div class="gallery-caption">Biomedical Lab 1</div>
                </div>

                <div class="gallery-card">
                    <img src="https://mptcvadakara.ac.in/images/bm2.jpg"
                         onerror="this.onerror=null;this.src='workshop-lab-image.webp';"
                         alt="Biomedical Lab 2" loading="lazy">
                    <div class="gallery-caption">Biomedical Lab 2</div>
                </div>

                <div class="gallery-card">
                    <img src="https://mptcvadakara.ac.in/images/bm3.jpeg"
                         onerror="this.onerror=null;this.src='../assets/college-courtyard.png';"
                         alt="Biomedical Students at Work" loading="lazy">
                    <div class="gallery-caption">Biomedical Students at Work</div>
                </div>

                <div class="gallery-card">
                    <img src="https://mptcvadakara.ac.in/images/bm4.jpg"
                         onerror="this.onerror=null;this.src='../assets/college-building.webp';"
                         alt="Biomedical Lab 3" loading="lazy">
                    <div class="gallery-caption">Biomedical Lab 3</div>
                </div>

            </div>
        </section>

        <!-- OBJECTIVES -->
        <section class="section">
            <h2 class="section-heading">Department Objectives</h2>

            <div class="objectives-card">
                <ul class="objectives-list">
                    <li>
                        Apply principles of science, engineering design and material
                        science to medicine and biology for healthcare purposes.
                    </li>

                    <li>
                        Understand the design and applications of sophisticated
                        medical equipment, including diagnostic and therapeutic
                        machines and lifesaving devices.
                    </li>

                    <li>
                        Learn the fundamental principles of operation and functioning
                        of analytical and diagnostic equipment.
                    </li>

                    <li>
                        Encourage students to explore research technologies that
                        contribute to new medical solutions and improved healthcare
                        standards.
                    </li>

                    <li>
                        Prepare students for careers as design engineers, marketing
                        professionals, biomedical engineers, research engineers and
                        quality control engineers in government and private firms.
                    </li>
                </ul>
            </div>
        </section>

        <!-- VISION AND MISSION -->
        <section class="section">
            <h2 class="section-heading">Department Vision & Mission</h2>

            <div class="vm-grid">

                <div class="vm-card">
                    <h3>Department Vision</h3>
                    <p>
                        To cater quality biomedical engineers who bridge the gap
                        between medical science and engineering and to impart
                        research excellence and innovation for providing solutions
                        to healthcare problems which can enhance the quality of life.
                    </p>
                </div>

                <div class="vm-card">
                    <h3>Department Mission</h3>
                    <ul>
                        <li>
                            To develop knowledge, technical skills, innovation and
                            analytical thinking in Biomedical Engineering.
                        </li>

                        <li>
                            To encourage learning skills and implement technical
                            ideas for professional development in the biomedical field.
                        </li>

                        <li>
                            To cultivate socially responsible engineers with high
                            professional ethics.
                        </li>

                        <li>
                            To nurture entrepreneurial ability among students.
                        </li>
                    </ul>
                </div>

            </div>
        </section>

    </main>

    <!-- FOOTER -->
    <footer>
        <p>
            &copy; <?php echo date("Y"); ?>
            Model Polytechnic College, Vadakara.
            All Rights Reserved.
        </p>
        <p>
            <a href="../index.html">Back to Home</a>
        </p>
    </footer>

</body>
</html>
