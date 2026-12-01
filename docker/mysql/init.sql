CREATE DATABASE IF NOT EXISTS `covoiturage` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `covoiturage_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `covoiturage`.* TO 'covoit'@'%';
GRANT ALL PRIVILEGES ON `covoiturage_test`.* TO 'covoit'@'%';
FLUSH PRIVILEGES;
