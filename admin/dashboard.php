<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academics.php';
require_once __DIR__ . '/../includes/db_sync.php';

ensureSeedData();
$auth = requireAuth('admin', 'login.php');
$cspNonce = base64_encode(random_bytes(16));
sendSecurityHeaders($cspNonce);

$dbConnErr = null;
$syncPdo = dbSyncGetPdo($dbConnErr);
if ($syncPdo && empty($_SESSION['mptc_initial_db_synced'])) {
    dbSyncAllFromStores($syncPdo);
    $_SESSION['mptc_initial_db_synced'] = true;
}

function getMptcFiveDepartments(): array
{
    return [
        'BM' => 'Biomedical Engineering',
        'CT' => 'Computer Engineering',
        'CG' => 'Computer Science and Technology',
        'EL' => 'Electronics Engineering',
        'EE' => 'Electrical & Electronics Engg',
    ];
}

function getFacultyRoleCapabilities(string $role): array
{
    $map = [
        'HOD' => [
            'label' => 'HOD (Head of Department)',
            'tabs' => ['overview', 'attendance', 'monthly_report', 'marks', 'notes'],
            'can_attendance' => true,
            'can_monthly_report' => true,
            'can_marks' => true,
            'can_exams' => true,
            'can_notes' => true,
        ],
        'Class Teacher' => [
            'label' => 'Class Teacher',
            'tabs' => ['overview', 'attendance', 'monthly_report', 'marks', 'notes'],
            'can_attendance' => true,
            'can_monthly_report' => true,
            'can_marks' => true,
            'can_exams' => false,
            'can_notes' => true,
        ],
        'Subject Teacher' => [
            'label' => 'Subject Teacher',
            'tabs' => ['overview', 'attendance', 'marks', 'notes'],
            'can_attendance' => true,
            'can_monthly_report' => false,
            'can_marks' => true,
            'can_exams' => true,
            'can_notes' => true,
        ],
        'Lab Assistant' => [
            'label' => 'Lab Assistant',
            'tabs' => ['overview', 'attendance', 'marks', 'notes'],
            'can_attendance' => true,
            'can_monthly_report' => false,
            'can_marks' => true,
            'can_exams' => false,
            'can_notes' => true,
        ],
    ];

    return $map[$role] ?? $map['Subject Teacher'];
}

function detectUploadedImageMime(string $tmpPath): string
{
    if ($tmpPath === '' || !is_file($tmpPath)) {
        return '';
    }
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        if ($mime !== '') {
            return $mime;
        }
    }
    if (function_exists('mime_content_type')) {
        $mime = (string) @mime_content_type($tmpPath);
        if ($mime !== '') {
            return $mime;
        }
    }
    $info = @getimagesize($tmpPath);
    if (is_array($info) && !empty($info['mime'])) {
        return (string) $info['mime'];
    }
    return '';
}

function handleRegistrationPhotoUpload(string $fieldName, string $subFolder, string &$errorOut): ?string
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return null;
    }
    $errCode = (int) ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        $errorOut = 'Photo upload failed (error code ' . $errCode . ').';
        return null;
    }
    $tmpPath = (string) ($_FILES[$fieldName]['tmp_name'] ?? '');
    $size = (int) ($_FILES[$fieldName]['size'] ?? 0);
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        $errorOut = 'Photo must be smaller than 2 MB.';
        return null;
    }
    $mime = detectUploadedImageMime($tmpPath);
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowedMimes[$mime])) {
        $errorOut = 'Only JPG, PNG, and WEBP photos are allowed.';
        return null;
    }
    $ext = $allowedMimes[$mime];
    $safeSub = preg_replace('/[^a-zA-Z0-9_-]/', '', $subFolder) ?: 'profiles';
    $targetDir = __DIR__ . '/../uploads/' . $safeSub;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
        $errorOut = 'Could not create upload directory for photos.';
        return null;
    }
    $fileName = $safeSub . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = $targetDir . '/' . $fileName;
    if (!move_uploaded_file($tmpPath, $destPath)) {
        $errorOut = 'Failed to save uploaded photo on server.';
        return null;
    }
    return '../uploads/' . $safeSub . '/' . $fileName;
}

function deleteLocalPhoto(?string $photoPath): void
{
    if (!$photoPath) {
        return;
    }
    $cleanRel = ltrim(str_replace('\\', '/', $photoPath), '/');
    if (str_starts_with($cleanRel, '../uploads/')) {
        $cleanRel = substr($cleanRel, 3);
    }
    if (!str_starts_with($cleanRel, 'uploads/')) {
        return;
    }
    $fullPath = realpath(__DIR__ . '/../' . $cleanRel);
    $uploadsRoot = realpath(__DIR__ . '/../uploads');
    if ($fullPath && $uploadsRoot && str_starts_with($fullPath, $uploadsRoot . DIRECTORY_SEPARATOR) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function getDefaultMptcCurriculum(): array
{
    $sem1Common = [
        ['code' => '1001', 'name' => 'Communication Skills in English', 'semester' => 1, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '1002', 'name' => 'Mathematics I', 'semester' => 1, 'type' => 'Theory', 'credits' => 5.0],
        ['code' => '1003', 'name' => 'Applied Physics I', 'semester' => 1, 'type' => 'Theory', 'credits' => 3.0],
        ['code' => '1004', 'name' => 'Applied Chemistry', 'semester' => 1, 'type' => 'Theory', 'credits' => 3.0],
        ['code' => '1005', 'name' => 'Engineering Graphics', 'semester' => 1, 'type' => 'Practical', 'credits' => 1.5],
        ['code' => '2006', 'name' => 'Applied Physics Lab', 'semester' => 1, 'type' => 'Lab', 'credits' => 1.0],
        ['code' => '1007', 'name' => 'Applied Chemistry Lab', 'semester' => 1, 'type' => 'Lab', 'credits' => 1.0],
        ['code' => '1008', 'name' => 'Introduction to IT Systems Lab', 'semester' => 1, 'type' => 'Lab', 'credits' => 2.0],
        ['code' => '2009', 'name' => 'Engineering Workshop Practice', 'semester' => 1, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '1009', 'name' => 'Sports and Yoga', 'semester' => 1, 'type' => 'Practical', 'credits' => 1.0],
    ];

    $sem2Common = [
        ['code' => '2002', 'name' => 'Mathematics II', 'semester' => 2, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '2003', 'name' => 'Applied Physics II', 'semester' => 2, 'type' => 'Theory', 'credits' => 3.0],
        ['code' => '2001', 'name' => 'Environmental Science', 'semester' => 2, 'type' => 'Theory', 'credits' => 2.0],
        ['code' => '2008', 'name' => 'Communication Skills in English Lab', 'semester' => 2, 'type' => 'Lab', 'credits' => 1.5],
    ];

    $ctAndCgCore = [
        ['code' => '2031', 'name' => 'Fundamentals of Electrical & Electronics Engineering', 'semester' => 2, 'type' => 'Theory', 'credits' => 3.0],
        ['code' => '2131', 'name' => 'Problem Solving and Programming', 'semester' => 2, 'type' => 'Theory', 'credits' => 3.0],
        ['code' => '2039', 'name' => 'Fundamentals of Electrical & Electronics Engineering Lab', 'semester' => 2, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '2139', 'name' => 'Problem Solving and Programming Lab', 'semester' => 2, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '3131', 'name' => 'Computer Organization & Architecture', 'semester' => 3, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '3132', 'name' => 'Data Structures', 'semester' => 3, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '3133', 'name' => 'Database Management Systems', 'semester' => 3, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '3137', 'name' => 'Data Structures Lab', 'semester' => 3, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '3138', 'name' => 'Database Management Systems Lab', 'semester' => 3, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '4131', 'name' => 'Object Oriented Programming', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '4132', 'name' => 'Operating Systems', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '4133', 'name' => 'Computer Networks', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '4001', 'name' => 'Community Skills in Indian Knowledge System', 'semester' => 4, 'type' => 'Theory', 'credits' => 2.0],
        ['code' => '4136', 'name' => 'Object Oriented Programming Lab', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '4137', 'name' => 'Operating Systems & Linux Lab', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '4138', 'name' => 'Computer Networks Lab', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '4009', 'name' => 'Minor Project', 'semester' => 4, 'type' => 'Project', 'credits' => 2.0],
        ['code' => '5001', 'name' => 'Industrial Management and Safety', 'semester' => 5, 'type' => 'Theory', 'credits' => 3.0],
        ['code' => '5131', 'name' => 'Web Programming', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '5132', 'name' => 'Software Engineering', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '5137', 'name' => 'Web Programming Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '5138', 'name' => 'Full Stack / Application Development Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '5008', 'name' => 'Seminar', 'semester' => 5, 'type' => 'Seminar', 'credits' => 1.5],
        ['code' => '6001', 'name' => 'Entrepreneurship and Startup', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '6002', 'name' => 'Indian Constitution', 'semester' => 6, 'type' => 'Theory', 'credits' => 2.0],
        ['code' => '6131C', 'name' => 'Software Testing', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '6132A', 'name' => 'Introduction to IoT', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
        ['code' => '6139C', 'name' => 'Software Testing Lab', 'semester' => 6, 'type' => 'Lab', 'credits' => 1.5],
        ['code' => '6009', 'name' => 'Major Project', 'semester' => 6, 'type' => 'Project', 'credits' => 4.0],
    ];

    return [
        'BM' => array_merge($sem1Common, $sem2Common, [
            ['code' => '2061', 'name' => 'Human Anatomy & Physiology', 'semester' => 2, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '2062', 'name' => 'Basic Electronics & Circuitry', 'semester' => 2, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '2067', 'name' => 'Human Anatomy & Physiology Lab', 'semester' => 2, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '2068', 'name' => 'Basic Biomedical Workshop', 'semester' => 2, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '3061', 'name' => 'Biomedical Sensors & Transducers', 'semester' => 3, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '3062', 'name' => 'Digital & Linear Integrated Circuits', 'semester' => 3, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '3063', 'name' => 'Biochemistry & Clinical Pathology', 'semester' => 3, 'type' => 'Theory', 'credits' => 3.0],
            ['code' => '3067', 'name' => 'Biomedical Sensors & Transducers Lab', 'semester' => 3, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '3068', 'name' => 'Integrated Circuits Lab', 'semester' => 3, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4061', 'name' => 'Biomedical Instrumentation I', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '4062', 'name' => 'Microcontrollers in Medical Devices', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '4063', 'name' => 'Biosignal Processing', 'semester' => 4, 'type' => 'Theory', 'credits' => 3.0],
            ['code' => '4001', 'name' => 'Community Skills in Indian Knowledge System', 'semester' => 4, 'type' => 'Theory', 'credits' => 2.0],
            ['code' => '4067', 'name' => 'Biomedical Instrumentation Lab I', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4068', 'name' => 'Medical Microcontroller Lab', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4009', 'name' => 'Minor Project', 'semester' => 4, 'type' => 'Project', 'credits' => 2.0],
            ['code' => '5001', 'name' => 'Industrial Management and Safety', 'semester' => 5, 'type' => 'Theory', 'credits' => 3.0],
            ['code' => '5061', 'name' => 'Biomedical Instrumentation II & Imaging', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '5062', 'name' => 'Hospital Management & Medical Standards', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '5067', 'name' => 'Biomedical Instrumentation & Imaging Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '5068', 'name' => 'Hospital Training & Equipment Maintenance Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '5008', 'name' => 'Seminar', 'semester' => 5, 'type' => 'Seminar', 'credits' => 1.5],
            ['code' => '6001', 'name' => 'Entrepreneurship and Startup', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '6002', 'name' => 'Indian Constitution', 'semester' => 6, 'type' => 'Theory', 'credits' => 2.0],
            ['code' => '6061A', 'name' => 'Telemedicine & Wearable Health Systems', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '6067', 'name' => 'Bio-Simulation & Signal Lab', 'semester' => 6, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '6009', 'name' => 'Major Project', 'semester' => 6, 'type' => 'Project', 'credits' => 4.0],
        ]),
        'CT' => array_merge($sem1Common, $sem2Common, $ctAndCgCore),
        'CG' => array_merge($sem1Common, $sem2Common, $ctAndCgCore, [
            ['code' => '5141', 'name' => 'Cloud & System Administration', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '5147', 'name' => 'System & Network Administration Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '6141A', 'name' => 'Cybersecurity & Ethical Hacking Fundamentals', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '6147', 'name' => 'Cloud & Security Lab', 'semester' => 6, 'type' => 'Lab', 'credits' => 1.5],
        ]),
        'EL' => array_merge($sem1Common, $sem2Common, [
            ['code' => '2041', 'name' => 'Circuit Theory & Network Analysis', 'semester' => 2, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '2042', 'name' => 'Electronic Devices & Circuits', 'semester' => 2, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '2047', 'name' => 'Electronic Devices & Circuits Lab', 'semester' => 2, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '2048', 'name' => 'Basic Electronics Workshop', 'semester' => 2, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '3041', 'name' => 'Digital Electronics', 'semester' => 3, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '3042', 'name' => 'Analog Circuits', 'semester' => 3, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '3043', 'name' => 'Signals & Systems', 'semester' => 3, 'type' => 'Theory', 'credits' => 3.0],
            ['code' => '3047', 'name' => 'Digital Electronics Lab', 'semester' => 3, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '3048', 'name' => 'Analog Circuits Lab', 'semester' => 3, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4041', 'name' => 'Microcontroller and Applications', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '4042', 'name' => 'Electronic Measurements and Instrumentation', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '4043', 'name' => 'Linear Integrated Circuits', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '4001', 'name' => 'Community Skills in Indian Knowledge System', 'semester' => 4, 'type' => 'Theory', 'credits' => 2.0],
            ['code' => '4046', 'name' => 'Microcontroller and Applications Lab', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4047', 'name' => 'Linear Integrated Circuits Lab', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4048', 'name' => 'PCB and Prototyping Workshop', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4049', 'name' => 'Python Programming Lab', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4009', 'name' => 'Minor Project', 'semester' => 4, 'type' => 'Project', 'credits' => 2.0],
            ['code' => '5001', 'name' => 'Industrial Management and Safety', 'semester' => 5, 'type' => 'Theory', 'credits' => 3.0],
            ['code' => '5041', 'name' => 'Embedded System', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '5042', 'name' => 'Industrial Automation', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '5043A', 'name' => 'Optical Communication and Networking', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '5047', 'name' => 'Embedded System Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '5048', 'name' => 'Industrial Automation Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '5049B', 'name' => 'Digital Communication Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '5008', 'name' => 'Seminar', 'semester' => 5, 'type' => 'Seminar', 'credits' => 1.5],
            ['code' => '6001', 'name' => 'Entrepreneurship and Startup', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '6002', 'name' => 'Indian Constitution', 'semester' => 6, 'type' => 'Theory', 'credits' => 2.0],
            ['code' => '6041A', 'name' => 'Medical Electronics', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '6042A', 'name' => 'Concepts of IoT', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '6047', 'name' => 'Simulation Lab with Numerical Software', 'semester' => 6, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '6048', 'name' => 'Computer Hardware and Data Communication Lab', 'semester' => 6, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '6009', 'name' => 'Major Project', 'semester' => 6, 'type' => 'Project', 'credits' => 4.0],
        ]),
        'EE' => array_merge($sem1Common, $sem2Common, [
            ['code' => '2031', 'name' => 'Fundamentals of Electrical & Electronics Engineering', 'semester' => 2, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '2051', 'name' => 'Electrical Circuit Theory', 'semester' => 2, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '2057', 'name' => 'Electrical Circuits & Measurements Lab', 'semester' => 2, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '2058', 'name' => 'Electrical Workshop Practice', 'semester' => 2, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '3051', 'name' => 'DC Machines & Transformers', 'semester' => 3, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '3052', 'name' => 'Electrical Measurements & Measuring Instruments', 'semester' => 3, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '3053', 'name' => 'Analog & Digital Electronics', 'semester' => 3, 'type' => 'Theory', 'credits' => 3.0],
            ['code' => '3057', 'name' => 'DC Machines & Transformers Lab', 'semester' => 3, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '3058', 'name' => 'Electronics & Digital Lab', 'semester' => 3, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4051', 'name' => 'AC Machines', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '4052', 'name' => 'Power Generation, Transmission & Distribution', 'semester' => 4, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '4053', 'name' => 'Microcontrollers & Industrial Automation', 'semester' => 4, 'type' => 'Theory', 'credits' => 3.0],
            ['code' => '4001', 'name' => 'Community Skills in Indian Knowledge System', 'semester' => 4, 'type' => 'Theory', 'credits' => 2.0],
            ['code' => '4057', 'name' => 'AC Machines Lab', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4058', 'name' => 'Microcontroller & PLC Lab', 'semester' => 4, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '4009', 'name' => 'Minor Project', 'semester' => 4, 'type' => 'Project', 'credits' => 2.0],
            ['code' => '5001', 'name' => 'Industrial Management and Safety', 'semester' => 5, 'type' => 'Theory', 'credits' => 3.0],
            ['code' => '5051', 'name' => 'Switchgear and Protection', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '5052', 'name' => 'Power Electronics & Drives', 'semester' => 5, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '5057', 'name' => 'Power Electronics Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '5058', 'name' => 'Protection & Relay Testing Lab', 'semester' => 5, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '5008', 'name' => 'Seminar', 'semester' => 5, 'type' => 'Seminar', 'credits' => 1.5],
            ['code' => '6001', 'name' => 'Entrepreneurship and Startup', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '6002', 'name' => 'Indian Constitution', 'semester' => 6, 'type' => 'Theory', 'credits' => 2.0],
            ['code' => '6051A', 'name' => 'Electric and Hybrid Vehicles', 'semester' => 6, 'type' => 'Theory', 'credits' => 4.0],
            ['code' => '6057', 'name' => 'Electrical CAD & Simulation Lab', 'semester' => 6, 'type' => 'Lab', 'credits' => 1.5],
            ['code' => '6009', 'name' => 'Major Project', 'semester' => 6, 'type' => 'Project', 'credits' => 4.0],
        ]),
    ];
}

storeUpdate('academics', static function (array $acad): array {
    $defaults = getDefaultMptcCurriculum();
    if (empty($acad['subjects']) || !is_array($acad['subjects'])) {
        $acad['subjects'] = $defaults;
    } else {
        foreach ($defaults as $deptCode => $items) {
            if (empty($acad['subjects'][$deptCode])) {
                $acad['subjects'][$deptCode] = $items;
            }
        }
    }
    return $acad;
});

$validTabs = ['overview', 'attendance', 'marks', 'subjects', 'students', 'teachers', 'surveys', 'security'];
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, $validTabs, true)) {
    $tab = 'overview';
}

$flashSuccess = '';
$flashError = '';
$dbSyncWarn = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flashError = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'mark_attendance') {
            $tab = 'attendance';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $date = trim((string) ($_POST['att_date'] ?? ''));
            $periodsInput = $_POST['periods'] ?? [];

            if ($regNo === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $flashError = 'Please select a valid student and date.';
            } else {
                $cleanPeriods = [];
                for ($p = 1; $p <= 7; $p++) {
                    $val = strtoupper((string) ($periodsInput[(string) $p] ?? $periodsInput[$p] ?? 'P'));
                    $cleanPeriods[(string) $p] = in_array($val, ['P', 'A', 'L'], true) ? $val : 'P';
                }
                storeUpdate('academics', static function (array $acad) use ($regNo, $date, $cleanPeriods): array {
                    $acad['attendance'][$regNo][$date] = $cleanPeriods;
                    return $acad;
                });
                dbRunSync(static function (PDO $pdo) use ($regNo, $date, $cleanPeriods): void {
                    dbSyncAttendanceDay($pdo, $regNo, $date, $cleanPeriods);
                }, $dbSyncWarn);
                recordSecurityEvent('ATTENDANCE_UPDATED', $auth['identifier'], "Updated 7-period attendance for {$regNo} on {$date}.");
                $flashSuccess = "Saved 7-period attendance for {$regNo} on {$date}.";
            }
        } elseif ($action === 'delete_attendance') {
            $tab = 'attendance';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $date = trim((string) ($_POST['att_date'] ?? ''));
            if ($regNo === '' || $date === '') {
                $flashError = 'Invalid attendance record selected for deletion.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($regNo, $date): array {
                    unset($acad['attendance'][$regNo][$date]);
                    if (isset($acad['attendance'][$regNo]) && empty($acad['attendance'][$regNo])) {
                        unset($acad['attendance'][$regNo]);
                    }
                    return $acad;
                });
                dbRunSync(static function (PDO $pdo) use ($regNo, $date): void {
                    dbDeleteAttendanceDay($pdo, $regNo, $date);
                }, $dbSyncWarn);
                recordSecurityEvent('ATTENDANCE_DELETED', $auth['identifier'], "Deleted attendance for {$regNo} on {$date}.");
                $flashSuccess = "Deleted attendance record for {$regNo} on {$date}.";
            }
        } elseif ($action === 'save_internal') {
            $tab = 'marks';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $subCode = trim((string) ($_POST['subject_code'] ?? ''));
            $s1 = max(0, min(20, (int) ($_POST['series1'] ?? 0)));
            $s2 = max(0, min(20, (int) ($_POST['series2'] ?? 0)));
            $assign = max(0, min(10, (int) ($_POST['assignment'] ?? 0)));

            if ($regNo === '' || $subCode === '') {
                $flashError = 'Student and subject code are required.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($regNo, $subCode, $s1, $s2, $assign): array {
                    $acad['internals'][$regNo][$subCode] = [
                        'series1' => $s1,
                        'series2' => $s2,
                        'assignment' => $assign,
                    ];
                    return $acad;
                });
                dbRunSync(static function (PDO $pdo) use ($regNo, $subCode, $s1, $s2, $assign): void {
                    dbSyncInternalMarks($pdo, $regNo, $subCode, $s1, $s2, $assign);
                }, $dbSyncWarn);
                recordSecurityEvent('INTERNALS_UPDATED', $auth['identifier'], "Updated internal marks ({$subCode}) for {$regNo}.");
                $flashSuccess = "Updated internal marks for {$regNo} ({$subCode}).";
            }
        } elseif ($action === 'add_exam') {
            $tab = 'marks';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $subject = trim((string) ($_POST['subject'] ?? ''));
            $examDate = trim((string) ($_POST['exam_date'] ?? ''));
            $session = trim((string) ($_POST['session'] ?? 'FN (09:30 AM)'));
            $grade = trim((string) ($_POST['grade'] ?? 'Pending'));
            $status = trim((string) ($_POST['status'] ?? 'Scheduled'));

            if ($regNo === '' || $code === '' || $subject === '' || $examDate === '') {
                $flashError = 'Please complete all exam fields.';
            } else {
                $examEntry = [
                    'id' => 'ex-' . bin2hex(random_bytes(3)),
                    'code' => $code,
                    'subject' => $subject,
                    'exam_date' => $examDate,
                    'session' => $session,
                    'previous_sem_grade' => $grade,
                    'status' => in_array($status, ['Scheduled', 'Passed', 'Published'], true) ? $status : 'Scheduled',
                ];
                storeUpdate('academics', static function (array $acad) use ($regNo, $examEntry): array {
                    $acad['exams'][$regNo][] = $examEntry;
                    return $acad;
                });
                dbRunSync(static function (PDO $pdo) use ($regNo, $examEntry): void {
                    dbSyncExamRecord($pdo, $regNo, $examEntry);
                }, $dbSyncWarn);
                recordSecurityEvent('EXAM_ADDED', $auth['identifier'], "Added exam/result {$code} for {$regNo}.");
                $flashSuccess = "Added exam record {$code} for {$regNo}.";
            }
        } elseif ($action === 'delete_exam') {
            $tab = 'marks';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $examIdx = (int) ($_POST['exam_index'] ?? -1);
            $deletedExamCode = '';
            storeUpdate('academics', static function (array $acad) use ($regNo, $examIdx, &$deletedExamCode): array {
                if (isset($acad['exams'][$regNo][$examIdx])) {
                    $deletedExamCode = (string) ($acad['exams'][$regNo][$examIdx]['code'] ?? '');
                    array_splice($acad['exams'][$regNo], $examIdx, 1);
                }
                return $acad;
            });
            if ($deletedExamCode !== '') {
                dbRunSync(static function (PDO $pdo) use ($regNo, $deletedExamCode): void {
                    dbDeleteExamRecord($pdo, $regNo, $deletedExamCode);
                }, $dbSyncWarn);
            }
            recordSecurityEvent('EXAM_DELETED', $auth['identifier'], "Deleted exam record #{$examIdx} for {$regNo}.");
            $flashSuccess = "Deleted exam record for {$regNo}.";
        } elseif ($action === 'add_subject') {
            $tab = 'subjects';
            $deptCode = strtoupper(trim((string) ($_POST['department'] ?? '')));
            $semNum = max(1, min(6, (int) ($_POST['semester'] ?? 1)));
            $subCode = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $subName = trim((string) ($_POST['name'] ?? ''));
            $subType = in_array($_POST['type'] ?? '', ['Theory', 'Lab', 'Practical', 'Project', 'Seminar'], true)
                ? $_POST['type']
                : 'Theory';
            $credits = max(0.5, min(10.0, (float) ($_POST['credits'] ?? 3.0)));
            $depts = getMptcFiveDepartments();

            if (!array_key_exists($deptCode, $depts)) {
                $flashError = 'Invalid department selected.';
            } elseif ($subCode === '' || strlen($subName) < 2) {
                $flashError = 'Please enter a valid subject/lab code and name.';
            } else {
                $subjectEntry = [
                    'code' => $subCode,
                    'name' => $subName,
                    'semester' => $semNum,
                    'type' => $subType,
                    'credits' => $credits,
                ];
                storeUpdate('academics', static function (array $acad) use ($deptCode, $subjectEntry): array {
                    $acad['subjects'][$deptCode][] = $subjectEntry;
                    return $acad;
                });

                dbRunSync(static function (PDO $pdo) use ($deptCode, $subjectEntry): void {
                    dbSyncSubject($pdo, $deptCode, $subjectEntry);
                }, $dbSyncWarn);

                recordSecurityEvent('SUBJECT_ADDED', $auth['identifier'], "Added {$subType} {$subCode} ({$subName}) to {$deptCode} Sem {$semNum}.");
                $flashSuccess = "Added {$subType} {$subCode} — {$subName} to {$deptCode} (Semester {$semNum}).";
            }
        } elseif ($action === 'delete_subject') {
            $tab = 'subjects';
            $deptCode = strtoupper(trim((string) ($_POST['department'] ?? '')));
            $subCode = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $semNum = (int) ($_POST['semester'] ?? 0);

            if ($deptCode === '' || $subCode === '') {
                $flashError = 'Invalid subject selected for deletion.';
            } else {
                storeUpdate('academics', static function (array $acad) use ($deptCode, $subCode, $semNum): array {
                    $list = $acad['subjects'][$deptCode] ?? [];
                    $acad['subjects'][$deptCode] = array_values(array_filter(
                        $list,
                        static function (array $item) use ($subCode, $semNum): bool {
                            $sameCode = strcasecmp((string) ($item['code'] ?? ''), $subCode) === 0;
                            $sameSem = ($semNum <= 0) || ((int) ($item['semester'] ?? 0) === $semNum);
                            return !($sameCode && $sameSem);
                        }
                    ));
                    return $acad;
                });

                dbRunSync(static function (PDO $pdo) use ($deptCode, $subCode, $semNum): void {
                    dbDeleteSubject($pdo, $deptCode, $subCode, $semNum);
                }, $dbSyncWarn);

                recordSecurityEvent('SUBJECT_DELETED', $auth['identifier'], "Deleted subject/lab {$subCode} from {$deptCode}.");
                $flashSuccess = "Removed {$subCode} from {$deptCode}.";
            }
        } elseif ($action === 'add_student') {
            $tab = 'students';
            $regNo = strtoupper(trim((string) ($_POST['reg_no'] ?? '')));
            $name = trim((string) ($_POST['name'] ?? ''));
            $dept = strtoupper(trim((string) ($_POST['department'] ?? 'CT')));
            $sem = trim((string) ($_POST['semester'] ?? 'Semester 4'));
            $pw = (string) ($_POST['password'] ?? '');
            $depts = getMptcFiveDepartments();
            $uploadErr = '';
            $photoPath = handleRegistrationPhotoUpload('student_photo', 'students', $uploadErr);

            if ($uploadErr !== '') {
                $flashError = $uploadErr;
            } elseif (!preg_match('/^[A-Z0-9]{4,16}$/', $regNo)) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Register number must be 4–16 alphanumeric characters.';
            } elseif (strlen($name) < 2) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Please enter the student\'s full name.';
            } elseif (!array_key_exists($dept, $depts)) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Invalid department selected.';
            } elseif (strlen($pw) < 8) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Initial password must be at least 8 characters.';
            } else {
                $duplicate = false;
                $newStudentEntry = [
                    'id' => 'stu-' . bin2hex(random_bytes(4)),
                    'reg_no' => $regNo,
                    'name' => $name,
                    'department' => $dept,
                    'semester' => $sem,
                    'photo_path' => $photoPath ?? '',
                    'email' => strtolower($regNo) . '@mptc.local',
                    'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
                    'active' => true,
                    'created_at' => date('c'),
                ];
                storeUpdate('users', static function (array $users) use ($regNo, $newStudentEntry, &$duplicate): array {
                    foreach ($users['students'] ?? [] as $stu) {
                        if (strcasecmp($stu['reg_no'], $regNo) === 0) {
                            $duplicate = true;
                            return $users;
                        }
                    }
                    $users['students'][] = $newStudentEntry;
                    return $users;
                });

                if ($duplicate) {
                    deleteLocalPhoto($photoPath);
                    $flashError = "A student with register number {$regNo} already exists.";
                } else {
                    dbRunSync(static function (PDO $pdo) use ($newStudentEntry): void {
                        dbSyncStudent($pdo, $newStudentEntry);
                    }, $dbSyncWarn);
                    recordSecurityEvent('STUDENT_CREATED', $auth['identifier'], "Registered student {$regNo} ({$dept}).");
                    $flashSuccess = "Student {$name} ({$regNo}) registered successfully.";
                }
            }
        } elseif ($action === 'delete_student') {
            $tab = 'students';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            if ($regNo === '') {
                $flashError = 'Invalid student selected for deletion.';
            } else {
                $removedPhoto = '';
                storeUpdate('users', static function (array $users) use ($regNo, &$removedPhoto): array {
                    $kept = [];
                    foreach ($users['students'] ?? [] as $stu) {
                        if (strcasecmp((string) ($stu['reg_no'] ?? ''), $regNo) === 0) {
                            $removedPhoto = (string) ($stu['photo_path'] ?? '');
                        } else {
                            $kept[] = $stu;
                        }
                    }
                    $users['students'] = $kept;
                    return $users;
                });
                deleteLocalPhoto($removedPhoto);
                storeUpdate('academics', static function (array $acad) use ($regNo): array {
                    unset($acad['attendance'][$regNo], $acad['internals'][$regNo], $acad['exams'][$regNo]);
                    return $acad;
                });
                dbRunSync(static function (PDO $pdo) use ($regNo): void {
                    dbDeleteStudentByRegNo($pdo, $regNo);
                }, $dbSyncWarn);
                recordSecurityEvent('STUDENT_DELETED', $auth['identifier'], "Deleted student {$regNo} and academic records.");
                $flashSuccess = "Deleted student {$regNo}.";
            }
        } elseif ($action === 'reset_student_password') {
            $tab = 'students';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $newPw = (string) ($_POST['new_password'] ?? '');
            if ($regNo === '' || strlen($newPw) < 8) {
                $flashError = 'Select a student and provide a new password (min 8 characters).';
            } else {
                $newHash = password_hash($newPw, PASSWORD_DEFAULT);
                storeUpdate('users', static function (array $users) use ($regNo, $newHash): array {
                    foreach ($users['students'] as &$stu) {
                        if ($stu['reg_no'] === $regNo) {
                            $stu['password_hash'] = $newHash;
                        }
                    }
                    return $users;
                });
                dbRunSync(static function (PDO $pdo) use ($regNo, $newHash): void {
                    dbUpdateStudentPassword($pdo, $regNo, $newHash);
                }, $dbSyncWarn);
                recordSecurityEvent('STUDENT_PASSWORD_RESET', $auth['identifier'], "Reset password for {$regNo}.");
                $flashSuccess = "Password reset for {$regNo}.";
            }
        } elseif ($action === 'toggle_student') {
            $tab = 'students';
            $regNo = trim((string) ($_POST['reg_no'] ?? ''));
            $toggledActive = null;
            storeUpdate('users', static function (array $users) use ($regNo, &$toggledActive): array {
                foreach ($users['students'] as &$stu) {
                    if ($stu['reg_no'] === $regNo) {
                        $stu['active'] = empty($stu['active']);
                        $toggledActive = (bool) $stu['active'];
                    }
                }
                return $users;
            });
            if ($toggledActive !== null) {
                dbRunSync(static function (PDO $pdo) use ($regNo, $toggledActive): void {
                    dbSetStudentActive($pdo, $regNo, $toggledActive);
                }, $dbSyncWarn);
            }
            recordSecurityEvent('STUDENT_STATUS_TOGGLED', $auth['identifier'], "Toggled active status for {$regNo}.");
            $flashSuccess = "Updated account status for {$regNo}.";
        } elseif ($action === 'add_teacher') {
            $tab = 'teachers';
            $staffId = strtoupper(trim((string) ($_POST['staff_id'] ?? '')));
            $fullName = trim((string) ($_POST['full_name'] ?? ''));
            $dept = strtoupper(trim((string) ($_POST['department'] ?? 'CT')));
            $role = trim((string) ($_POST['role'] ?? 'Subject Teacher'));
            $classSem = trim((string) ($_POST['assigned_class'] ?? ''));
            $subjectsRaw = trim((string) ($_POST['subjects_assigned'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $mobile = trim((string) ($_POST['mobile'] ?? ''));
            $depts = getMptcFiveDepartments();
            $allowedRoles = ['HOD', 'Class Teacher', 'Subject Teacher', 'Lab Assistant'];
            $safeRole = in_array($role, $allowedRoles, true) ? $role : 'Subject Teacher';
            $assignedSubs = $subjectsRaw !== ''
                ? array_values(array_unique(array_filter(
                    array_map(static fn($c) => strtoupper(trim($c)), explode(',', $subjectsRaw)),
                    static fn($c) => $c !== ''
                )))
                : [];
            $uploadErr = '';
            $photoPath = handleRegistrationPhotoUpload('teacher_photo', 'teachers', $uploadErr);

            if ($uploadErr !== '') {
                $flashError = $uploadErr;
            } elseif ($staffId === '' || strlen($fullName) < 2 || !array_key_exists($dept, $depts)) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Please enter a valid Staff ID, Name, and Department.';
            } elseif (strlen($password) < 8) {
                deleteLocalPhoto($photoPath);
                $flashError = 'Teacher password must be at least 8 characters.';
            } else {
                $dupTeacher = false;
                $pwHash = password_hash($password, PASSWORD_DEFAULT);
                $newTeacherEntry = [
                    'id' => 'tch-' . bin2hex(random_bytes(4)),
                    'staff_id' => $staffId,
                    'full_name' => $fullName,
                    'name' => $fullName,
                    'department' => $dept,
                    'role' => $safeRole,
                    'designation' => $safeRole,
                    'assigned_class' => $classSem,
                    'subjects' => $assignedSubs,
                    'password_hash' => $pwHash,
                    'mobile' => $mobile,
                    'photo_path' => $photoPath ?? '',
                    'active' => true,
                    'created_at' => date('c'),
                ];
                storeUpdate('users', static function (array $users) use ($staffId, $newTeacherEntry, &$dupTeacher): array {
                    $users['teachers'] = $users['teachers'] ?? [];
                    foreach ($users['teachers'] as $t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                            $dupTeacher = true;
                            return $users;
                        }
                    }
                    $users['teachers'][] = $newTeacherEntry;
                    return $users;
                });

                if ($dupTeacher) {
                    deleteLocalPhoto($photoPath);
                    $flashError = "A teacher with Staff ID {$staffId} already exists.";
                } else {
                    dbRunSync(static function (PDO $pdo) use ($newTeacherEntry): void {
                        dbSyncTeacher($pdo, $newTeacherEntry);
                    }, $dbSyncWarn);
                    recordSecurityEvent('TEACHER_ADDED', $auth['identifier'], "Registered {$safeRole} {$staffId} ({$fullName}, {$dept}).");
                    $flashSuccess = "Registered {$safeRole} {$fullName} ({$staffId}) in {$dept}.";
                }
            }
        } elseif ($action === 'reset_teacher_password') {
            $tab = 'teachers';
            $staffId = strtoupper(trim((string) ($_POST['staff_id'] ?? '')));
            $newPw = (string) ($_POST['new_password'] ?? '');
            if ($staffId === '' || strlen($newPw) < 8) {
                $flashError = 'Select a teacher and enter a new password (min 8 characters).';
            } else {
                $newHash = password_hash($newPw, PASSWORD_DEFAULT);
                storeUpdate('users', static function (array $users) use ($staffId, $newHash): array {
                    foreach ($users['teachers'] as &$t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                            $t['password_hash'] = $newHash;
                        }
                    }
                    return $users;
                });
                dbRunSync(static function (PDO $pdo) use ($staffId, $newHash): void {
                    dbUpdateTeacherPassword($pdo, $staffId, $newHash);
                }, $dbSyncWarn);
                recordSecurityEvent('TEACHER_PASSWORD_RESET', $auth['identifier'], "Reset password for teacher {$staffId}.");
                $flashSuccess = "Password updated for teacher {$staffId}.";
            }
        } elseif ($action === 'delete_teacher') {
            $tab = 'teachers';
            $staffId = trim((string) ($_POST['staff_id'] ?? ''));
            if ($staffId === '') {
                $flashError = 'Invalid teacher selected for deletion.';
            } else {
                $removedPhoto = '';
                storeUpdate('users', static function (array $users) use ($staffId, &$removedPhoto): array {
                    $kept = [];
                    foreach ($users['teachers'] ?? [] as $t) {
                        if (strcasecmp((string) ($t['staff_id'] ?? ''), $staffId) === 0) {
                            $removedPhoto = (string) ($t['photo_path'] ?? '');
                        } else {
                            $kept[] = $t;
                        }
                    }
                    $users['teachers'] = $kept;
                    return $users;
                });
                deleteLocalPhoto($removedPhoto);
                dbRunSync(static function (PDO $pdo) use ($staffId): void {
                    dbDeleteTeacherByStaffId($pdo, $staffId);
                }, $dbSyncWarn);
                recordSecurityEvent('TEACHER_DELETED', $auth['identifier'], "Deleted teacher {$staffId}.");
                $flashSuccess = "Deleted teacher {$staffId}.";
            }
        } elseif ($action === 'create_survey') {
            $tab = 'surveys';
            $title = trim((string) ($_POST['title'] ?? ''));
            $desc = trim((string) ($_POST['description'] ?? ''));
            if (strlen($title) < 4 || strlen($desc) < 8) {
                $flashError = 'Please provide a descriptive survey title and description.';
            } else {
                storeUpdate('surveys', static function (array $sData) use ($title, $desc): array {
                    $sData['surveys'][] = [
                        'id' => 'srv-' . bin2hex(random_bytes(3)),
                        'title' => $title,
                        'description' => $desc,
                        'active' => true,
                        'created_at' => date('c'),
                    ];
                    return $sData;
                });
                recordSecurityEvent('SURVEY_CREATED', $auth['identifier'], "Published survey: {$title}");
                $flashSuccess = 'New student survey published.';
            }
        } elseif ($action === 'toggle_survey') {
            $tab = 'surveys';
            $surveyId = trim((string) ($_POST['survey_id'] ?? ''));
            storeUpdate('surveys', static function (array $sData) use ($surveyId): array {
                foreach ($sData['surveys'] as &$srv) {
                    if ($srv['id'] === $surveyId) {
                        $srv['active'] = empty($srv['active']);
                    }
                }
                return $sData;
            });
            $flashSuccess = 'Survey status updated.';
        } elseif ($action === 'delete_survey') {
            $tab = 'surveys';
            $surveyId = trim((string) ($_POST['survey_id'] ?? ''));
            if ($surveyId === '') {
                $flashError = 'Invalid survey selected for deletion.';
            } else {
                storeUpdate('surveys', static function (array $sData) use ($surveyId): array {
                    $sData['surveys'] = array_values(array_filter(
                        $sData['surveys'] ?? [],
                        static fn(array $srv): bool => (string) ($srv['id'] ?? '') !== $surveyId
                    ));
                    $sData['responses'] = array_values(array_filter(
                        $sData['responses'] ?? [],
                        static fn(array $resp): bool => (string) ($resp['survey_id'] ?? '') !== $surveyId
                    ));
                    return $sData;
                });
                recordSecurityEvent('SURVEY_DELETED', $auth['identifier'], "Deleted survey {$surveyId}.");
                $flashSuccess = 'Survey deleted.';
            }
        } elseif ($action === 'change_admin_password') {
            $tab = 'security';
            $currentPw = (string) ($_POST['current_password'] ?? '');
            $newPw = (string) ($_POST['new_password'] ?? '');
            $confirmPw = (string) ($_POST['confirm_password'] ?? '');

            $usersData = storeRead('users', ['admins' => []]);
            $adminRow = null;
            foreach ($usersData['admins'] as $adm) {
                if ($adm['username'] === $auth['identifier']) {
                    $adminRow = $adm;
                    break;
                }
            }

            if (!$adminRow || !password_verify($currentPw, $adminRow['password_hash'])) {
                $flashError = 'Current admin password is incorrect.';
            } elseif (strlen($newPw) < 10) {
                $flashError = 'New admin password must be at least 10 characters.';
            } elseif ($newPw !== $confirmPw) {
                $flashError = 'New password and confirmation do not match.';
            } else {
                $updatedAdmin = null;
                storeUpdate('users', static function (array $users) use ($auth, $newPw, &$updatedAdmin): array {
                    foreach ($users['admins'] as &$adm) {
                        if ($adm['username'] === $auth['identifier']) {
                            $adm['password_hash'] = password_hash($newPw, PASSWORD_DEFAULT);
                            $adm['must_change_password'] = false;
                            $updatedAdmin = $adm;
                        }
                    }
                    return $users;
                });
                if ($updatedAdmin) {
                    dbRunSync(static function (PDO $pdo) use ($updatedAdmin): void {
                        dbSyncAdmin($pdo, $updatedAdmin);
                    }, $dbSyncWarn);
                }
                session_regenerate_id(true);
                rotateCsrfToken();
                recordSecurityEvent('ADMIN_PASSWORD_CHANGED', $auth['identifier'], 'Admin password updated securely.');
                $flashSuccess = 'Admin password updated and session ID rotated.';
            }
        } elseif ($action === 'clear_lockouts') {
            $tab = 'security';
            storeWrite('rate_limits', ['buckets' => []]);
            recordSecurityEvent('LOCKOUTS_CLEARED', $auth['identifier'], 'Cleared all login rate-limit lockouts.');
            $flashSuccess = 'All temporary login lockouts have been cleared.';
        } elseif ($action === 'sync_mysql_now') {
            $tab = 'security';
            $errMsg = null;
            $pdoNow = dbSyncGetPdo($errMsg);
            if (!$pdoNow) {
                $flashError = 'MySQL connection failed: ' . ($errMsg ?? 'Unknown error') . ' — check admin/includes/config.php.';
            } else {
                $syncRes = dbSyncAllFromStores($pdoNow);
                $c = $syncRes['counts'] ?? [];
                $flashSuccess = sprintf(
                    'Synced to MySQL (mptc_vadakara): %d subjects, %d teachers, %d students, %d parents, %d attendance days, %d mark entries.',
                    $c['subjects'] ?? 0,
                    $c['teachers'] ?? 0,
                    $c['students'] ?? 0,
                    $c['parents'] ?? 0,
                    $c['attendance'] ?? 0,
                    $c['marks'] ?? 0
                );
            }
        }
    }
}

$users = storeRead('users', ['admins' => [], 'students' => [], 'teachers' => []]);
$academics = storeRead('academics', []);
$surveyData = storeRead('surveys', ['surveys' => [], 'responses' => []]);
$auditData = storeRead('audit_log', ['events' => []]);
$rateLimits = storeRead('rate_limits', ['buckets' => []]);
$students = $users['students'] ?? [];
$teachers = $users['teachers'] ?? [];

$depts = getMptcFiveDepartments();
$periodSlots = getPeriodSlots();
$csrf = getCsrfToken();

$currentAdmin = null;
foreach ($users['admins'] ?? [] as $adm) {
    if ($adm['username'] === $auth['identifier']) {
        $currentAdmin = $adm;
        break;
    }
}

$studentSummaries = [];
$shortageCount = 0;
foreach ($students as $stu) {
    $analytics = buildStudentAttendanceAnalytics($stu, $academics);
    if ($analytics['overall_pct'] < 75.0) {
        $shortageCount++;
    }
    $studentSummaries[$stu['reg_no']] = $analytics;
}

$selectedStu = $_GET['student'] ?? ($students[0]['reg_no'] ?? '');
$selectedDate = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}
$existingDayPeriods = $academics['attendance'][$selectedStu][$selectedDate] ?? [];

$selectedStuDept = array_key_first($depts) ?? 'CT';
foreach ($students as $stu) {
    if ($stu['reg_no'] === $selectedStu) {
        $selectedStuDept = $stu['department'];
        break;
    }
}
$selectedStuSubjects = $academics['subjects'][$selectedStuDept] ?? [];
$selectedStuExams = $academics['exams'][$selectedStu] ?? [];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | Model Polytechnic College, Vadakara</title>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/portal.css">
    <style nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
        .avatar-thumb {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid #96a89f;
            background: #eef3f0;
        }
        .avatar-placeholder {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #e6eee9;
            color: #2f483b;
            font-weight: 700;
            font-size: 12px;
            border: 1px solid #96a89f;
        }
    </style>
</head>

<body>
    <header class="portal-topbar">
        <a href="../index.html" class="portal-brand">
            <img src="../assets/college-logo.png" alt="MPTC Logo">
            <div>
                <strong>MPTC Admin Control Panel</strong>
                <small>Model Polytechnic College, Vadakara</small>
            </div>
        </a>
        <div class="portal-userbar">
            <a href="../teacher/dashboard.php" class="btn btn-secondary btn-sm">Faculty View</a>
            <a href="../student/dashboard.php" class="btn btn-secondary btn-sm">Student View</a>
            <a href="../parent/dashboard.php" class="btn btn-secondary btn-sm">Parent View</a>
            <span class="user-chip">🛡 <?= htmlspecialchars((string) $auth['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $auth['identifier'], ENT_QUOTES, 'UTF-8') ?>)</span>
            <form action="logout.php" method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
            </form>
        </div>
    </header>

    <nav class="portal-tabs" aria-label="Admin dashboard sections">
        <div class="portal-tabs-inner">
            <a class="tab-link" href="?tab=overview" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>📊 Overview</a>
            <a class="tab-link" href="?tab=attendance" <?= $tab === 'attendance' ? 'aria-current="page"' : '' ?>>🗓 7-Period Attendance</a>
            <a class="tab-link" href="?tab=marks" <?= $tab === 'marks' ? 'aria-current="page"' : '' ?>>📝 Internals &amp; Exams</a>
            <a class="tab-link" href="?tab=subjects" <?= $tab === 'subjects' ? 'aria-current="page"' : '' ?>>📚 Subjects &amp; Labs</a>
            <a class="tab-link" href="?tab=students" <?= $tab === 'students' ? 'aria-current="page"' : '' ?>>🎓 Students</a>
            <a class="tab-link" href="?tab=teachers" <?= $tab === 'teachers' ? 'aria-current="page"' : '' ?>>👩‍🏫 Teachers</a>
            <a class="tab-link" href="?tab=surveys" <?= $tab === 'surveys' ? 'aria-current="page"' : '' ?>>📋 Surveys</a>
            <a class="tab-link" href="?tab=security" <?= $tab === 'security' ? 'aria-current="page"' : '' ?>>🔒 Security &amp; Audit</a>
        </div>
    </nav>

    <main class="portal-main">
        <?php if (!empty($currentAdmin['must_change_password'])): ?>
            <div class="alert alert-warning" role="status">
                <strong>Security Reminder:</strong> You are still using the default starter password. Please update it in the
                <a href="?tab=security" style="color:inherit; font-weight:700;">Security &amp; Audit</a> tab.
            </div>
        <?php endif; ?>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success" role="status"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error" role="alert"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($dbConnErr !== null): ?>
            <div class="alert alert-warning" role="status">
                <strong>MySQL Sync Inactive:</strong> <?= htmlspecialchars($dbConnErr, ENT_QUOTES, 'UTF-8') ?>. Update credentials in <code>admin/includes/config.php</code> if needed.
            </div>
        <?php elseif ($dbSyncWarn !== null): ?>
            <div class="alert alert-warning" role="status">
                <strong>MySQL Sync Warning:</strong> <?= htmlspecialchars($dbSyncWarn, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($tab === 'overview'): ?>
            <h1 class="section-heading">Administration Overview</h1>
            <p class="section-sub">Real-time academic records, 7-period attendance monitoring, survey responses, and security telemetry.</p>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Registered Students</div>
                    <div class="kpi-val"><?= count($students) ?></div>
                    <div class="kpi-note"><a href="?tab=students" style="color:var(--accent-dark); font-weight:600;">Manage Students →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Attendance Shortage (&lt;75%)</div>
                    <div class="kpi-val"><?= $shortageCount ?></div>
                    <div class="kpi-note"><a href="?tab=attendance" style="color:var(--accent-dark); font-weight:600;">Review Attendance →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Faculty / Teachers</div>
                    <div class="kpi-val"><?= count($teachers) ?></div>
                    <div class="kpi-note"><a href="?tab=teachers" style="color:var(--accent-dark); font-weight:600;">Manage Teachers →</a></div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-label">Survey Responses</div>
                    <div class="kpi-val"><?= count($surveyData['responses'] ?? []) ?></div>
                    <div class="kpi-note"><a href="?tab=surveys" style="color:var(--accent-dark); font-weight:600;">Open Surveys →</a></div>
                </div>
            </div>

            <div class="panel">
                <h2 class="panel-title">Student Attendance &amp; Internal Marks Snapshot</h2>
                <p class="panel-sub">Search, filter by department, or click any column header to sort.</p>

                <div style="display:flex; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                    <input type="search" class="stu-search-input" placeholder="Search reg no or name..." aria-label="Search students" style="min-height:36px; padding:6px 10px; border:1px solid #96a89f; border-radius:8px;">
                    <select class="stu-dept-select" aria-label="Filter by department" style="min-height:36px; padding:6px 10px; border:1px solid #96a89f; border-radius:8px;">
                        <option value="">All Departments (5)</option>
                        <?php foreach ($depts as $code => $label): ?>
                            <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="table-wrapper" tabindex="0" role="region" aria-label="Student attendance summary">
                    <table class="portal-table sortable-student-table">
                        <thead>
                            <tr>
                                <th scope="col" data-sort="0">Reg. No ↕</th>
                                <th scope="col" data-sort="1">Name ↕</th>
                                <th scope="col" data-sort="2">Department ↕</th>
                                <th scope="col" data-sort="3">Attended / Total Periods ↕</th>
                                <th scope="col" data-sort="4">Overall % ↕</th>
                                <th scope="col" data-sort="5">Attendance Mark ↕</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $stu):
                                $sum = $studentSummaries[$stu['reg_no']];
                                $att = $sum['present_count'] + $sum['late_count'];
                            ?>
                                <tr data-dept="<?= htmlspecialchars((string) $stu['department'], ENT_QUOTES, 'UTF-8') ?>">
                                    <td><strong><?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) $stu['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $stu['department'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $stu['semester'], ENT_QUOTES, 'UTF-8') ?>)</td>
                                    <td><?= $att ?> / <?= $sum['total_classes'] ?></td>
                                    <td>
                                        <span class="badge <?= $sum['overall_pct'] >= 75 ? 'badge-p' : 'badge-a' ?>">
                                            <?= number_format((float) $sum['overall_pct'], 1) ?>%
                                        </span>
                                    </td>
                                    <td><?= $sum['attendance_marks']['marks'] ?> / <?= $sum['attendance_marks']['max'] ?></td>
                                    <td>
                                        <a class="btn btn-secondary btn-sm" href="?tab=attendance&amp;student=<?= urlencode((string) $stu['reg_no']) ?>">Mark 7 Periods</a>
                                        <a class="btn btn-secondary btn-sm" href="?tab=marks&amp;student=<?= urlencode((string) $stu['reg_no']) ?>">Marks</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'attendance'): ?>
            <h1 class="section-heading">7-Period Attendance Manager</h1>
            <p class="section-sub">Mark or delete Period 1 to Period 7 attendance records.</p>

            <div class="panel">
                <h2 class="panel-title">Load Student &amp; Date</h2>
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:20px;">
                    <input type="hidden" name="tab" value="attendance">
                    <div class="field" style="margin:0;">
                        <label for="sel-stu">Student</label>
                        <select id="sel-stu" name="student">
                            <?php foreach ($students as $stu): ?>
                                <option value="<?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>" <?= $selectedStu === $stu['reg_no'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $stu['reg_no'] . ' — ' . $stu['name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="sel-date">Date</label>
                        <input type="date" id="sel-date" name="date" value="<?= htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Day</button>
                    </div>
                </form>

                <form method="POST" action="?tab=attendance&amp;student=<?= urlencode($selectedStu) ?>&amp;date=<?= urlencode($selectedDate) ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="mark_attendance">
                    <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="att_date" value="<?= htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="period-mark-grid" style="margin-bottom:18px;">
                        <?php foreach ($periodSlots as $pNum => $slot):
                            $curVal = $existingDayPeriods[(string) $pNum] ?? 'P';
                        ?>
                            <div class="period-mark-box">
                                <label for="p-<?= $pNum ?>"><?= htmlspecialchars((string) $slot['short'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $slot['start'], ENT_QUOTES, 'UTF-8') ?>)</label>
                                <select id="p-<?= $pNum ?>" name="periods[<?= $pNum ?>]">
                                    <option value="P" <?= $curVal === 'P' ? 'selected' : '' ?>>Present (P)</option>
                                    <option value="L" <?= $curVal === 'L' ? 'selected' : '' ?>>Late (L)</option>
                                    <option value="A" <?= $curVal === 'A' ? 'selected' : '' ?>>Absent (A)</option>
                                </select>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button type="submit" class="btn btn-primary">Save 7-Period Attendance</button>
                </form>
            </div>

            <div class="panel">
                <h2 class="panel-title">Recorded Attendance Dates (<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>)</h2>
                <?php $stuAttDates = $academics['attendance'][$selectedStu] ?? []; ?>
                <div class="table-wrapper">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">P1–P7</th>
                                <th scope="col">Delete</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stuAttDates as $dKey => $pMap): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $dKey, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars(implode(' ', array_map(static fn($k) => $pMap[(string) $k] ?? '-', range(1, 7))), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <form method="POST" action="?tab=attendance&amp;student=<?= urlencode($selectedStu) ?>" onsubmit="return confirm('Delete attendance for this date?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="delete_attendance">
                                            <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="att_date" value="<?= htmlspecialchars((string) $dKey, ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($tab === 'marks'): ?>
            <h1 class="section-heading">Internal Marks &amp; Exam Control</h1>
            <p class="section-sub">Save Series 1 (20), Series 2 (20), Assignment/Lab (10), and add or delete Exam Schedules/Results.</p>

            <div class="panel">
                <form method="GET" action="" class="form-grid-inline" style="margin-bottom:20px;">
                    <input type="hidden" name="tab" value="marks">
                    <div class="field" style="margin:0;">
                        <label for="marks-stu">Select Student</label>
                        <select id="marks-stu" name="student">
                            <?php foreach ($students as $stu): ?>
                                <option value="<?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>" <?= $selectedStu === $stu['reg_no'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $stu['reg_no'] . ' — ' . $stu['name'] . ' (' . $stu['department'] . ')', ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-secondary">Load Marks</button>
                    </div>
                </form>

                <div class="table-wrapper" tabindex="0" role="region" aria-label="Internal marks editor">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Code</th>
                                <th scope="col">Subject</th>
                                <th scope="col">Series 1 (/20)</th>
                                <th scope="col">Series 2 (/20)</th>
                                <th scope="col">Assignment (/10)</th>
                                <th scope="col">Save</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($selectedStuSubjects as $sub):
                                $m = $academics['internals'][$selectedStu][$sub['code']] ?? ['series1' => 0, 'series2' => 0, 'assignment' => 0];
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars((string) $sub['code'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) $sub['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td colspan="4">
                                        <form method="POST" action="?tab=marks&amp;student=<?= urlencode($selectedStu) ?>" class="form-grid-inline">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="save_internal">
                                            <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="subject_code" value="<?= htmlspecialchars((string) $sub['code'], ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="number" name="series1" min="0" max="20" value="<?= (int) $m['series1'] ?>" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                            <input type="number" name="series2" min="0" max="20" value="<?= (int) $m['series2'] ?>" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                            <input type="number" name="assignment" min="0" max="10" value="<?= (int) $m['assignment'] ?>" style="min-height:38px; padding:6px 8px; border:1px solid #96a89f; border-radius:8px;">
                                            <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel">
                <h2 class="panel-title">Add Exam Schedule / Result Entry (<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>)</h2>
                <form method="POST" action="?tab=marks&amp;student=<?= urlencode($selectedStu) ?>" class="form-grid-inline">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="add_exam">
                    <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="field" style="margin:0;">
                        <label for="ex-code">Subject Code</label>
                        <input type="text" id="ex-code" name="code" placeholder="4131" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-sub">Subject Name</label>
                        <input type="text" id="ex-sub" name="subject" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-date">Exam Date</label>
                        <input type="text" id="ex-date" name="exam_date" placeholder="2026-12-15 or Completed" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-sess">Session</label>
                        <input type="text" id="ex-sess" name="session" value="FN (09:30 AM)" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-grade">Result / Grade</label>
                        <input type="text" id="ex-grade" name="grade" value="Pending" required>
                    </div>
                    <div class="field" style="margin:0;">
                        <label for="ex-stat">Status</label>
                        <select id="ex-stat" name="status">
                            <option value="Scheduled">Scheduled</option>
                            <option value="Passed">Passed</option>
                            <option value="Published">Published</option>
                        </select>
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary">Add Exam Record</button>
                    </div>
                </form>

                <?php if (!empty($selectedStuExams)): ?>
                    <div class="table-wrapper" style="margin-top:18px;">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Code</th>
                                    <th scope="col">Subject</th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Grade</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Delete</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($selectedStuExams as $idx => $ex): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars((string) ($ex['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) ($ex['subject'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($ex['exam_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($ex['previous_sem_grade'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($ex['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <form method="POST" action="?tab=marks&amp;student=<?= urlencode($selectedStu) ?>" onsubmit="return confirm('Delete this exam record?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="delete_exam">
                                                <input type="hidden" name="reg_no" value="<?= htmlspecialchars($selectedStu, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="exam_index" value="<?= (int) $idx ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        <?php elseif ($tab === 'subjects'):
            $defaultDept = array_key_first($depts) ?? 'CT';
            $filterDept = $_GET['sub_dept'] ?? $defaultDept;
            if (!array_key_exists($filterDept, $depts)) {
                $filterDept = $defaultDept;
            }
            $deptSubjects = $academics['subjects'][$filterDept] ?? [];
            $semBuckets = [1 => [], 2 => [], 3 => [], 4 => [], 5 => [], 6 => []];
            foreach ($deptSubjects as $subItem) {
                $sNum = (int) ($subItem['semester'] ?? 1);
                if ($sNum < 1 || $sNum > 6) {
                    $sNum = 1;
                }
                $semBuckets[$sNum][] = $subItem;
            }
        ?>
            <h1 class="section-heading">Semester-Wise Subjects &amp; Labs (All 5 Departments)</h1>
            <p class="section-sub">Semesters 1–6 subjects and labs for BM, CT, CG, EL, and EE—add or delete entries anytime.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Add Subject or Lab to Semester</h2>
                    <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="add_subject">

                        <div class="field">
                            <label for="sub-dept">Department</label>
                            <select id="sub-dept" name="department">
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $filterDept === $code ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label for="sub-sem">Semester (1–6)</label>
                            <select id="sub-sem" name="semester">
                                <?php for ($s = 1; $s <= 6; $s++): ?>
                                    <option value="<?= $s ?>">Semester <?= $s ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label for="sub-type">Type</label>
                            <select id="sub-type" name="type">
                                <option value="Theory">Theory</option>
                                <option value="Lab">Lab</option>
                                <option value="Practical">Practical</option>
                                <option value="Project">Project</option>
                                <option value="Seminar">Seminar</option>
                            </select>
                        </div>

                        <div class="field">
                            <label for="sub-code">Subject / Lab Code</label>
                            <input type="text" id="sub-code" name="code" placeholder="e.g. 4131 or 4137" required>
                        </div>

                        <div class="field">
                            <label for="sub-name">Subject / Lab Name</label>
                            <input type="text" id="sub-name" name="name" placeholder="e.g. Object Oriented Programming Lab" required>
                        </div>

                        <div class="field">
                            <label for="sub-credits">Credits</label>
                            <input type="number" id="sub-credits" name="credits" step="0.5" min="0.5" max="10" value="3.0" required>
                        </div>

                        <button type="submit" class="btn btn-primary">Add Subject / Lab</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Semesters 1–6 Curriculum</h2>
                    <form method="GET" action="" class="form-grid-inline" style="margin-bottom:16px;">
                        <input type="hidden" name="tab" value="subjects">
                        <div class="field" style="margin:0;">
                            <label for="view-sub-dept">Department</label>
                            <select id="view-sub-dept" name="sub_dept">
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $filterDept === $code ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <button type="submit" class="btn btn-secondary">Load Department</button>
                        </div>
                    </form>

                    <?php for ($s = 1; $s <= 6; $s++): ?>
                        <details <?= $s === 1 ? 'open' : '' ?> style="margin-bottom:12px; border:1px solid var(--line); border-radius:10px; padding:10px 14px;">
                            <summary style="cursor:pointer; font-weight:600;">
                                Semester <?= $s ?> (<?= count($semBuckets[$s]) ?>)
                            </summary>
                            <?php if (empty($semBuckets[$s])): ?>
                                <p style="color:var(--muted); margin:8px 0 0; font-size:13.5px;">No subjects or labs recorded for Semester <?= $s ?>.</p>
                            <?php else: ?>
                                <div class="table-wrapper" style="margin-top:10px;">
                                    <table class="portal-table">
                                        <thead>
                                            <tr>
                                                <th scope="col">Code</th>
                                                <th scope="col">Subject / Lab</th>
                                                <th scope="col">Type</th>
                                                <th scope="col">Credits</th>
                                                <th scope="col">Delete</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($semBuckets[$s] as $row): ?>
                                                <tr>
                                                    <td><strong><?= htmlspecialchars((string) ($row['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                                    <td><?= htmlspecialchars((string) ($row['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td><span class="badge badge-info"><?= htmlspecialchars((string) ($row['type'] ?? 'Theory'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                                    <td><?= htmlspecialchars((string) ($row['credits'] ?? '3.0'), ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td>
                                                        <form method="POST" action="?tab=subjects&amp;sub_dept=<?= urlencode($filterDept) ?>" onsubmit="return confirm('Delete this subject/lab?');">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                            <input type="hidden" name="action" value="delete_subject">
                                                            <input type="hidden" name="department" value="<?= htmlspecialchars($filterDept, ENT_QUOTES, 'UTF-8') ?>">
                                                            <input type="hidden" name="semester" value="<?= $s ?>">
                                                            <input type="hidden" name="code" value="<?= htmlspecialchars((string) ($row['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </details>
                    <?php endfor; ?>
                </div>
            </div>

        <?php elseif ($tab === 'students'): ?>
            <h1 class="section-heading">Student Registration &amp; Accounts</h1>
            <p class="section-sub">Register students with photo upload across all 5 departments, delete accounts, reset passwords, or toggle status.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Register New Student</h2>
                    <form method="POST" action="?tab=students" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="add_student">

                        <div class="field">
                            <label for="stu-reg">Register Number</label>
                            <input type="text" id="stu-reg" name="reg_no" placeholder="e.g. 24CT015" required>
                        </div>
                        <div class="field">
                            <label for="stu-name">Full Name</label>
                            <input type="text" id="stu-name" name="name" required>
                        </div>
                        <div class="field">
                            <label for="stu-dept">Department</label>
                            <select id="stu-dept" name="department">
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="stu-sem">Semester</label>
                            <select id="stu-sem" name="semester">
                                <?php for ($s = 1; $s <= 6; $s++): ?>
                                    <option value="Semester <?= $s ?>" <?= $s === 4 ? 'selected' : '' ?>>Semester <?= $s ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="stu-photo">Student Registration Photo (JPG, PNG, WEBP — max 2 MB)</label>
                            <input type="file" id="stu-photo" name="student_photo" accept="image/jpeg,image/png,image/webp">
                        </div>
                        <div class="field">
                            <label for="stu-pw">Initial Password (min 8 chars)</label>
                            <input type="password" id="stu-pw" name="password" minlength="8" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Register Student</button>
                    </form>

                    <hr style="border:0; border-top:1px solid var(--line); margin:22px 0;">
                    <h2 class="panel-title">Reset Student Password</h2>
                    <form method="POST" action="?tab=students">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="reset_student_password">
                        <div class="field">
                            <label for="rst-stu">Student</label>
                            <select id="rst-stu" name="reg_no">
                                <?php foreach ($students as $stu): ?>
                                    <option value="<?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $stu['reg_no'] . ' — ' . $stu['name'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="rst-pw">New Password (min 8 chars)</label>
                            <input type="password" id="rst-pw" name="new_password" minlength="8" required>
                        </div>
                        <button type="submit" class="btn btn-secondary">Reset Password</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Registered Students Directory</h2>
                    <div style="display:flex; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                        <input type="search" class="stu-search-input" placeholder="Search reg no or name..." aria-label="Search student directory" style="min-height:36px; padding:6px 10px; border:1px solid #96a89f; border-radius:8px;">
                        <select class="stu-dept-select" aria-label="Filter student directory by department" style="min-height:36px; padding:6px 10px; border:1px solid #96a89f; border-radius:8px;">
                            <option value="">All Departments (5)</option>
                            <?php foreach ($depts as $code => $label): ?>
                                <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Student accounts table">
                        <table class="portal-table sortable-student-table">
                            <thead>
                                <tr>
                                    <th scope="col">Photo</th>
                                    <th scope="col" data-sort="1">Reg. No ↕</th>
                                    <th scope="col" data-sort="2">Name ↕</th>
                                    <th scope="col" data-sort="3">Dept ↕</th>
                                    <th scope="col" data-sort="4">Status ↕</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $stu):
                                    $pPath = trim((string) ($stu['photo_path'] ?? ''));
                                ?>
                                    <tr data-dept="<?= htmlspecialchars((string) $stu['department'], ENT_QUOTES, 'UTF-8') ?>">
                                        <td>
                                            <?php if ($pPath !== ''): ?>
                                                <img class="avatar-thumb" src="<?= htmlspecialchars($pPath, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string) $stu['name'], ENT_QUOTES, 'UTF-8') ?>">
                                            <?php else: ?>
                                                <span class="avatar-placeholder"><?= htmlspecialchars(strtoupper(substr((string) ($stu['name'] ?? 'S'), 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong><?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars((string) $stu['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) $stu['department'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <span class="badge <?= !empty($stu['active']) ? 'badge-p' : 'badge-a' ?>">
                                                <?= !empty($stu['active']) ? 'Active' : 'Disabled' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                                <form method="POST" action="?tab=students" style="display:inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="toggle_student">
                                                    <input type="hidden" name="reg_no" value="<?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-secondary btn-sm">
                                                        <?= !empty($stu['active']) ? 'Disable' : 'Enable' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" action="?tab=students" style="display:inline;" onsubmit="return confirm('Delete student <?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="delete_student">
                                                    <input type="hidden" name="reg_no" value="<?= htmlspecialchars((string) $stu['reg_no'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'teachers'): ?>
            <h1 class="section-heading">Teacher Registration &amp; Role Access</h1>
            <p class="section-sub">Register HOD, Class Teacher, Subject Teacher, and Lab Assistant accounts with password, photo, and role-specific access.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Register Teacher</h2>
                    <form method="POST" action="?tab=teachers" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="add_teacher">

                        <div class="field">
                            <label for="tch-id">Staff ID</label>
                            <input type="text" id="tch-id" name="staff_id" placeholder="e.g. STF101" required>
                        </div>
                        <div class="field">
                            <label for="tch-name">Full Name</label>
                            <input type="text" id="tch-name" name="full_name" required>
                        </div>
                        <div class="field">
                            <label for="tch-dept">Department</label>
                            <select id="tch-dept" name="department">
                                <?php foreach ($depts as $code => $label): ?>
                                    <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' — ' . $label, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="tch-role">Role &amp; Access Level</label>
                            <select id="tch-role" name="role">
                                <option value="HOD">HOD (Full Dept + Monthly Reports + Exams)</option>
                                <option value="Class Teacher">Class Teacher (Attendance + Monthly Reports + Internals + Notes)</option>
                                <option value="Subject Teacher" selected>Subject Teacher (Attendance + Internals + Exams + Notes)</option>
                                <option value="Lab Assistant">Lab Assistant (Attendance + Lab/Assignment Marks + Lab Notes)</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="tch-class">Assigned Class / Semester (Optional)</label>
                            <input type="text" id="tch-class" name="assigned_class" placeholder="e.g. Semester 4">
                        </div>
                        <div class="field">
                            <label for="tch-subs">Subject / Lab Codes (Optional comma-separated)</label>
                            <input type="text" id="tch-subs" name="subjects_assigned" placeholder="e.g. 4131, 4137">
                        </div>
                        <div class="field">
                            <label for="tch-pw">Password (min 8 chars)</label>
                            <input type="password" id="tch-pw" name="password" minlength="8" autocomplete="new-password" required>
                        </div>
                        <div class="field">
                            <label for="tch-mob">Mobile</label>
                            <input type="text" id="tch-mob" name="mobile" placeholder="10-digit mobile">
                        </div>
                        <div class="field">
                            <label for="tch-photo">Teacher Registration Photo (JPG, PNG, WEBP — max 2 MB)</label>
                            <input type="file" id="tch-photo" name="teacher_photo" accept="image/jpeg,image/png,image/webp">
                        </div>
                        <button type="submit" class="btn btn-primary">Register Teacher</button>
                    </form>

                    <hr style="border:0; border-top:1px solid var(--line); margin:22px 0;">
                    <h2 class="panel-title">Reset Teacher Password</h2>
                    <form method="POST" action="?tab=teachers">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="reset_teacher_password">
                        <div class="field">
                            <label for="rst-tch">Teacher</label>
                            <select id="rst-tch" name="staff_id">
                                <?php foreach ($teachers as $t):
                                    $tName = (string) ($t['full_name'] ?? $t['name'] ?? 'Teacher');
                                ?>
                                    <option value="<?= htmlspecialchars((string) ($t['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars((string) ($t['staff_id'] ?? '') . ' — ' . $tName . ' (' . ($t['role'] ?? $t['designation'] ?? 'Faculty') . ')', ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="rst-tch-pw">New Password (min 8 chars)</label>
                            <input type="password" id="rst-tch-pw" name="new_password" minlength="8" autocomplete="new-password" required>
                        </div>
                        <button type="submit" class="btn btn-secondary">Update Teacher Password</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Teachers &amp; Role Access Directory</h2>
                    <div class="table-wrapper">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Photo</th>
                                    <th scope="col">Staff ID</th>
                                    <th scope="col">Name</th>
                                    <th scope="col">Dept</th>
                                    <th scope="col">Role</th>
                                    <th scope="col">Delete</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teachers as $t):
                                    $tPhoto = trim((string) ($t['photo_path'] ?? ''));
                                    $tDisplayName = (string) ($t['full_name'] ?? $t['name'] ?? 'Teacher');
                                    $tRole = (string) ($t['role'] ?? $t['designation'] ?? 'Subject Teacher');
                                ?>
                                    <tr>
                                        <td>
                                            <?php if ($tPhoto !== ''): ?>
                                                <img class="avatar-thumb" src="<?= htmlspecialchars($tPhoto, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($tDisplayName, ENT_QUOTES, 'UTF-8') ?>">
                                            <?php else: ?>
                                                <span class="avatar-placeholder"><?= htmlspecialchars(strtoupper(substr($tDisplayName, 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong><?= htmlspecialchars((string) ($t['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong></td>
                                        <td><?= htmlspecialchars($tDisplayName, ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) ($t['department'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="badge badge-info"><?= htmlspecialchars($tRole, ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td>
                                            <form method="POST" action="?tab=teachers" onsubmit="return confirm('Delete teacher <?= htmlspecialchars((string) ($t['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>?');">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="delete_teacher">
                                                <input type="hidden" name="staff_id" value="<?= htmlspecialchars((string) ($t['staff_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'surveys'): ?>
            <h1 class="section-heading">Student Surveys &amp; Feedback</h1>
            <p class="section-sub">Publish campus or academic surveys, toggle status, or delete surveys.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Create New Survey</h2>
                    <form method="POST" action="?tab=surveys">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="create_survey">
                        <div class="field">
                            <label for="srv-title">Survey Title</label>
                            <input type="text" id="srv-title" name="title" required>
                        </div>
                        <div class="field">
                            <label for="srv-desc">Description / Prompt</label>
                            <textarea id="srv-desc" name="description" rows="4" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Publish Survey</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Active &amp; Published Surveys</h2>
                    <div class="table-wrapper" tabindex="0" role="region" aria-label="Surveys list">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Survey</th>
                                    <th scope="col">Responses</th>
                                    <th scope="col">Avg Rating</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($surveyData['surveys'] ?? [] as $srv):
                                    $srvResponses = array_values(array_filter($surveyData['responses'] ?? [], static fn($r) => ($r['survey_id'] ?? '') === ($srv['id'] ?? '')));
                                    $cnt = count($srvResponses);
                                    $avg = $cnt > 0 ? round(array_sum(array_column($srvResponses, 'rating')) / $cnt, 1) : 0;
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars((string) $srv['title'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                            <small style="color:var(--muted);"><?= htmlspecialchars((string) $srv['description'], ENT_QUOTES, 'UTF-8') ?></small>
                                        </td>
                                        <td><?= $cnt ?></td>
                                        <td><?= $cnt > 0 ? "{$avg} / 5" : '—' ?></td>
                                        <td>
                                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                                <form method="POST" action="?tab=surveys" style="display:inline;">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="toggle_survey">
                                                    <input type="hidden" name="survey_id" value="<?= htmlspecialchars((string) $srv['id'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-secondary btn-sm">
                                                        <?= !empty($srv['active']) ? 'Close' : 'Reopen' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" action="?tab=surveys" style="display:inline;" onsubmit="return confirm('Delete this survey?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="action" value="delete_survey">
                                                    <input type="hidden" name="survey_id" value="<?= htmlspecialchars((string) $srv['id'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($tab === 'security'): ?>
            <h1 class="section-heading">Security Controls &amp; Audit Log</h1>
            <p class="section-sub">Password rotation, brute-force lockout controls, and live security event history.</p>

            <div class="grid-2">
                <div class="panel">
                    <h2 class="panel-title">Change Admin Password</h2>
                    <form method="POST" action="?tab=security">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="change_admin_password">
                        <div class="field">
                            <label for="cur-pw">Current Password</label>
                            <input type="password" id="cur-pw" name="current_password" autocomplete="current-password" required>
                        </div>
                        <div class="field">
                            <label for="new-pw">New Password (min 10 chars)</label>
                            <input type="password" id="new-pw" name="new_password" autocomplete="new-password" minlength="10" required>
                        </div>
                        <div class="field">
                            <label for="conf-pw">Confirm New Password</label>
                            <input type="password" id="conf-pw" name="confirm_password" autocomplete="new-password" minlength="10" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Update Admin Password</button>
                    </form>
                </div>

                <div class="panel">
                    <h2 class="panel-title">Hardening Status &amp; Lockouts</h2>
                    <ul style="padding-inline-start:18px; color:var(--muted); font-size:13.5px; display:flex; flex-direction:column; gap:8px; margin-bottom:18px;">
                        <li><strong>Password Hashing:</strong> <code>PASSWORD_DEFAULT</code> (bcrypt/argon2)</li>
                        <li><strong>Session Protection:</strong> HttpOnly + SameSite=Lax + UA binding + 30m idle timeout + periodic ID rotation</li>
                        <li><strong>HTTP Security Headers:</strong> CSP with nonce, <code>X-Frame-Options: DENY</code>, <code>nosniff</code>, <code>no-store</code></li>
                        <li><strong>Brute-Force Defense:</strong> 5 failed attempts triggers 15-minute lockout</li>
                        <li><strong>Active Lockout Buckets:</strong> <?= count($rateLimits['buckets'] ?? []) ?></li>
                        <li><strong>MySQL Database Sync:</strong>
                            <?php if ($syncPdo): ?>
                                <span class="badge badge-success">Connected (<?= htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') ?>)</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Disconnected (<?= htmlspecialchars((string)$dbConnErr, ENT_QUOTES, 'UTF-8') ?>)</span>
                            <?php endif; ?>
                        </li>
                    </ul>
                    <div style="display:flex; gap:10px; flex-wrap:wrap;">
                        <form method="POST" action="?tab=security">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="clear_lockouts">
                            <button type="submit" class="btn btn-danger btn-sm">Clear All Lockout Buckets</button>
                        </form>
                        <form method="POST" action="?tab=security">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="sync_mysql_now">
                            <button type="submit" class="btn btn-primary btn-sm">Sync All Data to MySQL Now</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="panel">
                <h2 class="panel-title">Recent Security &amp; Audit Events</h2>
                <div class="table-wrapper" tabindex="0" role="region" aria-label="Audit log">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Time</th>
                                <th scope="col">Event</th>
                                <th scope="col">Actor</th>
                                <th scope="col">IP</th>
                                <th scope="col">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($auditData['events'] ?? [], 0, 25) as $ev): ?>
                                <tr>
                                    <td style="white-space:nowrap;"><?= htmlspecialchars((string) $ev['time'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="badge badge-info"><?= htmlspecialchars((string) $ev['event'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><strong><?= htmlspecialchars((string) $ev['actor'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars((string) $ev['ip'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string) $ev['details'], ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script nonce="<?= htmlspecialchars($cspNonce, ENT_QUOTES, 'UTF-8') ?>">
    (() => {
        const table = document.querySelector('.sortable-student-table');
        if (!table) return;
        const tbody = table.querySelector('tbody');
        const searchInput = document.querySelector('.stu-search-input');
        const deptSelect = document.querySelector('.stu-dept-select');
        const headers = table.querySelectorAll('th[data-sort]');
        let sortCol = null;
        let asc = true;

        function updateTable() {
            const q = (searchInput?.value || '').trim().toLowerCase();
            const dept = (deptSelect?.value || '').trim().toUpperCase();
            const rows = Array.from(tbody.querySelectorAll('tr'));

            rows.forEach((tr) => {
                const text = tr.textContent.toLowerCase();
                const rowDept = (tr.dataset.dept || '').toUpperCase();
                const matchesQuery = !q || text.includes(q);
                const matchesDept = !dept || rowDept === dept;
                tr.style.display = (matchesQuery && matchesDept) ? '' : 'none';
            });

            if (sortCol !== null) {
                rows.sort((a, b) => {
                    const av = a.children[sortCol]?.innerText.trim() || '';
                    const bv = b.children[sortCol]?.innerText.trim() || '';
                    const numA = parseFloat(av.replace(/[^0-9.-]/g, ''));
                    const numB = parseFloat(bv.replace(/[^0-9.-]/g, ''));
                    const bothNum = !Number.isNaN(numA) && !Number.isNaN(numB) && /\d/.test(av) && /\d/.test(bv);
                    const cmp = bothNum
                        ? (numA - numB)
                        : av.localeCompare(bv, undefined, { numeric: true, sensitivity: 'base' });
                    return asc ? cmp : -cmp;
                });
                rows.forEach((r) => tbody.appendChild(r));
            }
        }

        headers.forEach((th) => {
            th.style.cursor = 'pointer';
            th.addEventListener('click', () => {
                const idx = Number(th.dataset.sort);
                asc = (sortCol === idx) ? !asc : true;
                sortCol = idx;
                updateTable();
            });
        });

        searchInput?.addEventListener('input', updateTable);
        deptSelect?.addEventListener('change', updateTable);
    })();
    </script>
</body>

</html>