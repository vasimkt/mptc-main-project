<?php
$basePath = $basePath ?? '../';
?>
    <footer>
        <div class="footer-grid">
            <div class="footer-col">
                <div class="footer-about">
                    <img src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>assets/college-logo.png" alt="Model Polytechnic College Logo">
                    <p>
                        <strong style="color:#fff">Model Polytechnic College, Vadakara</strong><br>
                        Managed by IHRD, Government of Kerala.<br>
                        Cherusseri Road, Nut Street PO, Vadakara – 673104.
                    </p>
                </div>
            </div>

            <div class="footer-col">
                <h4>Quick Links</h4>
                <ul>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>index.html">Home</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>resources.php">Question Banks &amp; Notes</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>about/">About Us</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>administration/">Administration</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/">Departments</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>contact/">Contact Us</a></li>
                </ul>
            </div>

            <div class="footer-col">
                <h4>Departments</h4>
                <ul>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/ce.php">Computer Engineering</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/bme.php">Biomedical Engineering</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/che.php">Computer Hardware</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/eee.php">Electrical &amp; Electronics</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/ele.php">Electronics Engineering</a></li>
                    <li><a href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>departments/workshop-lab.php">Workshop Labs</a></li>
                </ul>
            </div>

            <div class="footer-col footer-contact">
                <h4>Location &amp; Contact</h4>
                <p>📍 Cherusseri Road, Nut Street PO,<br>Vadakara – 673104, Kerala</p>
                <p>📞 <a href="tel:04962524920">0496-2524920</a></p>
                <p>📱 <a href="tel:8547005079">8547005079</a></p>
                <p>✉ <a href="mailto:mptvadakara.ihrd@gmail.com">mptvadakara.ihrd@gmail.com</a></p>
            </div>
        </div>

        <div class="footer-bottom">
            © <?= date('Y') ?> Model Polytechnic College, Vadakara • Managed by IHRD, Government of Kerala
        </div>
    </footer>

    <script>
        (function () {
            const toggle = document.getElementById('menu-toggle');
            const navList = document.getElementById('primary-nav-list');
            if (!toggle || !navList) return;

            toggle.addEventListener('click', () => {
                const isOpen = navList.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', String(isOpen));
            });
        })();
    </script>
</body>

</html>
