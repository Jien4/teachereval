-- =====================================================
-- DATABASE
-- =====================================================
CREATE DATABASE IF NOT EXISTS teacher_eval_db
CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE teacher_eval_db;

-- =====================================================
-- ADMINS
-- =====================================================
CREATE TABLE IF NOT EXISTS admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  fullname VARCHAR(150),
  avatar VARCHAR(255),
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================
-- TEACHERS
-- =====================================================
CREATE TABLE IF NOT EXISTS teachers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  course VARCHAR(100),
  year VARCHAR(16),
  description TEXT,
  email VARCHAR(150),
  avatar VARCHAR(255),
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================
-- STUDENTS
-- =====================================================
CREATE TABLE IF NOT EXISTS students (
  id INT AUTO_INCREMENT PRIMARY KEY,
  fullname VARCHAR(150) NOT NULL,
  school_id VARCHAR(50) NOT NULL UNIQUE,
  course VARCHAR(100),
  year VARCHAR(16),
  section VARCHAR(50),
  email VARCHAR(150),
  avatar VARCHAR(255),
  password VARCHAR(255) NOT NULL,
  status ENUM('pending','approved','rejected') DEFAULT 'pending',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================
-- SUBJECTS (WITH DESCRIPTION, NO SECTION)
-- =====================================================
CREATE TABLE IF NOT EXISTS subjects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  subject_code VARCHAR(100) NOT NULL,
  subject_title VARCHAR(255) NOT NULL,
  subject_description TEXT NULL,
  course VARCHAR(100) NOT NULL,
  year VARCHAR(16) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_subject (subject_code, course, year)
) ENGINE=InnoDB;

-- Add column if missing (safe)
ALTER TABLE subjects 
ADD COLUMN IF NOT EXISTS subject_description TEXT NULL AFTER subject_title;

-- =====================================================
-- TEACHER ↔ SUBJECT ↔ SECTION
-- =====================================================
CREATE TABLE IF NOT EXISTS teacher_subjects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  teacher_id INT NOT NULL,
  subject_id INT NOT NULL,
  section VARCHAR(50) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_teacher_subject_section (teacher_id, subject_id, section),
  FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
  FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================
-- EVALUATION QUESTIONS
-- =====================================================
CREATE TABLE IF NOT EXISTS evaluation_questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  group_title VARCHAR(150) DEFAULT 'General',
  question_text TEXT NOT NULL,
  ordering INT DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================
-- EVALUATIONS
-- =====================================================
CREATE TABLE IF NOT EXISTS evaluations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  teacher_id INT NOT NULL,
  comment TEXT,
  submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================
-- EVALUATION ANSWERS
-- =====================================================
CREATE TABLE IF NOT EXISTS evaluation_answers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  evaluation_id INT NOT NULL,
  question_id INT NOT NULL,
  rating TINYINT NOT NULL,
  FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
  FOREIGN KEY (question_id) REFERENCES evaluation_questions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================
-- AUDIT LOGS
-- =====================================================
CREATE TABLE IF NOT EXISTS audit_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_type ENUM('admin','student','system','teacher') DEFAULT 'system',
  user_id INT,
  action VARCHAR(255) NOT NULL,
  details TEXT,
  ip VARCHAR(45),
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================
-- PASSWORD RESETS
-- =====================================================
CREATE TABLE IF NOT EXISTS password_resets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  token VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (token),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================
-- NORMALIZE DATA
-- =====================================================
UPDATE students SET course = UPPER(TRIM(course)), year = TRIM(year) WHERE course IS NOT NULL;
UPDATE teachers SET course = UPPER(TRIM(course)), year = TRIM(year) WHERE course IS NOT NULL;

-- =====================================================
-- DEFAULT ADMIN
-- =====================================================
INSERT INTO admins (username, password_hash, fullname)
SELECT
  'admin',
  '$2y$10$GqyBGWhh8AlPhH6b0YItt.dtQJZPeIXrgHkPOUTVuLFGmhRKmPNAO',
  'Default Admin'
WHERE NOT EXISTS (
  SELECT 1 FROM admins WHERE username='admin'
);

-- =====================================================
-- SAMPLE QUESTIONS
-- =====================================================
INSERT INTO evaluation_questions (question_text, ordering)
SELECT 'The teacher explains concepts clearly.',1
WHERE NOT EXISTS (SELECT 1 FROM evaluation_questions);

INSERT INTO evaluation_questions (question_text, ordering)
SELECT 'The teacher is punctual and organized.',2
WHERE (SELECT COUNT(*) FROM evaluation_questions)=1;

INSERT INTO evaluation_questions (question_text, ordering)
SELECT 'The teacher provides helpful feedback.',3
WHERE (SELECT COUNT(*) FROM evaluation_questions)=2;
