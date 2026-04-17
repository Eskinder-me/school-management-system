-- Add gender column to teachers table
ALTER TABLE teachers 
ADD COLUMN gender ENUM('male', 'female') DEFAULT NULL AFTER qualification;

