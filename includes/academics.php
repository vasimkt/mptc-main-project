<?php
/**
 * Core academic domain data seeding & calculations for MPTC Vadakara:
 * - 7-Period daily timetable (P1..P7)
 * - Subjects & internal marks (Series 1, Series 2, Assignment, Attendance Marks)
 * - Exam timetable & semester results
 * - Student surveys & responses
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

function getDepartmentNames(): array
{
    return [
        'CE' => 'Computer Engineering',
        'BME' => 'Biomedical Engineering',
        'CHE' => 'Computer Hardware Engineering',
        'ELE' => 'Electronics Engineering',
        'EEE' => 'Electrical & Electronics Engineering',
    ];
}

function defaultSeedTeachers(): array
{
    return [
        [
            'id' => 'tch-1',
            'staff_id' => 'TCH_CE01',
            'name' => 'Meera Nair',
            'department' => 'CE',
            'designation' => 'Lecturer in Computer Engineering',
            'subjects' => ['4131', '4134', '4135'],
            'password_hash' => password_hash('Teacher@2026', PASSWORD_DEFAULT),
            'active' => true,
            'created_at' => date('c'),
        ],
        [
            'id' => 'tch-2',
            'staff_id' => 'TCH_BME01',
            'name' => 'Rajesh Menon',
            'department' => 'BME',
            'designation' => 'Lecturer in Biomedical Engineering',
            'subjects' => ['4141', '4143', '4145'],
            'password_hash' => password_hash('Teacher@2026', PASSWORD_DEFAULT),
            'active' => true,
            'created_at' => date('c'),
        ],
        [
            'id' => 'tch-3',
            'staff_id' => 'TCH_ELE01',
            'name' => 'Deepa S',
            'department' => 'ELE',
            'designation' => 'Lecturer in Electronics Engineering',
            'subjects' => ['2101', '2102', '2105'],
            'password_hash' => password_hash('Teacher@2026', PASSWORD_DEFAULT),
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
        [
            'id' => 'par-2',
            'parent_id' => 'PAR_24BME012',
            'name' => 'Latha M',
            'phone' => '9847003344',
            'linked_students' => ['24BME012'],
            'password_hash' => password_hash('Parent@2026', PASSWORD_DEFAULT),
            'active' => true,
            'created_at' => date('c'),
        ],
        [
            'id' => 'par-3',
            'parent_id' => 'PAR_24ELE007',
            'name' => 'Prakash P',
            'phone' => '9847005566',
            'linked_students' => ['24ELE007'],
            'password_hash' => password_hash('Parent@2026', PASSWORD_DEFAULT),
            'active' => true,
            'created_at' => date('c'),
        ],
    ];
}

/**
 * Ensure initial academic records, users, and surveys exist on first run.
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
                    'reg_no' => '24CE001',
                    'name' => 'Aravind K',
                    'department' => 'CE',
                    'semester' => 'Semester 4',
                    'email' => 'aravind.24ce001@mptc.local',
                    'password_hash' => password_hash('Student@2026', PASSWORD_DEFAULT),
                    'active' => true,
                    'created_at' => date('c'),
                ],
                [
                    'id' => 'stu-2',
                    'reg_no' => '24BME012',
                    'name' => 'Sneha M',
                    'department' => 'BME',
                    'semester' => 'Semester 4',
                    'email' => 'sneha.24bme012@mptc.local',
                    'password_hash' => password_hash('Student@2026', PASSWORD_DEFAULT),
                    'active' => true,
                    'created_at' => date('c'),
                ],
                [
                    'id' => 'stu-3',
                    'reg_no' => '24ELE007',
                    'name' => 'Rahul P',
                    'department' => 'ELE',
                    'semester' => 'Semester 2',
                    'email' => 'rahul.24ele007@mptc.local',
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
        $existingUsers = storeRead('users', []);
        if (!isset($existingUsers['teachers']) || !isset($existingUsers['parents'])) {
            storeUpdate('users', static function (array $u): array {
                if (!isset($u['teachers'])) {
                    $u['teachers'] = defaultSeedTeachers();
                }
                if (!isset($u['parents'])) {
                    $u['parents'] = defaultSeedParents();
                }
                return $u;
            });
        }
    }

    if (!is_file(storePath('academics'))) {
        $subjectsByDept = [
            'CE' => [
                ['code' => '4131', 'name' => 'Database Management Systems', 'faculty' => 'Faculty — CE'],
                ['code' => '4132', 'name' => 'Operating Systems', 'faculty' => 'Faculty — CE'],
                ['code' => '4133', 'name' => 'Computer Networks', 'faculty' => 'Faculty — CE'],
                ['code' => '4134', 'name' => 'Web Programming', 'faculty' => 'Faculty — CE'],
                ['code' => '4135', 'name' => 'DBMS & Web Lab', 'faculty' => 'Lab Staff — CE'],
            ],
            'BME' => [
                ['code' => '4141', 'name' => 'Medical Instrumentation', 'faculty' => 'Faculty — BME'],
                ['code' => '4142', 'name' => 'Anatomy & Physiology for Engineers', 'faculty' => 'Faculty — BME'],
                ['code' => '4143', 'name' => 'Biomedical Sensors & Transducers', 'faculty' => 'Faculty — BME'],
                ['code' => '4144', 'name' => 'Hospital Equipment Maintenance', 'faculty' => 'Faculty — BME'],
                ['code' => '4145', 'name' => 'Biomedical Instrumentation Lab', 'faculty' => 'Lab Staff — BME'],
            ],
            'ELE' => [
                ['code' => '2101', 'name' => 'Analog Electronics', 'faculty' => 'Faculty — ELE'],
                ['code' => '2102', 'name' => 'Digital Electronics', 'faculty' => 'Faculty — ELE'],
                ['code' => '2103', 'name' => 'Electronic Circuits & PCB', 'faculty' => 'Faculty — ELE'],
                ['code' => '2104', 'name' => 'Applied Mathematics II', 'faculty' => 'Faculty — General'],
                ['code' => '2105', 'name' => 'Electronics Workshop Lab', 'faculty' => 'Lab Staff — ELE'],
            ],
            'CHE' => [
                ['code' => '4151', 'name' => 'Microprocessor Architecture', 'faculty' => 'Faculty — CHE'],
                ['code' => '4152', 'name' => 'PC Hardware & Peripherals', 'faculty' => 'Faculty — CHE'],
                ['code' => '4153', 'name' => 'Embedded C Programming', 'faculty' => 'Faculty — CHE'],
                ['code' => '4154', 'name' => 'Network Administration', 'faculty' => 'Faculty — CHE'],
                ['code' => '4155', 'name' => 'Hardware Maintenance Lab', 'faculty' => 'Lab Staff — CHE'],
            ],
            'EEE' => [
                ['code' => '4161', 'name' => 'Electrical Machines II', 'faculty' => 'Faculty — EEE'],
                ['code' => '4162', 'name' => 'Power Electronics', 'faculty' => 'Faculty — EEE'],
                ['code' => '4163', 'name' => 'Transmission & Distribution', 'faculty' => 'Faculty — EEE'],
                ['code' => '4164', 'name' => 'Control Systems', 'faculty' => 'Faculty — EEE'],
                ['code' => '4165', 'name' => 'Electrical Machines Lab', 'faculty' => 'Lab Staff — EEE'],
            ],
        ];

        // 7-period timetable templates per weekday (1=Mon .. 5=Fri), referencing subject index 0..4
        $timetables = [];
        foreach ($subjectsByDept as $dept => $subs) {
            $timetables[$dept] = [
                '1' => [$subs[0]['code'], $subs[1]['code'], $subs[2]['code'], $subs[3]['code'], $subs[4]['code'], $subs[4]['code'], $subs[0]['code']],
                '2' => [$subs[2]['code'], $subs[0]['code'], $subs[3]['code'], $subs[1]['code'], $subs[1]['code'], $subs[4]['code'], $subs[4]['code']],
                '3' => [$subs[3]['code'], $subs[2]['code'], $subs[0]['code'], $subs[4]['code'], $subs[4]['code'], $subs[1]['code'], $subs[2]['code']],
                '4' => [$subs[1]['code'], $subs[3]['code'], $subs[2]['code'], $subs[0]['code'], $subs[3]['code'], $subs[4]['code'], $subs[4]['code']],
                '5' => [$subs[0]['code'], $subs[1]['code'], $subs[3]['code'], $subs[2]['code'], $subs[2]['code'], $subs[0]['code'], $subs[3]['code']],
            ];
        }

        // Seed 18 working days of 7-period attendance ending today (or most recent weekday)
        $attendance = [];
        $seedStudents = [
            '24CE001' => 'CE',
            '24BME012' => 'BME',
            '24ELE007' => 'ELE',
        ];

        $workingDates = [];
        $cursor = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
        for ($i = 0; $i < 32 && count($workingDates) < 18; $i++) {
            $d = $cursor->modify("-{$i} days");
            $dow = (int) $d->format('N');
            if ($dow <= 5) {
                $workingDates[] = $d->format('Y-m-d');
            }
        }
        $workingDates = array_reverse($workingDates);

        foreach ($seedStudents as $regNo => $dept) {
            $attendance[$regNo] = [];
            foreach ($workingDates as $dayIdx => $dateStr) {
                $periods = [];
                for ($p = 1; $p <= 7; $p++) {
                    // Deterministic realistic pattern with occasional absences/lates
                    $hash = crc32($regNo . '|' . $dateStr . '|' . $p);
                    $mod = $hash % 20;
                    if ($regNo === '24ELE007' && ($mod === 1 || $mod === 2 || $mod === 3 || ($p === 7 && $dayIdx % 3 === 0))) {
                        $status = 'A';
                    } elseif ($mod === 4) {
                        $status = 'A';
                    } elseif ($mod === 9) {
                        $status = 'L';
                    } else {
                        $status = 'P';
                    }
                    $periods[(string) $p] = $status;
                }
                $attendance[$regNo][$dateStr] = $periods;
            }
        }

        // Internal marks & exams per student
        $internals = [
            '24CE001' => [
                '4131' => ['series1' => 18, 'series2' => 17, 'assignment' => 9],
                '4132' => ['series1' => 16, 'series2' => 18, 'assignment' => 9],
                '4133' => ['series1' => 15, 'series2' => 16, 'assignment' => 8],
                '4134' => ['series1' => 19, 'series2' => 19, 'assignment' => 10],
                '4135' => ['series1' => 18, 'series2' => 19, 'assignment' => 10],
            ],
            '24BME012' => [
                '4141' => ['series1' => 17, 'series2' => 18, 'assignment' => 9],
                '4142' => ['series1' => 18, 'series2' => 17, 'assignment' => 9],
                '4143' => ['series1' => 16, 'series2' => 15, 'assignment' => 8],
                '4144' => ['series1' => 17, 'series2' => 18, 'assignment' => 9],
                '4145' => ['series1' => 19, 'series2' => 18, 'assignment' => 10],
            ],
            '24ELE007' => [
                '2101' => ['series1' => 13, 'series2' => 14, 'assignment' => 7],
                '2102' => ['series1' => 15, 'series2' => 14, 'assignment' => 8],
                '2103' => ['series1' => 12, 'series2' => 13, 'assignment' => 7],
                '2104' => ['series1' => 14, 'series2' => 15, 'assignment' => 8],
                '2105' => ['series1' => 16, 'series2' => 17, 'assignment' => 9],
            ],
        ];

        $todayPlus5 = (new DateTimeImmutable('today +5 days', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
        $todayPlus8 = (new DateTimeImmutable('today +8 days', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
        $todayPlus11 = (new DateTimeImmutable('today +11 days', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');

        $exams = [
            '24CE001' => [
                ['code' => '4131', 'subject' => 'Database Management Systems', 'exam_date' => $todayPlus5, 'session' => 'FN (09:30 AM)', 'previous_sem_grade' => 'A (84%)', 'status' => 'Scheduled'],
                ['code' => '4132', 'subject' => 'Operating Systems', 'exam_date' => $todayPlus8, 'session' => 'FN (09:30 AM)', 'previous_sem_grade' => 'B+ (78%)', 'status' => 'Scheduled'],
                ['code' => '4133', 'subject' => 'Computer Networks', 'exam_date' => $todayPlus11, 'session' => 'FN (09:30 AM)', 'previous_sem_grade' => 'B+ (76%)', 'status' => 'Scheduled'],
                ['code' => '3131', 'subject' => 'Data Structures (Prev. Sem)', 'exam_date' => 'Completed', 'session' => 'Published', 'previous_sem_grade' => 'A+ (91%)', 'status' => 'Passed'],
                ['code' => '3132', 'subject' => 'Digital Computer Principles (Prev. Sem)', 'exam_date' => 'Completed', 'session' => 'Published', 'previous_sem_grade' => 'A (85%)', 'status' => 'Passed'],
            ],
            '24BME012' => [
                ['code' => '4141', 'subject' => 'Medical Instrumentation', 'exam_date' => $todayPlus5, 'session' => 'FN (09:30 AM)', 'previous_sem_grade' => 'A (86%)', 'status' => 'Scheduled'],
                ['code' => '4142', 'subject' => 'Anatomy & Physiology for Engineers', 'exam_date' => $todayPlus8, 'session' => 'FN (09:30 AM)', 'previous_sem_grade' => 'A (82%)', 'status' => 'Scheduled'],
                ['code' => '3141', 'subject' => 'Biomedical Circuits (Prev. Sem)', 'exam_date' => 'Completed', 'session' => 'Published', 'previous_sem_grade' => 'A+ (90%)', 'status' => 'Passed'],
            ],
            '24ELE007' => [
                ['code' => '2101', 'subject' => 'Analog Electronics', 'exam_date' => $todayPlus5, 'session' => 'AN (01:30 PM)', 'previous_sem_grade' => 'B (69%)', 'status' => 'Scheduled'],
                ['code' => '2102', 'subject' => 'Digital Electronics', 'exam_date' => $todayPlus8, 'session' => 'AN (01:30 PM)', 'previous_sem_grade' => 'B+ (74%)', 'status' => 'Scheduled'],
                ['code' => '1101', 'subject' => 'Basic Electrical & Electronics (Prev. Sem)', 'exam_date' => 'Completed', 'session' => 'Published', 'previous_sem_grade' => 'B+ (75%)', 'status' => 'Passed'],
            ],
        ];

        storeWrite('academics', [
            'subjects' => $subjectsByDept,
            'timetables' => $timetables,
            'attendance' => $attendance,
            'internals' => $internals,
            'exams' => $exams,
        ]);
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
                [
                    'id' => 'srv-2',
                    'title' => 'Campus Workshop, Library & Portal Facilities Survey',
                    'description' => 'Help administration improve workshop equipment access, library hours, and student portal features.',
                    'active' => true,
                    'created_at' => date('c'),
                ],
            ],
            'responses' => [
                [
                    'survey_id' => 'srv-1',
                    'reg_no' => '24BME012',
                    'rating' => 5,
                    'comment' => 'Lab demonstrations are very helpful for understanding medical instrumentation.',
                    'submitted_at' => date('c', strtotime('-2 days')),
                ],
            ],
        ]);
    }

    if (!is_file(storePath('communications'))) {
        storeWrite('communications', [
            'notes' => [
                [
                    'id' => 'note-1',
                    'reg_no' => '24CE001',
                    'sender_role' => 'teacher',
                    'sender_id' => 'TCH_CE01',
                    'sender_name' => 'Meera Nair (CE)',
                    'category' => 'Academic Update',
                    'message' => 'Aravind is performing consistently in Web Programming and DBMS practical sessions.',
                    'created_at' => date('c', strtotime('-1 days')),
                ],
                [
                    'id' => 'note-2',
                    'reg_no' => '24ELE007',
                    'sender_role' => 'teacher',
                    'sender_id' => 'TCH_ELE01',
                    'sender_name' => 'Deepa S (ELE)',
                    'category' => 'Attendance Alert',
                    'message' => 'Attendance is currently below 75% in Afternoon Period 7. Parents are advised to monitor regular afternoon lab attendance.',
                    'created_at' => date('c', strtotime('-1 days')),
                ],
            ],
        ]);
    }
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
    return ['marks' => 0, 'max' => 5, 'label' => 'Shortage (< 75%)' ];
}

/**
 * Build complete 7-period attendance analytics for a student:
 * - overall summary, marks, eligibility
 * - per-period (P1..P7) totals & percentages
 * - per-subject totals & percentages
 * - date-indexed 7-period breakdown for calendar & "now periods"
 */
function buildStudentAttendanceAnalytics(array $student, array $academics): array
{
    $regNo = $student['reg_no'];
    $dept = $student['department'];
    $subjects = $academics['subjects'][$dept] ?? [];
    $subjectMap = [];
    foreach ($subjects as $s) {
        $subjectMap[$s['code']] = $s;
    }
    $timetable = $academics['timetables'][$dept] ?? [];
    $studentAtt = $academics['attendance'][$regNo] ?? [];
    ksort($studentAtt);

    $periodStats = [];
    for ($p = 1; $p <= 7; $p++) {
        $periodStats[$p] = ['present' => 0, 'late' => 0, 'absent' => 0, 'total' => 0, 'pct' => 0.0];
    }

    $subjectStats = [];
    foreach ($subjects as $s) {
        $subjectStats[$s['code']] = [
            'code' => $s['code'],
            'name' => $s['name'],
            'present' => 0,
            'late' => 0,
            'absent' => 0,
            'total' => 0,
            'pct' => 0.0,
        ];
    }

    $totalPresentWeight = 0.0;
    $totalClasses = 0;
    $totalPresentExact = 0;
    $totalLate = 0;
    $totalAbsent = 0;
    $calendarDays = [];

    foreach ($studentAtt as $dateStr => $periods) {
        $dow = (string) (new DateTimeImmutable($dateStr))->format('N');
        $daySlots = $timetable[$dow] ?? [];
        $dayPresent = 0;
        $dayTotal = 0;
        $dayPeriods = [];

        for ($p = 1; $p <= 7; $p++) {
            $status = $periods[(string) $p] ?? '-';
            $subCode = $daySlots[$p - 1] ?? '';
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
                    $totalPresentWeight += 1.0; // Late counts as attended for period presence, tracked separately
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

    foreach ($subjectStats as $code => &$st) {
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
