-- =====================================================
-- FIX ADMIN PASSWORD
-- Run this SQL in phpMyAdmin to set admin password to "admin123"
-- =====================================================

USE school_sms_db;

-- Update admin password (password: admin123)
-- This hash is generated with: password_hash('admin123', PASSWORD_DEFAULT)
UPDATE users 
SET password = '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy' 
WHERE username = 'admin';

-- Verify the update
SELECT id, username, email, role, status FROM users WHERE username = 'admin';

