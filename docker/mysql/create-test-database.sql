-- Runs once, when the MySQL volume is first created.
-- Creates the database used by `php artisan test` (see phpunit.xml).
CREATE DATABASE IF NOT EXISTS `visilumo_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `visilumo_test`.* TO 'visilumo'@'%';
FLUSH PRIVILEGES;
