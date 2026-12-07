<?php
require_once __DIR__ . '/../includes/auth.php';
startSecureSession();

if (empty($_SESSION['contact_csrf'])) {
    $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
}

$topics = [
    'general' => 'General Enquiry',
    'admissions' => 'Admissions & Diploma Programmes',
    'departments' => 'Department / Academic Information',
    'principal' => 'Principal\'s Office & Administration',
    'placement' => 'Training & Placement Cell',
    'other' => 'Other',
];

function textLength(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    if (function_exists('iconv_strlen')) {
        $len = iconv_strlen($value, 'UTF-8');
        if ($len !== false) {
            return $len;
        }
    }
    return strlen($value);
}

$values = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'topic' => '',
    'message' => '',
];
$errors = [];
$statusMessage = '';
$statusType = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $honeypot = trim((string) ($_POST['website'] ?? ''));

    if (!hash_equals($_SESSION['contact_csrf'], (string) $submittedToken)) {
        $statusType = 'error';
        $statusMessage = 'Your session expired. Please refresh the page and submit the form again.';
    } elseif ($honeypot !== '') {
        // Silently ignore automated spam submissions
        $statusType = 'success';
        $statusMessage = 'Thank you for reaching out. Your enquiry has been recorded.';
    } else {
        $values['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
        $values['email'] = trim((string) ($_POST['email'] ?? ''));
        $values['phone'] = trim((string) ($_POST['phone'] ?? ''));
        $values['topic'] = trim((string) ($_POST['topic'] ?? ''));
        $values['message'] = trim((string) ($_POST['message'] ?? ''));

        if ($values['full_name'] === '' || textLength($values['full_name']) < 2) {
            $errors['full_name'] = 'Please enter your full name (at least 2 characters).';
        } elseif (textLength($values['full_name']) > 100) {
            $errors['full_name'] = 'Full name must be 100 characters or fewer.';
        }

        if ($values['email'] === '' || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        if ($values['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $values['phone'])) {
            $errors['phone'] = 'Please enter a valid phone number (digits, spaces, +, -).';
        }

        if ($values['topic'] === '' || !array_key_exists($values['topic'], $topics)) {
            $errors['topic'] = 'Please select an enquiry topic.';
        }

        if ($values['message'] === '' || textLength($values['message']) < 10) {
            $errors['message'] = 'Please enter your message (at least 10 characters).';
        } elseif (textLength($values['message']) > 2000) {
            $errors['message'] = 'Message must be 2000 characters or fewer.';
        }

        if (empty($errors)) {
            $topicLabel = $topics[$values['topic']];
            $savedName = $values['full_name'];
            $savedEmail = $values['email'];
            $savedPhone = $values['phone'];
            $savedMsg = $values['message'];
            storeUpdate('communications', static function (array $cData) use ($savedName, $savedEmail, $savedPhone, $topicLabel, $savedMsg): array {
                $enquiries = $cData['enquiries'] ?? [];
                array_unshift($enquiries, [
                    'id' => 'enq-' . bin2hex(random_bytes(4)),
                    'full_name' => $savedName,
                    'email' => $savedEmail,
                    'phone' => $savedPhone,
                    'topic' => $topicLabel,
                    'message' => $savedMsg,
                    'created_at' => date('c'),
                ]);
                $cData['enquiries'] = array_slice($enquiries, 0, 200);
                return $cData;
            }, ['notes' => [], 'requests' => [], 'enquiries' => []]);
            recordSecurityEvent('PUBLIC_ENQUIRY_SUBMITTED', $savedEmail, "PHP contact enquiry submitted ({$topicLabel}).");
            $statusType = 'success';
            $statusMessage = sprintf(
                'Thank you, %s. Your "%s" enquiry has been saved by the college portal. For urgent queries, please contact the college office directly at 0496-2524920 or mptvadakara.ihrd@gmail.com.',
                htmlspecialchars($savedName, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($topicLabel, ENT_QUOTES, 'UTF-8')
            );
            $values = ['full_name' => '', 'email' => '', 'phone' => '', 'topic' => '', 'message' => ''];
            $_SESSION['contact_csrf'] = bin2hex(random_bytes(32));
        } else {
            $statusType = 'error';
            $statusMessage = 'Please check the highlighted fields below and try again.';
        }
    }
}

$pageTitle = 'Contact Us';
$pageDesc = 'Contact Model Polytechnic College, Vadakara — address, office phone numbers, email, campus map, and enquiry form.';
$basePath = '../';
$currentNav = 'contact';

require __DIR__ . '/../includes/header.php';
?>

<header class="page-hero">
    <div class="hero-inner">
        <ol class="breadcrumb" aria-label="Breadcrumb">
            <li><a href="../index.html">Home</a></li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Contact Us</li>
        </ol>
        <p class="eyebrow">Model Polytechnic College · Vadakara</p>
        <h1>Contact Us</h1>
        <p>Reach the college office for admissions, academic records, department enquiries, and campus visits.</p>
    </div>
</header>

<main class="content" id="main-content">
    <section class="section-block contact-layout" aria-label="Contact form and campus details">
        <div class="card">
            <h2 class="section-title" id="contact-form-heading">Send an Enquiry</h2>
            <p class="section-subtitle">Fields marked with <span class="req-mark" aria-hidden="true">*</span> are required.</p>

            <?php if ($statusMessage !== ''): ?>
                <div class="alert <?= $statusType === 'success' ? 'alert-success' : 'alert-error' ?>" role="status" aria-live="polite">
                    <?= $statusMessage ?>
                </div>
            <?php endif; ?>

            <form id="contact-form" action="" method="POST" aria-labelledby="contact-form-heading" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['contact_csrf'], ENT_QUOTES, 'UTF-8') ?>">

                <div class="honeypot" aria-hidden="true">
                    <label for="website">Website</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>

                <div class="field">
                    <label for="full_name">Full Name <span class="req-mark" aria-hidden="true">*</span></label>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        value="<?= htmlspecialchars($values['full_name'], ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="name"
                        maxlength="100"
                        minlength="2"
                        enterkeyhint="next"
                        required
                        <?= isset($errors['full_name']) ? 'aria-invalid="true"' : '' ?>
                        aria-describedby="full_name_error">
                    <span id="full_name_error" class="field-error"><?= htmlspecialchars($errors['full_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                </div>

                <div class="field">
                    <label for="email">Email Address <span class="req-mark" aria-hidden="true">*</span></label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= htmlspecialchars($values['email'], ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="email"
                        autocorrect="off"
                        autocapitalize="none"
                        spellcheck="false"
                        enterkeyhint="next"
                        required
                        <?= isset($errors['email']) ? 'aria-invalid="true"' : '' ?>
                        aria-describedby="email_error">
                    <span id="email_error" class="field-error"><?= htmlspecialchars($errors['email'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                </div>

                <div class="field">
                    <label for="phone">Phone Number (Optional)</label>
                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        value="<?= htmlspecialchars($values['phone'], ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="tel"
                        inputmode="tel"
                        maxlength="20"
                        enterkeyhint="next"
                        <?= isset($errors['phone']) ? 'aria-invalid="true"' : '' ?>
                        aria-describedby="phone_hint phone_error">
                    <span id="phone_hint" class="field-hint">Include area or country code if calling from outside India.</span>
                    <span id="phone_error" class="field-error"><?= htmlspecialchars($errors['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                </div>

                <div class="field">
                    <label for="topic">Enquiry Topic <span class="req-mark" aria-hidden="true">*</span></label>
                    <select
                        id="topic"
                        name="topic"
                        required
                        <?= isset($errors['topic']) ? 'aria-invalid="true"' : '' ?>
                        aria-describedby="topic_error">
                        <option value="">-- Select a topic --</option>
                        <?php foreach ($topics as $key => $label): ?>
                            <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $values['topic'] === $key ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span id="topic_error" class="field-error"><?= htmlspecialchars($errors['topic'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                </div>

                <div class="field">
                    <label for="message">Message <span class="req-mark" aria-hidden="true">*</span></label>
                    <textarea
                        id="message"
                        name="message"
                        minlength="10"
                        maxlength="2000"
                        required
                        <?= isset($errors['message']) ? 'aria-invalid="true"' : '' ?>
                        aria-describedby="message_hint message_error"><?= htmlspecialchars($values['message'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    <span id="message_hint" class="field-hint">Minimum 10 characters. Please include your department or course if relevant.</span>
                    <span id="message_error" class="field-error"><?= htmlspecialchars($errors['message'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                </div>

                <button type="submit" class="btn btn-primary" id="contact-submit">Send Enquiry</button>
            </form>

            <div class="notice">
                <strong>Note:</strong> Direct automated email dispatch requires configuring SMTP/mail settings on the web server. Until mail transport is configured, please use the official office email or phone numbers alongside this form for time-sensitive enquiries.
            </div>
        </div>

        <aside class="contact-list" aria-label="Official contact details">
            <div class="info-card">
                <div class="contact-item">
                    <div class="icon-badge" aria-hidden="true">📍</div>
                    <div>
                        <h3>Campus Address</h3>
                        <p>
                            Model Polytechnic College, Vadakara<br>
                            Cherusseri Road, Nut Street PO<br>
                            Vadakara – 673104, Kozhikode, Kerala
                        </p>
                    </div>
                </div>
            </div>

            <div class="info-card">
                <div class="contact-item">
                    <div class="icon-badge" aria-hidden="true">📞</div>
                    <div>
                        <h3>Phone Numbers</h3>
                        <p>Office Landline: <a href="tel:04962524920">0496-2524920</a></p>
                        <p>Mobile / Enquiry: <a href="tel:8547005079">8547005079</a></p>
                    </div>
                </div>
            </div>

            <div class="info-card">
                <div class="contact-item">
                    <div class="icon-badge" aria-hidden="true">✉</div>
                    <div>
                        <h3>Official Email</h3>
                        <p><a href="mailto:mptvadakara.ihrd@gmail.com">mptvadakara.ihrd@gmail.com</a></p>
                        <p>Governing Body: Institute of Human Resources Development (IHRD), Govt. of Kerala</p>
                    </div>
                </div>
            </div>

            <div class="info-card">
                <div class="contact-item">
                    <div class="icon-badge" aria-hidden="true">🕒</div>
                    <div>
                        <h3>Office Hours</h3>
                        <p>Monday to Friday (excluding public holidays). Please call the college office before visiting for specific administrative services or document verification.</p>
                    </div>
                </div>
            </div>
        </aside>
    </section>

    <section class="section-block" aria-labelledby="map-heading">
        <h2 class="section-title" id="map-heading">Campus Location</h2>
        <p class="section-subtitle">Model Polytechnic College, Cherusseri Road, Nut Street PO, Vadakara.</p>
        <div class="map-embed">
            <iframe
                title="Google Map showing Model Polytechnic College, Vadakara"
                src="https://maps.google.com/maps?q=Model+Polytechnic+College+Vadakara&t=&z=15&ie=UTF8&iwloc=&output=embed"
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"></iframe>
        </div>
        <a class="back-link" href="../index.html">← Back to Home</a>
    </section>
</main>

<script>
    (function () {
        const form = document.getElementById('contact-form');
        const submitBtn = document.getElementById('contact-submit');
        if (!form) return;

        const rules = {
            full_name: (el) => {
                const v = el.value.trim();
                if (v.length < 2) return 'Please enter your full name (at least 2 characters).';
                return '';
            },
            email: (el) => {
                const v = el.value.trim();
                if (!v || !el.checkValidity()) return 'Please enter a valid email address.';
                return '';
            },
            phone: (el) => {
                const v = el.value.trim();
                if (v && !/^[0-9+\-\s()]{7,20}$/.test(v)) {
                    return 'Please enter a valid phone number (digits, spaces, +, -).';
                }
                return '';
            },
            topic: (el) => {
                if (!el.value) return 'Please select an enquiry topic.';
                return '';
            },
            message: (el) => {
                const v = el.value.trim();
                if (v.length < 10) return 'Please enter your message (at least 10 characters).';
                return '';
            }
        };

        const validateField = (fieldName) => {
            const input = form.elements[fieldName];
            const errorEl = document.getElementById(fieldName + '_error');
            if (!input || !errorEl || !rules[fieldName]) return true;

            const message = rules[fieldName](input);
            errorEl.textContent = message;
            if (message) {
                input.setAttribute('aria-invalid', 'true');
                return false;
            }
            input.removeAttribute('aria-invalid');
            return true;
        };

        Object.keys(rules).forEach((name) => {
            const input = form.elements[name];
            if (!input) return;

            let touched = false;
            input.addEventListener('blur', () => {
                touched = true;
                validateField(name);
            });

            input.addEventListener('input', () => {
                if (touched || input.getAttribute('aria-invalid') === 'true') {
                    if (!rules[name](input)) {
                        validateField(name);
                    }
                }
            });
        });

        form.addEventListener('submit', (event) => {
            let firstInvalid = null;
            Object.keys(rules).forEach((name) => {
                const ok = validateField(name);
                if (!ok && !firstInvalid) {
                    firstInvalid = form.elements[name];
                }
            });

            if (firstInvalid) {
                event.preventDefault();
                firstInvalid.focus();
                return;
            }

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Sending...';
            }
        });
    })();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
