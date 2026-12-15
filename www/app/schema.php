<?php
/**
 * 데이터베이스 테이블 정의 (install.php 에서 실행)
 * MySQL 5.6+ / MariaDB 10.x 호환
 */
defined('APP_ROOT') || exit;

$opts = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        username VARCHAR(50) NOT NULL,
        display_name VARCHAR(50) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        is_admin TINYINT(1) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        session_version INT UNSIGNED NOT NULL DEFAULT 1,
        last_login_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_users_username (username)
    ) {$opts}",

    "CREATE TABLE IF NOT EXISTS categories (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        name VARCHAR(30) NOT NULL,
        icon VARCHAR(32) NOT NULL DEFAULT '',
        color CHAR(7) NOT NULL DEFAULT '#64748B',
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_categories_sort (sort_order)
    ) {$opts}",

    "CREATE TABLE IF NOT EXISTS expenses (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        spent_on DATE NOT NULL,
        amount BIGINT UNSIGNED NOT NULL,
        category_id INT UNSIGNED NULL,
        merchant VARCHAR(100) NOT NULL DEFAULT '',
        payment_method VARCHAR(20) NOT NULL DEFAULT 'card',
        memo VARCHAR(500) NOT NULL DEFAULT '',
        receipt_file_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NULL,
        receipt_mime VARCHAR(100) NULL,
        receipt_name VARCHAR(255) NULL,
        created_by INT UNSIGNED NULL,
        updated_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_expenses_spent_on (spent_on),
        KEY idx_expenses_category (category_id, spent_on),
        CONSTRAINT fk_expenses_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL,
        CONSTRAINT fk_expenses_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
        CONSTRAINT fk_expenses_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
    ) {$opts}",

    "CREATE TABLE IF NOT EXISTS settings (
        name VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        value TEXT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (name)
    ) {$opts}",

    "CREATE TABLE IF NOT EXISTS sessions (
        id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        data MEDIUMBLOB NOT NULL,
        last_activity INT UNSIGNED NOT NULL,
        PRIMARY KEY (id),
        KEY idx_sessions_last_activity (last_activity)
    ) {$opts}",

    "CREATE TABLE IF NOT EXISTS remember_tokens (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id INT UNSIGNED NOT NULL,
        selector CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        validator_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        user_agent VARCHAR(255) NOT NULL DEFAULT '',
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_remember_selector (selector),
        KEY idx_remember_user (user_id),
        CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
    ) {$opts}",

    "CREATE TABLE IF NOT EXISTS login_attempts (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        ip VARCHAR(45) NOT NULL,
        username VARCHAR(50) NOT NULL,
        attempted_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY idx_attempts_ip (ip, attempted_at),
        KEY idx_attempts_username (username, attempted_at)
    ) {$opts}",
];
