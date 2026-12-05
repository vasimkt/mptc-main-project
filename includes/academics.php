<?php
/**
 * Core academic domain model, relational helpers, seeding, and calculations for MPTC Vadakara.
 * Maintains the clean academic hierarchy:
 *   Department -> Class (Dept + Semester) -> Batch (B1, B2, B3...) -> Subject / Lab -> Teacher -> Student
 */

require_once __DIR__ . '/store.php';

date_default_timezone_set('Asia/Kolkata');

function getPeriodSlots(): array
{
    return [
        1 => ['label' => 'Period 1', 'short' => 'P1', 'start' => '09:00', 'end' => '09:50'],
        2 => ['label' => 'Period 2', 'short' => 'P2', 'start' => '09:50', 'end' => '10:40'],
        3 => ['label' => 'Period 3', 'short' => 'P3', 'start' => '10:55', 'end' => '11:45'],
        4 => ['label' => 'Period 4', 'short' => 'P4', 'start' => '11:45', 'end' => '12:35'],
        5 => ['label' => 'Period 5', 'short' => 'P5', 'start' => '13:30', 'end' => '14:20'],
        6 => ['label' => 'Period 6', 'short' => 'P6', 'start' => '14:20', 'end' => '15:10'],
        7 => ['label' => 'Period 7', 'short' => 'P7', 'start' => '15:15', 'end' => '16:05'],
    ];
}

function normalizeDeptCode(string $code): string
{
    $clean = strtoupper(trim($code));
    $legacyMap = [
        'CE'  => 'CT',
        'BME' => 'BM',
        'CHE' => 'CG',
        'ELE' => 'EL',
        'EEE' => 'EE',
    ];
    return $legacyMap[$clean] ?? $clean;
}

function defaultDepartmentsCatalog(): array
{
    return [
        'BM' => ['code' => 'BM', 'name' => 'Biomedical Engineering', 'short_name' => 'Biomedical', 'active' => true],
        'CT' => ['code' => 'CT', 'name' => 'Computer Engineering', 'short_name' => 'Computer Engg', 'active' => true],
        'CG' => ['code' => 'CG', 'name' => 'Computer Science and Technology', 'short_name' => 'Computer Science', 'active' => true],
        'EL' => ['code' => 'EL', 'name' => 'Electronics Engineering', 'short_name' => 'Electronics', 'active' => true],
        'EE' => ['code' => 'EE', 'name' => 'Electrical & Electronics Engineering', 'short_name' => 'Electrical', 'active' => true],
    ];
}

function getDepartmentsCatalog(?array $academics = null): array
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $depts = $academics['departments'] ?? [];
    if (!is_array($depts) || empty($depts)) {
        return defaultDepartmentsCatalog();
    }
    return $depts;
}

function getDepartmentNames(?array $academics = null): array
{
    $catalog = getDepartmentsCatalog($academics);
    $names = [];
    foreach ($catalog as $code => $info) {
        if (is_array($info) && ($info['active'] ?? true)) {
            $names[(string) $code] = (string) ($info['name'] ?? $code);
        } elseif (is_string($info)) {
            $names[(string) $code] = $info;
        }
    }
    return !empty($names) ? $names : [
        'BM' => 'Biomedical Engineering',
        'CT' => 'Computer Engineering',
        'CG' => 'Computer Science and Technology',
        'EL' => 'Electronics Engineering',
        'EE' => 'Electrical & Electronics Engineering',
    ];
}

function parseSemesterNumber(?string $semLabel): int
{
    if ($semLabel === null || trim($semLabel) === '') {
        return 0;
    }
    if (preg_match('/(\d+)/', $semLabel, $m)) {
        $num = (int) $m[1];
        return ($num >= 1 && $num <= 6) ? $num : 0;
    }
    return 0;
}

function formatSemesterAndYear(int $semNum): string
{
    $ordinalMap = [
        1 => '1st Semester',
        2 => '2nd Semester',
        3 => '3rd Semester',
        4 => '4th Semester',
        5 => '5th Semester',
        6 => '6th Semester',
    ];
    $semText = $ordinalMap[$semNum] ?? ("Semester " . $semNum);
    if ($semNum === 1 || $semNum === 2) {
        $yearText = '1st Year';
    } elseif ($semNum === 3 || $semNum === 4) {
        $yearText = '2nd Year';
    } elseif ($semNum === 5 || $semNum === 6) {
        $yearText = '3rd Year';
    } else {
        $yearText = 'Diploma';
    }
    return "{$semText} ({$yearText})";
}

function makeClassId(string $deptCode, int $semester): string
{
    return normalizeDeptCode($deptCode) . '-S' . max(1, min(6, $semester));
}

function normalizeFacultyRole(string $role): string
{
    $r = strtolower(trim($role));
    return match ($r) {
        'hod', 'head of department' => 'HOD',
        'sub hod', 'sub-hod', 'sub_hod', 'assistant hod' => 'Sub HOD',
        'class tutor', 'class teacher', 'tutor' => 'Class Tutor',
        default => 'Teacher',
    };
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

function defaultSeedTeachers(): array
{
    return [
        [
            'id' => 'tch-hod-ct',
            'staff_id' => 'HOD_CT01',
            'full_name' => 'Dr. Suresh Babu',
            'name' => 'Dr. Suresh Babu',
            'department' => 'CT',
            'role' => 'HOD',
            'designation' => 'Head of Department (CT)',
            'assigned_class' => '',
            'subjects' => ['6131C', '6132A', '5131'],
            'password_hash' => password_hash('Teacher@2026', PASSWORD_DEFAULT),
            'mobile' => '9847100001',
            'active' => true,
            'created_at' => date('c'),
        ],
        [
            'id' => 'tch-subhod-ct',
            'staff_id' => 'SUBHOD_CT01',
            'full_name' => 'Anitha Krishnan',
            'name' => 'Anitha Krishnan',
            'department' => 'CT',
            'role' => 'Sub HOD',
            'designation' => 'Sub HOD · Computer Engineering',
            'assigned_class' => 'Semester 4',
            'subjects' => ['4131', '4132', '4136'],
            'password_hash' => password_hash('Teacher@2026', PASSWORD_DEFAULT),
            'mobile' => '9847100002',
            'active' => true,
            'created_at' => date('c'),
        ],
        [
            'id' => 'tch-1',
            'staff_id' => 'TCH_CT01',
            'full_name' => 'Meera Nair',
            'name' => 'Meera Nair',
            'department' => 'CT',
            'role' => 'Teacher',
            'designation' => 'Lecturer in Computer Engineering',
            'assigned_class' => 'Semester 6',
            'subjects' => ['6131C', '6139C', '4131'],
            'password_hash' => password_hash('Teacher@2026', PASSWORD_DEFAULT),
            'mobile' => '9847100003',
            'active' => true,
            'created_at' => date('c'),
        ],
        [
            'id' => 'tch-2',
            'staff_id' => 'TCH_BM01',
            'full_name' => 'Rajesh Menon',
            'name' => 'Rajesh Menon',
            'department' => 'BM',
            'role' => 'Class Tutor',
            'designation' => 'Class Tutor · Biomedical',
            'assigned_class' => 'Semester 3',
            'subjects' => ['3061', '3062', '3067'],
            'password_hash' => password_hash('Teacher@2026', PASSWORD_DEFAULT),
            'mobile' => '9847100004',
            'active' => true,
            'created_at' => date('c'),
        ],
        [
            'id' => 'tch-3',
            'staff_id' => 'TCH_EE01',
            'full_name' => 'Deepa S',
            'name' => 'Deepa S',
            'department' => 'EE',
            'role' => 'Class Tutor',
            'designation' => 'Class Tutor · Electrical & Electronics',
            'assigned_class' => 'Semester 6',
            'subjects' => ['6051A', '6057', '6001'],
            'password_hash' => password_hash('Teacher@2026', PASSWORD_DEFAULT),
            'mobile' => '9847100005',
            'active' => true,
            'created_at' => date('c'),
        ],
    ];
}

function defaultSeedParents(): array
{
    return [
        [
            'id' => 'par-1',
            'parent_id' => 'PAR_24CE001',
            'name' => 'Suresh K',
            'phone' => '9847001122',
            'linked_students' => ['24CE001'],
            'password_hash' => password_hash('Parent@2026', PASSWORD_DEFAULT),
            'active' => true,
            'created_at' => date('c'),
        ],
    ];
}

function defaultLabsSeed(): array
{
    return [
        ['id' => 'lab-ct-1', 'code' => 'CT-LAB1', 'name' => 'Software & Web Programming Lab', 'department' => 'CT', 'semester' => 6, 'room_no' => 'CT Block 201', 'capacity' => 32, 'incharge_staff_id' => '0001', 'active' => true],
        ['id' => 'lab-ct-2', 'code' => 'CT-LAB2', 'name' => 'Linux & Computer Networks Lab', 'department' => 'CT', 'semester' => 4, 'room_no' => 'CT Block 202', 'capacity' => 30, 'incharge_staff_id' => 'SUBHOD_CT01', 'active' => true],
        ['id' => 'lab-bm-1', 'code' => 'BM-LAB1', 'name' => 'Biomedical Sensors & Instrumentation Lab', 'department' => 'BM', 'semester' => 3, 'room_no' => 'BM Block 104', 'capacity' => 28, 'incharge_staff_id' => 'TCH_BM01', 'active' => true],
        ['id' => 'lab-cg-1', 'code' => 'CG-LAB1', 'name' => 'Cloud & Cybersecurity Lab', 'department' => 'CG', 'semester' => 6, 'room_no' => 'CG Block 301', 'capacity' => 30, 'incharge_staff_id' => '', 'active' => true],
        ['id' => 'lab-el-1', 'code' => 'EL-LAB1', 'name' => 'Embedded Systems & PCB Lab', 'department' => 'EL', 'semester' => 5, 'room_no' => 'EL Block 102', 'capacity' => 30, 'incharge_staff_id' => '', 'active' => true],
        ['id' => 'lab-ee-1', 'code' => 'EE-LAB1', 'name' => 'Electrical Machines & CAD Lab', 'department' => 'EE', 'semester' => 6, 'room_no' => 'EE Workshop 01', 'capacity' => 30, 'incharge_staff_id' => 'TCH_EE01', 'active' => true],
    ];
}

function defaultBatchesSeed(): array
{
    $batches = [];
    $seedClasses = [
        ['CT', 6, 'CT-LAB1'],
        ['CT', 4, 'CT-LAB2'],
        ['BM', 3, 'BM-LAB1'],
        ['EE', 6, 'EE-LAB1'],
    ];
    foreach ($seedClasses as [$dept, $sem, $labCode]) {
        $classId = makeClassId($dept, $sem);
        foreach (['B1', 'B2', 'B3'] as $idx => $bCode) {
            $batches[] = [
                'id' => strtolower($classId . '-' . $bCode),
                'class_id' => $classId,
                'department' => $dept,
                'semester' => $sem,
                'code' => $bCode,
                'name' => "Batch {$bCode}",
                'lab_code' => $labCode,
                'active' => true,
            ];
        }
    }
    return $batches;
}

/**
 * Ensure initial academic records, relational structure, users, materials, and lesson plans exist.
 * Non-destructive: preserves all existing students, teachers, attendance, and marks.
 */
function ensureSeedData(): void
{
    if (!is_file(storePath('users'))) {
        $users = [
            'admins' => [
                [
                    'id' => 'adm-1',
                    'username' => 'admin',
                    'name' => 'College Administrator',
                    'role_title' => 'System & Academic Admin',
                    'password_hash' => password_hash('Admin@Mptc2026', PASSWORD_DEFAULT),
                    'must_change_password' => true,
                    'active' => true,
                    'created_at' => date('c'),
                ],
            ],
            'students' => [
                [
                    'id' => 'stu-1',
                    'reg_no' => '24CT001',
                    'name' => 'Aravind K',
                    'department' => 'CT',
                    'semester' => 'Semester 6',
                    'batch' => 'B1',
                    'email' => 'aravind.24ct001@mptc.local',
                    'password_hash' => password_hash('Student@2026', PASSWORD_DEFAULT),
                    'active' => true,
                    'created_at' => date('c'),
                ],
                [
                    'id' => 'stu-2',
                    'reg_no' => '24BM012',
                    'name' => 'Sneha M',
                    'department' => 'BM',
                    'semester' => 'Semester 3',
                    'batch' => 'B1',
                    'email' => 'sneha.24bm012@mptc.local',
                    'password_hash' => password_hash('Student@2026', PASSWORD_DEFAULT),
                    'active' => true,
                    'created_at' => date('c'),
                ],
                [
                    'id' => 'stu-3',
                    'reg_no' => '24EE007',
                    'name' => 'Rahul P',
                    'department' => 'EE',
                    'semester' => 'Semester 6',
                    'batch' => 'B2',
                    'email' => 'rahul.24ee007@mptc.local',
                    'password_hash' => password_hash('Student@2026', PASSWORD_DEFAULT),
                    'active' => true,
                    'created_at' => date('c'),
                ],
            ],
            'teachers' => defaultSeedTeachers(),
            'parents' => defaultSeedParents(),
        ];
        storeWrite('users', $users);
    } else {
        // Non-destructive upgrade: add seed role accounts if missing and ensure student batches exist
        $existingUsers = storeRead('users', []);
        $needsUserUpdate = false;

        $existingTeachers = $existingUsers['teachers'] ?? [];
        $existingStaffIds = array_map(
            static fn($t) => strtoupper((string) ($t['staff_id'] ?? '')),
            $existingTeachers
        );
        foreach (defaultSeedTeachers() as $seedTch) {
            if (!in_array(strtoupper($seedTch['staff_id']), $existingStaffIds, true)) {
                $existingTeachers[] = $seedTch;
                $needsUserUpdate = true;
            }
        }

        $existingStudents = $existingUsers['students'] ?? [];
        foreach ($existingStudents as &$stu) {
            if (!isset($stu['batch']) || $stu['batch'] === '') {
                $stu['batch'] = 'B1';
                $needsUserUpdate = true;
            }
        }
        unset($stu);

        if (!isset($existingUsers['parents'])) {
            $existingUsers['parents'] = defaultSeedParents();
            $needsUserUpdate = true;
        }

        if ($needsUserUpdate) {
            storeUpdate('users', static function (array $u) use ($existingTeachers, $existingStudents): array {
                $u['teachers'] = $existingTeachers;
                $u['students'] = $existingStudents;
                if (!isset($u['parents'])) {
                    $u['parents'] = defaultSeedParents();
                }
                return $u;
            });
        }
    }

    // Ensure academics relational structures exist without erasing existing data
    $acadExists = is_file(storePath('academics'));
    $acad = $acadExists ? storeRead('academics', []) : [];
    $needsAcadWrite = !$acadExists;

    if (empty($acad['departments']) || !is_array($acad['departments'])) {
        $acad['departments'] = defaultDepartmentsCatalog();
        $needsAcadWrite = true;
    }

    $defaults = getDefaultMptcCurriculum();
    if (empty($acad['subjects']) || !is_array($acad['subjects'])) {
        $acad['subjects'] = $defaults;
        $needsAcadWrite = true;
    } else {
        foreach ($defaults as $dCode => $items) {
            if (empty($acad['subjects'][$dCode])) {
                $acad['subjects'][$dCode] = $items;
                $needsAcadWrite = true;
            }
        }
    }

    if (empty($acad['classes']) || !is_array($acad['classes'])) {
        $acad['classes'] = [];
        foreach (array_keys($acad['departments']) as $dCode) {
            for ($s = 1; $s <= 6; $s++) {
                $cId = makeClassId($dCode, $s);
                $acad['classes'][$cId] = [
                    'id' => $cId,
                    'department' => $dCode,
                    'semester' => $s,
                    'semester_label' => 'Semester ' . $s,
                    'year_label' => formatSemesterAndYear($s),
                    'tutor_staff_id' => '',
                    'academic_year' => '2026-2027',
                ];
            }
        }
        // Connect existing tutors from users.json.php
        $usersNow = storeRead('users', ['teachers' => []]);
        foreach ($usersNow['teachers'] ?? [] as $tch) {
            $roleNorm = normalizeFacultyRole((string) ($tch['role'] ?? $tch['designation'] ?? ''));
            $tDept = normalizeDeptCode((string) ($tch['department'] ?? ''));
            $tSem = parseSemesterNumber((string) ($tch['assigned_class'] ?? ''));
            if ($roleNorm === 'Class Tutor' && $tDept !== '' && $tSem >= 1 && $tSem <= 6) {
                $cId = makeClassId($tDept, $tSem);
                if (isset($acad['classes'][$cId]) && empty($acad['classes'][$cId]['tutor_staff_id'])) {
                    $acad['classes'][$cId]['tutor_staff_id'] = (string) ($tch['staff_id'] ?? '');
                }
            }
        }
        $needsAcadWrite = true;
    }

    if (empty($acad['batches']) || !is_array($acad['batches'])) {
        $acad['batches'] = defaultBatchesSeed();
        $needsAcadWrite = true;
    }

    if (empty($acad['labs']) || !is_array($acad['labs'])) {
        $acad['labs'] = defaultLabsSeed();
        $needsAcadWrite = true;
    }

    if (!isset($acad['teacher_assignments']) || !is_array($acad['teacher_assignments'])) {
        $acad['teacher_assignments'] = [];
        $usersNow = storeRead('users', ['teachers' => []]);
        foreach ($usersNow['teachers'] ?? [] as $tch) {
            $sid = (string) ($tch['staff_id'] ?? '');
            $tDept = normalizeDeptCode((string) ($tch['department'] ?? 'CT'));
            $tSem = parseSemesterNumber((string) ($tch['assigned_class'] ?? ''));
            if ($tSem <= 0) {
                $tSem = 6;
            }
            $subs = is_array($tch['subjects'] ?? null) ? $tch['subjects'] : [];
            if (empty($subs) && !empty($acad['subjects'][$tDept])) {
                $semSubs = array_values(array_filter(
                    $acad['subjects'][$tDept],
                    static fn($x) => (int) ($x['semester'] ?? 0) === $tSem
                ));
                if (!empty($semSubs)) {
                    $subs = [(string) $semSubs[0]['code']];
                    if (isset($semSubs[1])) {
                        $subs[] = (string) $semSubs[1]['code'];
                    }
                }
            }
            foreach ($subs as $subCode) {
                $subMeta = findSubjectMeta($tDept, (string) $subCode, $acad);
                $subSem = (int) ($subMeta['semester'] ?? $tSem);
                $acad['teacher_assignments'][] = [
                    'id' => 'ta-' . substr(md5($sid . '|' . $tDept . '|' . $subSem . '|' . $subCode), 0, 8),
                    'staff_id' => $sid,
                    'department' => $tDept,
                    'semester' => $subSem > 0 ? $subSem : $tSem,
                    'class_id' => makeClassId($tDept, $subSem > 0 ? $subSem : $tSem),
                    'subject_code' => strtoupper(trim((string) $subCode)),
                    'batch' => 'ALL',
                    'assigned_by' => 'System Seed',
                    'created_at' => date('c'),
                ];
            }
        }
        $needsAcadWrite = true;
    }

    if (empty($acad['timetables']) || !is_array($acad['timetables'])) {
        $timetables = [];
        foreach ($acad['subjects'] as $dept => $subs) {
            if (count($subs) < 5) {
                continue;
            }
            $timetables[$dept] = [
                '1' => [$subs[0]['code'], $subs[1]['code'], $subs[2]['code'], $subs[3]['code'], $subs[4]['code'], $subs[4]['code'], $subs[0]['code']],
                '2' => [$subs[2]['code'], $subs[0]['code'], $subs[3]['code'], $subs[1]['code'], $subs[1]['code'], $subs[4]['code'], $subs[4]['code']],
                '3' => [$subs[3]['code'], $subs[2]['code'], $subs[0]['code'], $subs[4]['code'], $subs[4]['code'], $subs[1]['code'], $subs[2]['code']],
                '4' => [$subs[1]['code'], $subs[3]['code'], $subs[2]['code'], $subs[0]['code'], $subs[3]['code'], $subs[4]['code'], $subs[4]['code']],
                '5' => [$subs[0]['code'], $subs[1]['code'], $subs[3]['code'], $subs[2]['code'], $subs[2]['code'], $subs[0]['code'], $subs[3]['code']],
            ];
        }
        $acad['timetables'] = $timetables;
        $needsAcadWrite = true;
    }

    if (!isset($acad['attendance'])) {
        $acad['attendance'] = [];
        $needsAcadWrite = true;
    }
    if (!isset($acad['attendance_sessions'])) {
        $acad['attendance_sessions'] = [];
        $needsAcadWrite = true;
    }
    if (!isset($acad['internals'])) {
        $acad['internals'] = [];
        $needsAcadWrite = true;
    }
    if (!isset($acad['exams'])) {
        $acad['exams'] = [];
        $needsAcadWrite = true;
    }

    if ($needsAcadWrite) {
        storeWrite('academics', $acad);
    }

    if (!is_file(storePath('materials'))) {
        storeWrite('materials', [
            'drive_links' => [
                'google_drive' => 'https://drive.google.com/drive/folders/',
                'onedrive' => 'https://onedrive.live.com/',
            ],
            'items' => [
                [
                    'id' => 'mat-1',
                    'title' => 'Software Testing — Complete Module Notes & Question Bank',
                    'type' => 'Question Bank',
                    'department' => 'CT',
                    'semester' => 6,
                    'subject_code' => '6131C',
                    'subject_name' => 'Software Testing',
                    'provider' => 'Google Drive',
                    'url' => 'https://drive.google.com/drive/folders/',
                    'description' => 'BTE Kerala previous semester question papers, unit-wise important questions, and black-box/white-box testing notes.',
                    'uploaded_by_id' => '0001',
                    'uploaded_by_name' => 'HARMIYA',
                    'uploaded_by_role' => 'Class Tutor',
                    'created_at' => date('c'),
                ],
                [
                    'id' => 'mat-2',
                    'title' => 'Database Management Systems (DBMS) — Lecture Notes & SQL Lab Guide',
                    'type' => 'Study Notes',
                    'department' => 'CT',
                    'semester' => 3,
                    'subject_code' => '3133',
                    'subject_name' => 'Database Management Systems',
                    'provider' => 'OneDrive',
                    'url' => 'https://onedrive.live.com/',
                    'description' => 'ER diagrams, normalization solved examples, and SQL query lab exercises for diploma students.',
                    'uploaded_by_id' => 'HOD_CT01',
                    'uploaded_by_name' => 'Dr. Suresh Babu',
                    'uploaded_by_role' => 'HOD',
                    'created_at' => date('c'),
                ],
                [
                    'id' => 'mat-3',
                    'title' => 'Biomedical Sensors & Transducers — Question Bank',
                    'type' => 'Question Bank',
                    'department' => 'BM',
                    'semester' => 3,
                    'subject_code' => '3061',
                    'subject_name' => 'Biomedical Sensors & Transducers',
                    'provider' => 'Google Drive',
                    'url' => 'https://drive.google.com/drive/folders/',
                    'description' => 'Previous 5 years BTE question papers and schematic circuit diagrams.',
                    'uploaded_by_id' => 'TCH_BM01',
                    'uploaded_by_name' => 'Rajesh Menon',
                    'uploaded_by_role' => 'Class Tutor',
                    'created_at' => date('c'),
                ],
                [
                    'id' => 'mat-4',
                    'title' => 'Electric & Hybrid Vehicles — Unit Notes & Test Bank',
                    'type' => 'Study Notes',
                    'department' => 'EE',
                    'semester' => 6,
                    'subject_code' => '6051A',
                    'subject_name' => 'Electric and Hybrid Vehicles',
                    'provider' => 'OneDrive',
                    'url' => 'https://onedrive.live.com/',
                    'description' => 'Drivetrain architectures, BMS schematics, and motor control notes.',
                    'uploaded_by_id' => 'TCH_EE01',
                    'uploaded_by_name' => 'Deepa S',
                    'uploaded_by_role' => 'Class Tutor',
                    'created_at' => date('c'),
                ],
            ],
        ]);
    }

    if (!is_file(storePath('lesson_plans'))) {
        storeWrite('lesson_plans', [
            'plans' => [
                [
                    'id' => 'lp-1',
                    'staff_id' => '0001',
                    'teacher_name' => 'HARMIYA',
                    'department' => 'CT',
                    'semester' => 6,
                    'batch' => 'ALL',
                    'subject_code' => '6131C',
                    'subject_name' => 'Software Testing',
                    'unit_no' => 'Unit 1',
                    'topic' => 'Software Testing Fundamentals, STLC & Defect Life Cycle',
                    'objectives' => 'Understand verification vs validation, test plan structure, and bug reporting.',
                    'teaching_method' => 'Lecture + Live Bug Tracker Demo',
                    'planned_date' => date('Y-m-d'),
                    'hours' => 2.0,
                    'status' => 'Completed',
                    'completed_date' => date('Y-m-d'),
                    'remarks' => 'Covered with real diploma project test case examples.',
                    'created_at' => date('c'),
                    'updated_at' => date('c'),
                ],
                [
                    'id' => 'lp-2',
                    'staff_id' => 'TCH_CT01',
                    'teacher_name' => 'Meera Nair',
                    'department' => 'CT',
                    'semester' => 6,
                    'batch' => 'B1',
                    'subject_code' => '6139C',
                    'subject_name' => 'Software Testing Lab',
                    'unit_no' => 'Lab 3',
                    'topic' => 'Automated Test Case Execution & Boundary Value Testing',
                    'objectives' => 'Execute boundary value and equivalence partitioning cases in lab batch B1.',
                    'teaching_method' => 'Hands-on Lab Session',
                    'planned_date' => date('Y-m-d', strtotime('+2 days')),
                    'hours' => 3.0,
                    'status' => 'Planned',
                    'completed_date' => '',
                    'remarks' => 'Lab sheet uploaded to shared Drive.',
                    'created_at' => date('c'),
                    'updated_at' => date('c'),
                ],
            ],
        ]);
    }

    if (!is_file(storePath('teacher_attendance'))) {
        storeWrite('teacher_attendance', ['records' => []]);
    }

    if (!is_file(storePath('surveys'))) {
        storeWrite('surveys', [
            'surveys' => [
                [
                    'id' => 'srv-1',
                    'title' => 'Mid-Semester Teaching & Laboratory Feedback',
                    'description' => 'Share your rating on theory clarity, practical lab sessions, and syllabus pacing.',
                    'active' => true,
                    'created_at' => date('c'),
                ],
            ],
            'responses' => [],
        ]);
    }

    if (!is_file(storePath('communications'))) {
        storeWrite('communications', [
            'notes' => [],
            'requests' => [],
        ]);
    }
}

function findSubjectMeta(string $deptCode, string $subjectCode, ?array $academics = null): ?array
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $normDept = normalizeDeptCode($deptCode);
    $pools = [$academics['subjects'][$deptCode] ?? [], $academics['subjects'][$normDept] ?? []];
    foreach ($pools as $list) {
        foreach ($list as $sub) {
            if (strcasecmp((string) ($sub['code'] ?? ''), $subjectCode) === 0) {
                return $sub;
            }
        }
    }
    return null;
}

function getSubjectsForClass(string $deptCode, int $semester, ?array $academics = null): array
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $normDept = normalizeDeptCode($deptCode);
    $list = $academics['subjects'][$normDept] ?? $academics['subjects'][$deptCode] ?? [];
    if ($semester <= 0) {
        return array_values($list);
    }
    return array_values(array_filter(
        $list,
        static fn($s) => (int) ($s['semester'] ?? 0) === $semester
    ));
}

function getClassBatches(string $deptCode, int $semester, ?array $academics = null): array
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $normDept = normalizeDeptCode($deptCode);
    $out = [];
    foreach ($academics['batches'] ?? [] as $b) {
        if (!($b['active'] ?? true)) {
            continue;
        }
        $bDept = normalizeDeptCode((string) ($b['department'] ?? ''));
        $bSem = (int) ($b['semester'] ?? 0);
        if ($bDept === $normDept && ($semester <= 0 || $bSem === $semester)) {
            $out[] = $b;
        }
    }
    return $out;
}

function getDepartmentLabs(string $deptCode, ?array $academics = null): array
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $normDept = normalizeDeptCode($deptCode);
    return array_values(array_filter(
        $academics['labs'] ?? [],
        static fn($l) => $normDept === '' || normalizeDeptCode((string) ($l['department'] ?? '')) === $normDept
    ));
}

function getClassTutorStaffId(string $deptCode, int $semester, ?array $academics = null, ?array $teachers = null): string
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $classId = makeClassId($deptCode, $semester);
    $tutorId = trim((string) ($academics['classes'][$classId]['tutor_staff_id'] ?? ''));
    if ($tutorId !== '') {
        return $tutorId;
    }
    if ($teachers === null) {
        $users = storeRead('users', ['teachers' => []]);
        $teachers = $users['teachers'] ?? [];
    }
    $normDept = normalizeDeptCode($deptCode);
    foreach ($teachers as $t) {
        $role = normalizeFacultyRole((string) ($t['role'] ?? $t['designation'] ?? ''));
        $tDept = normalizeDeptCode((string) ($t['department'] ?? ''));
        $tSem = parseSemesterNumber((string) ($t['assigned_class'] ?? ''));
        if ($role === 'Class Tutor' && $tDept === $normDept && $tSem === $semester) {
            return (string) ($t['staff_id'] ?? '');
        }
    }
    return '';
}

function getTutorAssignedClasses(array $teacher, ?array $academics = null): array
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $staffId = strtoupper(trim((string) ($teacher['staff_id'] ?? '')));
    $classes = [];

    foreach ($academics['classes'] ?? [] as $cId => $cInfo) {
        if (strcasecmp((string) ($cInfo['tutor_staff_id'] ?? ''), $staffId) === 0) {
            $classes[$cId] = $cInfo;
        }
    }

    $role = normalizeFacultyRole((string) ($teacher['role'] ?? $teacher['designation'] ?? ''));
    $tDept = normalizeDeptCode((string) ($teacher['department'] ?? ''));
    $tSem = parseSemesterNumber((string) ($teacher['assigned_class'] ?? ''));
    if ($role === 'Class Tutor' && $tDept !== '' && $tSem >= 1 && $tSem <= 6) {
        $cId = makeClassId($tDept, $tSem);
        if (!isset($classes[$cId])) {
            $classes[$cId] = $academics['classes'][$cId] ?? [
                'id' => $cId,
                'department' => $tDept,
                'semester' => $tSem,
                'semester_label' => 'Semester ' . $tSem,
                'year_label' => formatSemesterAndYear($tSem),
                'tutor_staff_id' => $staffId,
            ];
        }
    }

    return array_values($classes);
}

function getTeacherAssignedAssignments(array $teacher, ?array $academics = null): array
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $staffId = strtoupper(trim((string) ($teacher['staff_id'] ?? '')));
    $tDept = normalizeDeptCode((string) ($teacher['department'] ?? 'CT'));
    $assignments = [];
    $seen = [];

    foreach ($academics['teacher_assignments'] ?? [] as $row) {
        if (strcasecmp((string) ($row['staff_id'] ?? ''), $staffId) !== 0) {
            continue;
        }
        $dept = normalizeDeptCode((string) ($row['department'] ?? $tDept));
        $sem = max(1, min(6, (int) ($row['semester'] ?? 1)));
        $code = strtoupper(trim((string) ($row['subject_code'] ?? '')));
        $batch = strtoupper(trim((string) ($row['batch'] ?? 'ALL'))) ?: 'ALL';
        $key = "{$dept}|{$sem}|{$code}|{$batch}";
        if ($code === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $meta = findSubjectMeta($dept, $code, $academics);
        $assignments[] = [
            'id' => (string) ($row['id'] ?? $key),
            'staff_id' => $staffId,
            'department' => $dept,
            'semester' => $sem,
            'class_id' => makeClassId($dept, $sem),
            'subject_code' => $code,
            'subject_name' => (string) ($meta['name'] ?? $code),
            'subject_type' => (string) ($meta['type'] ?? 'Theory'),
            'batch' => $batch,
        ];
    }

    // Fallback: include any legacy subjects array on the teacher record
    $fallbackSem = parseSemesterNumber((string) ($teacher['assigned_class'] ?? ''));
    foreach ((array) ($teacher['subjects'] ?? []) as $subCode) {
        $code = strtoupper(trim((string) $subCode));
        if ($code === '') {
            continue;
        }
        $meta = findSubjectMeta($tDept, $code, $academics);
        $sem = (int) ($meta['semester'] ?? ($fallbackSem > 0 ? $fallbackSem : 6));
        $key = "{$tDept}|{$sem}|{$code}|ALL";
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $assignments[] = [
            'id' => 'legacy-' . $code,
            'staff_id' => $staffId,
            'department' => $tDept,
            'semester' => $sem,
            'class_id' => makeClassId($tDept, $sem),
            'subject_code' => $code,
            'subject_name' => (string) ($meta['name'] ?? $code),
            'subject_type' => (string) ($meta['type'] ?? 'Theory'),
            'batch' => 'ALL',
        ];
    }

    return $assignments;
}

function getFacultyRolePermissions(array $teacher, ?array $academics = null): array
{
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $role = normalizeFacultyRole((string) ($teacher['role'] ?? $teacher['designation'] ?? 'Teacher'));
    $dept = normalizeDeptCode((string) ($teacher['department'] ?? 'CT'));
    $tutorClasses = getTutorAssignedClasses($teacher, $academics);

    return match ($role) {
        'HOD' => [
            'role' => 'HOD',
            'label' => 'HOD · Full Institutional & Department Control',
            'can_manage_departments' => true,
            'can_manage_subjects' => true,
            'can_assign_subjects' => true,
            'can_manage_batches' => true,
            'can_manage_labs' => true,
            'can_assign_class_tutors' => true,
            'can_view_all_reports' => true,
            'can_view_class_reports' => true,
            'can_mark_attendance' => true,
            'can_enter_marks' => true,
            'can_manage_materials' => true,
            'can_manage_lesson_plans' => true,
            'can_mark_own_attendance' => true,
            'full_dept_access' => true,
            'full_college_access' => true,
            'dept_scope' => $dept,
            'tutor_classes' => $tutorClasses,
        ],
        'Sub HOD' => [
            'role' => 'Sub HOD',
            'label' => 'Sub HOD · Department Operations Under HOD',
            'can_manage_departments' => false,
            'can_manage_subjects' => true,
            'can_assign_subjects' => true,
            'can_manage_batches' => true,
            'can_manage_labs' => true,
            'can_assign_class_tutors' => true,
            'can_view_all_reports' => false,
            'can_view_class_reports' => true,
            'can_mark_attendance' => true,
            'can_enter_marks' => true,
            'can_manage_materials' => true,
            'can_manage_lesson_plans' => true,
            'can_mark_own_attendance' => true,
            'full_dept_access' => true,
            'full_college_access' => false,
            'dept_scope' => $dept,
            'tutor_classes' => $tutorClasses,
        ],
        'Class Tutor' => [
            'role' => 'Class Tutor',
            'label' => 'Class Tutor · Assigned Class Reports & Teaching',
            'can_manage_departments' => false,
            'can_manage_subjects' => false,
            'can_assign_subjects' => false,
            'can_manage_batches' => false,
            'can_manage_labs' => false,
            'can_assign_class_tutors' => false,
            'can_view_all_reports' => false,
            'can_view_class_reports' => true,
            'can_mark_attendance' => true,
            'can_enter_marks' => true,
            'can_manage_materials' => true,
            'can_manage_lesson_plans' => true,
            'can_mark_own_attendance' => true,
            'full_dept_access' => false,
            'full_college_access' => false,
            'dept_scope' => $dept,
            'tutor_classes' => $tutorClasses,
        ],
        default => [
            'role' => 'Teacher',
            'label' => 'Teacher · Assigned Classes, Attendance, Marks & Lesson Plans',
            'can_manage_departments' => false,
            'can_manage_subjects' => false,
            'can_assign_subjects' => false,
            'can_manage_batches' => false,
            'can_manage_labs' => false,
            'can_assign_class_tutors' => false,
            'can_view_all_reports' => false,
            'can_view_class_reports' => !empty($tutorClasses),
            'can_mark_attendance' => true,
            'can_enter_marks' => true,
            'can_manage_materials' => true,
            'can_manage_lesson_plans' => true,
            'can_mark_own_attendance' => true,
            'full_dept_access' => false,
            'full_college_access' => false,
            'dept_scope' => $dept,
            'tutor_classes' => $tutorClasses,
        ],
    };
}

function canTeacherAccessClassSubject(
    array $teacher,
    string $deptCode,
    int $semester,
    string $subjectCode = '',
    ?array $academics = null
): bool {
    if ($academics === null) {
        $academics = storeRead('academics', []);
    }
    $perms = getFacultyRolePermissions($teacher, $academics);
    $normDept = normalizeDeptCode($deptCode);

    if ($perms['full_college_access']) {
        return true;
    }
    if ($perms['full_dept_access']) {
        return $normDept === $perms['dept_scope'];
    }

    // Check explicit subject/class assignment
    $assignments = getTeacherAssignedAssignments($teacher, $academics);
    foreach ($assignments as $asg) {
        if ($asg['department'] === $normDept && (int) $asg['semester'] === $semester) {
            if ($subjectCode === '' || strcasecmp($asg['subject_code'], $subjectCode) === 0) {
                return true;
            }
        }
    }

    // Class Tutor can also access their assigned tutor class when no specific subject filter or for class-level ops
    if ($subjectCode === '') {
        foreach ($perms['tutor_classes'] as $tc) {
            if (normalizeDeptCode((string) ($tc['department'] ?? '')) === $normDept && (int) ($tc['semester'] ?? 0) === $semester) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Compute internal attendance marks (out of 5) from attendance percentage.
 */
function calculateAttendanceMarks(float $pct): array
{
    if ($pct >= 90.0) {
        return ['marks' => 5, 'max' => 5, 'label' => 'Excellent (Eligible)'];
    }
    if ($pct >= 85.0) {
        return ['marks' => 4, 'max' => 5, 'label' => 'Good (Eligible)'];
    }
    if ($pct >= 80.0) {
        return ['marks' => 3, 'max' => 5, 'label' => 'Satisfactory (Eligible)'];
    }
    if ($pct >= 75.0) {
        return ['marks' => 2, 'max' => 5, 'label' => 'Minimum Threshold (Eligible)'];
    }
    return ['marks' => 0, 'max' => 5, 'label' => 'Shortage (< 75%)'];
}

/**
 * Build complete 7-period attendance analytics for a student.
 */
function buildStudentAttendanceAnalytics(array $student, array $academics): array
{
    $regNo = (string) ($student['reg_no'] ?? '');
    $rawDept = strtoupper(trim((string) ($student['department'] ?? 'CT')));
    $dept = normalizeDeptCode($rawDept);
    $stuSem = parseSemesterNumber((string) ($student['semester'] ?? ''));

    $allDeptSubjects = $academics['subjects'][$dept] ?? $academics['subjects'][$rawDept] ?? [];
    $subjects = $stuSem > 0
        ? array_values(array_filter($allDeptSubjects, static fn($s) => (int) ($s['semester'] ?? 0) === $stuSem))
        : $allDeptSubjects;
    if (empty($subjects)) {
        $subjects = $allDeptSubjects;
    }

    $subjectMap = [];
    foreach ($allDeptSubjects as $s) {
        $subjectMap[(string) $s['code']] = $s;
    }
    $timetable = $academics['timetables'][$dept] ?? $academics['timetables'][$rawDept] ?? [];
    $studentAtt = $academics['attendance'][$regNo] ?? [];
    if (!is_array($studentAtt)) {
        $studentAtt = [];
    }
    ksort($studentAtt);

    $periodStats = [];
    for ($p = 1; $p <= 7; $p++) {
        $periodStats[$p] = ['present' => 0, 'late' => 0, 'absent' => 0, 'total' => 0, 'pct' => 0.0];
    }

    $subjectStats = [];
    foreach ($subjects as $s) {
        $subjectStats[(string) $s['code']] = [
            'code' => (string) $s['code'],
            'name' => (string) $s['name'],
            'present' => 0,
            'late' => 0,
            'absent' => 0,
            'total' => 0,
            'pct' => 0.0,
        ];
    }

    // Index session subject overrides so period-wise attendance tied to an explicit subject counts toward that subject
    $sessionSubjectIndex = [];
    foreach ($academics['attendance_sessions'] ?? [] as $sess) {
        $sDate = (string) ($sess['date'] ?? '');
        $sPer = (int) ($sess['period'] ?? 0);
        $sDept = normalizeDeptCode((string) ($sess['department'] ?? ''));
        $sSem = (int) ($sess['semester'] ?? 0);
        $sSub = strtoupper(trim((string) ($sess['subject_code'] ?? '')));
        if ($sDate !== '' && $sPer >= 1 && $sPer <= 7 && $sDept === $dept && ($stuSem <= 0 || $sSem === $stuSem) && $sSub !== '') {
            $sessionSubjectIndex[$sDate][$sPer] = $sSub;
        }
    }

    $totalPresentWeight = 0.0;
    $totalClasses = 0;
    $totalPresentExact = 0;
    $totalLate = 0;
    $totalAbsent = 0;
    $calendarDays = [];

    foreach ($studentAtt as $dateStr => $periods) {
        if (!is_array($periods)) {
            continue;
        }
        $dow = (string) (new DateTimeImmutable($dateStr))->format('N');
        $daySlots = $timetable[$dow] ?? [];
        $dayPresent = 0;
        $dayTotal = 0;
        $dayPeriods = [];

        for ($p = 1; $p <= 7; $p++) {
            $status = strtoupper((string) ($periods[(string) $p] ?? $periods[$p] ?? '-'));
            $subCode = $sessionSubjectIndex[$dateStr][$p] ?? ($daySlots[$p - 1] ?? '');
            $subName = $subjectMap[$subCode]['name'] ?? ($subCode !== '' ? $subCode : 'General Period');

            if (in_array($status, ['P', 'L', 'A'], true)) {
                $totalClasses++;
                $dayTotal++;
                $periodStats[$p]['total']++;
                if (isset($subjectStats[$subCode])) {
                    $subjectStats[$subCode]['total']++;
                }

                if ($status === 'P') {
                    $totalPresentExact++;
                    $totalPresentWeight += 1.0;
                    $dayPresent++;
                    $periodStats[$p]['present']++;
                    if (isset($subjectStats[$subCode])) {
                        $subjectStats[$subCode]['present']++;
                    }
                } elseif ($status === 'L') {
                    $totalLate++;
                    $totalPresentWeight += 1.0;
                    $dayPresent++;
                    $periodStats[$p]['late']++;
                    if (isset($subjectStats[$subCode])) {
                        $subjectStats[$subCode]['late']++;
                    }
                } else {
                    $totalAbsent++;
                    $periodStats[$p]['absent']++;
                    if (isset($subjectStats[$subCode])) {
                        $subjectStats[$subCode]['absent']++;
                    }
                }
            }

            $dayPeriods[$p] = [
                'period' => $p,
                'status' => $status,
                'subject_code' => $subCode,
                'subject_name' => $subName,
            ];
        }

        $calendarDays[$dateStr] = [
            'date' => $dateStr,
            'present_count' => $dayPresent,
            'total_count' => $dayTotal,
            'periods' => $dayPeriods,
        ];
    }

    for ($p = 1; $p <= 7; $p++) {
        $t = $periodStats[$p]['total'];
        $att = $periodStats[$p]['present'] + $periodStats[$p]['late'];
        $periodStats[$p]['pct'] = $t > 0 ? round(($att / $t) * 100, 1) : 0.0;
    }

    foreach ($subjectStats as &$st) {
        $t = $st['total'];
        $att = $st['present'] + $st['late'];
        $st['pct'] = $t > 0 ? round(($att / $t) * 100, 1) : 0.0;
    }
    unset($st);

    $overallPct = $totalClasses > 0 ? round(($totalPresentWeight / $totalClasses) * 100, 1) : 0.0;
    $attMarks = calculateAttendanceMarks($overallPct);

    return [
        'overall_pct' => $overallPct,
        'total_classes' => $totalClasses,
        'present_count' => $totalPresentExact,
        'late_count' => $totalLate,
        'absent_count' => $totalAbsent,
        'working_days' => count($studentAtt),
        'attendance_marks' => $attMarks,
        'period_stats' => $periodStats,
        'subject_stats' => array_values($subjectStats),
        'calendar_days' => $calendarDays,
    ];
}

/**
 * Compute normalized marks & assessment fields for a student and subject.
 * Supports Internal Marks, Assignment Marks, Test Marks, Schematic Marks, and Auto/Manual Attendance %.
 */
function computeStudentSubjectAssessment(array $student, string $subCode, array $academics, array $analytics): array
{
    $regNo = (string) ($student['reg_no'] ?? '');
    $raw = $academics['internals'][$regNo][$subCode] ?? [];

    $series1 = (float) ($raw['series1'] ?? 0);
    $series2 = (float) ($raw['series2'] ?? 0);
    $test = isset($raw['test']) ? (float) $raw['test'] : round(($series1 + $series2) / 2, 1);
    $assignment = (float) ($raw['assignment'] ?? 0);
    $schematic = (float) ($raw['schematic'] ?? 0);

    // Determine auto attendance % (subject-specific if tracked, else overall)
    $autoPct = (float) ($analytics['overall_pct'] ?? 0.0);
    foreach ($analytics['subject_stats'] ?? [] as $ss) {
        if (strcasecmp((string) ($ss['code'] ?? ''), $subCode) === 0 && (int) ($ss['total'] ?? 0) > 0) {
            $autoPct = (float) $ss['pct'];
            break;
        }
    }

    $attMode = (($raw['attendance_mode'] ?? 'auto') === 'manual') ? 'manual' : 'auto';
    $attPct = ($attMode === 'manual' && isset($raw['attendance_pct']))
        ? max(0.0, min(100.0, (float) $raw['attendance_pct']))
        : $autoPct;

    $attMarkInfo = calculateAttendanceMarks($attPct);
    $attMark = (float) $attMarkInfo['marks'];

    // Internal marks: explicit if saved, otherwise sum of Test (/20) + Assignment (/10) + Schematic (/10) + Attendance (/5) = /45 or /50
    $internal = isset($raw['internal'])
        ? (float) $raw['internal']
        : round($test + $assignment + $schematic + $attMark, 1);

    return [
        'series1' => $series1,
        'series2' => $series2,
        'test' => $test,
        'assignment' => $assignment,
        'schematic' => $schematic,
        'internal' => $internal,
        'attendance_mode' => $attMode,
        'attendance_pct' => round($attPct, 1),
        'auto_attendance_pct' => round($autoPct, 1),
        'attendance_mark' => $attMark,
        'eligible' => $attPct >= 75.0,
        'remarks' => (string) ($raw['remarks'] ?? ''),
        'updated_by' => (string) ($raw['updated_by'] ?? ''),
        'updated_at' => (string) ($raw['updated_at'] ?? ''),
    ];
}

function getDriveHubLinks(): array
{
    $data = storeRead('materials', []);
    return [
        'google_drive' => (string) ($data['drive_links']['google_drive'] ?? 'https://drive.google.com/drive/folders/'),
        'onedrive' => (string) ($data['drive_links']['onedrive'] ?? 'https://onedrive.live.com/'),
    ];
}

function getStudyMaterials(array $filters = []): array
{
    $data = storeRead('materials', ['items' => []]);
    $items = $data['items'] ?? [];
    $deptFilter = !empty($filters['department']) ? normalizeDeptCode((string) $filters['department']) : '';
    $semFilter = (int) ($filters['semester'] ?? 0);
    $typeFilter = trim((string) ($filters['type'] ?? ''));
    $query = strtolower(trim((string) ($filters['q'] ?? '')));

    return array_values(array_filter($items, static function (array $item) use ($deptFilter, $semFilter, $typeFilter, $query): bool {
        if ($deptFilter !== '' && normalizeDeptCode((string) ($item['department'] ?? '')) !== $deptFilter) {
            return false;
        }
        if ($semFilter > 0 && (int) ($item['semester'] ?? 0) !== $semFilter) {
            return false;
        }
        if ($typeFilter !== '' && strcasecmp((string) ($item['type'] ?? ''), $typeFilter) !== 0) {
            return false;
        }
        if ($query !== '') {
            $haystack = strtolower(
                ($item['title'] ?? '') . ' ' .
                ($item['subject_code'] ?? '') . ' ' .
                ($item['subject_name'] ?? '') . ' ' .
                ($item['description'] ?? '')
            );
            if (!str_contains($haystack, $query)) {
                return false;
            }
        }
        return true;
    }));
}

function getLessonPlans(array $filters = []): array
{
    $data = storeRead('lesson_plans', ['plans' => []]);
    $plans = $data['plans'] ?? [];
    $staffId = strtoupper(trim((string) ($filters['staff_id'] ?? '')));
    $dept = !empty($filters['department']) ? normalizeDeptCode((string) $filters['department']) : '';
    $sem = (int) ($filters['semester'] ?? 0);

    return array_values(array_filter($plans, static function (array $p) use ($staffId, $dept, $sem): bool {
        if ($staffId !== '' && strcasecmp((string) ($p['staff_id'] ?? ''), $staffId) !== 0) {
            return false;
        }
        if ($dept !== '' && normalizeDeptCode((string) ($p['department'] ?? '')) !== $dept) {
            return false;
        }
        if ($sem > 0 && (int) ($p['semester'] ?? 0) !== $sem) {
            return false;
        }
        return true;
    }));
}

function getTeacherSelfAttendance(?string $staffId = null): array
{
    $data = storeRead('teacher_attendance', ['records' => []]);
    $records = $data['records'] ?? [];
    if ($staffId !== null && $staffId !== '') {
        foreach ($records as $sid => $dates) {
            if (strcasecmp((string) $sid, $staffId) === 0) {
                return is_array($dates) ? $dates : [];
            }
        }
        return [];
    }
    return is_array($records) ? $records : [];
}
