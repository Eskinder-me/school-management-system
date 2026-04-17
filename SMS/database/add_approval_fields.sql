-- =====================================================
-- ADD APPROVAL FIELDS FOR ATTENDANCE AND RESULTS
-- Run this after importing the main database
-- =====================================================

USE school_sms_db;

-- Add approval_status to attendance table
ALTER TABLE attendance 
ADD COLUMN approval_status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending' AFTER status,
ADD COLUMN approved_by INT DEFAULT NULL AFTER approval_status,
ADD COLUMN approved_at TIMESTAMP NULL DEFAULT NULL AFTER approved_by;

-- Add foreign key for approved_by
ALTER TABLE attendance 
ADD FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL;

-- Update existing attendance to 'approved' (for backward compatibility)
UPDATE attendance SET approval_status = 'approved' WHERE approval_status = 'pending' AND date < CURDATE();

-- Results table already has status field with 'pending', 'approved', 'published'
-- Just ensure it's working correctly
-- No changes needed for results table
ALTER TABLE results 
ADD COLUMN approved_date DATETIME DEFAULT NULL AFTER approved_by;
-- Add remember_token to users for persistent login (optional)
ALTER TABLE users
ADD COLUMN remember_token VARCHAR(255) DEFAULT NULL AFTER updated_at;

-- Add phone column to users for password reset via SMS (if not present)
ALTER TABLE users
ADD COLUMN phone VARCHAR(30) DEFAULT NULL AFTER email;

