# 🚀 Quick Start: Send Verification Emails to Gmail

## Your verification emails will automatically be sent to users' email addresses (works on phone, tablet, computer - any device with email access!)

---

## ⚡ 3-Minute Setup

### Step 1: Create EmailJS Account (30 seconds)
1. Go to: **https://www.emailjs.com/**
2. Click **"Sign Up"** → Use your Gmail
3. Verify your email

### Step 2: Connect Your Gmail (1 minute)
1. Click **"Email Services"** in sidebar
2. Click **"Add New Service"**
3. Select **"Gmail"**
4. Click **"Connect Account"** → Sign in with Gmail
5. **Copy the Service ID** (looks like: `service_abc123`)

### Step 3: Create Email Template (1 minute)
1. Click **"Email Templates"**
2. Click **"Create New Template"**
3. **Template Name:** Email Verification
4. **Subject:** `Verify Your Email - {{app_name}}`
5. **Content:** Paste this:

```html
<h2>Hi {{to_name}},</h2>
<p>Welcome to RAM-YUM Store! Click below to verify your email:</p>
<a href="{{verification_link}}" style="display:inline-block; background:#B91C1C; color:white; padding:12px 24px; text-decoration:none; border-radius:6px; font-weight:bold;">Verify Email</a>
<p>Or copy this link: {{verification_link}}</p>
<p>This link expires in 24 hours.</p>
```

6. **Settings:**
   - To Email: `{{to_email}}`
   - From Name: `RAM-YUM Store`
7. Click **"Save"**
8. **Copy the Template ID** (looks like: `template_xyz789`)

### Step 4: Get Your Public Key (10 seconds)
1. Click **"Account"** → **"API Keys"** tab
2. **Copy your Public Key** (looks like: `Abc123XyZ`)

### Step 5: Update Configuration (30 seconds)
1. Open: `c:\Tobats Files\ramyum5-main\assets\js\utils\email-service.js`
2. Find line 14-18 (the config section)
3. Replace with YOUR actual values:

```javascript
static config = {
    publicKey: 'YOUR_ACTUAL_PUBLIC_KEY',     // Paste from Step 4
    serviceId: 'YOUR_ACTUAL_SERVICE_ID',      // Paste from Step 2
    templateId: 'YOUR_ACTUAL_TEMPLATE_ID'     // Paste from Step 3
};
```

4. **SAVE THE FILE** (Ctrl+S)

---

## ✅ That's It! Test It Now

### Test Method 1: Create a User
1. Open your app → Login as admin
2. Go to **Settings** → **Users** tab
3. Click **"Add User"**
4. Enter details with YOUR real email address
5. Click **"Add User"**
6. **Check your Gmail inbox** (on phone, tablet, or computer!)
7. Click the verification link in the email

### Test Method 2: Resend Verification
1. Go to: `http://localhost:5500/resend-verification.html`
2. Enter your email
3. Click "Send Verification Email"
4. **Check your Gmail inbox!**

---

## 📱 Will Work On:

✅ Gmail app on phone  
✅ Gmail app on tablet  
✅ Gmail website on computer  
✅ Any email client (Outlook, Apple Mail, etc.)  
✅ Any device with internet access  

The verification link in the email works everywhere!

---

## 🎯 What Happens After Setup:

1. Admin creates new user with email: **john@gmail.com**
2. System **automatically sends email** to john@gmail.com
3. John receives email on his phone/tablet/computer
4. John clicks link in email
5. Account verified ✅
6. John can now login!

**No manual copying needed - fully automatic!**

---

## ❓ Common Questions

**Q: Do I need to send emails manually?**  
A: No! Once configured, emails are sent automatically.

**Q: Will users receive emails on their phone?**  
A: Yes! They'll receive it in their Gmail app, Apple Mail, or any email app.

**Q: What if I don't configure EmailJS?**  
A: The system will show you a link to copy manually (fallback mode).

**Q: Is it free?**  
A: Yes! EmailJS free tier gives you 200 emails/month.

---

## 🆘 Need Help?

1. Check your browser console (F12) for error messages
2. Read the detailed guide: `EMAILJS_SETUP_GUIDE.md`
3. Visit EmailJS dashboard to check email history

---

## 🎉 You're Done!

Once you save those 3 values in `email-service.js`, verification emails will automatically send to any email address on any device!
