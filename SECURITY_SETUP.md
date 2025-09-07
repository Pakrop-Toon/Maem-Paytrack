# Khrua Khun Maem PayTrack - Security Setup Guide

## ?? CRITICAL SECURITY FIXES IMPLEMENTED

This guide addresses the browser security warnings you're experiencing. Several critical vulnerabilities have been fixed:

### Issues Fixed:
1. **Exposed Admin Credentials** - Moved to environment variables
2. **Database Credentials in Code** - Moved to .env file
3. **Missing Security Headers** - Added comprehensive security headers
4. **CSRF Vulnerabilities** - Added CSRF protection
5. **Input/Output Validation** - Added sanitization and validation
6. **Session Security** - Enhanced session configuration

## ?? IMMEDIATE ACTIONS REQUIRED

### 1. Set Up Admin Password
```bash
# Run this script to generate your admin password hash
php generate_admin_password.php
```
- Change the password in the script first
- Copy the generated hash to your .env file
- Delete the generator script immediately after use

### 2. Update Environment Configuration
Edit `config/.env`:
```env
# Update these values for your environment
DB_HOST=localhost
DB_NAME=your_database_name
DB_USER=your_db_username
DB_PASS=your_db_password

# Set your admin credentials
ADMIN_USERNAME=admin
ADMIN_PASSWORD_HASH=your_generated_hash_here

# Security settings
APP_ENV=production
APP_DEBUG=false
```

### 3. Enable HTTPS (CRITICAL)
Uncomment these lines in `public/.htaccess` after installing SSL:
```apache
# RewriteCond %{HTTPS} off
# RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

### 4. File Permissions (Linux/Unix hosting)
```bash
chmod 644 config/.env
chmod 755 public/
chmod 644 public/.htaccess
```

## ??? SECURITY FEATURES ADDED

### Security Headers
- **X-XSS-Protection**: Prevents XSS attacks
- **X-Content-Type-Options**: Prevents MIME sniffing
- **X-Frame-Options**: Prevents clickjacking
- **Content-Security-Policy**: Controls resource loading
- **Referrer-Policy**: Controls referrer information

### Input/Output Protection
- **CSRF Protection**: All forms now include CSRF tokens
- **Input Validation**: All user inputs are validated and sanitized
- **Output Encoding**: All outputs are properly escaped
- **Rate Limiting**: Login attempts are rate-limited

### Session Security
- **Secure Cookies**: Cookies are HTTPOnly and Secure
- **Session Regeneration**: IDs regenerated periodically
- **Strict Same-Site**: Prevents CSRF via cookies

## ?? DEPLOYMENT CHECKLIST

### Before Going Live:
1. ? Update .env with production database credentials
2. ? Set APP_ENV=production and APP_DEBUG=false
3. ? Install SSL certificate on your server
4. ? Enable HTTPS redirects in .htaccess
5. ? Delete generate_admin_password.php
6. ? Test admin login with new credentials
7. ? Remove any test/debug files

### After Deployment:
1. Test all functionality
2. Verify security headers using tools like:
   - https://securityheaders.com/
   - https://www.ssllabs.com/ssltest/
3. Monitor error logs for any issues

## ?? TESTING SECURITY

### Test Security Headers:
```bash
curl -I https://yourdomain.com
```

### Test Admin Login:
1. Go to /admin_login.php
2. Use your new credentials
3. Verify CSRF protection works

### Test HTTPS Redirect:
1. Try accessing http://yourdomain.com
2. Should automatically redirect to https://

## ?? IMPORTANT NOTES

1. **Never commit .env files** to version control
2. **Change default passwords** immediately
3. **Keep backups** of your database
4. **Monitor access logs** regularly
5. **Update dependencies** regularly

## ?? TROUBLESHOOTING

### If you get "Database connection failed":
- Check .env file permissions
- Verify database credentials
- Check database server status

### If admin login doesn't work:
- Verify password hash in .env
- Check session configuration
- Clear browser cookies

### If HTTPS redirect causes loops:
- Check server configuration
- Verify SSL certificate
- Comment out HTTPS redirect temporarily

## ?? SUPPORT

If you continue experiencing browser warnings after implementing these fixes:
1. Test with online security scanners
2. Check server error logs
3. Verify all files are uploaded correctly
4. Contact your hosting provider about SSL configuration

The browser warnings should be resolved once HTTPS is properly configured and these security measures are in place.