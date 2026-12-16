USE moja_strona_lab8;

CREATE TABLE IF NOT EXISTS admin_accounts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    login VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    reset_token_hash CHAR(64) NULL,
    reset_expires_at DATETIME NULL,
    session_version INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_login (login),
    UNIQUE KEY uq_admin_email (email),
    UNIQUE KEY uq_admin_reset_token (reset_token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'cms_auth'@'localhost' IDENTIFIED BY 'ZmienToHasloAuth123!';
GRANT SELECT, UPDATE ON moja_strona_lab8.admin_accounts TO 'cms_auth'@'localhost';

GRANT SELECT ON moja_strona_lab8.page_list TO 'cms_reader'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON moja_strona_lab8.page_list TO 'cms_admin'@'localhost';

FLUSH PRIVILEGES;