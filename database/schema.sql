CREATE DATABASE IF NOT EXISTS mptc_vadakara
CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE mptc_vadakara;

-- ====================== DEPARTMENTS (REAL) ======================
CREATE TABLE IF NOT EXISTS departments (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(10)  NOT NULL UNIQUE,          -- BM, CT, CG, EL, EE
    name            VARCHAR(150) NOT NULL,
    short_name      VARCHAR(80),
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT IGNORE INTO departments (code, name, short_name) VALUES
('BM', 'Biomedical Engineering', 'Biomedical'),
('CT', 'Computer Engineering', 'Computer Engg'),
('CG', 'Computer Science and Technology', 'Computer Science'),
('EL', 'Electronics Engineering', 'Electronics'),
('EE', 'Electrical & Electronics Engineering', 'Electrical');

-- ====================== USERS (Login) ======================
CREATE TABLE IF NOT EXISTS users (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username        VARCHAR(50)  NOT NULL UNIQUE,
    email           VARCHAR(120) NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    role            ENUM('admin','teacher','student','parent') NOT NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 0,
    last_login      DATETIME NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ====================== STUDENTS ======================
CREATE TABLE IF NOT EXISTS students (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             INT UNSIGNED NOT NULL UNIQUE,
    register_number     VARCHAR(30)  NOT NULL UNIQUE,
    admission_number    VARCHAR(30)  UNIQUE,
    full_name           VARCHAR(150) NOT NULL,
    date_of_birth       DATE NOT NULL,
    gender              ENUM('Male','Female','Other') NOT NULL,
    email               VARCHAR(120) NOT NULL,
    mobile              VARCHAR(15)  NOT NULL,
    alternate_phone     VARCHAR(15),

    -- Parent / Guardian
    parent_name         VARCHAR(120) NOT NULL,
    parent_relationship VARCHAR(50)  NOT NULL,
    parent_phone        VARCHAR(15)  NOT NULL,

    -- Address
    house_name          VARCHAR(120),
    place               VARCHAR(100),
    post_office         VARCHAR(100),
    district            VARCHAR(80),
    pin_code            VARCHAR(10),

    -- Academic
    department_id       INT UNSIGNED NOT NULL,
    current_semester    TINYINT UNSIGNED NOT NULL DEFAULT 1, -- 1..6 (1-2: 1st yr, 3-4: 2nd yr, 5-6: 3rd yr)
    admission_year      YEAR NOT NULL,

    -- Previous education
    previous_qualification VARCHAR(100),
    previous_school        VARCHAR(150),
    previous_board         VARCHAR(80),
    previous_passing_year  YEAR,

    -- Photo
    photo_path          VARCHAR(255),

    -- Status
    status              ENUM('pending','approved','rejected','alumni') NOT NULL DEFAULT 'pending',
    approved_by         INT UNSIGNED NULL,
    approved_at         DATETIME NULL,
    rejection_reason    TEXT NULL,

    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)       REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id),
    FOREIGN KEY (approved_by)   REFERENCES users(id) ON DELETE SET NULL
);

-- ====================== TEACHERS ======================
CREATE TABLE IF NOT EXISTS teachers (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL UNIQUE,
    staff_id        VARCHAR(30)  NOT NULL UNIQUE,
    full_name       VARCHAR(150) NOT NULL,
    email           VARCHAR(120) NOT NULL,
    mobile          VARCHAR(15)  NOT NULL,
    department_id   INT UNSIGNED NULL,
    designation     VARCHAR(80),
    assigned_class  VARCHAR(40)  NULL, -- e.g. 'Semester 6', 'Semester 2'
    photo_path      VARCHAR(255),
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    joined_date     DATE NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)       REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

-- ====================== SUBJECTS ======================
CREATE TABLE IF NOT EXISTS subjects (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(20)  NOT NULL,
    name            VARCHAR(180) NOT NULL,
    department_id   INT UNSIGNED NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL,           -- 1 to 6
    credits         DECIMAL(3,1) DEFAULT 3.0,
    type            ENUM('Theory','Practical','Lab','Project','Seminar') DEFAULT 'Theory',
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,

    UNIQUE KEY unique_subject (department_id, semester, code),
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

-- ====================== TEACHER - SUBJECT ASSIGNMENT ======================
CREATE TABLE IF NOT EXISTS teacher_subjects (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    teacher_id      INT UNSIGNED NOT NULL,
    subject_id      INT UNSIGNED NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL DEFAULT 1,
    academic_year   VARCHAR(15)  NOT NULL DEFAULT '2026-2027',
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,

    UNIQUE KEY unique_teacher_subject (teacher_id, subject_id, semester, academic_year),
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
);

-- ====================== INDIVIDUAL TEACHER CLASS TIMETABLE ======================
-- Tracks which day, period (1-7), semester/year, and subject each teacher attends
CREATE TABLE IF NOT EXISTS teacher_timetables (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    teacher_id      INT UNSIGNED NOT NULL,
    department_id   INT UNSIGNED NOT NULL,
    subject_id      INT UNSIGNED NOT NULL,
    semester        TINYINT UNSIGNED NOT NULL, -- 1..6 (1-2: 1st yr, 3-4: 2nd yr, 5-6: 3rd yr)
    day_of_week     ENUM('Mon','Tue','Wed','Thu','Fri') NOT NULL,
    period_no       TINYINT UNSIGNED NOT NULL, -- 1 to 7
    room_no         VARCHAR(40)  NULL,
    academic_year   VARCHAR(15)  NOT NULL DEFAULT '2026-2027',
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,

    UNIQUE KEY unique_teacher_slot (teacher_id, day_of_week, period_no, academic_year),
    UNIQUE KEY unique_class_slot (department_id, semester, day_of_week, period_no, academic_year),
    FOREIGN KEY (teacher_id)    REFERENCES teachers(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id),
    FOREIGN KEY (subject_id)    REFERENCES subjects(id) ON DELETE CASCADE
);

-- ====================== ATTENDANCE ======================
CREATE TABLE IF NOT EXISTS attendance (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id      INT UNSIGNED NOT NULL,
    subject_id      INT UNSIGNED NOT NULL,
    teacher_id      INT UNSIGNED NOT NULL,
    attendance_date DATE NOT NULL,
    status          ENUM('Present','Absent','Late','On Duty','Holiday') NOT NULL DEFAULT 'Present',
    period          TINYINT UNSIGNED NOT NULL DEFAULT 1, -- 1 to 7
    remarks         VARCHAR(255) NULL,
    marked_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_attendance (student_id, subject_id, attendance_date, period),
    FOREIGN KEY (student_id)  REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id)  REFERENCES subjects(id),
    FOREIGN KEY (teacher_id)  REFERENCES teachers(id)
);

-- ====================== PARENT LINK ======================
CREATE TABLE IF NOT EXISTS parent_student (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_user_id  INT UNSIGNED NOT NULL,
    student_id      INT UNSIGNED NOT NULL,
    relationship    VARCHAR(50)  NOT NULL,

    UNIQUE KEY unique_parent_student (parent_user_id, student_id),
    FOREIGN KEY (parent_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id)     REFERENCES students(id) ON DELETE CASCADE
);

-- ====================== MARKS ======================
CREATE TABLE IF NOT EXISTS marks (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id      INT UNSIGNED NOT NULL,
    subject_id      INT UNSIGNED NOT NULL,
    teacher_id      INT UNSIGNED NULL,
    exam_type       ENUM('Series 1','Series 2','Internal','Practical','Model','Semester') NOT NULL DEFAULT 'Internal',
    marks_obtained  DECIMAL(6,2) NOT NULL,
    max_marks       DECIMAL(6,2) NOT NULL DEFAULT 50.00,
    academic_year   VARCHAR(15)  NOT NULL DEFAULT '2026-2027',
    remarks         VARCHAR(255) NULL,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY unique_mark (student_id, subject_id, exam_type, academic_year),
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE SET NULL
);

-- ====================== LEAVE REQUESTS (Students & Faculty PTO) ======================
CREATE TABLE IF NOT EXISTS leave_requests (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_user_id INT UNSIGNED NOT NULL,
    role            ENUM('student','teacher') NOT NULL,
    department_id   INT UNSIGNED NULL,
    from_date       DATE NOT NULL,
    to_date         DATE NOT NULL,
    leave_type      VARCHAR(60)  NOT NULL DEFAULT 'Casual / Medical Leave',
    reason          VARCHAR(500) NOT NULL,
    status          ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    reviewed_by     INT UNSIGNED NULL,
    reviewed_at     DATETIME NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (requester_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id)     REFERENCES departments(id) ON DELETE SET NULL,
    FOREIGN KEY (reviewed_by)       REFERENCES users(id) ON DELETE SET NULL
);

-- ====================== NOTICES & REMARKS ======================
CREATE TABLE IF NOT EXISTS notices (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    author_user_id  INT UNSIGNED NOT NULL,
    department_id   INT UNSIGNED NULL,
    target_semester TINYINT UNSIGNED NULL, -- NULL = all semesters in department
    target_student_id INT UNSIGNED NULL, -- NULL = class/department notice
    category        VARCHAR(60)  NOT NULL DEFAULT 'Academic Update',
    title           VARCHAR(150) NOT NULL,
    message         TEXT NOT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (author_user_id)    REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id)     REFERENCES departments(id) ON DELETE SET NULL,
    FOREIGN KEY (target_student_id) REFERENCES students(id) ON DELETE CASCADE
);