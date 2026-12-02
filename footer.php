$f = @'
<footer>
    <div class="footer-grid">
        <div class="footer-col">
            <div class="footer-about">
                <img src="assets/college-logo.png" alt="Logo">
                <p>
                    <strong style="color:#fff">Model Polytechnic College, Vadakara</strong><br>
                    Managed by IHRD, Government of Kerala.<br>
                    Cherusseri Road, Nut Street PO, Vadakara – 673104.
                </p>
            </div>
            <div class="map-box">
                <iframe title="College location map"
                    src="https://maps.google.com/maps?q=Model+Polytechnic+College+Vadakara&t=&z=15&ie=UTF8&iwloc=&output=embed"
                    loading="lazy"></iframe>
            </div>
        </div>

        <div class="footer-col">
            <h4>Quick Links</h4>
            <ul>
                <li><a href="index.php">Home</a></li>
                <li><a href="about/">About Us</a></li>
                <li><a href="administration/">Administration</a></li>
                <li><a href="departments/">Departments</a></li>
                <li><a href="departments/workshop-labs.php">Workshops &amp; Labs</a></li>
                <li><a href="contact/">Contact Us</a></li>
            </ul>
        </div>

        <div class="footer-col">
            <h4>Departments</h4>
            <ul>
                <li><a href="departments/ce.php">Computer Engineering</a></li>
                <li><a href="departments/bme.php">Biomedical Engineering</a></li>
                <li><a href="departments/che.php">Computer Hardware</a></li>
                <li><a href="departments/eee.php">Electrical &amp; Electronics</a></li>
                <li><a href="departments/ele.php">Electronics Engineering</a></li>
            </ul>
        </div>

        <div class="footer-col">
            <h4>Location &amp; Contact</h4>
            <p>📍 Cherusseri Road, Nut Street PO,<br>Vadakara – 673104, Kerala</p>
            <p><a href="tel:04962524920">📞 0496-2524920</a></p>
            <p><a href="tel:8547005079">📱 8547005079</a></p>
            <p><a href="mailto:mptvadakara.ihrd@gmail.com">✉ mptvadakara.ihrd@gmail.com</a></p>
        </div>
    </div>
    <div class="footer-bottom">
        © <?= date('Y') ?> Model Polytechnic College, Vadakara • Managed by IHRD, Government of Kerala
    </div>
</footer>

<button class="to-top" id="toTop" aria-label="Back to top">↑</button>

<script>
    window.addEventListener('load', function () {
        var hero = document.getElementById('hero');
        if (hero) hero.classList.add('loaded');
    });

    var toggle = document.getElementById('navToggle'), links = document.getElementById('navLinks');
    toggle.addEventListener('click', function () {
        var open = links.classList.toggle('open');
        toggle.setAttribute('aria-expanded', open);
        toggle.textContent = open ? '✕' : '☰';
    });

    var toTop = document.getElementById('toTop');
    window.addEventListener('scroll', function () { toTop.classList.toggle('show', window.scrollY > 500); });
    toTop.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });

    var items = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
        }, { threshold: 0.12 });
        items.forEach(function (el, i) { el.style.transitionDelay = (i % 3) * 80 + 'ms'; io.observe(el); });
    } else { items.forEach(function (el) { el.classList.add('in'); }); }
</script>
</body>
</html>
'@
[IO.File]::WriteAllText("$PWD\includes\footer.php", $f, (New-Object Text.UTF8Encoding $false))