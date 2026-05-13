-- CivicLens Database Schema
-- Run this file to initialize the database tables.

CREATE DATABASE IF NOT EXISTS civiclens CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE civiclens;

-- Users table
CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_id     VARCHAR(255) NOT NULL UNIQUE,
  name          VARCHAR(255) NOT NULL,
  email         VARCHAR(255) NOT NULL UNIQUE,
  avatar        VARCHAR(512),
  role          ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  notify_bookmarks  TINYINT(1) NOT NULL DEFAULT 1,
  notify_new_data   TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Bookmarks table
CREATE TABLE IF NOT EXISTS bookmarks (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  agency        VARCHAR(255) NOT NULL,
  program       VARCHAR(255),
  fiscal_year   VARCHAR(10),
  amount        DECIMAL(20, 2),
  expenditure_class VARCHAR(50),
  annotation    TEXT,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_user_created (user_id, created_at)
);

-- Shared cards table
CREATE TABLE IF NOT EXISTS shared_cards (
  id            CHAR(36) PRIMARY KEY,          -- UUID v4
  user_id       INT UNSIGNED NOT NULL,
  agency        VARCHAR(255) NOT NULL,
  program       VARCHAR(255),
  fiscal_year   VARCHAR(10),
  amount        DECIMAL(20, 2),
  expenditure_class VARCHAR(50),
  view_count    INT UNSIGNED NOT NULL DEFAULT 0,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Data sources table
CREATE TABLE IF NOT EXISTS data_sources (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label         VARCHAR(255) NOT NULL,
  slug          VARCHAR(255) NOT NULL UNIQUE,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  last_fetched  TIMESTAMP NULL,
  last_status   ENUM('ok', 'failed', 'never') NOT NULL DEFAULT 'never'
);

-- Seed data_sources with priority CKAN slugs
INSERT INTO data_sources (label, slug) VALUES
  ('National Expenditure Program', 'national-expenditure-program'),
  ('General Appropriations Act',   'general-appropriations-act'),
  ('Budget Execution Documents',   'budget-execution-documents'),
  ('SAOB',                         'saob'),
  ('Allotment Release Orders',     'allotment-release-orders')
ON DUPLICATE KEY UPDATE label = VALUES(label);
