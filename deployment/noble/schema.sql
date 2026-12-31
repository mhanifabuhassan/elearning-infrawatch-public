-- First installation only. DBA provisions both localhost users through the approved vault.
-- Require fresh accounts without global privileges or inherited roles.
CREATE DATABASE infrawatch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT SELECT, INSERT, UPDATE, DELETE ON infrawatch.* TO 'example_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
    ON infrawatch.* TO 'example_migrate'@'localhost';
