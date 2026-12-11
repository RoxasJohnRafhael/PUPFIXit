-- PUPFix database. Import in phpMyAdmin (Import tab) or: mysql -u root < pupfix.sql
CREATE DATABASE IF NOT EXISTS pupfix CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pupfix;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  student_id VARCHAR(20) NULL UNIQUE,
  phone VARCHAR(20) NULL,
  avatar VARCHAR(80) NULL,
  bio VARCHAR(255) NULL,
  name_changed_at DATETIME NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('user','admin','technician') NOT NULL DEFAULT 'user',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS technicians (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL UNIQUE,
  full_name VARCHAR(100) NOT NULL,
  specialty VARCHAR(100) NOT NULL DEFAULT '',
  phone VARCHAR(20) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tech_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS repair_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  technician_id INT UNSIGNED NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  location VARCHAR(150) NOT NULL,
  priority ENUM('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium',
  status ENUM('Submitted','Under Review','Approved','Scheduled','In Progress','Completed','Rejected') NOT NULL DEFAULT 'Submitted',
  preferred_date DATE NOT NULL,
  additional_notes TEXT NULL,
  scheduled_date DATE NULL,
  admin_remarks TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_status (status), INDEX idx_priority (priority), INDEX idx_created (created_at),
  CONSTRAINT fk_req_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_req_cat FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
  CONSTRAINT fk_req_tech FOREIGN KEY (technician_id) REFERENCES technicians(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS request_images (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id INT UNSIGNED NOT NULL,
  filename VARCHAR(80) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_img_req FOREIGN KEY (request_id) REFERENCES repair_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS repair_status_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id INT UNSIGNED NOT NULL,
  status ENUM('Submitted','Under Review','Approved','Scheduled','In Progress','Completed','Rejected') NOT NULL,
  remarks TEXT NULL,
  changed_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_hist_req FOREIGN KEY (request_id) REFERENCES repair_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_hist_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appointments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  request_id INT UNSIGNED NULL,
  appt_date DATE NOT NULL,
  time_slot CHAR(5) NOT NULL,
  details VARCHAR(500) NOT NULL,
  status ENUM('Pending','Approved','Rescheduled','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  admin_remarks VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_slot (appt_date, time_slot, status),
  CONSTRAINT fk_appt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_appt_req FOREIGN KEY (request_id) REFERENCES repair_requests(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL,
  message VARCHAR(500) NOT NULL,
  link VARCHAR(200) NOT NULL DEFAULT '',
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_read (user_id, is_read),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS profile_changes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  field ENUM('name','email') NOT NULL,
  old_value VARCHAR(150) NOT NULL,
  new_value VARCHAR(150) NOT NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_user_field (user_id, field),
  CONSTRAINT fk_pc_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_token (token_hash),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS enrolled_students (
  student_id VARCHAR(20) PRIMARY KEY,
  full_name VARCHAR(100) NULL,
  added_at DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS status_updates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id INT UNSIGNED NOT NULL,
  technician_id INT UNSIGNED NOT NULL,
  proposed_status ENUM('In Progress','Completed') NOT NULL,
  note TEXT NULL,
  status ENUM('Pending','Confirmed','Rejected') NOT NULL DEFAULT 'Pending',
  admin_remarks VARCHAR(500) NULL,
  submitted_at DATETIME NOT NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  INDEX idx_req_status (request_id, status),
  CONSTRAINT fk_su_req FOREIGN KEY (request_id) REFERENCES repair_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_su_tech FOREIGN KEY (technician_id) REFERENCES technicians(id) ON DELETE CASCADE,
  CONSTRAINT fk_su_admin FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO enrolled_students (student_id, full_name, added_at) VALUES
 ('2024-00088-CL-0', 'ABACHE, MICHELLE JAMAYBAY', NOW()),
 ('2024-00085-CL-0', 'ALVARADO, FROILYN CANONERO', NOW()),
 ('2024-00114-CL-0', 'ALVAREZ, TIMOTHY A.', NOW()),
 ('2024-00115-CL-0', 'AUSTRIA, NORWIN LIBARRA', NOW()),
 ('2024-00097-CL-0', 'BALDOZA, ANTHONY FOLLERO', NOW()),
 ('2023-00080-CL-0', 'BAROTIA, DEXILOU DIZON', NOW()),
 ('2024-00109-CL-0', 'BATI, DAISUKE REGGIE CARBAS', NOW()),
 ('2024-00092-CL-0', 'BELCHES, IHSAN MATTHEW MALATE', NOW()),
 ('2024-00212-CL-0', 'BOLIGOR, MARK EDUARD FELICIA', NOW()),
 ('2024-00076-CL-0', 'BORLAGDAN, ETHAN VILLEGAS', NOW()),
 ('2024-00075-CL-0', 'BUENA, KENNETH PASUQUIN', NOW()),
 ('2024-00240-CL-0', 'CALDERON, LAUREN ANTHONY SAMONTAÑES', NOW()),
 ('2024-00112-CL-0', 'CARAIG, KURT JOHN PUNZALAN', NOW()),
 ('2024-00244-CL-1', 'CARANTO, ALAIZA NICOLE SOLERO', NOW()),
 ('2024-00111-CL-0', 'CERVANTES, CHRISSA MAE BISCANTE', NOW()),
 ('2024-00113-CL-0', 'COLARINA, YSTHAN GABRIEL EBALOBOR', NOW()),
 ('2024-00216-CL-0', 'COSICO, MARK GLENN FULGAR', NOW()),
 ('2024-00104-CL-0', 'DAYOT, RAFAEL JAYCIEH JULIALES', NOW()),
 ('2024-00090-CL-0', 'DELANTAR, JIM DANDY GULTIANO', NOW()),
 ('2024-00098-CL-0', 'FAULVE, MHYCO GABRIELLE', NOW()),
 ('2024-00231-CL-0', 'FONTILON, ROKIM LUNGAN', NOW()),
 ('2024-00078-CL-0', 'FORTUNA, JACK DANIEL ALEMANIA', NOW()),
 ('2024-00091-CL-0', 'LANIP, FRANCHESKA TOTANES', NOW()),
 ('2024-00120-CL-0', 'LARONA, TRISH ANNE KYAMKO', NOW()),
 ('2024-00099-CL-0', 'LUSANTA, WODY BERINA', NOW()),
 ('2024-00117-CL-0', 'MALAN, GLAYZA DEVEZA', NOW()),
 ('2024-00074-CL-0', 'MERCADO, MARCHEL TIMOTHY SAMARISTA', NOW()),
 ('2024-00080-CL-0', 'MULLER, CARLOS STA. CLARA', NOW()),
 ('2024-00238-CL-0', 'NIDEA, ARON LANKIN', NOW()),
 ('2024-00119-CL-0', 'PADILLA, DIONARD PASQUITO', NOW()),
 ('2024-00077-CL-0', 'PANG-AO, IRISH MAE C.', NOW()),
 ('2024-00221-CL-0', 'PEÑAMANTE, DEAN ANDREW MOZO', NOW()),
 ('2024-00239-CL-0', 'PRONTO, KYLE LOWELL MALLORCA', NOW()),
 ('2024-00095-CL-0', 'REBATO, ELOISA GUTIERREZ', NOW()),
 ('2024-00093-CL-0', 'RECANA, ALDRED MACATANGAY', NOW()),
 ('2024-00084-CL-0', 'ROXAS, JOHN RAFHAEL RIVAREZ', NOW()),
 ('2024-00102-CL-0', 'VALENZUELA, DAVE LIONEL MARQUEZ', NOW()),
 ('2024-00087-CL-0', 'VICTORIA, CIDNEY ALVAREZ', NOW()),
 ('2024-00083-CL-0', 'MINA, JESSE ANDREW EVANGELISTA', NOW()),
 ('2024-00079-CL-0', 'TABORA, JANICE MARIANO', NOW()),
 ('2024-00226-CL-0', NULL, NOW()),
 ('2024-00116-CL-0', NULL, NOW())
ON DUPLICATE KEY UPDATE full_name = COALESCE(VALUES(full_name), full_name);

INSERT IGNORE INTO categories (name, description) VALUES
 ('Electrical','Lighting, outlets, wiring, power and electrical equipment'),
 ('Plumbing','Leaks, clogged drains, faucets, toilets and water supply'),
 ('Computer/IT','Computers, network, printers and other IT equipment'),
 ('Furniture','Chairs, desks, cabinets, doors and fixtures'),
 ('Building Maintenance','Walls, ceilings, floors, roofing and paint'),
 ('Other','Anything that does not fit the other categories');
