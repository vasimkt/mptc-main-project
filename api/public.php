<?php
/**
 * Public & Portal-Bridge JSON API for Model Polytechnic College, Vadakara React SPA.
 * Connects directly to the existing PHP store & academic domain helpers without leaking sensitive user data.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/db_sync.php';

ensureSeedData();
startSecureSession();
$dbPdo = dbSyncGetPdo();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$action = strtolower(trim((string) ($_GET['action'] ?? 'overview')));
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

function jsonOut(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Simple per-key fixed-window limiter for unauthenticated endpoints.
 */
function publicRateLimit(string $key, int $maxAttempts, int $windowSeconds): bool
{
    $now = time();
    $allowed = true;
    storeUpdate('rate_limits', static function (array $limits) use ($key, $maxAttempts, $windowSeconds, $now, &$allowed): array {
        $buckets = $limits['buckets'] ?? [];
        $bucket = $buckets[$key] ?? ['attempts' => 0, 'first_attempt' => $now, 'locked_until' => 0];
        if (($now - (int) $bucket['first_attempt']) > $windowSeconds) {
            $bucket = ['attempts' => 0, 'first_attempt' => $now, 'locked_until' => 0];
        }
        $bucket['attempts'] = (int) $bucket['attempts'] + 1;
        if ($bucket['attempts'] > $maxAttempts) {
            $allowed = false;
        }
        $buckets[$key] = $bucket;
        return ['buckets' => $buckets];
    }, ['buckets' => []]);
    return $allowed;
}

function getDepartmentShowcaseMeta(): array
{
    return [
        'BM' => [
            'code' => 'BM',
            'slug' => 'bme',
            'php_href' => 'departments/bme.php',
            'image' => 'departments/bme-image.webp',
            'title' => 'Biomedical Engineering',
            'tagline' => 'Connecting engineering and medical science to improve healthcare through technology, instrumentation, and clinical systems.',
            'highlights' => ['Medical Instrumentation', 'Diagnostic & Imaging Equipment', 'Biosignal Processing', 'Hospital Maintenance'],
        ],
        'CT' => [
            'code' => 'CT',
            'slug' => 'ce',
            'php_href' => 'departments/ce.php',
            'image' => 'departments/ce-image.webp',
            'title' => 'Computer Engineering',
            'tagline' => 'Building the future through software development, databases, operating systems, computer networks, and modern web technologies.',
            'highlights' => ['Software Engineering', 'DBMS & Web Programming', 'Operating Systems & Linux', 'Computer Networks & IoT'],
        ],
        'CG' => [
            'code' => 'CG',
            'slug' => 'che',
            'php_href' => 'departments/che.php',
            'image' => 'departments/che-image.webp',
            'title' => 'Computer Science & Hardware',
            'tagline' => 'Exploring computer architecture, microprocessor systems, hardware maintenance, cloud administration, and cybersecurity.',
            'highlights' => ['Microprocessor Systems', 'Hardware & Networking', 'Cloud & Linux Admin', 'Cybersecurity Fundamentals'],
        ],
        'EL' => [
            'code' => 'EL',
            'slug' => 'ele',
            'php_href' => 'departments/ele.php',
            'image' => 'departments/ele-image.webp',
            'title' => 'Electronics Engineering',
            'tagline' => 'Developing technical mastery in analog & digital electronics, communication systems, microcontrollers, and industrial automation.',
            'highlights' => ['Analog & Digital Circuits', 'Microcontrollers & Embedded C', 'PCB Prototyping', 'Industrial Automation'],
        ],
        'EE' => [
            'code' => 'EE',
            'slug' => 'eee',
            'php_href' => 'departments/eee.php',
            'image' => 'departments/eee-image.webp',
            'title' => 'Electrical & Electronics Engg',
            'tagline' => 'Building practical engineering skills in electrical machines, power systems, power electronics, EVs, and renewable energy.',
            'highlights' => ['AC & DC Machines', 'Power Electronics & Drives', 'Switchgear & Protection', 'Electric & Hybrid Vehicles'],
        ],
        'WORKSHOP' => [
            'code' => 'WORKSHOP',
            'slug' => 'workshop',
            'php_href' => 'departments/workshop-lab.php',
            'image' => 'departments/workshop-lab-image.webp',
            'title' => 'Workshop & Central Labs',
            'tagline' => 'Practical learning spaces for hands-on training, precision measurement, fabrication, electrical wiring, and safety.',
            'highlights' => ['Machine & Tool Practice', 'Fitting & Assembly', 'Electrical Practice', 'Measurement & Safety'],
        ],
    ];
}

function resolveDashboardRedirect(array $user): string
{
    return match ($user['role'] ?? '') {
        'admin' => 'admin/dashboard.php',
        'teacher' => 'teacher/dashboard.php',
        'student' => 'student/dashboard.php',
        'parent' => 'parent/dashboard.php',
        default => 'index.html',
    };
}

if ($action === 'session') {
    $user = currentAuthUser();
    jsonOut([
        'ok' => true,
        'authenticated' => $user !== null,
        'user' => $user ? [
            'role' => (string) ($user['role'] ?? ''),
            'faculty_role' => (string) ($user['faculty_role'] ?? ''),
            'name' => (string) ($user['name'] ?? ''),
            'identifier' => (string) ($user['identifier'] ?? ''),
            'dashboard_url' => resolveDashboardRedirect($user),
        ] : null,
        'csrf_token' => getCsrfToken(),
    ]);
}

if ($action === 'overview') {
    $academics = storeRead('academics', []);
    $users = storeRead('users', ['students' => [], 'teachers' => []]);
    $materials = getStudyMaterials();
    $driveLinks = getDriveHubLinks();
    $deptNames = getDepartmentNames($academics);
    $metaMap = getDepartmentShowcaseMeta();

    $totalSubjects = 0;
    $deptCards = [];
    foreach ($metaMap as $code => $meta) {
        $subs = $code === 'WORKSHOP' ? [] : ($academics['subjects'][$code] ?? []);
        $labs = $code === 'WORKSHOP' ? ($academics['labs'] ?? []) : getDepartmentLabs($code, $academics);
        $totalSubjects += count($subs);
        $deptCards[] = [
            'code' => $code,
            'slug' => $meta['slug'],
            'name' => $deptNames[$code] ?? $meta['title'],
            'tagline' => $meta['tagline'],
            'image' => $meta['image'],
            'php_href' => $meta['php_href'],
            'highlights' => $meta['highlights'],
            'subject_count' => count($subs),
            'lab_count' => count($labs),
        ];
    }

    // Include any extra HOD-created departments dynamically
    foreach ($deptNames as $dCode => $dName) {
        if (!isset($metaMap[$dCode])) {
            $subs = $academics['subjects'][$dCode] ?? [];
            $labs = getDepartmentLabs($dCode, $academics);
            $totalSubjects += count($subs);
            $deptCards[] = [
                'code' => $dCode,
                'slug' => strtolower($dCode),
                'name' => $dName,
                'tagline' => 'AICTE-approved and BTE Kerala affiliated engineering diploma department.',
                'image' => 'assets/college-building.webp',
                'php_href' => 'departments/',
                'highlights' => ['Core Engineering Theory', 'Practical Laboratories', 'Project & Seminar'],
                'subject_count' => count($subs),
                'lab_count' => count($labs),
            ];
        }
    }

    $user = currentAuthUser();
    $dbStats = [];
    if ($dbPdo instanceof PDO) {
        try {
            $dbStats = [
                'students' => (int) $dbPdo->query('SELECT COUNT(*) FROM students')->fetchColumn(),
                'faculty'  => (int) $dbPdo->query('SELECT COUNT(*) FROM teachers')->fetchColumn(),
                'subjects' => (int) $dbPdo->query('SELECT COUNT(*) FROM subjects')->fetchColumn(),
                'labs'     => (int) $dbPdo->query('SELECT COUNT(*) FROM labs')->fetchColumn(),
                'materials'=> (int) $dbPdo->query('SELECT COUNT(*) FROM study_materials')->fetchColumn(),
            ];
        } catch (Throwable $ignored) {
            $dbStats = [];
        }
    }

    jsonOut([
        'ok' => true,
        'college' => [
            'name' => 'Model Polytechnic College, Vadakara',
            'short_name' => 'MPTC Vadakara',
            'managed_by' => 'Institute of Human Resources Development (IHRD), Govt. of Kerala',
            'affiliation' => 'Board of Technical Education (BTE), Kerala · Approved by AICTE',
            'established' => 1988,
            'address' => 'Cherusseri Road, Nut Street PO, Vadakara – 673104, Kozhikode, Kerala',
            'phone' => '0496-2524920',
            'mobile' => '8547005079',
            'email' => 'mptvadakara.ihrd@gmail.com',
        ],
        'database' => [
            'connected' => $dbPdo instanceof PDO,
            'driver' => 'mysql',
        ],
        'stats' => [
            'departments' => count($deptNames),
            'students' => $dbStats['students'] ?? count($users['students'] ?? []),
            'faculty' => $dbStats['faculty'] ?? count($users['teachers'] ?? []),
            'subjects' => !empty($dbStats['subjects']) ? $dbStats['subjects'] : $totalSubjects,
            'labs' => !empty($dbStats['labs']) ? $dbStats['labs'] : count($academics['labs'] ?? []),
            'materials' => max((int) ($dbStats['materials'] ?? 0), count($materials)),
        ],
        'drive_links' => $driveLinks,
        'departments' => $deptCards,
        'materials' => array_slice($materials, 0, 6),
        'period_slots' => array_values(getPeriodSlots()),
        'session' => $user ? [
            'authenticated' => true,
            'role' => (string) ($user['role'] ?? ''),
            'faculty_role' => (string) ($user['faculty_role'] ?? ''),
            'name' => (string) ($user['name'] ?? ''),
            'dashboard_url' => resolveDashboardRedirect($user),
        ] : ['authenticated' => false],
    ]);
}

if ($action === 'materials') {
    $academics = storeRead('academics', []);
    $dept = trim((string) ($_GET['dept'] ?? ''));
    $sem = (int) ($_GET['sem'] ?? 0);
    $type = trim((string) ($_GET['type'] ?? ''));
    $q = trim((string) ($_GET['q'] ?? ''));

    $items = getStudyMaterials([
        'department' => $dept,
        'semester' => $sem,
        'type' => $type,
        'q' => $q,
    ]);

    jsonOut([
        'ok' => true,
        'drive_links' => getDriveHubLinks(),
        'departments' => getDepartmentNames($academics),
        'items' => $items,
    ]);
}

if ($action === 'department') {
    $rawCode = strtolower(trim((string) ($_GET['code'] ?? 'ct')));
    $slugToCode = [
        'bm' => 'BM', 'bme' => 'BM',
        'ct' => 'CT', 'ce' => 'CT',
        'cg' => 'CG', 'che' => 'CG',
        'el' => 'EL', 'ele' => 'EL',
        'ee' => 'EE', 'eee' => 'EE',
        'workshop' => 'WORKSHOP', 'workshop-lab' => 'WORKSHOP',
    ];
    $code = $slugToCode[$rawCode] ?? strtoupper($rawCode);
    $academics = storeRead('academics', []);
    $metaMap = getDepartmentShowcaseMeta();
    $deptNames = getDepartmentNames($academics);

    if (!isset($metaMap[$code]) && !isset($deptNames[$code])) {
        jsonOut(['ok' => false, 'message' => 'Department not found.'], 404);
    }

    $meta = $metaMap[$code] ?? [
        'code' => $code,
        'slug' => strtolower($code),
        'php_href' => 'departments/',
        'image' => 'assets/college-building.webp',
        'title' => $deptNames[$code] ?? $code,
        'tagline' => 'Three-year AICTE-approved Engineering Diploma programme affiliated to BTE Kerala.',
        'highlights' => ['Core Theory', 'Practical Labs', 'Projects & Seminars'],
    ];

    $subjects = $code === 'WORKSHOP' ? [] : ($academics['subjects'][$code] ?? []);
    $labs = $code === 'WORKSHOP' ? ($academics['labs'] ?? []) : getDepartmentLabs($code, $academics);
    $materials = $code === 'WORKSHOP' ? getStudyMaterials(['type' => 'Lab Manual']) : getStudyMaterials(['department' => $code]);
    $allUsers = storeRead('users', ['teachers' => []]);
    $deptFaculty = [];
    foreach ($allUsers['teachers'] ?? [] as $t) {
        if (!($t['active'] ?? true)) {
            continue;
        }
        if (normalizeDeptCode((string) ($t['department'] ?? '')) === $code) {
            $deptFaculty[] = [
                'name' => (string) ($t['full_name'] ?? $t['name'] ?? ''),
                'role' => normalizeFacultyRole((string) ($t['role'] ?? 'Teacher')),
                'designation' => (string) ($t['designation'] ?? ''),
            ];
        }
    }

    jsonOut([
        'ok' => true,
        'department' => [
            'code' => $code,
            'slug' => $meta['slug'],
            'name' => $deptNames[$code] ?? $meta['title'],
            'tagline' => $meta['tagline'],
            'image' => $meta['image'],
            'php_href' => $meta['php_href'],
            'highlights' => $meta['highlights'],
        ],
        'subjects' => array_values($subjects),
        'labs' => array_values($labs),
        'materials' => array_values($materials),
        'faculty' => $deptFaculty,
    ]);
}

if ($action === 'contact' && $method === 'POST') {
    $raw = file_get_contents('php://input');
    $input = is_string($raw) && $raw !== '' ? json_decode($raw, true) : $_POST;
    if (!is_array($input)) {
        $input = $_POST;
    }

    $csrf = (string) ($input['csrf_token'] ?? '');
    if (!verifyCsrfToken($csrf)) {
        jsonOut(['ok' => false, 'message' => 'Security token expired. Please refresh and submit again.'], 403);
    }

    $honeypot = trim((string) ($input['website'] ?? ''));
    if ($honeypot !== '') {
        jsonOut(['ok' => true, 'message' => 'Thank you for reaching out. Your enquiry has been recorded.']);
    }

    // Throttle: at most 5 enquiries per IP every 10 minutes.
    if (!publicRateLimit('contact|' . clientIpAddress(), 5, 600)) {
        jsonOut(['ok' => false, 'message' => 'Too many enquiries from this network. Please wait a few minutes and try again.'], 429);
    }

    $fullName = trim((string) ($input['full_name'] ?? ''));
    $email = trim((string) ($input['email'] ?? ''));
    $phone = trim((string) ($input['phone'] ?? ''));
    $topic = substr(trim((string) ($input['topic'] ?? 'General Enquiry')), 0, 120);
    $message = trim((string) ($input['message'] ?? ''));

    $errors = [];
    if (strlen($fullName) < 2 || strlen($fullName) > 100) {
        $errors['full_name'] = 'Please enter your full name (2–100 characters).';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
        $errors['phone'] = 'Please enter a valid phone number.';
    }
    if (strlen($message) < 10 || strlen($message) > 2000) {
        $errors['message'] = 'Please enter a message (10–2000 characters).';
    }

    if (!empty($errors)) {
        jsonOut(['ok' => false, 'message' => 'Please review the highlighted fields.', 'errors' => $errors], 422);
    }

    $savedEnquiry = [
        'id' => 'enq-' . bin2hex(random_bytes(4)),
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone,
        'topic' => $topic,
        'message' => $message,
        'created_at' => date('c'),
    ];
    storeUpdate('communications', static function (array $cData) use ($savedEnquiry): array {
        $enquiries = $cData['enquiries'] ?? [];
        array_unshift($enquiries, $savedEnquiry);
        $cData['enquiries'] = array_slice($enquiries, 0, 200);
        return $cData;
    }, ['notes' => [], 'requests' => [], 'enquiries' => []]);

    dbRunSync(static function (PDO $pdo) use ($savedEnquiry): void {
        dbSyncPublicEnquiry($pdo, $savedEnquiry);
    });

    recordSecurityEvent('PUBLIC_ENQUIRY_SUBMITTED', $email, "Public enquiry received ({$topic}).");
    jsonOut([
        'ok' => true,
        'message' => "Thank you, {$fullName}. Your enquiry has been recorded by the college portal. For urgent office enquiries, call 0496-2524920.",
    ]);
}

jsonOut(['ok' => false, 'message' => 'Unsupported API action.'], 400);
