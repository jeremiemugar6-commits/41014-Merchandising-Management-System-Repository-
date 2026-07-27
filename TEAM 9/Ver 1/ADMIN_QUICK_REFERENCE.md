# 🔑 Admin Quick Reference Card

## 📧 EMAIL VERIFICATION SYSTEM

**NEW!** The system now includes automatic email verification.

**Quick Links:**
- 📖 Setup Guide: `START_HERE.txt` (3-minute setup)
- ✅ Check Status: Open `check-email-config.html` in browser
- 📚 Full Docs: `EMAIL_VERIFICATION_README.md`

**What it does:**
- ✅ Sends verification emails automatically to new users
- ✅ Works on any device (phone, tablet, computer)
- ✅ Prevents unverified users from logging in
- ✅ Users can resend verification emails

**To activate:**
1. Open `QUICK_START.md`
2. Complete 3-minute EmailJS setup
3. Done! Emails send automatically

---

## Quick Access Menu

| Feature | Location | Shortcut |
|---------|----------|----------|
| Security Features | Settings → Security | Gear Icon → Security Tab |
| Security Logs | Settings → Security Logs | Gear Icon → Security Logs Tab |
| User Management | Settings → Users | Gear Icon → Users Tab |
| Clear Login Blocks | Settings → Security → Button | - |

---

## 🚨 Common Admin Tasks

### 1️⃣ Unlock a Locked Account

**When**: User locked out after failed login attempts

**Steps**:
1. Settings (gear icon)
2. Security tab
3. Click "Clear Login Blocks"
4. Confirm
5. User can now login

---

### 2️⃣ View Security Logs

**When**: Investigating suspicious activity

**Steps**:
1. Settings (gear icon)
2. Security Logs tab
3. Review events (color-coded):
   - 🟢 Green = Success (LOGIN_SUCCESS)
   - 🔴 Red = Failed (LOGIN_FAILED, ACCESS_DENIED)
   - 🟠 Orange = Warning (LOGIN_BLOCKED)
4. Use search box to filter

---

### 3️⃣ Add New User

**When**: New employee needs access

**Steps**:
1. Settings → Users tab
2. Click "Add User"
3. Fill form:
   - Full Name *
   - Email *
   - Username *
   - Role (staff/manager/admin)
   - Temporary Password *
4. Click "Add User"
5. Give credentials to new user
6. Tell them to change password on first login

---

### 4️⃣ Reset User Password

**When**: User forgot password

**Steps**:
1. Settings → Users tab
2. Click "Edit" on user's row
3. Enter new temporary password
4. Click "Update User"
5. Give new password to user
6. Instruct them to change it immediately

---

### 5️⃣ Change Your Own Password

**When**: Regular password update

**Steps**:
1. Settings → Security tab
2. Click "Change Password"
3. Enter new password (must be strong):
   - 8+ characters
   - Uppercase + lowercase
   - Numbers
   - Special characters
4. Confirm password
5. Click "Update Password"
6. You'll be logged out - login with new password

---

### 6️⃣ Monitor Failed Login Attempts

**When**: Checking for unauthorized access attempts

**Steps**:
1. Settings → Security Logs tab
2. Search for: "FAILED"
3. Review:
   - Who attempted (username)
   - When (timestamp)
   - How many attempts
4. Look for patterns (same username, multiple times)

---

### 7️⃣ Investigate Suspicious Activity

**When**: Security alert or unusual behavior

**Steps**:
1. Settings → Security Logs tab
2. Look for red events:
   - `ACCESS_DENIED_FINGERPRINT_MISMATCH` (session hijacking!)
   - `LOGIN_BLOCKED_LOCKED_ACCOUNT` (brute force attempt)
   - Multiple `LOGIN_FAILED` from same user
3. Check user details in each log
4. Take action if needed:
   - Reset user password
   - Contact user to verify
   - Clear login blocks if legitimate

---

### 8️⃣ Clear Old Security Logs

**When**: Logs getting too full (100+ events)

**Steps**:
1. Settings → Security Logs tab
2. Review logs first (save important info)
3. Click "Clear All Logs"
4. Confirm
5. Fresh start - one new log created

---

### 9️⃣ Remove User Account

**When**: Employee leaves or no longer needs access

**Steps**:
1. Settings → Users tab
2. Find user in table
3. Click "Delete" button (trash icon)
4. Confirm removal
5. User can no longer login

**⚠️ Note**: Cannot delete your own account while logged in!

---

### 🔟 Reset Entire System

**When**: Starting fresh or demo reset

**⚠️ WARNING: This deletes ALL data!**

**Steps**:
1. Settings → General tab
2. Click "Reset System" (red button)
3. Confirm (are you sure?)
4. System resets to default:
   - All products deleted
   - All suppliers deleted
   - Users reset to default 2
   - All logs cleared
5. Redirected to login
6. Use default credentials

---

## 🔍 Security Event Quick Reference

### Event Icons & Colors

| Event | Icon | Color | Meaning |
|-------|------|-------|---------|
| LOGIN_SUCCESS | ✅ | Green | User logged in successfully |
| LOGIN_FAILED | ❌ | Red | Wrong credentials entered |
| LOGIN_BLOCKED | 🔒 | Orange | Account locked (brute force) |
| PASSWORD_CHANGED | 🔑 | Blue | User changed password |
| USER_LOGOUT | 👋 | Gray | User logged out |
| ACCESS_DENIED | ⛔ | Red | Unauthorized access attempt |
| FINGERPRINT_MISMATCH | 🚨 | Red | Session hijacking detected! |
| PAGE_ACCESS | 📄 | Green | Page accessed successfully |
| ADMIN_ACTION | 🔓 | Blue | Admin performed action |

### What to Look For

**🚨 CRITICAL (Investigate Immediately)**:
- `ACCESS_DENIED_FINGERPRINT_MISMATCH` → Possible session hijacking
- Multiple `LOGIN_FAILED` same user → Brute force attempt
- `LOGIN_BLOCKED_LOCKED_ACCOUNT` → Account under attack

**⚠️ WARNING (Review)**:
- `ACCESS_DENIED_INVALID_SESSION` → Expired or tampered session
- `PASSWORD_CHANGED` (if not initiated by user) → Unauthorized change

**✅ NORMAL (Routine)**:
- `LOGIN_SUCCESS` → Normal login
- `USER_LOGOUT` → Normal logout
- `PAGE_ACCESS` → Normal navigation
- `PASSWORD_MIGRATION` → One-time upgrade

---

## 🎯 Best Practices

### Daily Tasks
- [ ] Check Security Logs for red events
- [ ] Review failed login attempts
- [ ] Monitor locked accounts

### Weekly Tasks
- [ ] Review all security events
- [ ] Check for patterns in failures
- [ ] Clear old logs if needed (100+ events)

### Monthly Tasks
- [ ] Review user accounts (remove inactive)
- [ ] Change your admin password
- [ ] Backup system data (export if needed)

### Emergency Response
- [ ] User reports "Session hijacking" message
  → Check Security Logs for FINGERPRINT_MISMATCH
  → Reset user's password immediately
  → Investigate other sessions

- [ ] Multiple failed login attempts
  → Check if legitimate user or attack
  → Clear login blocks if legitimate
  → Contact user if suspicious

- [ ] User can't login (locked)
  → Check Security Logs for their attempts
  → Clear login blocks if verified
  → Reset password if compromised

---

## 📞 Support Quick Reference

### Default Credentials (After Reset)

**Admin:**
- Username: `admin`
- Password: `mysecurepass`

**Staff:**
- Username: `staff`
- Password: `staffpass`

⚠️ **Change immediately after reset!**

### Common Error Messages

| Message | Cause | Solution |
|---------|-------|----------|
| "Account temporarily locked" | 5+ failed attempts | Wait 15 min or Clear Login Blocks |
| "Session expired" | 30 min inactive | Login again |
| "Session hijacking detected" | Fingerprint mismatch | Login again, change password |
| "Invalid credentials" | Wrong password | Check username/password |
| "Password too weak" | Doesn't meet requirements | Use 8+ chars, mixed case, numbers |

### File Locations

```
ramyum5-main/
├── index.html (Login Page)
├── dashboard.html (Main Dashboard)
├── assets/js/utils/
│   ├── security.js (Security utilities)
│   ├── migrate-passwords.js (Password migration)
│   ├── data-service.js (Database)
│   ├── validator.js (Input validation)
│   └── sanitizer.js (XSS protection)
├── modules/settings/
│   └── settings.js (Settings & Security Logs)
├── SECURITY.md (Full documentation)
├── SECURITY_SUMMARY.md (Quick guide)
└── ADMIN_QUICK_REFERENCE.md (This file)
```

---

## 🔧 Troubleshooting

### "Security Logs tab not showing"
- **Cause**: Not logged in as admin
- **Solution**: Login with admin account

### "Can't unlock locked account"
- **Cause**: Must be admin
- **Solution**: Login as admin, then clear blocks

### "Password change not working"
- **Cause**: Password too weak
- **Solution**: Use strong password (8+ chars, mixed)

### "No security logs visible"
- **Cause**: No events logged yet
- **Solution**: Perform actions (login, logout, etc.)

### "User can't login after password reset"
- **Cause**: Password cached or wrong
- **Solution**: Clear browser cache, verify password

---

## 📋 Security Checklist (Weekly)

```
[ ] Review Security Logs
[ ] Check for failed login patterns
[ ] Verify all user accounts are active
[ ] Clear login blocks if needed
[ ] Ensure no unauthorized access attempts
[ ] Confirm password policies enforced
[ ] Test login with test account
[ ] Backup system data
```

---

## 🎓 Quick Tips

💡 **Tip 1**: Search logs by username to see user's activity  
💡 **Tip 2**: Red events = potential security issues  
💡 **Tip 3**: Clear login blocks weekly to avoid accumulation  
💡 **Tip 4**: Change admin password monthly  
💡 **Tip 5**: Review failed attempts daily  

---

## 🆘 Emergency Contacts

**System Administrator**: [Your Name/Email]  
**Technical Support**: [Support Email]  
**Security Incidents**: [Security Team Email]  

---

*Keep this reference handy for quick admin tasks!*  
*For detailed information, see SECURITY.md*

**Last Updated**: January 2025  
**System Version**: RAM-YUM Store v2.0
