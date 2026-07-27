# EmailJS Setup Guide for RAM-YUM Store

This guide will walk you through setting up EmailJS to send verification emails to Gmail accounts.

---

## 📧 What is EmailJS?

EmailJS allows you to send emails directly from JavaScript without needing a backend server. It's perfect for client-side applications like this one.

---

## 🚀 Step-by-Step Setup

### Step 1: Create an EmailJS Account

1. Go to [https://www.emailjs.com/](https://www.emailjs.com/)
2. Click **"Sign Up"** (it's free!)
3. Create your account using your email address
4. Verify your email address

---

### Step 2: Add an Email Service (Connect Gmail)

1. Log in to your EmailJS dashboard
2. Click on **"Email Services"** in the left sidebar
3. Click **"Add New Service"**
4. Select **"Gmail"** from the list
5. Click **"Connect Account"**
6. Sign in with your Gmail account
7. Grant EmailJS the necessary permissions
8. Give your service a name (e.g., "RAM-YUM Gmail")
9. Click **"Create Service"**
10. **Copy the Service ID** (e.g., `service_xyz123`) - you'll need this later

**Note:** If you want to use a different email provider (Outlook, Yahoo, etc.), select that instead of Gmail.

---

### Step 3: Create an Email Template

1. Click on **"Email Templates"** in the left sidebar
2. Click **"Create New Template"**
3. Give your template a name (e.g., "Email Verification")
4. Set up your template with the following content:

#### Template Subject:
```
Verify Your Email Address - {{app_name}}
```

#### Template Body (HTML):
```html
<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; background-color: #f9fafb;">
  <div style="background-color: #ffffff; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
    
    <!-- Header -->
    <div style="text-align: center; margin-bottom: 30px;">
      <h1 style="color: #B91C1C; margin: 0; font-size: 28px;">{{app_name}}</h1>
      <p style="color: #6B7280; margin-top: 8px;">Korean & Japanese Store</p>
    </div>
    
    <!-- Main Content -->
    <div style="margin-bottom: 30px;">
      <h2 style="color: #1F2937; font-size: 20px; margin-bottom: 16px;">Hi {{to_name}},</h2>
      
      <p style="color: #374151; line-height: 1.6; margin-bottom: 16px;">
        Thank you for creating an account with RAM-YUM Store! To complete your registration and access your account, please verify your email address.
      </p>
      
      <p style="color: #374151; line-height: 1.6; margin-bottom: 24px;">
        Click the button below to verify your email address:
      </p>
      
      <!-- Verification Button -->
      <div style="text-align: center; margin: 32px 0;">
        <a href="{{verification_link}}" 
           style="display: inline-block; background-color: #B91C1C; color: #ffffff; padding: 14px 32px; text-decoration: none; border-radius: 6px; font-weight: 600; font-size: 16px;">
          Verify Email Address
        </a>
      </div>
      
      <p style="color: #6B7280; font-size: 14px; line-height: 1.6; margin-bottom: 16px;">
        Or copy and paste this link into your browser:
      </p>
      
      <div style="background-color: #F3F4F6; padding: 12px; border-radius: 4px; word-break: break-all; font-size: 13px; font-family: monospace; color: #374151;">
        {{verification_link}}
      </div>
    </div>
    
    <!-- Important Notice -->
    <div style="background-color: #FEF3C7; border-left: 4px solid #F59E0B; padding: 16px; margin-bottom: 24px;">
      <p style="color: #92400E; margin: 0; font-size: 14px; line-height: 1.6;">
        <strong>⚠️ Important:</strong> This verification link will expire in 24 hours. If you didn't create an account with RAM-YUM Store, please ignore this email.
      </p>
    </div>
    
    <!-- Footer -->
    <div style="border-top: 1px solid #E5E7EB; padding-top: 20px; margin-top: 30px;">
      <p style="color: #6B7280; font-size: 14px; line-height: 1.6; margin: 0;">
        Best regards,<br>
        <strong>The RAM-YUM Store Team</strong>
      </p>
      
      <p style="color: #9CA3AF; font-size: 12px; margin-top: 20px; line-height: 1.6;">
        This is an automated message, please do not reply to this email. If you need assistance, please contact our support team.
      </p>
    </div>
    
  </div>
</div>
```

5. **Configure Template Settings:**
   - To Email: `{{to_email}}`
   - From Name: `{{from_name}}` (or your store name)
   - Reply To: `{{reply_to}}` (optional)

6. Click **"Save"**
7. **Copy the Template ID** (e.g., `template_abc456`) - you'll need this later

---

### Step 4: Get Your Public Key

1. Click on **"Account"** in the left sidebar
2. Click on **"API Keys"** tab
3. You'll see your **Public Key** (e.g., `abcdefg123456789`)
4. **Copy this key** - you'll need it in the next step

---

### Step 5: Update Your Application Configuration

1. Open the file: `assets/js/utils/email-service.js`
2. Find the configuration section at the top:

```javascript
static config = {
    publicKey: 'YOUR_PUBLIC_KEY',  // Replace this
    serviceId: 'YOUR_SERVICE_ID',   // Replace this
    templateId: 'YOUR_TEMPLATE_ID'  // Replace this
};
```

3. Replace the placeholder values with your actual credentials:

```javascript
static config = {
    publicKey: 'abcdefg123456789',      // Your Public Key from Step 4
    serviceId: 'service_xyz123',         // Your Service ID from Step 2
    templateId: 'template_abc456'        // Your Template ID from Step 3
};
```

4. **Save the file**

---

## ✅ Testing Your Setup

### Option 1: Test During User Creation (Recommended)

1. Log in to your RAM-YUM Store dashboard as an admin
2. Navigate to **Settings** → **Users** tab
3. Click **"Add User"**
4. Fill in the user details with a **real email address you have access to**
5. Click **"Add User"**
6. Check your email inbox for the verification email
7. Click the verification link to verify

### Option 2: Test Using Browser Console

1. Open your browser's Developer Tools (F12)
2. Go to the **Console** tab
3. Run the following test command:

```javascript
import('./assets/js/utils/email-service.js').then(module => {
    module.EmailService.testEmailConfiguration('your-email@gmail.com')
        .then(result => console.log(result));
});
```

4. Check your email inbox for the test email

---

## 🔧 Troubleshooting

### Email Not Sending?

**1. Check Configuration**
   - Make sure all three values (publicKey, serviceId, templateId) are correctly set
   - No typos or extra spaces
   - No placeholder values remaining

**2. Check Browser Console**
   - Open Developer Tools (F12)
   - Look for error messages in the Console tab
   - Common errors:
     - `"EmailJS SDK not loaded"` → The EmailJS script didn't load
     - `"Service not found"` → Check your Service ID
     - `"Template not found"` → Check your Template ID
     - `"Invalid public key"` → Check your Public Key

**3. Check EmailJS Dashboard**
   - Log in to EmailJS
   - Go to **"History"** to see sent emails
   - Check for error messages

**4. Email Provider Issues**
   - Make sure your Gmail account is still connected
   - Reconnect your Gmail account if needed
   - Check if EmailJS has the necessary permissions

**5. Rate Limits**
   - Free EmailJS accounts have limits (200 emails/month)
   - Check your usage in the EmailJS dashboard
   - Upgrade to a paid plan if needed

### Email Goes to Spam?

- Ask recipients to mark your emails as "Not Spam"
- Verify your domain in EmailJS (paid feature)
- Use a professional "From" email address

### Template Variables Not Working?

Make sure your template uses exactly these variable names:
- `{{to_email}}` - Recipient's email
- `{{to_name}}` - Recipient's name
- `{{verification_link}}` - The verification URL
- `{{app_name}}` - Application name
- `{{from_name}}` - Sender name

---

## 📊 EmailJS Free Tier Limits

- **200 emails per month**
- **5,000 emails per month** (with verification badge)
- Single email service connection
- 2 email templates

For higher volume, consider upgrading to a paid plan.

---

## 🔒 Security Notes

1. **Never commit your EmailJS credentials to public repositories**
   - Add `email-service.js` to `.gitignore` if sharing code publicly
   - Or use environment variables

2. **Rate Limiting**
   - EmailJS has built-in rate limiting
   - Don't spam your users with emails

3. **Validation**
   - The system validates email addresses before sending
   - Invalid emails are rejected

---

## 🎯 Alternative Email Services

If you prefer not to use EmailJS, you can integrate other services:

1. **SendGrid** - Popular email API service
2. **Mailgun** - Transactional email service
3. **Amazon SES** - AWS email service
4. **Backend Integration** - Build your own email service

To use alternatives, modify the `EmailService` class in `email-service.js`.

---

## 📞 Need Help?

- **EmailJS Documentation:** [https://www.emailjs.com/docs/](https://www.emailjs.com/docs/)
- **EmailJS Support:** [https://www.emailjs.com/support/](https://www.emailjs.com/support/)
- **Check Application Logs:** Open browser console (F12) for debugging

---

## ✨ Success!

Once configured correctly, your RAM-YUM Store will:
- ✅ Send verification emails automatically when users are created
- ✅ Allow users to resend verification emails
- ✅ Track all email events in security logs
- ✅ Fallback to showing links if email service is unavailable

**Happy emailing! 📧**
