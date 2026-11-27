-- ============================================================
-- TimbangLumina: Weighbridge Tickets
-- Activity 3: database.sql
-- Developer: Khasmer Jhalil Simbano (BSIT-3B)
-- Can be imported more than once (tables are dropped first).
-- ============================================================

CREATE DATABASE IF NOT EXISTS khasmer_timbanglumina
  CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE khasmer_timbanglumina;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS weigh_tickets;
DROP TABLE IF EXISTS fee_brackets;
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS trucks;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- users: for login (Operator, Supervisor)
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('operator','supervisor') NOT NULL DEFAULT 'operator',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- trucks
-- ------------------------------------------------------------
CREATE TABLE trucks (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  plate_number VARCHAR(20)  NOT NULL UNIQUE,
  owner_name   VARCHAR(100) NOT NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- customers
-- ------------------------------------------------------------
CREATE TABLE customers (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(100) NOT NULL,
  contact_number VARCHAR(20),
  address        VARCHAR(255),
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- fee_brackets: fee per ticket depends on net weight (kg)
-- ------------------------------------------------------------
CREATE TABLE fee_brackets (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  min_net_kg DECIMAL(10,2) NOT NULL,
  max_net_kg DECIMAL(10,2) NOT NULL,
  fee        DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- weigh_tickets
-- status: draft (editable) -> printed (locked) -> voided
-- ------------------------------------------------------------
CREATE TABLE weigh_tickets (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  truck_id     INT NOT NULL,
  customer_id  INT NOT NULL,
  operator_id  INT NOT NULL,
  gross_weight DECIMAL(10,2) NOT NULL,
  tare_weight  DECIMAL(10,2) NOT NULL,
  net_weight   DECIMAL(10,2) NOT NULL,
  fee          DECIMAL(10,2) NOT NULL,
  status       ENUM('draft','printed','voided') NOT NULL DEFAULT 'draft',
  printed_at   DATETIME NULL,
  void_reason  VARCHAR(255) NULL,
  voided_by    INT NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (truck_id)    REFERENCES trucks(id)    ON DELETE RESTRICT,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
  FOREIGN KEY (operator_id) REFERENCES users(id)     ON DELETE RESTRICT,
  FOREIGN KEY (voided_by)   REFERENCES users(id)     ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- SAMPLE DATA (sample data only: the live site is public)
-- Demo password for every user is: password
-- (hash below is bcrypt of "password"; change it before real use)
-- ============================================================

INSERT INTO users (id, name, username, password_hash, role) VALUES
(1, 'Olivia Operator',   'operator1',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'operator'),
(2, 'Oscar Operator',    'operator2',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'operator'),
(3, 'Sofia Supervisor',  'supervisor1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'supervisor');

INSERT INTO trucks (id, plate_number, owner_name) VALUES
(1, 'ABC 1234', 'Reyes Hauling'),
(2, 'XYZ 5678', 'Lim Transport'),
(3, 'GHT 9012', 'Santos Logistics');

INSERT INTO customers (id, name, contact_number, address) VALUES
(1, 'Mindanao Cement Corp.', '09171234567', 'Cagayan de Oro City'),
(2, 'Golden Rice Traders',   '09281234567', 'Opol, Misamis Oriental'),
(3, 'Port Area Supplies',    '09391234567', 'Tagoloan, Misamis Oriental');

-- Fee brackets (by net weight in kg)
INSERT INTO fee_brackets (id, min_net_kg, max_net_kg, fee) VALUES
(1,     0.00,  5000.00, 100.00),
(2,  5000.01, 10000.00, 200.00),
(3, 10000.01, 20000.00, 350.00),
(4, 20000.01, 99999999.00, 500.00);

-- ------------------------------------------------------------
-- TEST TICKETS (net = gross - tare, fee from bracket)
-- ------------------------------------------------------------

-- PASS 1: valid draft ticket. Operator may still edit it.
INSERT INTO weigh_tickets
 (id, truck_id, customer_id, operator_id, gross_weight, tare_weight, net_weight, fee, status)
VALUES
 (1, 1, 1, 1, 18500.00, 7200.00, 11300.00, 350.00, 'draft');

-- PASS 2: valid PRINTED ticket. Locked: operator must NOT be able to edit it.
INSERT INTO weigh_tickets
 (id, truck_id, customer_id, operator_id, gross_weight, tare_weight, net_weight, fee, status, printed_at)
VALUES
 (2, 2, 2, 1, 12000.00, 6000.00, 6000.00, 200.00, 'printed', NOW());

-- PASS 3: valid VOIDED ticket. Voided by a supervisor, with a reason, record kept.
INSERT INTO weigh_tickets
 (id, truck_id, customer_id, operator_id, gross_weight, tare_weight, net_weight, fee, status, printed_at, void_reason, voided_by)
VALUES
 (3, 3, 3, 2, 9000.00, 6500.00, 2500.00, 100.00, 'voided', NOW(), 'Wrong truck selected', 3);

-- PASS 4: second operator ticket, to test the daily total per operator.
INSERT INTO weigh_tickets
 (id, truck_id, customer_id, operator_id, gross_weight, tare_weight, net_weight, fee, status, printed_at)
VALUES
 (4, 1, 2, 2, 25000.00, 5000.00, 20000.00, 350.00, 'printed', NOW());

-- FAIL 1: tare is heavier than gross, so net would be negative.
-- The PHP API must REJECT this when creating or updating a ticket.
INSERT INTO weigh_tickets
 (id, truck_id, customer_id, operator_id, gross_weight, tare_weight, net_weight, fee, status)
VALUES
 (5, 2, 1, 1, 5000.00, 6000.00, -1000.00, 0.00, 'draft');

-- FAIL 2: voided by an OPERATOR with NO reason.
-- Only a supervisor may void, and a reason is required. The API must REJECT this.
INSERT INTO weigh_tickets
 (id, truck_id, customer_id, operator_id, gross_weight, tare_weight, net_weight, fee, status, printed_at, void_reason, voided_by)
VALUES
 (6, 3, 3, 1, 14000.00, 6000.00, 8000.00, 200.00, 'voided', NOW(), NULL, 1);

-- ------------------------------------------------------------
-- Quick checks you can run in phpMyAdmin after import:
--   SELECT * FROM weigh_tickets;
--   SELECT operator_id, DATE(created_at) AS day, SUM(fee) AS daily_total
--     FROM weigh_tickets WHERE status <> 'voided' GROUP BY operator_id, DATE(created_at);
-- ------------------------------------------------------------