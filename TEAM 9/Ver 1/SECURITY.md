# 🔒 RAM-YUM Store - Security Documentation

## Overview

The RAM-YUM Store Inventory Management System has been enhanced with comprehensive security features to protect against common web vulnerabilities and unauthorized access.

## Security Features

### 1. **Password Security**

#### Secure Password Hashing
- **Algorithm**: SHA-256 with unique salt per user
- **No Plain Text Storage**: Passwords are never stored in plain text
- **Automatic Migration**: Legacy base64-encoded passwords are automatically migrated to secure hashes on first login

#### Password Requirements
- Minimum 8 characters
- Must contain:
  - At least one uppercase letter (A-Z)
  - At least one lowercase letter (a-z)
  - At least one number (0-9)
  - At least one special character (!@#$%^&*(),.?":{}|<>)

#### Password Strength Validation
- Real-time strength checking
- Visual feedback on password quality
- Prevents weak passwords from being set

---

### 2. **Authentication Security**

#### Session Management
- **Secure Token Generation**: Cryptographically random session tokens
- **Token Structure Validation**: Validates token integrity
- **Session Expiration**: 
  - Idle timeout: 30 minutes of inactivity
  - Absolute timeout: 24 hours maximum
- **Session Fingerprinting**: Detects session hijacking attempts

#### Brute Force Protection
- **Login Attempt Limiting**: Maximum 5 failed attempts
- **Account Lockout**: 15-minute lockout after exceeding limit
- **Automatic Unlock**: Accounts automatically unlock after timeout
- **Per-User Tracking**: Each username tracked independently

---

### 3. **Session Hijacking Prevention**

#### Browser Fingerprinting
- Canvas fingerprinting
- User agent tracking
- Screen resolution tracking
- Timezone detection
- Platform identification

#### Session Validation
- Token integrity checks
- Expiration validation
- Fingerprint matching
- User existence verification

---

### 4. **Cross-Site Scripting (XSS) Protection**

#### Input Sanitization
- HTML entity encoding for all user inputs
- Script tag removal
- Event handler sanitization
- JavaScript protocol blocking

#### Output Encoding
- Automatic encoding of displayed content
- Safe HTML rendering
- Protected against injection attacks

---

### 5. **Cross-Site Request Forgery (CSRF) Protection**

#### CSRF Token Management
- Unique token generation per session
- Token validation on sensitive operations
- SessionStorage-based token storage
- Automatic token refresh

---

### 6. **Security Audit Logging**

#### Logged Events
- **Authentication Events**:
  - Login success/failure
  - Account lockouts
  - Logout events
  - Password changes
  
- **Access Control Events**:
  - Page access attempts
  - Session validation failures
  - Fingerprint mismatches
  - Unauthorized access attempts

- **Administrative Actions**:
  - User account creation/modification
  - Security settings changes
  - Log clearances
  - Login block removals

#### Log Management
- Last 100 events retained
- Timestamp and user tracking
- Browser information capture
- Searchable and filterable logs
- Admin-only access to logs

---

## Security Best Practices for Users

### For All Users

1. **Use Strong Passwords**
   - Create unique passwords with mixed characters
   - Don't reuse passwords from other services
   - Change passwords regularly

2. **Protect Your Session**
   - Always logout when finished
   - Don't share login credentials
   - Close browser when using shared computers

3. **Be Aware of Surroundings**
   - Don't enter passwords on public/shared screens
   - Lock your workstation when away

### For Administrators

1. **Monitor Security Logs**
   - Regularly review the Security Logs tab
   - Investigate suspicious activity
   - Track failed login attempts

2. **User Account Management**
   - Use principle of least privilege
   - Assign appropriate roles (staff/manager/admin)
   - Remove accounts when no longer needed

3. **System Maintenance**
   - Clear old logs periodically
   - Review and clear login blocks if needed
   - Keep emergency access procedures documented

---

## Security Configuration

### Session Settings

```javascript
SESSION_DURATION = 30 * 60 * 1000  // 30 minutes
MAX_SESSION_AGE = 24 * 60 * 60 * 1000  // 24 hours
```

### Login Protection Settings

```javascript
MAX_ATTEMPTS = 5  // Maximum failed login attempts
LOCKOUT_DURATION = 15 * 60 * 1000  // 15 minutes lockout
```

### Password Policy

```javascript
MIN_PASSWORD_LENGTH = 8
REQUIRES_UPPERCASE = true
REQUIRES_LOWERCASE = true
REQUIRES_NUMBER = true
REQUIRES_SPECIAL_CHAR = true
```

---

## Security Event Types

| Event Code | Description | Severity |
|------------|-------------|----------|
| `LOGIN_SUCCESS` | Successful user login | Info |
| `LOGIN_FAILED` | Failed login attempt | Warning |
| `LOGIN_BLOCKED_LOCKED_ACCOUNT` | Login blocked due to lockout | Warning |
| `USER_LOGOUT` | User logged out | Info |
| `PASSWORD_CHANGED` | Password was changed | Info |
| `PASSWORD_MIGRATION` | Password migrated to secure format | Info |
| `ACCESS_DENIED_NO_SESSION` | Access attempt without session | Critical |
| `ACCESS_DENIED_INVALID_SESSION` | Invalid session detected | Critical |
| `ACCESS_DENIED_FINGERPRINT_MISMATCH` | Session hijacking suspected | Critical |
| `ACCESS_DENIED_USER_NOT_FOUND` | Session references non-existent user | Critical |
| `PAGE_ACCESS` | Successful page access | Info |
| `LOGOUT_ALL_SESSIONS` | User logged out all sessions | Info |
| `ADMIN_CLEARED_LOGIN_BLOCKS` | Admin cleared login attempts | Info |
| `ADMIN_CLEARED_SECURITY_LOGS` | Admin cleared security logs | Info |

---

## Incident Response

### Suspected Account Compromise

1. **Immediate Actions**:
   - Click "Logout Everywhere" in Security tab
   - Change password immediately
   - Review Security Logs for suspicious activity

2. **Contact Administrator**:
   - Report the incident
   - Request security log review
   - Check for unauthorized changes

### Multiple Failed Login Attempts

1. **System Response**:
   - Account automatically locked for 15 minutes
   - All attempts logged
   - Admin notification via logs

2. **User Actions**:
   - Wait for lockout to expire
   - Contact admin if repeated lockouts occur
   - Ensure password is correct

### Session Hijacking Detection

1. **System Response**:
   - Session immediately terminated
   - User redirected to login
   - Security alert logged with fingerprint mismatch

2. **User Actions**:
   - Login from trusted device
   - Change password
   - Contact administrator

---

## Technical Architecture

### Security Layers

```
┌─────────────────────────────────────┐
│     User Interface (Login Form)     │
├─────────────────────────────────────┤
│   Input Sanitization & Validation   │
├─────────────────────────────────────┤
│     Brute Force Protection Layer    │
├─────────────────────────────────────┤
│   Password Hashing & Verification   │
├─────────────────────────────────────┤
│     Session Token Management        │
├─────────────────────────────────────┤
│    Fingerprinting & CSRF Tokens     │
├─────────────────────────────────────┤
│      Security Audit Logging         │
├─────────────────────────────────────┤
│        Database Layer (Local)       │
└─────────────────────────────────────┘
```

### Key Security Modules

1. **`security.js`**: Core security utilities
2. **`migrate-passwords.js`**: Password migration system
3. **`sanitizer.js`**: Input sanitization
4. **`validator.js`**: Input validation

---

## Default Credentials

After system reset or initial setup:

**Admin Account:**
- Username: `admin`
- Password: `mysecurepass`
- Role: Administrator

**Staff Account:**
- Username: `staff`
- Password: `staffpass`
- Role: Staff

**⚠️ IMPORTANT: Change these passwords immediately after first login!**

---

## Security Limitations

This is a **client-side** application using **localStorage** for data persistence. While it implements security best practices, be aware:

1. **Local Storage Vulnerability**: Data is stored in browser localStorage
2. **No Server-Side Validation**: All validation happens client-side
3. **Not Production-Ready**: This is a demonstration/learning system
4. **Browser Security Dependent**: Security relies on browser security

### For Production Use

To deploy this system in production:
1. Implement server-side authentication
2. Use secure backend database
3. Add HTTPS/TLS encryption
4. Implement rate limiting at network level
5. Add two-factor authentication (2FA)
6. Use secure session storage (httpOnly cookies)
7. Implement Content Security Policy (CSP) headers
8. Add API authentication tokens

---

## Accessing Security Features

### Security Tab (All Users)
1. Navigate to **Settings** (gear icon in sidebar)
2. Click **Security** tab
3. View session information
4. Change password
5. Logout from all devices

### Security Logs (Admin Only)
1. Navigate to **Settings**
2. Click **Security Logs** tab
3. View all security events
4. Search and filter logs
5. Clear logs if needed

### Login Block Management (Admin Only)
1. Navigate to **Settings > Security**
2. Click **Clear Login Blocks** button
3. Unlocks all locked accounts

---

## Troubleshooting

### "Account temporarily locked" message
- **Cause**: Too many failed login attempts (5+)
- **Solution**: Wait 15 minutes, or contact admin to clear blocks

### "Session hijacking detected" error
- **Cause**: Browser fingerprint changed
- **Solution**: Login again from trusted device, change password

### "Your session has expired" warning
- **Cause**: 30 minutes of inactivity or 24-hour absolute timeout
- **Solution**: Login again

### Cannot login after password change
- **Cause**: Old password still cached
- **Solution**: Clear browser cache, ensure correct new password

---

## Contact & Support

For security concerns or questions:
- Review Security Logs in Settings
- Contact your system administrator
- Check this documentation for common issues

---

**Last Updated**: January 2025  
**Version**: 1.0.0  
**System**: RAM-YUM Store Inventory Management
