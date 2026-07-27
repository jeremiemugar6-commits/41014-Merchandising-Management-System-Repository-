/**
 * Password Migration Utility
 * Converts old base64 passwords to secure hashed passwords with salt
 */

import { Security } from './security.js';

export class PasswordMigration {
    
    /**
     * Check if database needs password migration
     * @returns {boolean}
     */
    static needsMigration() {
        const db = JSON.parse(localStorage.getItem('ramYumDB') || '{}');
        if (!db.users || db.users.length === 0) return false;
        
        // Check if any user has the old password format (no salt field)
        return db.users.some(user => !user.passwordSalt);
    }

    /**
     * Migrate all passwords in the database
     * @returns {Promise<{success: boolean, migratedCount: number, errors: Array}>}
     */
    static async migrateAllPasswords() {
        const db = JSON.parse(localStorage.getItem('ramYumDB') || '{}');
        
        if (!db.users || db.users.length === 0) {
            return { success: false, migratedCount: 0, errors: ['No users found'] };
        }

        const errors = [];
        let migratedCount = 0;

        for (const user of db.users) {
            // Skip if already migrated
            if (user.passwordSalt) {
                continue;
            }

            try {
                // Decode the old base64 password to get the plain text
                const plainPassword = atob(user.password);
                
                // Hash the password with a new salt
                const { hash, salt } = await Security.hashPassword(plainPassword);
                
                // Update user record
                user.passwordHash = hash;
                user.passwordSalt = salt;
                delete user.password; // Remove old password field
                
                migratedCount++;
                
                Security.logSecurityEvent('PASSWORD_MIGRATION', {
                    userId: user.id,
                    username: user.username
                });
                
            } catch (error) {
                errors.push(`Failed to migrate user ${user.username}: ${error.message}`);
            }
        }

        // Save the updated database
        localStorage.setItem('ramYumDB', JSON.stringify(db));
        
        return {
            success: errors.length === 0,
            migratedCount,
            errors
        };
    }

    /**
     * Initialize database with secure passwords (for new installations)
     * @param {Array} users - Array of user objects with plain passwords
     * @returns {Promise<Array>} - Users with hashed passwords
     */
    static async initializeSecureUsers(users) {
        const secureUsers = [];
        
        for (const user of users) {
            const { hash, salt } = await Security.hashPassword(user.password);
            
            secureUsers.push({
                ...user,
                passwordHash: hash,
                passwordSalt: salt,
                password: undefined // Remove plain password
            });
        }
        
        return secureUsers;
    }
}
