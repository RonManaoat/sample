<?php
/**
 * Temporary script to set up the civiclens database for testing.
 */
try {
    // Connect without specifying a database to create it
    $pdo = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    
    // Create database if not exists
    $pdo->exec('CREATE DATABASE IF NOT EXISTS civiclens');
    echo "Database created/exists\n";
    
    // Switch to the database
    $pdo->exec('USE civiclens');
    
    // Create tables directly
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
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
    )");
    echo "users table OK\n";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS bookmarks (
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
    )");
    echo "bookmarks table OK\n";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS shared_cards (
        id            CHAR(36) PRIMARY KEY,
        user_id       INT UNSIGNED NOT NULL,
        agency        VARCHAR(255) NOT NULL,
        program       VARCHAR(255),
        fiscal_year   VARCHAR(10),
        amount        DECIMAL(20, 2),
        expenditure_class VARCHAR(50),
        view_count    INT UNSIGNED NOT NULL DEFAULT 0,
        created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");
    echo "shared_cards table OK\n";
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS data_sources (
        id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        label         VARCHAR(255) NOT NULL,
        slug          VARCHAR(255) NOT NULL UNIQUE,
        is_active     TINYINT(1) NOT NULL DEFAULT 1,
        last_fetched  TIMESTAMP NULL,
        last_status   ENUM('ok', 'failed', 'never') NOT NULL DEFAULT 'never'
    )");
    echo "data_sources table OK\n";
    
    echo "All tables created successfully\n";
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
