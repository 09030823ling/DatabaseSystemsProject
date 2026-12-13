<?php

function ensure_auth_schema(mysqli $conn): void {
    $column = $conn->query("SHOW COLUMNS FROM member LIKE 'email_verified_at'");
    if (!$column) {
        throw new RuntimeException('Unable to inspect member email verification column.');
    }
    if ($column->num_rows === 0 && !$conn->query("ALTER TABLE member ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL")) {
        throw new RuntimeException('Unable to add member email verification column.');
    }

    $verificationSql = "
        CREATE TABLE IF NOT EXISTS email_verification_tokens (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id VARCHAR(30) NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_email_verification_token_hash (token_hash),
            KEY idx_email_verification_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ";
    $resetSql = "
        CREATE TABLE IF NOT EXISTS password_reset_tokens (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id VARCHAR(30) NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_password_reset_token_hash (token_hash),
            KEY idx_password_reset_user (user_id),
            KEY idx_password_reset_expiry (expires_at, used_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ";

    if (!$conn->query($verificationSql) || !$conn->query($resetSql)) {
        throw new RuntimeException('Unable to create account token tables.');
    }

    foreach (['email_verification_tokens', 'password_reset_tokens'] as $table) {
        $columns = $conn->query("SHOW FULL COLUMNS FROM `$table` LIKE 'user_id'");
        if (!$columns) {
            throw new RuntimeException('Unable to inspect token table user identifier collation.');
        }
        $userIdColumn = $columns->fetch_assoc();
        if ($userIdColumn['Collation'] !== 'utf8mb4_general_ci'
            && !$conn->query("ALTER TABLE `$table` MODIFY user_id VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL")) {
            throw new RuntimeException('Unable to align token table user identifier collation.');
        }
    }
}
