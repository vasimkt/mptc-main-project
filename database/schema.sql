-- Portable schema for MPTC Vadakara.
-- The application connects to the configured database (default: mptc_vadakara)
-- and creates these tables automatically. For manual phpMyAdmin imports,
-- create/select the target database first, then import this file.
-- No `CREATE DATABASE` / `USE` statements here on purpose: they would
-- override a custom database name configured through MPTC_DB_NAME/config.php.

-- ====================== DEPARTMENTS ======================
CREATE TABLE IF NOT EXISTS departments (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(10)  NOT NULL UNIQUE,          -- BM, CT, CG, EL, EE
    name            VARCHAR(150) NOT NULL,
    short_name      VARCHAR(80)  NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT IGNORE INTO departments (code, name, short_name) VALUES
('BM', 'Biomedical Engineering', 'Biomedical'),
('CT', 'Computer Engineering', 'Computer Engg'),
('CG', 'Computer Science and Technology', 'Computer Science'),
('EL', 'Electronics Engineering', 'Electronics'),
('EE', 'Electrical & Electronics Engineering', 'Electrical');

-- ====================== USERS (LOGIN ACCOUNTS) ======================
CREATE TABLE IF NOT EXISTS users (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(50)  NOT NULL UNIQUE,
    email           VARCHAR(120) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('admin','hod','sub_hod','class_tutor','lab_assistant','teacher','student','parent') NOT NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    last_login      DATETIME     NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ====================== TEACHERS ======================
CREATE TABLE IF NOT EXISTS teachers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL UNIQUE,
    staff_id        VARCHAR(30)  NOT NULL UNIQUE,
    full_name       VARCHAR(150) NOT NULL,
    email           VARCHAR(120) NOT NULL,
    mobile          VARCHAR(15)  NOT NULL DEFAULT '',
    department_id   INT UNSIGNED NULL,
    faculty_role    ENUM('HOD','Sub HOD','Class Tutor','Lab Assistant','Teacher') NOT NULL DEFAULT 'Teacher',
    designation     VARCHAR(80)  NULL DEFAULT 'Teacher',
    assigned_class  VARCHAR(40)  NULL,
    photo_path      VARCHAR(255) NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    joined_date     DATE         NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)       REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

-- ====================== CLASSES (Department -> Class) ======================
CREATE TABLE IF NOT EXISTS classes (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_code      VARCHAR(30)  NOT NULL UNIQUE,          -- e.g. CT-S6
    department_id   INT UNSIGNED NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL,             -- 1..6
    academic_year   VARCHAR(15)  NOT NULL DEFAULT '2026-2027',
    tutor_teacher_id INT UNSIGNED NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_dept_sem (department_id, semester, academic_year),
    FOREIGN KEY (department_id)    REFERENCES departments(id) ON DELETE CASCADE,
    FOREIGN KEY (tutor_teacher_id) REFERENCES teachers(id) ON DELETE SET NULL
);

-- ====================== LABS (Department -> Lab) ======================
CREATE TABLE IF NOT EXISTS labs (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code              VARCHAR(25)  NOT NULL,
    name              VARCHAR(160) NOT NULL,
    department_id     INT UNSIGNED NOT NULL,
    semester          TINYINT UNSIGNED NULL,
    room_no           VARCHAR(40)  NULL,
    capacity          SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    incharge_teacher_id INT UNSIGNED NULL,
    is_active         TINYINT(1)   NOT NULL DEFAULT 1,
    created_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_dept_lab (department_id, code),
    FOREIGN KEY (department_id)       REFERENCES departments(id) ON DELETE CASCADE,
    FOREIGN KEY (incharge_teacher_id) REFERENCES teachers(id) ON DELETE SET NULL
);

-- ====================== INTERNAL BATCHES (Class -> Batch: B1, B2, B3...) ======================
CREATE TABLE IF NOT EXISTS batches (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_id        INT UNSIGNED NOT NULL,
    code            VARCHAR(15)  NOT NULL,                 -- B1, B2, B3
    name            VARCHAR(100) NOT NULL,
    lab_id          INT UNSIGNED NULL,
    mentor_teacher_id INT UNSIGNED NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_class_batch (class_id, code),
    FOREIGN KEY (class_id)          REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (lab_id)            REFERENCES labs(id) ON DELETE SET NULL,
    FOREIGN KEY (mentor_teacher_id) REFERENCES teachers(id) ON DELETE SET NULL
);

-- ====================== STUDENTS (Department -> Class -> Batch -> Student) ======================
CREATE TABLE IF NOT EXISTS students (
    id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id                INT UNSIGNED NOT NULL UNIQUE,
    register_number        VARCHAR(30)  NOT NULL UNIQUE,
    admission_number       VARCHAR(30)  NULL UNIQUE,
    full_name              VARCHAR(150) NOT NULL,
    date_of_birth          DATE         NOT NULL DEFAULT '2007-01-01',
    gender                 ENUM('Male','Female','Other') NOT NULL DEFAULT 'Male',
    email                  VARCHAR(120) NOT NULL,
    mobile                 VARCHAR(15)  NOT NULL DEFAULT '',
    department_id          INT UNSIGNED NOT NULL,
    class_id               INT UNSIGNED NULL,
    batch_id               INT UNSIGNED NULL,
    current_semester       TINYINT UNSIGNED NOT NULL DEFAULT 1,
    admission_year         YEAR         NOT NULL DEFAULT 2026,
    photo_path             VARCHAR(255) NULL,
    status                 ENUM('pending','approved','rejected','alumni') NOT NULL DEFAULT 'approved',
    created_at             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)       REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id),
    FOREIGN KEY (class_id)      REFERENCES classes(id) ON DELETE SET NULL,
    FOREIGN KEY (batch_id)      REFERENCES batches(id) ON DELETE SET NULL
);

-- ====================== SUBJECTS ======================
CREATE TABLE IF NOT EXISTS subjects (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(20)  NOT NULL,
    name            VARCHAR(180) NOT NULL,
    department_id   INT UNSIGNED NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL,
    credits         DECIMAL(3,1) NOT NULL DEFAULT 3.0,
    type            ENUM('Theory','Practical','Lab','Project','Seminar') NOT NULL DEFAULT 'Theory',
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,

    UNIQUE KEY unique_subject (department_id, semester, code),
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

-- ====================== TEACHER - SUBJECT - CLASS - BATCH ASSIGNMENT ======================
CREATE TABLE IF NOT EXISTS teacher_subjects (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    teacher_id      INT UNSIGNED NOT NULL,
    subject_id      INT UNSIGNED NOT NULL,
    class_id        INT UNSIGNED NOT NULL,
    batch_id        INT UNSIGNED NULL,                     -- NULL = Entire class
    academic_year   VARCHAR(15)  NOT NULL DEFAULT '2026-2027',
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,

    UNIQUE KEY unique_teacher_assignment (teacher_id, subject_id, class_id, batch_id, academic_year),
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id)   REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (batch_id)   REFERENCES batches(id) ON DELETE SET NULL
);

-- ====================== PERIOD-WISE STUDENT ATTENDANCE ======================
CREATE TABLE IF NOT EXISTS attendance (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id      INT UNSIGNED NOT NULL,
    class_id        INT UNSIGNED NOT NULL,
    batch_id        INT UNSIGNED NULL,
    subject_id      INT UNSIGNED NOT NULL,
    teacher_id      INT UNSIGNED NOT NULL,
    attendance_date DATE         NOT NULL,
    period          TINYINT UNSIGNED NOT NULL DEFAULT 1,
    status          ENUM('Present','Absent','Late','On Duty','Holiday') NOT NULL DEFAULT 'Present',
    remarks         VARCHAR(255) NULL,
    marked_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_attendance (student_id, subject_id, attendance_date, period),
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id)   REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (batch_id)   REFERENCES batches(id) ON DELETE SET NULL,
    FOREIGN KEY (subject_id) REFERENCES subjects(id),
    FOREIGN KEY (teacher_id) REFERENCES teachers(id)
);

-- ====================== TEACHER SELF ATTENDANCE ======================
CREATE TABLE IF NOT EXISTS teacher_attendance (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    teacher_id      INT UNSIGNED NOT NULL,
    attendance_date DATE         NOT NULL,
    status          ENUM('Present','On Duty','Half Day','Leave') NOT NULL DEFAULT 'Present',
    session_type    ENUM('Full Day','FN','AN') NOT NULL DEFAULT 'Full Day',
    check_in_time   TIME         NULL,
    remarks         VARCHAR(255) NULL,
    marked_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_teacher_att (teacher_id, attendance_date),
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE
);

-- ====================== MARKS & ASSESSMENT ======================
CREATE TABLE IF NOT EXISTS marks (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id       INT UNSIGNED NOT NULL,
    subject_id       INT UNSIGNED NOT NULL,
    teacher_id       INT UNSIGNED NULL,
    internal_marks   DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    assignment_marks DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    test_marks       DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    series1_marks    DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    series2_marks    DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    schematic_marks  DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    attendance_mode  ENUM('auto','manual') NOT NULL DEFAULT 'auto',
    attendance_pct   DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    academic_year    VARCHAR(15)  NOT NULL DEFAULT '2026-2027',
    remarks          VARCHAR(255) NULL,
    updated_at       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY unique_student_subject_mark (student_id, subject_id, academic_year),
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE SET NULL
);

-- ====================== LESSON PLANS ======================
CREATE TABLE IF NOT EXISTS lesson_plans (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    teacher_id      INT UNSIGNED NOT NULL,
    class_id        INT UNSIGNED NOT NULL,
    batch_id        INT UNSIGNED NULL,
    subject_id      INT UNSIGNED NOT NULL,
    unit_no         VARCHAR(20)  NOT NULL,
    topic           VARCHAR(200) NOT NULL,
    objectives      TEXT         NULL,
    teaching_method VARCHAR(120) NULL,
    planned_date    DATE         NOT NULL,
    hours           DECIMAL(3,1) NOT NULL DEFAULT 1.0,
    status          ENUM('Planned','In Progress','Completed') NOT NULL DEFAULT 'Planned',
    completed_date  DATE         NULL,
    remarks         VARCHAR(255) NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
    FOREIGN KEY (class_id)   REFERENCES classes(id) ON DELETE CASCADE,
    FOREIGN KEY (batch_id)   REFERENCES batches(id) ON DELETE SET NULL,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
);

-- ====================== STUDY MATERIALS (NOTES & QUESTION BANKS) ======================
CREATE TABLE IF NOT EXISTS study_materials (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title           VARCHAR(180) NOT NULL,
    material_type   ENUM('Question Bank','Study Notes','Lab Manual','Solved Paper') NOT NULL DEFAULT 'Study Notes',
    department_id   INT UNSIGNED NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL,
    subject_id      INT UNSIGNED NULL,
    provider        ENUM('Google Drive','OneDrive','External Link') NOT NULL DEFAULT 'Google Drive',
    share_url       VARCHAR(500) NOT NULL,
    description     VARCHAR(400) NULL,
    uploaded_by     INT UNSIGNED NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id)    REFERENCES subjects(id) ON DELETE SET NULL,
    FOREIGN KEY (uploaded_by)   REFERENCES teachers(id) ON DELETE SET NULL
);

-- ====================== TIMETABLE & EXAMINATION MODULES ======================
-- For incremental upgrades on an existing database, run `database/migrations_timetable_exam.sql`.

CREATE TABLE IF NOT EXISTS academic_years (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    year_label  VARCHAR(20) NOT NULL UNIQUE,
    is_active   TINYINT(1)  NOT NULL DEFAULT 1,
    created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS classrooms (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_code      VARCHAR(30)  NOT NULL UNIQUE,
    room_name      VARCHAR(120) NOT NULL,
    building_name  VARCHAR(120) NOT NULL DEFAULT 'Main Academic Block',
    floor_number   VARCHAR(30)  NOT NULL DEFAULT 'Ground Floor',
    department_id  INT UNSIGNED NULL,
    room_type      ENUM('Classroom','Lab','Drawing Hall','Auditorium','Seminar Hall') NOT NULL DEFAULT 'Classroom',
    total_rows     TINYINT UNSIGNED NOT NULL DEFAULT 5,
    total_cols     TINYINT UNSIGNED NOT NULL DEFAULT 6,
    seats_per_row  TINYINT UNSIGNED NOT NULL DEFAULT 1,
    total_seats    INT UNSIGNED NOT NULL DEFAULT 30,
    is_available   TINYINT(1) NOT NULL DEFAULT 1,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_room_avail (is_available, room_type),
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS timetable_configs (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year   VARCHAR(20) NOT NULL UNIQUE,
    working_days    VARCHAR(40) NOT NULL DEFAULT '1,2,3,4,5',
    slots_json      JSON        NOT NULL,
    breaks_json     JSON        NULL,
    updated_by      VARCHAR(60) NULL,
    updated_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS timetables (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year   VARCHAR(20) NOT NULL,
    department_id   INT UNSIGNED NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL,
    division        VARCHAR(15) NOT NULL DEFAULT 'A',
    status          ENUM('draft','published') NOT NULL DEFAULT 'draft',
    published_by    VARCHAR(60) NULL,
    published_at    DATETIME    NULL,
    created_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_class_timetable (academic_year, department_id, semester, division),
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS timetable_periods (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    timetable_id    INT UNSIGNED NOT NULL,
    academic_year   VARCHAR(20) NOT NULL,
    day_of_week     TINYINT UNSIGNED NOT NULL,
    period_no       TINYINT UNSIGNED NOT NULL,
    start_time      VARCHAR(10) NULL,
    end_time        VARCHAR(10) NULL,
    batch_code      VARCHAR(15) NOT NULL DEFAULT 'ALL',
    subject_id      INT UNSIGNED NOT NULL,
    teacher_id      INT UNSIGNED NOT NULL,
    classroom_id    INT UNSIGNED NULL,
    room_code       VARCHAR(30) NULL,
    is_active       TINYINT(1)  NOT NULL DEFAULT 1,
    updated_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_tt_slot_batch (timetable_id, day_of_week, period_no, batch_code),
    INDEX idx_tt_teacher_clash (academic_year, day_of_week, period_no, teacher_id),
    INDEX idx_tt_room_clash (academic_year, day_of_week, period_no, room_code),
    FOREIGN KEY (timetable_id) REFERENCES timetables(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id)   REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (teacher_id)   REFERENCES teachers(id) ON DELETE CASCADE,
    FOREIGN KEY (classroom_id) REFERENCES classrooms(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS examinations (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_uid             VARCHAR(40)  NOT NULL UNIQUE,
    exam_name            VARCHAR(180) NOT NULL,
    exam_type            VARCHAR(50)  NOT NULL DEFAULT 'Internal',
    academic_year        VARCHAR(20)  NOT NULL,
    department_id        INT UNSIGNED NULL,
    semester             TINYINT UNSIGNED NULL,
    exam_date            DATE         NOT NULL,
    session_code         ENUM('FN','AN') NOT NULL DEFAULT 'FN',
    subject_code         VARCHAR(30)  NULL,
    subject_name         VARCHAR(180) NULL,
    start_time           TIME         NOT NULL,
    end_time             TIME         NOT NULL,
    duration_minutes     SMALLINT UNSIGNED NOT NULL DEFAULT 120,
    applicable_batches   VARCHAR(100) NULL,
    applicable_semesters VARCHAR(100) NULL,
    instructions         TEXT         NULL,
    status               ENUM('draft','published') NOT NULL DEFAULT 'draft',
    created_by           VARCHAR(60)  NULL,
    created_at           TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_exam_date_session (exam_date, session_code, status),
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS examination_subjects (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    examination_id  INT UNSIGNED NOT NULL,
    department_code VARCHAR(15)  NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL,
    subject_code    VARCHAR(30)  NOT NULL,
    subject_name    VARCHAR(180) NOT NULL,
    exam_date       DATE         NOT NULL,
    session_code    ENUM('FN','AN') NOT NULL DEFAULT 'FN',
    start_time      TIME         NOT NULL,
    end_time        TIME         NOT NULL,
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS examination_students (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    examination_id  INT UNSIGNED NOT NULL,
    student_id      INT UNSIGNED NULL,
    register_number VARCHAR(30)  NOT NULL,
    student_name    VARCHAR(150) NOT NULL,
    department_code VARCHAR(15)  NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL,
    division        VARCHAR(15)  NOT NULL DEFAULT 'A',
    batch_code      VARCHAR(15)  NOT NULL DEFAULT 'B1',
    academic_year   VARCHAR(20)  NOT NULL DEFAULT '2026-2027',
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_exam_student (examination_id, register_number),
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id)     REFERENCES students(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS examination_seating_versions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    version_uid     VARCHAR(40)  NOT NULL UNIQUE,
    examination_id  INT UNSIGNED NOT NULL,
    version_no      INT UNSIGNED NOT NULL DEFAULT 1,
    version_label   VARCHAR(100) NOT NULL,
    strategy        VARCHAR(40)  NOT NULL DEFAULT 'sequential',
    total_students  INT UNSIGNED NOT NULL DEFAULT 0,
    total_capacity  INT UNSIGNED NOT NULL DEFAULT 0,
    is_published    TINYINT(1)   NOT NULL DEFAULT 0,
    created_by      VARCHAR(60)  NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS examination_seating_arrangements (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    version_id      INT UNSIGNED NOT NULL,
    examination_id  INT UNSIGNED NOT NULL,
    register_number VARCHAR(30)  NOT NULL,
    student_name    VARCHAR(150) NOT NULL,
    department_code VARCHAR(15)  NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL,
    classroom_id    INT UNSIGNED NULL,
    room_code       VARCHAR(30)  NOT NULL,
    row_no          TINYINT UNSIGNED NOT NULL,
    col_no          TINYINT UNSIGNED NOT NULL,
    seat_no         INT UNSIGNED NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_ver_student (version_id, register_number),
    UNIQUE KEY unique_ver_seat (version_id, room_code, row_no, col_no),
    FOREIGN KEY (version_id)     REFERENCES examination_seating_versions(id) ON DELETE CASCADE,
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE,
    FOREIGN KEY (classroom_id)   REFERENCES classrooms(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS examination_audit_logs (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    examination_id  INT UNSIGNED NOT NULL,
    actor_id        VARCHAR(60)  NOT NULL,
    action_type     VARCHAR(60)  NOT NULL,
    details         TEXT         NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE
);

-- ====================== WEBSITE PUBLIC ENQUIRIES ======================
CREATE TABLE IF NOT EXISTS public_enquiries (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    enquiry_uid  VARCHAR(40)  NOT NULL UNIQUE,
    full_name    VARCHAR(120) NOT NULL,
    email        VARCHAR(150) NOT NULL,
    phone        VARCHAR(30)  NULL,
    topic        VARCHAR(120) NOT NULL DEFAULT 'General Enquiry',
    message      TEXT         NOT NULL,
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ====================== NOTICES / MESSAGES ======================
CREATE TABLE IF NOT EXISTS notices (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    author_user_id     INT UNSIGNED NOT NULL,
    department_id      INT UNSIGNED NULL,
    target_semester    TINYINT UNSIGNED NULL,
    target_student_id  INT UNSIGNED NULL,
    category           VARCHAR(60)  NOT NULL DEFAULT 'Academic Update',
    title              VARCHAR(150) NOT NULL,
    message            TEXT         NOT NULL,
    created_at         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notice_author (author_user_id, created_at),
    INDEX idx_notice_student (target_student_id, created_at),
    FOREIGN KEY (author_user_id)    REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id)     REFERENCES departments(id) ON DELETE SET NULL,
    FOREIGN KEY (target_student_id) REFERENCES students(id) ON DELETE CASCADE
);

-- ====================== LEAVE REQUESTS ======================
CREATE TABLE IF NOT EXISTS leave_requests (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_user_id  INT UNSIGNED NOT NULL,
    role               VARCHAR(20)  NOT NULL DEFAULT 'student',
    department_id      INT UNSIGNED NULL,
    from_date          DATE         NOT NULL,
    to_date            DATE         NOT NULL,
    leave_type         VARCHAR(60)  NOT NULL DEFAULT 'Leave Request',
    reason             VARCHAR(500) NOT NULL DEFAULT '',
    status             ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    created_at         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_leave_requester (requester_user_id, from_date),
    FOREIGN KEY (requester_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id)     REFERENCES departments(id) ON DELETE SET NULL
);

-- ====================== PARENT -> STUDENT LINK ======================
CREATE TABLE IF NOT EXISTS parent_student (
    parent_user_id  INT UNSIGNED NOT NULL,
    student_id      INT UNSIGNED NOT NULL,
    relationship    VARCHAR(40)  NOT NULL DEFAULT 'Parent',
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (parent_user_id, student_id),
    FOREIGN KEY (parent_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id)     REFERENCES students(id) ON DELETE CASCADE
);

-- ====================== SCHEMA VERSION META ======================
CREATE TABLE IF NOT EXISTS schema_meta (
    meta_key    VARCHAR(50)  NOT NULL PRIMARY KEY,
    meta_value  VARCHAR(255) NOT NULL,
    updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
