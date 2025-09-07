# Clean Up Debug Files

## Files to Delete (for security):

**Remove these files from your server immediately:**

1. `generate_admin_password.php`
2. `test_db_connection.php` 
3. `diagnostic.php`
4. `debug_admin.php`
5. `admin_login_simple.php`

## How to delete them:

### Via FTP/File Manager:
- Log into your hosting control panel
- Navigate to your website files
- Delete each file listed above

### Via SSH (if available):
```bash
rm generate_admin_password.php
rm test_db_connection.php
rm diagnostic.php
rm debug_admin.php
rm admin_login_simple.php
```

## ? Updated Admin Login:

**New Simple Credentials:**
- Username: `admin`
- Password: `admin123`

**What was changed:**
- ? Removed password hashing
- ? Removed environment variable dependencies
- ? Removed debug code
- ? Simplified to plain text credentials
- ? Kept CSRF protection for security

## ?? Login Instructions:

1. Go to: `/admin_login.php`
2. Enter username: `admin`
3. Enter password: `admin123`
4. Click "Login as Admin"

The login should now work immediately without any complex setup!