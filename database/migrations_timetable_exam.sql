-- Migration: Advanced Timetable Management & Automated Examination Seating Arrangement
-- Compatible with MySQL 8.0+ / MariaDB 10.4+.
-- Run this only if you are upgrading an OLD database. New installs get all of
-- this automatically from database/schema.sql. Select your target database
-- first (the app's default is `mptc_vadakara`).

-- ====================== ACADEMIC YEARS ======================
CREATE TABLE IF NOT EXISTS academic_years (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    year_label  VARCHAR(20) NOT NULL UNIQUE,
    is_active   TINYINT(1)  NOT NULL DEFAULT 1,
    created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT IGNORE INTO academic_years (year_label, is_active) VALUES ('2026-2027', 1);

-- ====================== CLASSROOMS & EXAMINATION HALLS ======================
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

-- ====================== TIMETABLE CONFIGURATION ======================
CREATE TABLE IF NOT EXISTS timetable_configs (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academic_year   VARCHAR(20) NOT NULL UNIQUE,
    working_days    VARCHAR(40) NOT NULL DEFAULT '1,2,3,4,5',
    slots_json      JSON        NOT NULL,
    breaks_json     JSON        NULL,
    updated_by      VARCHAR(60) NULL,
    updated_at      TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ====================== TIMETABLES (MASTER HEADERS) ======================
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
    INDEX idx_tt_dept_status (department_id, status),
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
);

-- ====================== TIMETABLE PERIOD SLOTS ======================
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

-- ====================== EXAMINATIONS ======================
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

-- ====================== EXAMINATION MULTI-SUBJECT SCHEDULE ======================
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

    INDEX idx_exsub_exam (examination_id, exam_date),
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE
);

-- ====================== EXAMINATION REGISTERED CANDIDATES ======================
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
    INDEX idx_exstu_dept_sem (examination_id, department_code, semester),
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id)     REFERENCES students(id) ON DELETE SET NULL
);

-- ====================== EXAMINATION SEATING VERSIONS ======================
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

    INDEX idx_exver_exam_pub (examination_id, is_published),
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE
);

-- ====================== EXAMINATION SEATING ARRANGEMENTS ======================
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
    INDEX idx_arr_room (version_id, room_code, seat_no),
    FOREIGN KEY (version_id)     REFERENCES examination_seating_versions(id) ON DELETE CASCADE,
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE,
    FOREIGN KEY (classroom_id)   REFERENCES classrooms(id) ON DELETE SET NULL
);

-- ====================== EXAMINATION AUDIT LOGS ======================
CREATE TABLE IF NOT EXISTS examination_audit_logs (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    examination_id  INT UNSIGNED NOT NULL,
    actor_id        VARCHAR(60)  NOT NULL,
    action_type     VARCHAR(60)  NOT NULL,
    details         TEXT         NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_exaudit_exam (examination_id, created_at),
    FOREIGN KEY (examination_id) REFERENCES examinations(id) ON DELETE CASCADE
);

-- Safe idempotent column additions for existing deployments.
-- `ADD COLUMN IF NOT EXISTS` is MariaDB-only, so use information_schema checks
-- which work on both MySQL 8+ and MariaDB 10.4+.
SET @add_start := (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE timetable_periods ADD COLUMN start_time VARCHAR(10) NULL AFTER period_no',
        'SELECT 1')
    FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'timetable_periods' AND column_name = 'start_time'
);
PREPARE stmt_start FROM @add_start;
EXECUTE stmt_start;
DEALLOCATE PREPARE stmt_start;

SET @add_end := (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE timetable_periods ADD COLUMN end_time VARCHAR(10) NULL AFTER start_time',
        'SELECT 1')
    FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'timetable_periods' AND column_name = 'end_time'
);
PREPARE stmt_end FROM @add_end;
EXECUTE stmt_end;
DEALLOCATE PREPARE stmt_end;
