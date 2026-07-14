-- =====================================================================
--  PharmaCore — Pharmacy Management System
--  Import this file in HeidiSQL / phpMyAdmin (Laragon) or run:
--  mysql -u root < schema.sql
-- =====================================================================

CREATE DATABASE IF NOT EXISTS pharmacore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pharmacore;

-- ---------------------------------------------------------------------
-- Branches (a branch can be a full pharmacy or a limited sales+stock unit)
-- ---------------------------------------------------------------------
CREATE TABLE branches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  type ENUM('full','limited') NOT NULL DEFAULT 'full',
  address VARCHAR(255) DEFAULT NULL,
  phone VARCHAR(40) DEFAULT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Users  (is_shadow = hidden super-admin account, never listed in UI)
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT DEFAULT NULL,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  role ENUM('super_admin','manager','cashier','stocker') NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  is_shadow TINYINT(1) NOT NULL DEFAULT 0,
  failed_logins INT NOT NULL DEFAULT 0,
  locked_until DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Per-branch, per-role permission overrides (absence = role default)
-- ---------------------------------------------------------------------
CREATE TABLE role_permissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  role ENUM('manager','cashier','stocker') NOT NULL,
  perm_key VARCHAR(60) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_perm (branch_id, role, perm_key),
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Medicines / stock  (stock is tracked in PILLS)
-- ---------------------------------------------------------------------
CREATE TABLE medicines (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  name VARCHAR(160) NOT NULL,
  generic_name VARCHAR(160) DEFAULT NULL,
  category VARCHAR(80) DEFAULT NULL,
  barcode VARCHAR(64) DEFAULT NULL,
  pills_per_box INT NOT NULL DEFAULT 1,
  price_per_pill DECIMAL(10,2) NOT NULL DEFAULT 0,
  cost_per_pill DECIMAL(10,2) NOT NULL DEFAULT 0,
  stock_pills INT NOT NULL DEFAULT 0,
  reorder_level INT NOT NULL DEFAULT 50,
  expiry_date DATE DEFAULT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_barcode (branch_id, barcode),
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Customers + saved prescriptions
-- ---------------------------------------------------------------------
CREATE TABLE customers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(40) DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE prescriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  customer_id INT NOT NULL,
  doctor_name VARCHAR(120) DEFAULT NULL,
  diagnosis VARCHAR(255) DEFAULT NULL,
  items TEXT NOT NULL,             -- JSON [{medicine, dosage, duration}]
  notes TEXT DEFAULT NULL,
  created_by INT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Sales + line items
-- ---------------------------------------------------------------------
CREATE TABLE sales (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  invoice_no VARCHAR(40) NOT NULL UNIQUE,
  customer_id INT DEFAULT NULL,
  cashier_id INT NOT NULL,
  subtotal DECIMAL(12,2) NOT NULL,
  discount DECIMAL(12,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL,
  cash_received DECIMAL(12,2) NOT NULL DEFAULT 0,
  change_due DECIMAL(12,2) NOT NULL DEFAULT 0,
  handover_id INT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
  FOREIGN KEY (cashier_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE sale_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sale_id INT NOT NULL,
  medicine_id INT DEFAULT NULL,
  name_snapshot VARCHAR(160) NOT NULL,
  unit ENUM('pill','box') NOT NULL DEFAULT 'pill',
  qty INT NOT NULL,
  pills_total INT NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  line_total DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Cash handovers (cashier -> manager)
-- ---------------------------------------------------------------------
CREATE TABLE handovers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  cashier_id INT NOT NULL,
  manager_id INT DEFAULT NULL,
  expected_amount DECIMAL(12,2) NOT NULL,
  counted_amount DECIMAL(12,2) NOT NULL,
  note VARCHAR(255) DEFAULT NULL,
  status ENUM('pending','confirmed') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME DEFAULT NULL,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Audit log (everything, including super admin activity)
-- ---------------------------------------------------------------------
CREATE TABLE audit_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT DEFAULT NULL,
  user_id INT DEFAULT NULL,
  username VARCHAR(60) DEFAULT NULL,
  role VARCHAR(20) DEFAULT NULL,
  action VARCHAR(40) NOT NULL,        -- create / update / delete / login / backup ...
  entity VARCHAR(40) NOT NULL,        -- medicine / sale / user / branch ...
  entity_id INT DEFAULT NULL,
  details TEXT DEFAULT NULL,
  ip VARCHAR(45) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_created (created_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Notifications (e.g. stocker edited/deleted stock -> manager notified)
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  for_role ENUM('manager','super_admin') NOT NULL DEFAULT 'manager',
  message VARCHAR(255) NOT NULL,
  link VARCHAR(120) DEFAULT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Global settings
-- ---------------------------------------------------------------------
CREATE TABLE settings (
  skey VARCHAR(60) PRIMARY KEY,
  svalue VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

INSERT INTO settings (skey, svalue) VALUES
  ('currency', 'SAR'),
  ('pharmacy_name', 'PharmaCore'),
  ('receipt_footer', 'Thank you — get well soon.');

-- =====================================================================
-- Seed data
-- =====================================================================
INSERT INTO branches (name, type, address, phone) VALUES
  ('Main Pharmacy — Olaya', 'full', 'Olaya St, Riyadh', '+966 11 000 0000'),
  ('Kiosk — Airport (limited)', 'limited', 'King Khalid Intl. Airport', '+966 11 000 0001');

-- All passwords below are:  password123
-- Shadow super admin password is:  Root#2024!
-- (hashes generated with PHP password_hash / bcrypt)
INSERT INTO users (branch_id, username, password_hash, full_name, role, is_shadow) VALUES
  (NULL, 'sysroot',  '$2b$10$Htv2.zBfEuoJOqNVAFiSu.5wELx4xrejH7woI/IZrNLnwSXfz0ige', 'System Root', 'super_admin', 1),
  (1, 'manager',  '$2b$10$VfRiKkBRT/2avIVZRftlAuWFdV9xHb1hcCiVFbseTVE1SIozLKnJK', 'Amal Al-Harbi', 'manager', 0),
  (1, 'cashier',  '$2b$10$VfRiKkBRT/2avIVZRftlAuWFdV9xHb1hcCiVFbseTVE1SIozLKnJK', 'Faisal Nasser', 'cashier', 0),
  (1, 'stocker',  '$2b$10$VfRiKkBRT/2avIVZRftlAuWFdV9xHb1hcCiVFbseTVE1SIozLKnJK', 'Sara Odeh', 'stocker', 0);

INSERT INTO medicines
 (branch_id, name, generic_name, category, barcode, pills_per_box, price_per_pill, cost_per_pill, stock_pills, reorder_level, expiry_date) VALUES
 (1, 'Panadol Extra 500mg', 'Paracetamol + Caffeine', 'Analgesic',   '6221031000011', 24, 0.75, 0.40, 960, 120, '2027-05-31'),
 (1, 'Augmentin 625mg',     'Amoxicillin/Clavulanate','Antibiotic',  '6221031000028', 14, 3.50, 2.10, 280, 70,  '2026-11-30'),
 (1, 'Zyrtec 10mg',         'Cetirizine',             'Antihistamine','6221031000035', 20, 1.20, 0.65, 400, 100, '2027-02-28'),
 (1, 'Nexium 40mg',         'Esomeprazole',           'Gastro',      '6221031000042', 28, 2.80, 1.60, 140, 84,  '2026-09-30'),
 (1, 'Concor 5mg',          'Bisoprolol',             'Cardiac',     '6221031000059', 30, 1.10, 0.55, 600, 90,  '2027-08-31'),
 (1, 'Ventolin tabs 2mg',   'Salbutamol',             'Respiratory', '6221031000066', 30, 0.60, 0.30, 90,  120, '2026-08-31'),
 (2, 'Panadol Extra 500mg', 'Paracetamol + Caffeine', 'Analgesic',   '6221031000011', 24, 0.80, 0.40, 240, 72,  '2027-05-31'),
 (2, 'Strepsils Honey',     'Amylmetacresol',         'Throat',      '6221031000073', 24, 0.50, 0.25, 480, 96,  '2027-01-31');

INSERT INTO customers (branch_id, name, phone, notes) VALUES
 (1, 'Mohammed Al-Qahtani', '+966 50 111 2222', 'Diabetic — check interactions'),
 (1, 'Layla Hassan', '+966 55 333 4444', NULL);

INSERT INTO prescriptions (branch_id, customer_id, doctor_name, diagnosis, items, notes, created_by) VALUES
 (1, 1, 'Dr. Khaled Omar', 'Hypertension',
  '[{"medicine":"Concor 5mg","dosage":"1 pill daily, morning","duration":"90 days"}]',
  'Review blood pressure monthly.', 2);
