# 🏫 School Management System - Setup Guide

## 📋 Prerequisites
- WAMP Server (or XAMPP) installed and running
- Web browser (Chrome, Firefox, Edge)
- phpMyAdmin access

---

## 🚀 Quick Setup Steps

### Step 1: Copy Project to WAMP
Copy your entire `SMS` folder to:
- **WAMP:** `C:\wamp64\www\SMS`
- **XAMPP:** `C:\xampp\htdocs\SMS`

### Step 2: Start WAMP/XAMPP
- Make sure the server icon is **GREEN**
- If red/orange, click it and select "Start All Services"

### Step 3: Create Database
1. Open: `http://localhost/phpmyadmin`
2. Click "New" to create database
3. Database name: `school_sms_db`
4. Collation: `utf8mb4_general_ci`
5. Click "Create"

### Step 4: Import Database
1. In phpMyAdmin, select `school_sms_db` database
2. Click "Import" tab
3. Choose file: `database/school_sms_db.sql`
4. Click "Go"

### Step 5: Fix Admin Password
After importing, run this to set admin password:
```
http://localhost/SMS/public/fix_admin_password.php
```
Click "Fix Admin Password" button.

**OR** manually run this SQL in phpMyAdmin:
```sql
UPDATE users SET password = '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy' WHERE username = 'admin';
```

### Step 6: Access the System

| Page | URL |
|------|-----|
| **Homepage** | `http://localhost/SMS/public/index.html` |
| **Login** | `http://localhost/SMS/public/login.html` |
| **Register** | `http://localhost/SMS/public/register.html` |

---

## 🔐 Default Login Credentials

**Admin:**
- Username: `admin`
- Password: `admin123`

---

## ✅ Testing the System

1. **Login as Admin:**
   - Go to: `http://localhost/SMS/public/login.html`
   - Username: `admin`
   - Password: `admin123`
   - Should redirect to Admin Dashboard

2. **Register New User:**
   - Go to: `http://localhost/SMS/public/register.html`
   - Fill form and submit
   - Status will be "pending"

3. **Approve User:**
   - Login as admin
   - Go to "User Management"
   - Click "Approve" on pending users

---

## 🐛 Troubleshooting

### "Network Error" when logging in
- **Problem:** Opening file directly (file://)
- **Solution:** Always use `http://localhost/SMS/...`

### "Invalid Credentials"
- **Problem:** Admin password hash is wrong
- **Solution:** Run `fix_admin_password.php` or update password manually

### "Database Error"
- **Problem:** Database not created or imported
- **Solution:** 
  1. Check WAMP is running
  2. Create database `school_sms_db`
  3. Import SQL file

### PHP files show as text/download
- **Problem:** PHP not enabled or wrong server
- **Solution:** Make sure you're using WAMP/XAMPP, not opening files directly

---

## 📁 Project Structure

```
SMS/
├── config/
│   └── db.php              # Database connection
├── database/
│   └── school_sms_db.sql  # Database schema
├── public/
│   ├── index.html          # Landing page
│   ├── login.html          # Login page
│   ├── register.html       # Registration page
│   ├── login_handler.php   # Login API
│   ├── register_handler.php # Registration API
│   └── fix_admin_password.php # Password fix tool
├── admin/
│   └── dashboard.html      # Admin dashboard
├── teacher/
│   └── dashboard.html      # Teacher dashboard
├── student/
│   └── dashboard.html      # Student dashboard
└── parent/
    └── dashboard.html      # Parent dashboard
```

---

## 🎯 Features

- ✅ User Registration & Approval System
- ✅ Role-based Dashboards (Admin, Teacher, Student, Parent)
- ✅ Dynamic Data Loading from Database
- ✅ Session Management
- ✅ Secure Password Hashing

---

## 📞 Support

If you encounter issues:
1. Check WAMP/XAMPP is running (green icon)
2. Verify database exists and is imported
3. Check browser console for JavaScript errors
4. Check PHP error logs in WAMP

---

**Happy Coding! 🚀**

