# Admin Panel - Password Reset Functionality

## Overview
This admin panel allows authorized administrators to reset user passwords to a default value of `123456`.

## Admin Access

### Credentials
- **Username:** `admin`
- **Password:** `Qwerty123`

### Access URLs
- **Admin Login:** `/admin_login.php`
- **Admin Panel:** `/admin_panel.php` (redirects to login if not authenticated)

## Features

### 1. Admin Authentication
- Secure login with hardcoded credentials
- Session-based authentication
- Automatic redirection to admin panel upon successful login

### 2. User Management Dashboard
- View all registered users
- Display user statistics (total users, groups, meals)
- Reset any user's password to `123456`

### 3. Password Reset Functionality
- One-click password reset for any user
- Confirmation dialog before reset
- Success/error message feedback
- Passwords are properly hashed using PHP's `password_hash()`

## Usage Instructions

### For Administrators

1. **Access Admin Panel:**
   - Navigate to `/admin_login.php`
   - Enter username: `admin`
   - Enter password: `Qwerty123`
   - Click "Login as Admin"

2. **Reset User Password:**
   - In the admin panel, locate the user in the User Management table
   - Click the "?? Reset Password" button next to the user
   - Confirm the action in the popup dialog
   - The user's password will be changed to `123456`

3. **View Statistics:**
   - The dashboard shows total users, groups, and meals
   - All users are listed with their details and join dates

### For Users After Password Reset

1. **Login with New Password:**
   - Go to the regular login page (`/login.php`)
   - Enter your username
   - Enter password: `123456`
   - Change password immediately after login (recommended)

## Security Features

- Admin access is separate from regular user authentication
- Admin sessions are isolated from user sessions
- Confirmation dialogs prevent accidental password resets
- Passwords are properly hashed in the database
- Admin panel is only accessible to authenticated admin users

## File Structure

```
public/
??? admin_login.php     # Admin login form
??? admin_panel.php     # Admin dashboard with user management
??? admin_setup.php     # Optional: Creates admin user in database

app/views/layouts/
??? header.php          # Updated with admin navigation links
```

## Database Schema

The admin functionality works with the existing `users` table:
- `id` - User ID
- `username` - User's username
- `email` - User's email
- `password_hash` - Hashed password
- `created_at` - Account creation date

## Notes

- Admin credentials are hardcoded for security (not stored in database)
- All password resets use the same default password: `123456`
- Users should change their password after admin reset
- The admin panel includes responsive design for mobile devices
- Statistics are calculated in real-time from the database

## Troubleshooting

### Cannot Access Admin Panel
- Verify you're using the correct URL: `/admin_login.php`
- Check credentials: username `admin`, password `Qwerty123`
- Ensure sessions are working on your server

### Password Reset Not Working
- Check database connection
- Verify the `users` table exists and has the correct structure
- Check PHP error logs for detailed error messages

### Session Issues
- Clear browser cookies and try again
- Check PHP session configuration
- Verify session_start() is called before any output