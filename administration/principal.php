
<?php
$pageTitle = "Principal's Desk";
$pageDesc = "Meet the Principal of Model Polytechnic College, Vadakara, and read the message from the Principal.";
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

        <p class="eyebrow">Administration · Institutional Leadership</p>

        <h1>Principal's Desk</h1>

        <p>
            Leadership, vision and a commitment to quality
            technical education.
        </p>

    </div>
</header>

<?php require __DIR__ . '/../includes/admin-subnav.php'; ?>

<main class="content" id="main-content">

    <!-- Principal Profile -->
    <section class="section-block card" aria-labelledby="principal-profile-heading">

        <h2 class="section-title" id="principal-profile-heading">
            Our Principal
        </h2>

        <div class="principal-profile">

            <div class="principal-image">
                <img
                    src="../assets/principal.jpg"
                    alt="Deepa M Kuruvilla, Principal of Model Polytechnic College, Vadakara"
                    onerror="this.onerror=null;this.src='../assets/college-building.webp';"
                    loading="lazy"
                >
            </div>

            <div class="principal-details">

                <p class="eyebrow">Principal</p>

                <h2>Deepa M Kuruvilla</h2>

                <p class="muted-text">
                    Model Polytechnic College, Vadakara
                </p>

                <div class="principal-contact">

                    <p>
                        <strong>Address</strong><br>
                        Model Polytechnic College Vadakara,<br>
                        Cherusseri Road, Nut Street P.O.,<br>
                        Kozhikode District,<br>
                        Kerala – 673104
                    </p>

                    <p>
                        <strong>Phone</strong><br>
                        <a href="tel:04962524920">0496-2524920</a>
                    </p>

                    <p>
                        <strong>Mobile</strong><br>
                        <a href="tel:8547005079">8547005079</a>
                    </p>

                    <p>
                        <strong>Email</strong><br>
                        <a href="mailto:mptvadakara.ihrd@gmail.com">
                            mptvadakara.ihrd@gmail.com
                        </a>
                    </p>

                </div>

            </div>

        </div>

    </section>

    <!-- Principal Message -->
    <section class="section-block card" aria-labelledby="principal-message-heading">

        <h2 class="section-title" id="principal-message-heading">
            Message from the Principal
        </h2>

        <div class="principal-message">

            <p class="muted-text">
                It gives me immense pleasure to extend my warm greetings
                to all from our institution. We believe every student
                carries the promise of a bright future. Our college is
                committed to providing quality technical education that
                equips students with practical skills, strong values,
                and the confidence to face the challenges of a rapidly
                evolving world.
            </p>

            <p class="muted-text">
                At our institution, we believe that education goes beyond
                textbooks. We focus on nurturing innovation, critical
                thinking, and hands-on learning through modern laboratories,
                experienced faculty, and industry-oriented training.
                Our aim is to develop competent professionals who
                contribute positively to society and the nation.
            </p>

            <p class="muted-text">
                We encourage our students to make the most of the
                opportunities available, be it academics, co-curricular
                activities, or skill development programs. Discipline,
                dedication, and continuous learning are the pillars
                of success, and we strive to instill these qualities
                in every student.
            </p>

            <p class="muted-text">
                Together, let us build a future driven by knowledge,
                integrity, and excellence. I believe that when we dream
                together, it is the beginning of a reality of success.
            </p>

            <p class="muted-text">
                Wishing you all success and excellence in your
                educational journey!
            </p>

        </div>

        <div class="principal-signature">
            <strong>Deepa M Kuruvilla</strong>
            <span>Principal</span>
            <span>Model Polytechnic College, Vadakara</span>
        </div>

    </section>

    <a class="back-link" href="./">
        ← Back to Administration
    </a>

</main>

<style>
    .principal-profile {
        display: grid;
        grid-template-columns: 280px 1fr;
        gap: 35px;
        align-items: start;
    }

    .principal-image img {
        display: block;
        width: 100%;
        height: 350px;
        object-fit: cover;
        object-position: top;
        border-radius: 14px;
        background: #e7f2ec;
    }

    .principal-details h2 {
        font-size: 28px;
        margin: 5px 0 10px;
        color: var(--primary, #0f3d2e);
    }

    .principal-contact {
        margin-top: 22px;
        display: grid;
        gap: 16px;
    }

    .principal-contact p {
        line-height: 1.7;
    }

    .principal-contact strong {
        display: inline-block;
        margin-bottom: 3px;
    }

    .principal-contact a {
        color: var(--primary, #0f3d2e);
        text-decoration: none;
    }

    .principal-contact a:hover {
        text-decoration: underline;
    }

    .principal-message p {
        line-height: 1.9;
        margin-bottom: 18px;
    }

    .principal-signature {
        border-top: 1px solid #e5ebe7;
        padding-top: 20px;
        margin-top: 25px;
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .principal-signature strong {
        color: var(--primary, #0f3d2e);
        font-size: 18px;
    }

    .principal-signature span {
        color: #718078;
        font-size: 14px;
    }

    @media (max-width: 700px) {
        .principal-profile {
            grid-template-columns: 1fr;
            gap: 22px;
        }

        .principal-image img {
            max-width: 300px;
            height: 320px;
            margin: auto;
        }
    }
</style>

<?php require __DIR__ . '/../includes/footer.php'; ?>
