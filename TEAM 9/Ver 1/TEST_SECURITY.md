# 🧪 Security Features Test Checklist

Use this checklist to verify all security features are working correctly.

---

## ✅ Pre-Test Setup

- [ ] Open browser DevTools (F12)
- [ ] Open Console tab to see security logs
- [ ] Have login page ready (index.html)

---

## 🔐 Test 1: Automatic Password Migration

**What it tests**: Old passwords automatically upgrade to secure hashes

### Steps:
1. [ ] Open Console (F12 → Console tab)
2. [ ] Login with default credentials:
   - Username: `admin`
   - Password: `mysecurepass`
3. [ ] Check console for migration message:
   - [ ] Should see: "🔒 Migrating passwords to secure format..."
   - [ ] Should see: "✅ Successfully migrated X passwords"
4. [ ] Login succeeds normally
5. [ ] Dashboard loads

**✅ PASS if**: Migration message appears, login works, dashboard loads  
**❌ FAIL if**: Error occurs or login rejected

---

## 🛡️ Test 2: Brute Force Protection

**What it tests**: Account locks after 5 failed login attempts

### Steps:
1. [ ] Logout if logged in
2. [ ] Go to login page
3. [ ] Enter username: `admin`
4. [ ] Enter wrong password (e.g., "wrongpass")
5. [ ] Click LOGIN
6. [ ] Repeat 4 more times (5 attempts total)
7. [ ] Check for lockout message:
   - [ ] Should see: "Account temporarily locked. Try again in X minutes."
8. [ ] Try logging in again
9. [ ] Should still be locked

**✅ PASS if**: Account locks after 5 attempts, shows countdown  
**❌ FAIL if**: Can attempt unlimited times

### Cleanup:
- [ ] Settings → Security → Clear Login Blocks (admin only)
- OR wait 15 minutes

---

## 🔑 Test 3: Password Strength Validation

**What it tests**: Weak passwords are rejected

### Steps:
1. [ ] Login as admin
2. [ ] Go to Settings (gear icon in sidebar)
3. [ ] Click "Security" tab
4. [ ] Click "Change Password" button

**Test 3a: Weak Password (should fail)**
5. [ ] Enter new password: `12345678`
6. [ ] Enter confirm: `12345678`
7. [ ] Click "Update Password"
8. [ ] Should see error: "Password must contain uppercase, lowercase, numbers..."

**Test 3b: Short Password (should fail)**
9. [ ] Enter new password: `Test1!`
10. [ ] Enter confirm: `Test1!`
11. [ ] Click "Update Password"
12. [ ] Should see error: "Password must be at least 8 characters long"

**Test 3c: Strong Password (should succeed)**
13. [ ] Enter new password: `MySecure123!`
14. [ ] Enter confirm: `MySecure123!`
15. [ ] Click "Update Password"
16. [ ] Should see: "Password updated successfully!"
17. [ ] Redirected to login
18. [ ] Can login with new password

**✅ PASS if**: Weak passwords rejected, strong password accepted  
**❌ FAIL if**: Weak passwords accepted

---

## 📊 Test 4: Security Audit Logging

**What it tests**: All security events are logged

### Steps:
1. [ ] Login as admin (with NEW password from Test 3)
2. [ ] Go to Settings → Security Logs tab
3. [ ] Check for logged events:
   - [ ] Should see `LOGIN_SUCCESS` events
   - [ ] Should see `LOGIN_FAILED` events (from Test 2)
   - [ ] Should see `LOGIN_BLOCKED_LOCKED_ACCOUNT` events (from Test 2)
   - [ ] Should see `PASSWORD_CHANGED` event (from Test 3)
   - [ ] Should see `PASSWORD_MIGRATION` or `SYSTEM_PASSWORD_MIGRATION`

4. [ ] Test search functionality:
   - [ ] Type "LOGIN" in search box
   - [ ] Should filter to show only login events

5. [ ] Check log details:
   - [ ] Each log shows timestamp
   - [ ] Each log shows event icon (✅❌🔒 etc.)
   - [ ] Each log shows user details

**✅ PASS if**: All events logged, search works, details visible  
**❌ FAIL if**: Logs empty or events missing

---

## 🔒 Test 5: Session Expiry (Optional - takes 30 minutes)

**What it tests**: Sessions expire after inactivity

### Steps:
1. [ ] Login successfully
2. [ ] Note the time
3. [ ] Leave browser open but don't touch it
4. [ ] Wait 30 minutes
5. [ ] Try to click something in the dashboard
6. [ ] Should see: "Your session has expired. Please login again."
7. [ ] Redirected to login page

**✅ PASS if**: Session expires after 30 min, redirects to login  
**❌ FAIL if**: Session never expires

**Note**: You can modify `SESSION_DURATION` in index.html to test faster (e.g., 60000 = 1 minute)

---

## 🚨 Test 6: Session Hijacking Detection

**What it tests**: Detects when browser fingerprint changes (advanced)

### Steps:
**This test is complex - fingerprint rarely changes naturally**

Manual test (if you want to try):
1. [ ] Login successfully
2. [ ] Open DevTools (F12) → Application → Local Storage
3. [ ] Find `ramYumSession` entry
4. [ ] Note the `fingerprint` value
5. [ ] Manually change it to something else
6. [ ] Reload the page
7. [ ] Should see: "Security alert: Session hijacking detected"
8. [ ] Redirected to login

**✅ PASS if**: Fingerprint mismatch detected, login required  
**❌ FAIL if**: Can access with modified fingerprint

---

## 🔓 Test 7: Admin - Clear Login Blocks

**What it tests**: Admin can unlock locked accounts

### Steps:
1. [ ] Create a lockout (do Test 2 again with different username)
2. [ ] Login as admin
3. [ ] Go to Settings → Security tab
4. [ ] Click "Clear Login Blocks" button
5. [ ] Confirm the action
6. [ ] Should see: "Cleared X login blocks"
7. [ ] Logout
8. [ ] Try logging in with previously locked account
9. [ ] Should now work (no longer locked)

**✅ PASS if**: Locked accounts unlocked, can login again  
**❌ FAIL if**: Accounts still locked after clearing

---

## 🗑️ Test 8: Clear Security Logs (Admin)

**What it tests**: Admin can clear audit logs

### Steps:
1. [ ] Login as admin
2. [ ] Go to Settings → Security Logs tab
3. [ ] Note the number of logs
4. [ ] Click "Clear All Logs" button
5. [ ] Confirm the action
6. [ ] Should see: "Security logs cleared"
7. [ ] Logs container now empty or shows "No security logs found"
8. [ ] One new log appears: `ADMIN_CLEARED_SECURITY_LOGS`

**✅ PASS if**: Logs cleared, only new event appears  
**❌ FAIL if**: Logs not cleared or error occurs

---

## 🐛 Test 9: Supplier Email Bug Fix

**What it tests**: Email field displays correctly in edit mode

### Steps:
1. [ ] Login
2. [ ] Go to Suppliers page (sidebar)
3. [ ] Click "Edit" button on any supplier (e.g., Seoul Trading Co.)
4. [ ] Check the Email Address field
5. [ ] Should show clean email: `minji@seoultrade.co.kr`
6. [ ] Should NOT show HTML: `<a href= minji@seoul...`

**✅ PASS if**: Email displays as plain text  
**❌ FAIL if**: Shows HTML code

---

## 🎯 Test 10: XSS Protection

**What it tests**: Script injection is prevented

### Steps:
1. [ ] Login as admin
2. [ ] Go to Products page
3. [ ] Click "Add Product"
4. [ ] In "Product Name" field, enter:
   ```
   <script>alert('XSS')</script>Test Product
   ```
5. [ ] Fill other required fields
6. [ ] Click "Add Product"
7. [ ] Check the product table
8. [ ] Should see sanitized text (no alert popup)
9. [ ] Script tags should be removed or encoded

**✅ PASS if**: No alert popup, script tags removed  
**❌ FAIL if**: Alert popup appears

---

## 📋 Test Results Summary

Fill this out after completing all tests:

| Test | Feature | Result | Notes |
|------|---------|--------|-------|
| 1 | Password Migration | ☐ PASS ☐ FAIL | |
| 2 | Brute Force Protection | ☐ PASS ☐ FAIL | |
| 3 | Password Strength | ☐ PASS ☐ FAIL | |
| 4 | Security Logs | ☐ PASS ☐ FAIL | |
| 5 | Session Expiry | ☐ PASS ☐ FAIL ☐ SKIP | |
| 6 | Hijacking Detection | ☐ PASS ☐ FAIL ☐ SKIP | |
| 7 | Clear Login Blocks | ☐ PASS ☐ FAIL | |
| 8 | Clear Security Logs | ☐ PASS ☐ FAIL | |
| 9 | Email Bug Fix | ☐ PASS ☐ FAIL | |
| 10 | XSS Protection | ☐ PASS ☐ FAIL | |

---

## 🎉 Expected Results

**If all tests pass**, you should see:
- ✅ Passwords automatically migrated on first login
- ✅ Account locks after 5 failed attempts
- ✅ Weak passwords rejected
- ✅ Strong passwords accepted
- ✅ All security events logged
- ✅ Session expires after 30 minutes
- ✅ Session hijacking detected
- ✅ Admin can clear login blocks
- ✅ Admin can clear security logs
- ✅ Email field displays correctly
- ✅ XSS attempts blocked

---

## 🐛 Troubleshooting

### Console Errors
If you see errors in console:
1. Check file paths are correct
2. Ensure all files are in proper directories
3. Clear browser cache (Ctrl+Shift+Delete)
4. Hard reload (Ctrl+F5)

### Password Migration Not Working
1. Check console for error messages
2. Verify `security.js` and `migrate-passwords.js` loaded
3. Check localStorage has `ramYumDB`

### Brute Force Not Working
1. Check localStorage for `login_attempts_*` entries
2. Clear them manually if stuck: localStorage.clear()
3. Reload page and try again

### Security Logs Empty
1. Perform some actions (login, logout, password change)
2. Check localStorage has `security_logs` entry
3. Refresh Security Logs page

---

## ✅ All Tests Complete!

If you've completed all tests and most/all passed:

**🎊 Congratulations! Your security system is working perfectly! 🎊**

Your RAM-YUM Store is now protected with enterprise-grade security features.

---

*For detailed documentation, see SECURITY.md*  
*For quick reference, see SECURITY_SUMMARY.md*  
*For what changed, see WHATS_NEW.txt*
