/**
 * Email Service Module
 * Handles email sending via EmailJS for verification emails
 * 
 * Setup Instructions:
 * 1. Create a free account at https://www.emailjs.com/
 * 2. Add an email service (Gmail, Outlook, etc.)
 * 3. Create an email template for verification
 * 4. Get your Public Key, Service ID, and Template ID
 * 5. Update the configuration below
 */

export class EmailService {
    // EmailJS Configuration
    // IMPORTANT: Replace these with your actual EmailJS credentials
    static config = {
        publicKey: 'iodq4YstFKYzMati9',  // Get from EmailJS Dashboard > Account > API Keys
        serviceId: 'service_0sxl5vm',   // Get from EmailJS Dashboard > Email Services
        templateId: 'template_ubrbh3c'  // Get from EmailJS Dashboard > Email Templates
    };

    /**
     * Initialize EmailJS
     * This should be called once when the app loads
     */
    static initialize() {
        if (typeof emailjs === 'undefined') {
            console.error('EmailJS SDK not loaded. Please include the EmailJS script in your HTML.');
            return false;
        }

        if (!this.config.publicKey || this.config.publicKey === 'YOUR_PUBLIC_KEY') {
            console.warn('⚠️ EmailJS Public Key not configured.');
            return false;
        }

        try {
            emailjs.init(this.config.publicKey);
            console.log('✅ EmailJS initialized successfully with config:', {
                publicKey: this.config.publicKey.substring(0, 8) + '...',
                serviceId: this.config.serviceId,
                templateId: this.config.templateId
            });
            return true;
        } catch (error) {
            console.error('❌ EmailJS initialization failed:', error);
            return false;
        }
    }

    /**
     * Check if EmailJS is properly configured
     * @returns {boolean}
     */
    static isConfigured() {
        const publicKeySet = this.config.publicKey !== 'YOUR_PUBLIC_KEY' && this.config.publicKey;
        const serviceIdSet = this.config.serviceId !== 'YOUR_SERVICE_ID' && this.config.serviceId;
        const templateIdSet = this.config.templateId !== 'YOUR_TEMPLATE_ID' && this.config.templateId;
        
        return publicKeySet && serviceIdSet && templateIdSet;
    }

    /**
     * Send verification email
     * @param {Object} params - Email parameters
     * @param {string} params.toEmail - Recipient email address
     * @param {string} params.toName - Recipient name
     * @param {string} params.verificationLink - Full verification URL
     * @returns {Promise<{success: boolean, message: string}>}
     */
    static async sendVerificationEmail({ toEmail, toName, verificationLink }) {
        // Check if EmailJS is configured
        if (!this.isConfigured()) {
            console.warn('EmailJS not configured. Showing link instead of sending email.');
            return {
                success: false,
                message: 'Email service not configured',
                showLink: true,
                link: verificationLink
            };
        }

        // Check if EmailJS SDK is loaded
        if (typeof emailjs === 'undefined') {
            console.error('EmailJS SDK not loaded');
            return {
                success: false,
                message: 'Email service unavailable',
                showLink: true,
                link: verificationLink
            };
        }

        try {
            // Template parameters that will be sent to EmailJS
            const templateParams = {
                to_email: toEmail,
                to_name: toName,
                verification_link: verificationLink,
                app_name: 'RAM-YUM Store',
                from_name: 'RAM-YUM Store',
                reply_to: 'noreply@ramyum.com'
            };

            console.log('Sending verification email to:', toEmail);

            // Send email via EmailJS
            const response = await emailjs.send(
    this.config.serviceId,
    this.config.templateId,
    templateParams,
    {
        publicKey: this.config.publicKey
    }
);

            console.log('✅ Email sent successfully:', response);

            return {
                success: true,
                message: 'Verification email sent successfully',
                response: response
            };

        } catch (error) {
            console.error('❌ Failed to send email:', error);
            
            return {
                success: false,
                message: error.text || 'Failed to send email',
                error: error,
                showLink: true,
                link: verificationLink
            };
        }
    }

    /**
     * Send password reset email
     * @param {Object} params - Email parameters
     * @param {string} params.toEmail - Recipient email address
     * @param {string} params.toName - Recipient name
     * @param {string} params.resetLink - Password reset URL
     * @returns {Promise<{success: boolean, message: string}>}
     */
    static async sendPasswordResetEmail({ toEmail, toName, resetLink }) {
        if (!this.isConfigured()) {
            console.warn('EmailJS not configured for password reset.');
            return {
                success: false,
                message: 'Email service not configured'
            };
        }

        if (typeof emailjs === 'undefined') {
            return {
                success: false,
                message: 'Email service unavailable'
            };
        }

        try {
            const templateParams = {
                to_email: toEmail,
                to_name: toName,
                reset_link: resetLink,
                app_name: 'RAM-YUM Store',
                from_name: 'RAM-YUM Store'
            };

            const response = await emailjs.send(
    this.config.serviceId,
    'template_password_reset', // Replace with your actual password-reset template ID
    templateParams,
    {
        publicKey: this.config.publicKey
    }
);

            return {
                success: true,
                message: 'Password reset email sent successfully',
                response: response
            };

        } catch (error) {
            console.error('Failed to send password reset email:', error);
            return {
                success: false,
                message: error.text || 'Failed to send email',
                error: error
            };
        }
    }

    /**
     * Test email configuration
     * Sends a test email to verify setup
     * @param {string} testEmail - Email address to send test to
     * @returns {Promise<{success: boolean, message: string}>}
     */
    static async testEmailConfiguration(testEmail) {
        if (!this.isConfigured()) {
            return {
                success: false,
                message: '❌ EmailJS not configured. Please update your credentials in email-service.js'
            };
        }

        try {
            const testLink = `${window.location.origin}/verify-email.html?token=TEST_TOKEN&userId=TEST_USER`;
            
            const result = await this.sendVerificationEmail({
                toEmail: testEmail,
                toName: 'Test User',
                verificationLink: testLink
            });

            if (result.success) {
                return {
                    success: true,
                    message: '✅ Test email sent successfully! Check your inbox.'
                };
            } else {
                return {
                    success: false,
                    message: `❌ Test failed: ${result.message}`
                };
            }
        } catch (error) {
            return {
                success: false,
                message: `❌ Test failed: ${error.message}`
            };
        }
    }
}

// Auto-initialize when module loads (if EmailJS SDK is present)
if (typeof emailjs !== 'undefined') {
    EmailService.initialize();
}
