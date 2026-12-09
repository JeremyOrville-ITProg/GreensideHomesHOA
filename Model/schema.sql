-- Portal content is stored in the posts/reactions and fees/payments
-- tables below; optional sample posts and fees are in seed_demo.sql.
CREATE DATABASE IF NOT EXISTS greenside_hoa
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE greenside_hoa;

CREATE TABLE IF NOT EXISTS subdivision_lots (
  svg_id VARCHAR(16) NOT NULL,
  block_no SMALLINT UNSIGNED NOT NULL,
  lot_no SMALLINT UNSIGNED NOT NULL,
  dues_status ENUM('paid', 'pending', 'overdue') NULL,
  PRIMARY KEY (svg_id),
  UNIQUE KEY uq_subdivision_block_lot (block_no, lot_no),
  KEY idx_subdivision_block (block_no)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  phone VARCHAR(32) NULL,
  house_no VARCHAR(100) NULL,
  subdivision_lot_id VARCHAR(16) NULL,
  role ENUM('resident', 'admin') NOT NULL DEFAULT 'resident',
  occupancy_type ENUM('homeowner', 'tenant') NOT NULL DEFAULT 'homeowner',
  ownership_proof VARCHAR(512) NULL,
  ownership_proof_name VARCHAR(255) NULL,
  status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_status_role (status, role),
  KEY idx_users_subdivision_lot (subdivision_lot_id),
  CONSTRAINT fk_users_subdivision_lot
    FOREIGN KEY (subdivision_lot_id) REFERENCES subdivision_lots (svg_id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS registration_codes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lot_id VARCHAR(16) NOT NULL,
  issued_by BIGINT UNSIGNED NOT NULL,
  code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  revoked_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_registration_codes_hash (code_hash),
  KEY idx_registration_codes_lot_created (lot_id, created_at),
  KEY idx_registration_codes_expiry (expires_at, used_at, revoked_at),
  CONSTRAINT fk_registration_codes_lot
    FOREIGN KEY (lot_id) REFERENCES subdivision_lots (svg_id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_registration_codes_issuer
    FOREIGN KEY (issued_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fees (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(150) NOT NULL,
  description TEXT NULL,
  amount DECIMAL(10, 2) NOT NULL,
  due_date DATE NOT NULL,
  type ENUM('monthly', 'special') NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_fees_due_date (due_date),
  KEY idx_fees_type_due_date (type, due_date),
  CONSTRAINT chk_fees_amount_positive CHECK (amount > 0),
  CONSTRAINT fk_fees_created_by
    FOREIGN KEY (created_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  fee_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(10, 2) NOT NULL,
  method ENUM('cash', 'bank', 'e-wallet') NOT NULL,
  reference_no VARCHAR(150) NULL,
  proof_image VARCHAR(512) NULL,
  status ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending',
  remarks TEXT NULL,
  verified_by BIGINT UNSIGNED NULL,
  verified_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  provider VARCHAR(20) NULL,
  provider_ref VARCHAR(150) NULL,
  PRIMARY KEY (id),
  KEY idx_payments_user_created (user_id, created_at),
  KEY idx_payments_fee_status (fee_id, status),
  KEY idx_payments_status_created (status, created_at),
  KEY idx_payments_verified_by (verified_by),
  CONSTRAINT chk_payments_amount_positive CHECK (amount > 0),
  CONSTRAINT fk_payments_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_payments_fee
    FOREIGN KEY (fee_id) REFERENCES fees (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_payments_verified_by
    FOREIGN KEY (verified_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS expenses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  description TEXT NOT NULL,
  amount DECIMAL(10, 2) NOT NULL,
  category VARCHAR(100) NOT NULL,
  expense_date DATE NOT NULL,
  receipt_image VARCHAR(512) NULL,
  receipt_shared_with_residents BOOLEAN NOT NULL DEFAULT FALSE,
  recorded_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_expenses_date (expense_date),
  KEY idx_expenses_category_date (category, expense_date),
  CONSTRAINT chk_expenses_amount_positive CHECK (amount > 0),
  CONSTRAINT fk_expenses_recorded_by
    FOREIGN KEY (recorded_by) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS posts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  body TEXT NOT NULL,
  post_image VARCHAR(512) NULL,
  category ENUM('concern', 'question', 'suggestion') NOT NULL,
  status ENUM('open', 'in_progress', 'resolved') NOT NULL DEFAULT 'open',
  assigned_admin_id BIGINT UNSIGNED NULL,
  due_date DATE NULL,
  is_announcement BOOLEAN NOT NULL DEFAULT FALSE,
  is_pinned BOOLEAN NOT NULL DEFAULT FALSE,
  is_archived BOOLEAN NOT NULL DEFAULT FALSE,
  announcement_due_date DATE NULL,
  announcement_audience ENUM('all', 'homeowners', 'tenants', 'block') NOT NULL DEFAULT 'all',
  announcement_block SMALLINT UNSIGNED NULL,
  announcement_action ENUM('none', 'acknowledge', 'rsvp') NOT NULL DEFAULT 'none',
  linked_fee_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_posts_feed (is_announcement, is_pinned, created_at),
  KEY idx_posts_category_status_created (category, status, created_at),
  KEY idx_posts_user_created (user_id, created_at),
  KEY idx_posts_assigned_status_due (assigned_admin_id, status, due_date),
  KEY idx_posts_announcement_due (is_announcement, announcement_due_date, announcement_action),
  CONSTRAINT fk_posts_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_posts_assigned_admin
    FOREIGN KEY (assigned_admin_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_posts_announcement_fee
    FOREIGN KEY (linked_fee_id) REFERENCES fees (id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE posts
  ADD COLUMN IF NOT EXISTS is_archived BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE posts
  ADD COLUMN IF NOT EXISTS assigned_admin_id BIGINT UNSIGNED NULL;
ALTER TABLE posts
  ADD COLUMN IF NOT EXISTS due_date DATE NULL;
ALTER TABLE posts
  ADD COLUMN IF NOT EXISTS announcement_due_date DATE NULL;
ALTER TABLE posts
  ADD COLUMN IF NOT EXISTS announcement_audience ENUM('all', 'homeowners', 'tenants', 'block')
    NOT NULL DEFAULT 'all';
ALTER TABLE posts
  ADD COLUMN IF NOT EXISTS announcement_block SMALLINT UNSIGNED NULL;
ALTER TABLE posts
  ADD COLUMN IF NOT EXISTS announcement_action ENUM('none', 'acknowledge', 'rsvp')
    NOT NULL DEFAULT 'none';
ALTER TABLE posts
  ADD COLUMN IF NOT EXISTS linked_fee_id BIGINT UNSIGNED NULL;

CREATE TABLE IF NOT EXISTS post_activity (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  activity_type ENUM('status', 'assignment', 'due_date', 'note') NOT NULL,
  old_value VARCHAR(255) NULL,
  new_value VARCHAR(255) NULL,
  message TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_post_activity_post_created (post_id, created_at),
  CONSTRAINT fk_post_activity_post
    FOREIGN KEY (post_id) REFERENCES posts (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_post_activity_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS comments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_comments_post_created (post_id, created_at),
  KEY idx_comments_user_created (user_id, created_at),
  CONSTRAINT fk_comments_post
    FOREIGN KEY (post_id) REFERENCES posts (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_comments_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  type ENUM('upvote', 'downvote') NOT NULL DEFAULT 'upvote',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reactions_post_user (post_id, user_id),
  KEY idx_reactions_user_created (user_id, created_at),
  CONSTRAINT fk_reactions_post
    FOREIGN KEY (post_id) REFERENCES posts (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_reactions_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

ALTER TABLE reactions
  MODIFY COLUMN type ENUM('upvote', 'downvote') NOT NULL DEFAULT 'upvote';

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  type ENUM('announcement', 'reply', 'payment', 'reminder', 'reaction', 'request_update') NOT NULL,
  message VARCHAR(500) NOT NULL,
  link VARCHAR(512) NULL,
  is_read BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notifications_user_read_created (user_id, is_read, created_at),
  CONSTRAINT fk_notifications_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE notifications
  MODIFY COLUMN type ENUM('announcement', 'reply', 'payment', 'reminder', 'reaction', 'request_update') NOT NULL;

CREATE TABLE IF NOT EXISTS announcement_responses (
  post_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  response ENUM('acknowledged', 'attending', 'not_attending') NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id, user_id),
  KEY idx_announcement_responses_user (user_id, post_id),
  CONSTRAINT fk_announcement_responses_post
    FOREIGN KEY (post_id) REFERENCES posts (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_announcement_responses_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS announcement_reminder_deliveries (
  post_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  reminder_type ENUM('three_days', 'deadline') NOT NULL,
  sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id, user_id, reminder_type),
  KEY idx_announcement_reminders_user (user_id, sent_at),
  CONSTRAINT fk_announcement_reminders_post
    FOREIGN KEY (post_id) REFERENCES posts (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_announcement_reminders_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;
