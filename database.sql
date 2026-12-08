-- PettyLumina database schema and sample data.
-- The server imports this file into YOUR database whenever it changes.
-- Do NOT add CREATE DATABASE or USE lines; the server picks the database for you.

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS vouchers;
DROP TABLE IF EXISTS replenishments;
DROP TABLE IF EXISTS expense_categories;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  username VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('custodian', 'approver') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE expense_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  description VARCHAR(500) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE vouchers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  purpose VARCHAR(500) NOT NULL,
  receipt VARCHAR(255) NULL,
  status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NOT NULL,
  approved_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_voucher_category FOREIGN KEY (category_id) REFERENCES expense_categories(id),
  CONSTRAINT fk_voucher_creator FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_voucher_approver FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE replenishments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  amount DECIMAL(12,2) NOT NULL,
  date DATE NOT NULL,
  remarks VARCHAR(500) NULL,
  created_by INT UNSIGNED NOT NULL,
  CONSTRAINT fk_replenishment_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO users (name, username, password_hash, role) VALUES
  ('Petty Cash Custodian', 'custodian', '$2y$10$pK79BAmK07.TD2/HGsEgV.uC8hz6dpx/1tQIVW8XxYLbfJjnb1lUC', 'custodian'),
  ('Voucher Approver', 'approver', '$2y$10$n7u5ZpO4kVt.WwgE7YmI/./i4kYbks6NsfrNowQQkrDK1tTn17RWi', 'approver')
ON DUPLICATE KEY UPDATE
  name = VALUES(name),
  password_hash = VALUES(password_hash),
  role = VALUES(role);

INSERT INTO expense_categories (name, description) VALUES
  ('Office Supplies', 'Items used for office operations'),
  ('Transportation', 'Local travel and delivery expenses'),
  ('Utilities', 'Small utility and communication expenses');

INSERT INTO replenishments (amount, date, remarks, created_by) VALUES
  (10000.00, '2026-12-04', 'Initial petty cash fund', 1);

INSERT INTO vouchers (category_id, amount, purpose, receipt, status, created_by, approved_by) VALUES
  (1, 350.00, 'Purchase of printer paper and folders', NULL, 'approved', 1, 2),
  (2, 125.50, 'Taxi fare for document delivery', NULL, 'pending', 1, NULL);
