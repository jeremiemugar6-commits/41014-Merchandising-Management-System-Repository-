/**
 * Security Utility Module
 * Provides encryption, hashing, token management, and security logging
 */

export class Security {
    
    // --- PASSWORD HASHING ---
    /**
     * Hash password with salt using SHA-256
     * @param {string} password - Plain text password
     * @param {string} salt - Optional salt (generated if not provided)
     * @returns {Promise<{hash: string, salt: string}>}
     */
    static async hashPassword(password, salt = null) {
        if (!salt) {
            salt = this.generateSalt();
        }
        
        const encoder = new TextEncoder();
        const data = encoder.encode(password + salt);
        const hashBuffer = await crypto.subtle.digest('SHA-256', data);
        const hashArray = Array.from(new Uint8Array(hashBuffer));
        const hash = hashArray.map(b => b.toString(16).padStart(2, '0')).join('');
        
        return { hash, salt };
    }

    /**
     * Verify password against hash and salt
     * @param {string} password - Plain text password to verify
     * @param {string} hash - Stored hash
     * @param {string} salt - Stored salt
     * @returns {Promise<boolean>}
     */
    static async verifyPassword(password, hash, salt) {
        const result = await this.hashPassword(password, salt);
        return result.hash === hash;
    }

    /**
     * Generate random salt
     * @returns {string}
     */
    static generateSalt() {
        const array = new Uint8Array(16);
        crypto.getRandomValues(array);
        return Array.from(array, b => b.toString(16).padStart(2, '0')).join('');
    }

    // --- SESSION TOKEN MANAGEMENT ---
    /**
     * Generate secure session token
     * @param {string} userId - User ID
     * @returns {string}
     */
    static generateSessionToken(userId) {
        const timestamp = Date.now();
        const random = crypto.getRandomValues(new Uint32Array(1))[0];
        const token = btoa(`${userId}:${timestamp}:${random}`);
        return token;
    }

    /**
     * Validate session token structure
     * @param {string} token - Token to validate
     * @returns {boolean}
     */
    static isValidTokenStructure(token) {
        try {
            const decoded = atob(token);
            const parts = decoded.split(':');
            return parts.length === 3 && !isNaN(parts[1]) && !isNaN(parts[2]);
        } catch {
            return false;
        }
    }

    // --- BRUTE FORCE PROTECTION ---
    /**
     * Track failed login attempts
     * @param {string} identifier - Username or IP
     * @returns {number} - Number of attempts
     */
    static recordFailedLogin(identifier) {
        const key = `login_attempts_${identifier}`;
        const attempts = JSON.parse(localStorage.getItem(key) || '{"count": 0, "timestamp": 0}');
        
        // Reset if more than 15 minutes have passed
        if (Date.now() - attempts.timestamp > 15 * 60 * 1000) {
            attempts.count = 0;
        }
        
        attempts.count++;
        attempts.timestamp = Date.now();
        localStorage.setItem(key, JSON.stringify(attempts));
        
        return attempts.count;
    }

    /**
     * Check if account is locked
     * @param {string} identifier - Username or IP
     * @returns {{locked: boolean, remainingTime: number}}
     */
    static isAccountLocked(identifier) {
        const key = `login_attempts_${identifier}`;
        const attempts = JSON.parse(localStorage.getItem(key) || '{"count": 0, "timestamp": 0}');
        
        const MAX_ATTEMPTS = 5;
        const LOCKOUT_DURATION = 15 * 60 * 1000; // 15 minutes
        
        if (attempts.count >= MAX_ATTEMPTS) {
            const timeSinceLock = Date.now() - attempts.timestamp;
            if (timeSinceLock < LOCKOUT_DURATION) {
                const remainingTime = Math.ceil((LOCKOUT_DURATION - timeSinceLock) / 1000 / 60);
                return { locked: true, remainingTime };
            } else {
                // Lockout expired, reset
                localStorage.removeItem(key);
                return { locked: false, remainingTime: 0 };
            }
        }
        
        return { locked: false, remainingTime: 0 };
    }

    /**
     * Clear login attempts (on successful login)
     * @param {string} identifier - Username or IP
     */
    static clearLoginAttempts(identifier) {
        const key = `login_attempts_${identifier}`;
        localStorage.removeItem(key);
    }

    // --- CSRF PROTECTION ---
    /**
     * Generate CSRF token
     * @returns {string}
     */
    static generateCSRFToken() {
        const array = new Uint8Array(32);
        crypto.getRandomValues(array);
        return Array.from(array, b => b.toString(16).padStart(2, '0')).join('');
    }

    /**
     * Store CSRF token in session
     * @param {string} token - CSRF token
     */
    static storeCSRFToken(token) {
        sessionStorage.setItem('csrf_token', token);
    }

    /**
     * Validate CSRF token
     * @param {string} token - Token to validate
     * @returns {boolean}
     */
    static validateCSRFToken(token) {
        const storedToken = sessionStorage.getItem('csrf_token');
        return storedToken === token;
    }

    // --- XSS PROTECTION ---
    /**
     * Enhanced HTML encoding
     * @param {string} str - String to encode
     * @returns {string}
     */
    static encodeHTML(str) {
        if (typeof str !== 'string') return str;
        
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#x27;',
            '/': '&#x2F;',
            '`': '&#x60;',
            '=': '&#x3D;'
        };
        
        return str.replace(/[&<>"'`=\/]/g, char => map[char]);
    }

    /**
     * Sanitize input to prevent script injection
     * @param {string} input - User input
     * @returns {string}
     */
    static sanitizeInput(input) {
        if (typeof input !== 'string') return input;
        
        // Remove script tags and event handlers
        let sanitized = input.replace(/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/gi, '');
        sanitized = sanitized.replace(/on\w+\s*=\s*["'][^"']*["']/gi, '');
        sanitized = sanitized.replace(/javascript:/gi, '');
        
        return this.encodeHTML(sanitized);
    }

    // --- PASSWORD STRENGTH VALIDATION ---
    /**
     * Check password strength
     * @param {string} password - Password to check
     * @returns {{valid: boolean, strength: string, message: string}}
     */
    static checkPasswordStrength(password) {
        const minLength = 8;
        const hasUpperCase = /[A-Z]/.test(password);
        const hasLowerCase = /[a-z]/.test(password);
        const hasNumbers = /\d/.test(password);
        const hasSpecialChar = /[!@#$%^&*(),.?":{}|<>]/.test(password);
        
        if (password.length < minLength) {
            return { valid: false, strength: 'weak', message: `Password must be at least ${minLength} characters long` };
        }
        
        let strength = 0;
        if (hasUpperCase) strength++;
        if (hasLowerCase) strength++;
        if (hasNumbers) strength++;
        if (hasSpecialChar) strength++;
        
        if (strength < 3) {
            return { 
                valid: false, 
                strength: 'weak', 
                message: 'Password must contain uppercase, lowercase, numbers, and special characters' 
            };
        }
        
        const strengthLevel = strength === 4 ? 'strong' : 'medium';
        return { valid: true, strength: strengthLevel, message: `Password strength: ${strengthLevel}` };
    }

    // --- SECURITY AUDIT LOGGING ---
    /**
     * Log security event
     * @param {string} event - Event type
     * @param {object} details - Event details
     */
    static logSecurityEvent(event, details = {}) {
        const log = {
            timestamp: new Date().toISOString(),
            event,
            details,
            userAgent: navigator.userAgent
        };
        
        const logs = JSON.parse(localStorage.getItem('security_logs') || '[]');
        logs.push(log);
        
        // Keep only last 100 logs
        if (logs.length > 100) {
            logs.shift();
        }
        
        localStorage.setItem('security_logs', JSON.stringify(logs));
    }

    /**
     * Get security logs
     * @param {number} limit - Number of logs to retrieve
     * @returns {Array}
     */
    static getSecurityLogs(limit = 50) {
        const logs = JSON.parse(localStorage.getItem('security_logs') || '[]');
        return logs.slice(-limit).reverse();
    }

    // --- SESSION VALIDATION ---
    /**
     * Validate session expiry and token integrity
     * @param {object} session - Session object
     * @returns {{valid: boolean, reason: string}}
     */
    static validateSession(session) {
        if (!session) {
            return { valid: false, reason: 'No session found' };
        }
        
        if (!session.token || !this.isValidTokenStructure(session.token)) {
            return { valid: false, reason: 'Invalid token structure' };
        }
        
        if (session.expires < Date.now()) {
            return { valid: false, reason: 'Session expired' };
        }
        
        // Check if session was created more than 24 hours ago (absolute timeout)
        const maxSessionAge = 24 * 60 * 60 * 1000; // 24 hours
        const sessionAge = Date.now() - (session.createdAt || 0);
        if (sessionAge > maxSessionAge) {
            return { valid: false, reason: 'Session too old' };
        }
        
        return { valid: true, reason: 'Valid session' };
    }

    // --- IP/FINGERPRINTING (Basic) ---
    /**
     * Generate browser fingerprint
     * @returns {string}
     */
    static generateFingerprint() {
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');
        ctx.textBaseline = 'top';
        ctx.font = '14px Arial';
        ctx.fillText('fingerprint', 2, 2);
        const canvasData = canvas.toDataURL();
        
        const fingerprint = {
            userAgent: navigator.userAgent,
            language: navigator.language,
            platform: navigator.platform,
            screenResolution: `${screen.width}x${screen.height}`,
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
            canvas: canvasData.slice(-50) // Last 50 chars of canvas fingerprint
        };
        
        return btoa(JSON.stringify(fingerprint));
    }

    /**
     * Validate request fingerprint
     * @param {string} storedFingerprint - Stored fingerprint
     * @returns {boolean}
     */
    static validateFingerprint(storedFingerprint) {
        try {
            const currentFingerprint = this.generateFingerprint();
            return currentFingerprint === storedFingerprint;
        } catch {
            return false;
        }
    }

    // --- EMAIL VERIFICATION ---
    /**
     * Generate email verification token
     * @param {string} userId - User ID
     * @param {string} email - User email
     * @returns {string}
     */
    static generateEmailVerificationToken(userId, email) {
        const timestamp = Date.now();
        const random = crypto.getRandomValues(new Uint32Array(2));
        const tokenData = `${userId}:${email}:${timestamp}:${random[0]}:${random[1]}`;
        return btoa(tokenData);
    }

    /**
     * Validate email verification token
     * @param {string} token - Verification token
     * @param {string} userId - Expected user ID
     * @param {string} email - Expected email
     * @returns {{valid: boolean, reason: string}}
     */
    static validateEmailVerificationToken(token, userId, email) {
        try {
            const decoded = atob(token);
            const parts = decoded.split(':');
            
            if (parts.length !== 5) {
                return { valid: false, reason: 'Invalid token structure' };
            }
            
            const [tokenUserId, tokenEmail, timestamp] = parts;
            
            // Check if user ID and email match
            if (tokenUserId !== userId || tokenEmail !== email) {
                return { valid: false, reason: 'Token does not match user' };
            }
            
            // Check if token is expired (24 hours)
            const tokenAge = Date.now() - parseInt(timestamp);
            const MAX_AGE = 24 * 60 * 60 * 1000; // 24 hours
            if (tokenAge > MAX_AGE) {
                return { valid: false, reason: 'Token expired' };
            }
            
            return { valid: true, reason: 'Valid token' };
        } catch {
            return { valid: false, reason: 'Invalid token format' };
        }
    }

    /**
     * Store pending verification
     * @param {string} userId - User ID
     * @param {string} email - User email
     * @param {string} token - Verification token
     */
    static storePendingVerification(userId, email, token) {
        const verification = {
            userId,
            email,
            token,
            createdAt: Date.now(),
            expiresAt: Date.now() + (24 * 60 * 60 * 1000) // 24 hours
        };
        localStorage.setItem(`email_verification_${userId}`, JSON.stringify(verification));
    }

    /**
     * Get pending verification
     * @param {string} userId - User ID
     * @returns {object|null}
     */
    static getPendingVerification(userId) {
        const verification = localStorage.getItem(`email_verification_${userId}`);
        if (!verification) return null;
        
        try {
            const parsed = JSON.parse(verification);
            // Check if expired
            if (Date.now() > parsed.expiresAt) {
                localStorage.removeItem(`email_verification_${userId}`);
                return null;
            }
            return parsed;
        } catch {
            return null;
        }
    }

    /**
     * Clear pending verification
     * @param {string} userId - User ID
     */
    static clearPendingVerification(userId) {
        localStorage.removeItem(`email_verification_${userId}`);
    }
}
