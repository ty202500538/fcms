-- =====================================================
-- FACULTY CONSULTATION MANAGEMENT SYSTEM (FCMS)
-- DATABASE: fcms_db
-- DBMS: MySQL 8.0+
-- =====================================================

CREATE DATABASE IF NOT EXISTS fcms_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE fcms_db;

CREATE TABLE departments (
    department_id INT AUTO_INCREMENT PRIMARY KEY,
    department_name VARCHAR(150) NOT NULL,
    department_code VARCHAR(30) NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE programs (
    program_id INT AUTO_INCREMENT PRIMARY KEY,
    department_id INT NOT NULL,
    program_name VARCHAR(150) NOT NULL,
    program_code VARCHAR(30) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_program_department
        FOREIGN KEY (department_id)
        REFERENCES departments(department_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    university_id VARCHAR(50) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('STUDENT', 'FACULTY', 'ADMIN') NOT NULL,
    phone VARCHAR(30),
    profile_image VARCHAR(255),
    specialization VARCHAR(150),
    bio TEXT,
    office VARCHAR(100),
    department_id INT,
    program_id INT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_department
        FOREIGN KEY (department_id)
        REFERENCES departments(department_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CONSTRAINT fk_user_program
        FOREIGN KEY (program_id)
        REFERENCES programs(program_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    INDEX idx_user_role (role),
    INDEX idx_user_department (department_id),
    INDEX idx_user_program (program_id)
) ENGINE=InnoDB;

CREATE TABLE academic_terms (
    term_id INT AUTO_INCREMENT PRIMARY KEY,
    term_name VARCHAR(100) NOT NULL,
    school_year VARCHAR(30) NOT NULL,
    semester VARCHAR(50) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('UPCOMING', 'ACTIVE', 'COMPLETED') DEFAULT 'UPCOMING',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CHECK (end_date > start_date)
) ENGINE=InnoDB;

CREATE TABLE availabilities (
    availability_id INT AUTO_INCREMENT PRIMARY KEY,
    faculty_id INT NOT NULL,
    day_of_week TINYINT NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    slot_duration INT DEFAULT 30,
    is_available BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_availability_faculty
        FOREIGN KEY (faculty_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CHECK (day_of_week BETWEEN 1 AND 7),
    CHECK (start_time < end_time),
    CHECK (slot_duration > 0),
    INDEX idx_faculty_schedule (faculty_id, day_of_week)
) ENGINE=InnoDB;

CREATE TABLE appointments (
    appointment_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    faculty_id INT NOT NULL,
    term_id INT,
    subject VARCHAR(200) NOT NULL,
    description TEXT,
    consultation_type ENUM('FACE_TO_FACE', 'ONLINE') NOT NULL,
    status ENUM(
        'PENDING',
        'APPROVED',
        'REJECTED',
        'RESCHEDULE_REQUESTED',
        'CANCELLED',
        'COMPLETED',
        'NO_SHOW'
    ) DEFAULT 'PENDING',
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    location VARCHAR(255),
    meeting_url VARCHAR(500),
    faculty_response TEXT,
    cancellation_reason TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_appointment_student
        FOREIGN KEY (student_id)
        REFERENCES users(user_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_appointment_faculty
        FOREIGN KEY (faculty_id)
        REFERENCES users(user_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT fk_appointment_term
        FOREIGN KEY (term_id)
        REFERENCES academic_terms(term_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    CHECK (end_at > start_at),
    INDEX idx_student_appointments (student_id, start_at),
    INDEX idx_faculty_appointments (faculty_id, start_at),
    INDEX idx_appointment_status (status),
    INDEX idx_appointment_term (term_id)
) ENGINE=InnoDB;

CREATE TABLE consultation_notes (
    note_id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NOT NULL UNIQUE,
    faculty_id INT NOT NULL,
    summary TEXT NOT NULL,
    recommendations TEXT,
    follow_up_actions TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_note_appointment
        FOREIGN KEY (appointment_id)
        REFERENCES appointments(appointment_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_note_faculty
        FOREIGN KEY (faculty_id)
        REFERENCES users(user_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    INDEX idx_note_faculty (faculty_id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    appointment_id INT,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    type ENUM(
        'APPOINTMENT_REQUEST',
        'APPOINTMENT_APPROVED',
        'APPOINTMENT_REJECTED',
        'RESCHEDULE_REQUEST',
        'APPOINTMENT_CANCELLED',
        'APPOINTMENT_REMINDER',
        'MEETING_LINK_ADDED',
        'APPOINTMENT_COMPLETED',
        'GENERAL'
    ) DEFAULT 'GENERAL',
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notification_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_notification_appointment
        FOREIGN KEY (appointment_id)
        REFERENCES appointments(appointment_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    INDEX idx_user_notifications (user_id, is_read),
    INDEX idx_notification_date (created_at)
) ENGINE=InnoDB;

CREATE TABLE feedback (
    feedback_id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT NOT NULL UNIQUE,
    student_id INT NOT NULL,
    rating TINYINT NOT NULL,
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_feedback_appointment
        FOREIGN KEY (appointment_id)
        REFERENCES appointments(appointment_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_feedback_student
        FOREIGN KEY (student_id)
        REFERENCES users(user_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CHECK (rating BETWEEN 1 AND 5),
    INDEX idx_feedback_student (student_id)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(150) NOT NULL,
    entity VARCHAR(100) NOT NULL,
    entity_id INT,
    details TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    INDEX idx_audit_user (user_id),
    INDEX idx_audit_date (created_at)
) ENGINE=InnoDB;

CREATE TABLE blocked_dates (
    block_id INT AUTO_INCREMENT PRIMARY KEY,
    faculty_id INT NOT NULL,
    blocked_date VARCHAR(10) NOT NULL,
    reason TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_blocked_date_faculty
        FOREIGN KEY (faculty_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    INDEX idx_blocked_faculty_date (faculty_id, blocked_date)
) ENGINE=InnoDB;

CREATE TABLE password_resets (
    reset_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    otp_hash VARCHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_password_reset_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB;

INSERT INTO departments (department_name, department_code, description)
VALUES
    ('College of Computing Studies', 'CCS', 'Computing and Information Technology'),
    ('College of Engineering', 'COE', 'Engineering programs'),
    ('College of Education', 'COED', 'Teacher Education programs'),
    ('College of Liberal Arts', 'CLA', 'Liberal Arts programs'),
    ('College of Nursing', 'CON', 'Nursing programs');

INSERT INTO programs (department_id, program_name, program_code)
VALUES
    (1, 'Bachelor of Science in Computer Science', 'BSCS'),
    (1, 'Bachelor of Science in Information Systems', 'BSIS'),
    (2, 'Bachelor of Science in Civil Engineering', 'BSCE'),
    (3, 'Bachelor of Secondary Education', 'BSED'),
    (4, 'Bachelor of Arts in English', 'BAENG'),
    (5, 'Bachelor of Science in Nursing', 'BSN');

SHOW TABLES;
