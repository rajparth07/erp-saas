-- Separate database for the automated test suite (MySQL, not SQLite, so constraints behave like production).
CREATE DATABASE IF NOT EXISTS erp_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
GRANT ALL PRIVILEGES ON erp_testing.* TO 'erp'@'%';
FLUSH PRIVILEGES;
