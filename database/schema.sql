-- NexaBank Online Banking System — educational simulation only.
-- MySQL 8+ / MariaDB 10.4+. Importing resets all NexaBank tables and demo data.
CREATE DATABASE IF NOT EXISTS online_banking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE online_banking;
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS contact_messages;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS transaction_events;
DROP TABLE IF EXISTS ledger_entries;
DROP TABLE IF EXISTS transactions;
DROP TABLE IF EXISTS beneficiaries;
DROP TABLE IF EXISTS accounts;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS settings;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL,
    password VARCHAR(255) NOT NULL,
    transaction_pin VARCHAR(255) NULL,
    role ENUM('admin', 'customer') NOT NULL DEFAULT 'customer',
    address TEXT NULL,
    city VARCHAR(100) NULL,
    state VARCHAR(100) NULL,
    pincode VARCHAR(10) NULL,
    avatar VARCHAR(255) NULL,
    status ENUM('pending', 'active', 'suspended') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    account_number VARCHAR(12) NOT NULL UNIQUE,
    account_type ENUM('savings', 'current') NOT NULL DEFAULT 'savings',
    currency CHAR(3) NOT NULL DEFAULT 'INR',
    balance DECIMAL(15,2) UNSIGNED NOT NULL DEFAULT 0.00,
    held_balance DECIMAL(15,2) UNSIGNED NOT NULL DEFAULT 0.00,
    ifsc VARCHAR(11) NOT NULL DEFAULT 'NEXA0000001',
    status ENUM('active', 'suspended', 'closed') NOT NULL DEFAULT 'active',
    opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_accounts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_account_balance_nonnegative CHECK (balance >= 0),
    CONSTRAINT chk_account_hold_valid CHECK (held_balance >= 0 AND held_balance <= balance),
    INDEX idx_accounts_user (user_id, status),
    INDEX idx_accounts_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE beneficiaries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    recipient_account_id INT UNSIGNED NOT NULL,
    nickname VARCHAR(80) NOT NULL,
    bank_name VARCHAR(100) NOT NULL DEFAULT 'NexaBank Demo',
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_beneficiary_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_beneficiary_account FOREIGN KEY (recipient_account_id) REFERENCES accounts(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT uq_beneficiary_recipient UNIQUE (user_id, recipient_account_id),
    INDEX idx_beneficiaries_user (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(30) NOT NULL UNIQUE,
    client_reference VARCHAR(64) NULL UNIQUE,
    transaction_type ENUM('deposit', 'withdrawal', 'transfer') NOT NULL,
    sender_account_id INT UNSIGNED NULL,
    recipient_account_id INT UNSIGNED NULL,
    amount DECIMAL(15,2) UNSIGNED NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'INR',
    description VARCHAR(255) NOT NULL,
    review_note VARCHAR(255) NULL,
    status ENUM('pending', 'scheduled', 'completed', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
    scheduled_for DATETIME NULL,
    created_by INT UNSIGNED NULL,
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_transaction_sender FOREIGN KEY (sender_account_id) REFERENCES accounts(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_transaction_recipient FOREIGN KEY (recipient_account_id) REFERENCES accounts(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_transaction_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_transaction_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_transaction_amount CHECK (amount > 0),
    CONSTRAINT chk_transfer_accounts CHECK (
        transaction_type <> 'transfer' OR (sender_account_id IS NOT NULL AND recipient_account_id IS NOT NULL AND sender_account_id <> recipient_account_id)
    ),
    CONSTRAINT chk_deposit_accounts CHECK (
        transaction_type <> 'deposit' OR (sender_account_id IS NULL AND recipient_account_id IS NOT NULL)
    ),
    CONSTRAINT chk_withdrawal_accounts CHECK (
        transaction_type <> 'withdrawal' OR (sender_account_id IS NOT NULL AND recipient_account_id IS NULL)
    ),
    INDEX idx_transactions_sender_date (sender_account_id, created_at, status),
    INDEX idx_transactions_recipient_date (recipient_account_id, created_at, status),
    INDEX idx_transactions_status_schedule (status, scheduled_for),
    INDEX idx_transactions_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ledger_entries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_id BIGINT UNSIGNED NOT NULL,
    account_id INT UNSIGNED NOT NULL,
    entry_type ENUM('debit', 'credit') NOT NULL,
    amount DECIMAL(15,2) UNSIGNED NOT NULL,
    balance_after DECIMAL(15,2) UNSIGNED NOT NULL,
    available_after DECIMAL(15,2) UNSIGNED NOT NULL,
    description VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ledger_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_ledger_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_ledger_amount CHECK (amount > 0),
    INDEX idx_ledger_account_date (account_id, created_at),
    INDEX idx_ledger_transaction (transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE transaction_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(40) NOT NULL,
    note VARCHAR(255) NULL,
    changed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_event_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_event_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX idx_event_transaction (transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    type VARCHAR(30) NOT NULL DEFAULT 'info',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
    INDEX idx_notifications_user (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NULL,
    subject VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('new', 'read', 'resolved') NOT NULL DEFAULT 'new',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_messages_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    description VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX idx_logs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (setting_key, setting_value) VALUES
('site_name', 'NexaBank'),
('institution_name', 'NexaBank Demo Financial Services'),
('support_email', 'support@nexabank.local'),
('support_phone', '+91 90000 11111'),
('address', 'Hyderabad, Telangana, India'),
('announcement', 'Educational simulation only. No real money or external banking network is used.'),
('currency', 'INR'),
('per_transaction_limit', '50000.00'),
('daily_limit', '100000.00'),
('review_threshold', '10000.00'),
('schedule_horizon_days', '90');

-- Demo login passwords: Admin@123 and Customer@123. Demo transaction PIN: 2468.
INSERT INTO users (id, name, email, phone, password, transaction_pin, role, address, city, state, pincode, status) VALUES
(1, 'NexaBank Administrator', 'admin@nexabank.local', '9000011111', '$2y$12$C6QDicn/QqLEbm6uHPgf3.0Ku3F0GhjtWHB6l78L9vt.ebtnsYcqy', NULL, 'admin', 'NexaBank Admin Office', 'Hyderabad', 'Telangana', '500001', 'active'),
(2, 'Aarav Sharma', 'customer@example.com', '9000022222', '$2y$12$rpm3R5SDjVNb.z8UxxeTj.MSps/ybUzbTRvs/DD39Cfqw0zijd1Fa', '$2y$12$qfPjUux16wpA82JrHQigfOmAMD9auSsavE/hU17lFxmmu.Nwns..i', 'customer', '18, Lake View Road', 'Hyderabad', 'Telangana', '500034', 'active'),
(3, 'Diya Patel', 'second@example.com', '9000033333', '$2y$12$rpm3R5SDjVNb.z8UxxeTj.MSps/ybUzbTRvs/DD39Cfqw0zijd1Fa', '$2y$12$qfPjUux16wpA82JrHQigfOmAMD9auSsavE/hU17lFxmmu.Nwns..i', 'customer', '27, Green Park', 'Ahmedabad', 'Gujarat', '380015', 'active'),
(4, 'Kabir Reddy', 'third@example.com', '9000044444', '$2y$12$rpm3R5SDjVNb.z8UxxeTj.MSps/ybUzbTRvs/DD39Cfqw0zijd1Fa', '$2y$12$qfPjUux16wpA82JrHQigfOmAMD9auSsavE/hU17lFxmmu.Nwns..i', 'customer', '42, Hill Colony', 'Tirupati', 'Andhra Pradesh', '517501', 'active'),
(5, 'Pending Customer', 'pending@example.com', '9000055555', '$2y$12$rpm3R5SDjVNb.z8UxxeTj.MSps/ybUzbTRvs/DD39Cfqw0zijd1Fa', '$2y$12$qfPjUux16wpA82JrHQigfOmAMD9auSsavE/hU17lFxmmu.Nwns..i', 'customer', '5, Demo Street', 'Tirupati', 'Andhra Pradesh', '517501', 'pending');

-- Balances below are after the completed demo ledger entries. Holds belong to IDs 10 and 11.
INSERT INTO accounts (id, user_id, account_number, account_type, balance, held_balance, status, opened_at) VALUES
(1, 2, '100000000001', 'savings', 92500.00, 12000.00, 'active', '2026-01-15 10:00:00'),
(2, 2, '100000000002', 'current', 18000.00, 1500.00, 'active', '2026-02-01 10:00:00'),
(3, 3, '100000000003', 'savings', 56200.00, 0.00, 'active', '2026-01-20 10:00:00'),
(4, 4, '100000000004', 'savings', 28800.00, 0.00, 'active', '2026-03-01 10:00:00');

INSERT INTO beneficiaries (user_id, recipient_account_id, nickname) VALUES
(2, 3, 'Diya · Savings'),
(2, 4, 'Kabir · Savings'),
(3, 1, 'Aarav · Savings');

INSERT INTO transactions (id, reference, transaction_type, sender_account_id, recipient_account_id, amount, description, status, scheduled_for, created_by, reviewed_by, reviewed_at, created_at) VALUES
(1, 'NBDEMO1001', 'deposit', NULL, 1, 100000.00, 'Opening demo balance', 'completed', NULL, 2, 1, '2026-11-01 09:00:00', '2026-11-01 09:00:00'),
(2, 'NBDEMO1002', 'deposit', NULL, 3, 50000.00, 'Opening demo balance', 'completed', NULL, 3, 1, '2026-11-01 09:05:00', '2026-11-01 09:05:00'),
(3, 'NBDEMO1003', 'deposit', NULL, 2, 15000.00, 'Opening demo balance', 'completed', NULL, 2, 1, '2026-11-01 09:10:00', '2026-11-01 09:10:00'),
(4, 'NBDEMO1004', 'deposit', NULL, 4, 30000.00, 'Opening demo balance', 'completed', NULL, 4, 1, '2026-11-01 09:15:00', '2026-11-01 09:15:00'),
(5, 'NBDEMO1005', 'transfer', 1, 3, 5000.00, 'Demo shared expenses', 'completed', NULL, 2, 1, '2026-11-05 11:00:00', '2026-11-05 11:00:00'),
(6, 'NBDEMO1006', 'withdrawal', 1, NULL, 2000.00, 'Simulated cash withdrawal', 'completed', NULL, 2, 1, '2026-11-08 15:00:00', '2026-11-08 15:00:00'),
(7, 'NBDEMO1007', 'transfer', 1, 2, 3000.00, 'Move to current account', 'completed', NULL, 2, 1, '2026-11-10 10:00:00', '2026-11-10 10:00:00'),
(8, 'NBDEMO1008', 'deposit', NULL, 1, 2500.00, 'Simulated add-money deposit', 'completed', NULL, 2, 1, '2026-11-12 12:00:00', '2026-11-12 12:00:00'),
(9, 'NBDEMO1009', 'transfer', 4, 3, 1200.00, 'Demo repayment', 'completed', NULL, 4, 1, '2026-11-14 16:00:00', '2026-11-14 16:00:00'),
(10, 'NBDEMO1010', 'transfer', 1, 3, 12000.00, 'High-value demo review', 'pending', NULL, 2, NULL, NULL, NOW()),
(11, 'NBDEMO1011', 'transfer', 2, 4, 1500.00, 'Scheduled demo transfer', 'scheduled', DATE_ADD(NOW(), INTERVAL 2 DAY), 2, NULL, NULL, NOW());

-- Completed transactions have balanced account entries. External demo deposits/withdrawals are labelled as external simulations.
INSERT INTO ledger_entries (transaction_id, account_id, entry_type, amount, balance_after, available_after, description, created_at) VALUES
(1, 1, 'credit', 100000.00, 100000.00, 100000.00, 'External demo opening deposit', '2026-11-01 09:00:00'),
(2, 3, 'credit', 50000.00, 50000.00, 50000.00, 'External demo opening deposit', '2026-11-01 09:05:00'),
(3, 2, 'credit', 15000.00, 15000.00, 15000.00, 'External demo opening deposit', '2026-11-01 09:10:00'),
(4, 4, 'credit', 30000.00, 30000.00, 30000.00, 'External demo opening deposit', '2026-11-01 09:15:00'),
(5, 1, 'debit', 5000.00, 95000.00, 95000.00, 'Transfer to 100000000003', '2026-11-05 11:00:00'),
(5, 3, 'credit', 5000.00, 55000.00, 55000.00, 'Transfer from 100000000001', '2026-11-05 11:00:00'),
(6, 1, 'debit', 2000.00, 93000.00, 93000.00, 'External simulated withdrawal', '2026-11-08 15:00:00'),
(7, 1, 'debit', 3000.00, 90000.00, 90000.00, 'Transfer to 100000000002', '2026-11-10 10:00:00'),
(7, 2, 'credit', 3000.00, 18000.00, 18000.00, 'Transfer from 100000000001', '2026-11-10 10:00:00'),
(8, 1, 'credit', 2500.00, 92500.00, 92500.00, 'External simulated deposit', '2026-11-12 12:00:00'),
(9, 4, 'debit', 1200.00, 28800.00, 28800.00, 'Transfer to 100000000003', '2026-11-14 16:00:00'),
(9, 3, 'credit', 1200.00, 56200.00, 56200.00, 'Transfer from 100000000004', '2026-11-14 16:00:00');

INSERT INTO transaction_events (transaction_id, status, note, changed_by, created_at)
SELECT id, status, 'Seeded demonstration event', COALESCE(reviewed_by, created_by), created_at FROM transactions;

INSERT INTO notifications (user_id, title, message, type) VALUES
(2, 'Welcome to NexaBank Demo', 'Your demo accounts are ready. Use transaction PIN 2468 for simulated transfers and withdrawals.', 'info'),
(2, 'High-value transfer pending', 'NBDEMO1010 is reserved and awaiting administrator review. Your available balance already reflects the hold.', 'warning'),
(3, 'Demo payment received', 'Your completed demo transactions and current balance are available in the statement.', 'success');
