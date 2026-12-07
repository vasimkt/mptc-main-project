
<?php
$pageTitle = "Electronics Engineering | Model Polytechnic College, Vadakara";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>

    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f5f7f6;
            color: #26352e;
            line-height: 1.7;
        }

        .topbar {
            background: #0f3d2e;
            color: white;
            padding: 9px 7%;
            font-size: 13px;
        }

        .navbar {
            background: white;
            padding: 18px 7%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .logo {
            color: #0f3d2e;
            font-size: 21px;
            font-weight: 800;
            text-decoration: none;
        }

        .nav-links {
            display: flex;
            gap: 25px;
        }

        .nav-links a {
            color: #26352e;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .nav-links a:hover {
            color: #1a5c45;
        }

        .hero {
            padding: 75px 7%;
            background: linear-gradient(120deg, #0f3d2e, #1a5c45);
            color: white;
        }

        .hero .tag {
            display: inline-block;
            background: rgba(255,255,255,0.15);
            padding: 7px 15px;
            border-radius: 30px;
            font-size: 12px;
            letter-spacing: 1px;
            margin-bottom: 18px;
        }

        .hero h1 {
            font-family: 'Instrument Serif', serif;
            font-size: clamp(38px, 6vw, 60px);
            font-weight: 400;
            line-height: 1.15;
            margin-bottom: 15px;
        }

        .hero p {
            max-width: 700px;
            color: #dcebe3;
            font-size: 15px;
        }

        .container {
            width: 86%;
            max-width: 1200px;
            margin: 55px auto;
        }

        .section-title {
            font-family: 'Instrument Serif', serif;
            font-size: 34px;
            color: #0f3d2e;
            margin-bottom: 18px;
        }

        .content-card {
            background: white;
            padding: 35px;
            border-radius: 16px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.04);
            margin-bottom: 35px;
        }

        .content-card p {
            color: #58665e;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .gallery {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .gallery img {
            width: 100%;
            height: 250px;
            object-fit: cover;
            border-radius: 13px;
            transition: transform 0.3s ease;
        }

        .gallery img:hover {
            transform: scale(1.02);
        }

        .objectives {
            list-style: none;
        }

        .objectives li {
            padding: 12px 0 12px 30px;
            position: relative;
            color: #58665e;
            font-size: 14px;
            border-bottom: 1px solid #edf1ee;
        }

        .objectives li:last-child {
            border-bottom: none;
        }

        .objectives li::before {
            content: "✓";
            position: absolute;
            left: 0;
            color: #1a5c45;
            font-weight: 800;
        }

        .vm-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .vm-card {
            background: #e7f2ec;
            padding: 30px;
            border-radius: 15px;
        }

        .vm-card h3 {
            color: #0f3d2e;
            font-size: 21px;
            margin-bottom: 12px;
        }

        .vm-card p,
        .vm-card li {
            color: #52645a;
            font-size: 14px;
        }

        .vm-card ul {
            padding-left: 20px;
        }

        .vm-card li {
            margin-bottom: 10px;
        }

        footer {
            background: #0f3d2e;
            color: #dcebe3;
            text-align: center;
            padding: 25px 7%;
            font-size: 13px;
            margin-top: 60px;
        }

        footer a {
            color: white;
            text-decoration: none;
        }

        @media (max-width: 700px) {
            .navbar {
                flex-direction: column;
                gap: 15px;
            }

            .nav-links {
                flex-wrap: wrap;
                justify-content: center;
                gap: 15px;
            }

            .hero {
                padding: 55px 7%;
            }

            .container {
                width: 90%;
                margin: 35px auto;
            }

            .content-card {
                padding: 23px;
            }

            .gallery,
            .vm-grid {
                grid-template-columns: 1fr;
            }

            .gallery img {
                height: 220px;
            }
        }
    </style>
</head>

<body>

    <div class="topbar">
        Model Polytechnic College, Vadakara
    </div>

    <nav class="navbar">
        <a href="../index.html" class="logo">MPTC Vadakara</a>

        <div class="nav-links">
            <a href="../index.html">Home</a>
            <a href="../index.html#departments">Departments</a>
            <a href="../index.html#contact">Contact</a>
        </div>
    </nav>

    <section class="hero">
        <span class="tag">DEPARTMENT</span>
        <h1>Electronics Engineering</h1>
        <p>
            Developing technical knowledge and practical skills in electronics,
            communication systems, embedded technology and modern engineering.
        </p>
    </section>

    <main class="container">

        <section class="content-card">
            <h2 class="section-title">About the Department</h2>

            <p>
                Electronics Engineering at the polytechnic level involves designing,
                developing and testing electronic equipment used in various systems.
                The course deals with basic electronics, microprocessors, solid-state
                devices, digital and analog communication, analog integrated circuits,
                satellite communication, antennas, mobile communication and wave propagation.
            </p>

            <p>
                It also covers the manufacturing of electronic devices, circuits and
                communication equipment. Electronics diploma holders with good technical
                knowledge and practical skills can work in areas such as design,
                embedded systems, communication, hardware and networking, and programming.
            </p>

            <p>
                Since the beginning of the 20th century, electronics has become an
                essential part of modern life. Its applications continue to grow rapidly,
                and it is difficult to imagine today's world without electronic technology.
            </p>

            <p>
                Students interested in further specialization can explore areas such as
                fiber optics, instrumentation, medical electronics, robotics, mechatronics
                and remote infrastructure management. Various short-term and long-term
                courses are also available for specialization and higher studies.
            </p>

            <p>
                The curriculum also introduces core computer science concepts such as
                operating systems, databases and mobile computing, along with communication
                skills. Students develop programming knowledge in languages and platforms
                such as Java, Android and web technologies. The coursework includes
                software and hardware concepts, Java and C++, programming language theory,
                algorithm evaluation and the design of computer-based systems.
            </p>
        </section>

        <section class="content-card">
            <h2 class="section-title">Laboratories</h2>

            <div class="gallery">
                <img src="https://mptcvadakara.ac.in/images/che3.jpg" onerror="this.onerror=null;this.src='ele-image.webp';" alt="Electronics Laboratory 1">
                <img src="https://mptcvadakara.ac.in/images/che4.jpg" onerror="this.onerror=null;this.src='workshop-lab-image.webp';" alt="Electronics Laboratory 2">
                <img src="https://mptcvadakara.ac.in/images/che2.jpg" onerror="this.onerror=null;this.src='../assets/college-courtyard.png';" alt="Electronics Laboratory 3">
                <img src="https://mptcvadakara.ac.in/images/che5.jpg" onerror="this.onerror=null;this.src='../assets/college-building.webp';" alt="Electronics Laboratory 4">
            </div>
        </section>

        <section class="content-card">
            <h2 class="section-title">Objectives</h2>

            <ul class="objectives">
                <li>To provide every student with a strong conceptual foundation in the core areas of their subject.</li>

                <li>To enable students to engineer innovative solutions with accuracy, flexibility and modern engineering practices.</li>

                <li>To familiarize students with the latest developments in Electronics Engineering.</li>

                <li>To develop practical and systematic approaches to solving engineering problems.</li>

                <li>To provide students with hands-on engineering experience through laboratory courses and projects.</li>

                <li>To encourage teamwork and prepare students for professional engineering environments.</li>
            </ul>
        </section>

        <section class="vm-grid">

            <div class="vm-card">
                <h3>Department Vision</h3>

                <p>
                    To cultivate proficient technical individuals within the Department
                    of Computer Engineering, equipping them with scientific knowledge
                    and skills to tackle global challenges tailored to specific needs
                    while instilling a strong sense of social responsibility.
                </p>
            </div>

            <div class="vm-card">
                <h3>Department Mission</h3>

                <ul>
                    <li>Striving to set a benchmark for delivering high-quality education on a global scale within the department.</li>

                    <li>Establishing ongoing collaborations with industries to proactively address and overcome technological challenges.</li>

                    <li>Fostering a culture of social responsibility among students through continuous efforts and initiatives.</li>
                </ul>
            </div>

        </section>

    </main>

    <footer>
        <p>
            &copy; <?php echo date("Y"); ?> Model Polytechnic College, Vadakara.
            All Rights Reserved.
        </p>
        <p><a href="../index.html">Back to Home</a></p>
    </footer>

</body>
</html>
