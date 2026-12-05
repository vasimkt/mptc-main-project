CREATE DATABASE IF NOT EXISTS mptc_vadakara
CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE mptc_vadakara;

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
    role            ENUM('admin','hod','sub_hod','class_tutor','teacher','student','parent') NOT NULL,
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
    faculty_role    ENUM('HOD','Sub HOD','Class Tutor','Teacher') NOT NULL DEFAULT 'Teacher',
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
