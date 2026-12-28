CREATE TABLE departments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE doctors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  department_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  phone VARCHAR(15) NOT NULL DEFAULT '',
  slot_min SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  per_slot TINYINT UNSIGNED NOT NULL DEFAULT 1,
  fee INT UNSIGNED NOT NULL DEFAULT 0,
  followup_days SMALLINT UNSIGNED NOT NULL DEFAULT 7,
  token_prefix VARCHAR(3) NOT NULL UNIQUE,
  active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (department_id) REFERENCES departments(id)
) ENGINE=InnoDB;

CREATE TABLE schedules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  doctor_id INT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL COMMENT '1=Mon .. 7=Sun',
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE leaves (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  doctor_id INT UNSIGNED NOT NULL,
  date_from DATE NOT NULL,
  date_to DATE NOT NULL,
  note VARCHAR(200) NOT NULL DEFAULT '',
  FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One phone can hold several family members, so the pair is what is unique.
CREATE TABLE patients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  phone VARCHAR(15) NOT NULL,
  name VARCHAR(100) NOT NULL,
  age TINYINT UNSIGNED NULL,
  gender ENUM('Male','Female','Other') NULL,
  consent TINYINT(1) NOT NULL DEFAULT 0,
  consent_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY phone_name (phone, name)
) ENGINE=InnoDB;

CREATE TABLE appointments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  patient_id INT UNSIGNED NOT NULL,
  doctor_id INT UNSIGNED NOT NULL,
  appt_date DATE NOT NULL,
  appt_time TIME NOT NULL,
  token_no SMALLINT UNSIGNED NOT NULL,
  token VARCHAR(10) NOT NULL,
  status ENUM('Booked','Confirmed','Arrived','In consult','Done','Cancelled','No-show') NOT NULL DEFAULT 'Booked',
  source ENUM('Online','Walk-in','Phone','WhatsApp') NOT NULL DEFAULT 'Online',
  reason VARCHAR(150) NOT NULL DEFAULT '',
  is_late TINYINT(1) NOT NULL DEFAULT 0,
  reschedules TINYINT UNSIGNED NOT NULL DEFAULT 0,
  booked_at DATETIME NOT NULL COMMENT 'reset when rescheduled',
  confirmed_at DATETIME NULL,
  arrived_at DATETIME NULL,
  consult_at DATETIME NULL,
  done_at DATETIME NULL,
  followup_date DATE NULL,
  followup_closed TINYINT(1) NOT NULL DEFAULT 0,
  manage_key CHAR(32) NOT NULL UNIQUE,
  created_at DATETIME NOT NULL,
  UNIQUE KEY doctor_token (doctor_id, appt_date, token_no),
  KEY by_date (appt_date, status),
  KEY by_followup (followup_date),
  FOREIGN KEY (patient_id) REFERENCES patients(id),
  FOREIGN KEY (doctor_id) REFERENCES doctors(id)
) ENGINE=InnoDB;

CREATE TABLE waitlist (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  doctor_id INT UNSIGNED NOT NULL,
  wait_date DATE NOT NULL,
  name VARCHAR(100) NOT NULL,
  phone VARCHAR(15) NOT NULL,
  created_at DATETIME NOT NULL,
  notified_at DATETIME NULL,
  UNIQUE KEY one_each (doctor_id, wait_date, phone),
  FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE feedback (
  appointment_id INT UNSIGNED PRIMARY KEY,
  rating TINYINT UNSIGNED NOT NULL,
  comment VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Outbox. Reception sends these by hand now; the WhatsApp API will send them later.
CREATE TABLE messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  template VARCHAR(40) NOT NULL,
  phone VARCHAR(15) NOT NULL,
  body TEXT NOT NULL,
  params TEXT NOT NULL COMMENT 'JSON, for API templates',
  patient_id INT UNSIGNED NULL,
  appointment_id INT UNSIGNED NULL,
  dedupe_key VARCHAR(80) NULL UNIQUE COMMENT 'stops the same reminder going twice',
  status ENUM('pending','sent','failed','expired') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  KEY by_status (status, created_at),
  KEY by_patient (patient_id, template),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  username VARCHAR(40) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','reception') NOT NULL DEFAULT 'reception',
  active TINYINT(1) NOT NULL DEFAULT 1,
  failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE settings (
  name VARCHAR(40) PRIMARY KEY,
  value TEXT NOT NULL
) ENGINE=InnoDB;
