import { store } from '../../assets/js/store.js';
import { toast } from '../../assets/js/components/toast.js';
import { modal } from '../../assets/js/components/modal.js';
import { DataService } from '../../assets/js/utils/data-service.js';
import { DataTable } from '../../assets/js/components/table.js';
import { Validator } from '../../assets/js/utils/validator.js';
import { Security } from '../../assets/js/utils/security.js';
import { EmailService } from '../../assets/js/utils/email-service.js';

const dataService = new DataService();

// --- RENDER FUNCTION ---
export async function renderSettings() {
    const container = document.getElementById('appContent');
    const user = store.getState().user;
    const userRole = store.getState().role;

    container.innerHTML = `
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:26px; flex-wrap:wrap; gap:16px; background:var(--bg-card); padding:22px 26px; border-radius:12px; border:1px solid var(--border-color); box-shadow:var(--shadow-sm);">
            <div>
                <h1 class="page-title">System Settings</h1>
                <p class="page-subtitle">Manage your profile, theme, and security preferences.</p>
            </div>
        </div>

        <div style="display:flex; gap:8px; margin-bottom:20px; border-bottom:1px solid var(--border-color); padding-bottom:12px;">
            <button class="settings-tab active" data-tab="general" style="padding:8px 16px; background:transparent; border:none; border-bottom:2px solid var(--primary-red); color:var(--primary-red); font-weight:500; cursor:pointer;">General</button>
            <button class="settings-tab" data-tab="profile" style="padding:8px 16px; background:transparent; border:none; color:var(--text-secondary); cursor:pointer;">Profile</button>
            <button class="settings-tab" data-tab="security" style="padding:8px 16px; background:transparent; border:none; color:var(--text-secondary); cursor:pointer;">Security</button>
            ${userRole === 'admin' ? `
                <button class="settings-tab" data-tab="users" style="padding:8px 16px; background:transparent; border:none; color:var(--text-secondary); cursor:pointer;">Users</button>
                <button class="settings-tab" data-tab="security-logs" style="padding:8px 16px; background:transparent; border:none; color:var(--text-secondary); cursor:pointer;">Security Logs</button>
            ` : ''}
        </div>

        <div id="settingsContent">
            ${renderGeneralTab(userRole)}
        </div>
    `;

    // Attach Tab Event Listeners
    document.querySelectorAll('.settings-tab').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            document.querySelectorAll('.settings-tab').forEach(b => {
                b.style.borderBottom = 'none';
                b.style.color = 'var(--text-secondary)';
                b.classList.remove('active');
            });
            
            const target = e.target;
            target.style.borderBottom = '2px solid var(--primary-red)';
            target.style.color = 'var(--primary-red)';
            target.classList.add('active');

            const tab = target.dataset.tab;
            const contentContainer = document.getElementById('settingsContent');

            if (tab === 'general') {
                contentContainer.innerHTML = renderGeneralTab(userRole);
                attachGeneralEvents();
            } else if (tab === 'profile') {
                contentContainer.innerHTML = renderProfileTab(user);
                attachProfileEvents();
            } else if (tab === 'security') {
                contentContainer.innerHTML = renderSecurityTab();
                attachSecurityEvents();
            } else if (tab === 'users') {
                contentContainer.innerHTML = renderUsersTab();
                await loadUsers();
            } else if (tab === 'security-logs') {
                contentContainer.innerHTML = renderSecurityLogsTab();
                loadSecurityLogs();
            }
        });
    });

    // Initial attachment of events for General tab
    attachGeneralEvents();
}

// --- TAB RENDERERS ---

function renderGeneralTab(role) {
    const currentTheme = localStorage.getItem('theme') || 'light';
    return `
        <div class="card" style="padding:24px;">
            <h3 style="margin-bottom:16px;">Application Settings</h3>
            
            <div style="display:grid; gap:20px;">
                <div style="display:flex; justify-content:space-between; align-items:center; padding:16px; border:1px solid var(--border-color); border-radius:8px;">
                    <div>
                        <h4 style="font-size:1rem; margin-bottom:4px;">Dark Mode</h4>
                        <p style="color:var(--text-secondary); font-size:0.9rem;">Toggle the application theme between light and dark.</p>
                    </div>
                    <label style="position:relative; display:inline-block; width:50px; height:26px;">
                        <input type="checkbox" id="themeToggleSettings" ${currentTheme === 'dark' ? 'checked' : ''} style="opacity:0; width:0; height:0;">
                        <span style="position:absolute; cursor:pointer; top:0; left:0; right:0; bottom:0; background-color:${currentTheme === 'dark' ? '#B91C1C' : '#ccc'}; transition:.4s; border-radius:34px;"></span>
                        <span style="position:absolute; content:''; height:20px; width:20px; left:${currentTheme === 'dark' ? '26px' : '3px'}; bottom:3px; background-color:white; transition:.4s; border-radius:50%;"></span>
                    </label>
                </div>

                ${role === 'admin' ? `
                <div style="display:flex; justify-content:space-between; align-items:center; padding:16px; border:1px solid var(--border-color); border-radius:8px;">
                    <div>
                        <h4 style="font-size:1rem; margin-bottom:4px;">System Diagnostics</h4>
                        <p style="color:var(--text-secondary); font-size:0.9rem;">Check database status and reset seed data.</p>
                    </div>
                    <button id="resetDatabaseBtn" style="background:#EF4444; color:white; border:none; padding:8px 16px; border-radius:6px; cursor:pointer; font-weight:500;">Reset System</button>
                </div>` : ''}
            </div>
        </div>
    `;
}

function renderProfileTab(user) {
    return `
        <div class="card" style="padding:24px;">
            <h3 style="margin-bottom:16px;">Profile Information</h3>
            
            <div style="display:grid; gap:20px; max-width:500px;">
                <div style="display:flex; align-items:center; gap:20px;">
                    <div style="width:80px; height:80px; border-radius:50%; overflow:hidden; border:2px solid var(--border-color); background:#E5E7EB; display:flex; align-items:center; justify-content:center; position:relative;">
                        <img id="settingsProfilePreview" src="${user.profilePicture || ''}" style="width:100%; height:100%; object-fit:cover; ${user.profilePicture ? '' : 'display:none;'}">
                        <span id="settingsProfilePlaceholder" style="font-size:32px; color:#6B7280; ${user.profilePicture ? 'display:none;' : ''}">${user.name ? user.name.charAt(0).toUpperCase() : 'U'}</span>
                    </div>
                    <div>
                        <button id="changeProfilePicBtn" style="background:var(--bg-gray); border:1px solid var(--border-color); padding:8px 16px; border-radius:6px; cursor:pointer; font-weight:500;">Change Photo</button>
                        <input type="file" id="settingsImageInput" accept="image/*" style="display:none;">
                    </div>
                </div>

                <div>
                    <label style="display:block; font-weight:500; margin-bottom:4px;">Display Name</label>
                    <input type="text" id="settingsNameInput" value="${user.name || ''}" class="form-input" style="max-width:300px;">
                </div>

                <div>
                    <label style="display:block; font-weight:500; margin-bottom:4px;">Role</label>
                    <input type="text" value="${user.role || 'staff'}" class="form-input" disabled style="max-width:300px; background:var(--bg-gray);">
                </div>

                <button id="saveProfileBtn" style="margin-top:8px; background:#B91C1C; color:white; padding:10px 20px; border:none; border-radius:6px; cursor:pointer; font-weight:500; max-width:150px;">Save Changes</button>
            </div>
        </div>
    `;
}

function renderSecurityTab() {
    return `
        <div class="card" style="padding:24px;">
            <h3 style="margin-bottom:16px;">Security & Access</h3>
            
            <div style="display:grid; gap:20px; max-width:500px;">
                <div style="padding:16px; border:1px solid var(--border-color); border-radius:8px;">
                    <h4 style="font-size:1rem; margin-bottom:4px;">🔒 Security Features Enabled</h4>
                    <ul style="color:var(--text-secondary); font-size:0.9rem; margin-top:8px; list-style:none; padding-left:0;">
                        <li style="margin-bottom:4px;">✓ Password hashing with SHA-256 + Salt</li>
                        <li style="margin-bottom:4px;">✓ Session token encryption</li>
                        <li style="margin-bottom:4px;">✓ Brute force protection (5 attempts, 15 min lockout)</li>
                        <li style="margin-bottom:4px;">✓ XSS/CSRF protection</li>
                        <li style="margin-bottom:4px;">✓ Session fingerprinting</li>
                        <li style="margin-bottom:4px;">✓ Security audit logging</li>
                    </ul>
                </div>

                <div style="padding:16px; border:1px solid var(--border-color); border-radius:8px;">
                    <h4 style="font-size:1rem; margin-bottom:4px;">Session Information</h4>
                    <p style="color:var(--text-secondary); font-size:0.9rem;">Current session will expire after 30 minutes of inactivity.</p>
                </div>

                <div style="padding:16px; border:1px solid var(--border-color); border-radius:8px;">
                    <h4 style="font-size:1rem; margin-bottom:4px;">Account Actions</h4>
                    <div style="display:flex; gap:12px; margin-top:8px; flex-wrap:wrap;">
                        <button id="changePasswordBtn" style="background:var(--bg-gray); border:1px solid var(--border-color); padding:8px 16px; border-radius:6px; cursor:pointer; font-weight:500;">Change Password</button>
                        <button id="logoutEverywhereBtn" style="background:#EF4444; color:white; border:none; padding:8px 16px; border-radius:6px; cursor:pointer; font-weight:500;">Logout Everywhere</button>
                        <button id="clearLoginAttemptsBtn" style="background:#F59E0B; color:white; border:none; padding:8px 16px; border-radius:6px; cursor:pointer; font-weight:500;">Clear Login Blocks</button>
                    </div>
                </div>
            </div>
        </div>
    `;
}

function renderUsersTab() {
    return `
        <div class="card" style="padding:24px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:16px;">
                <div>
                    <h3 style="margin-bottom:4px;">User Accounts</h3>
                    <p style="color:var(--text-secondary); font-size:0.9rem;">Only administrators can create new user accounts.</p>
                </div>
                <button id="addUserBtn" style="background:var(--primary-red); color:white; padding:10px 20px; border:none; border-radius:8px; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:8px;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                    Add User
                </button>
            </div>
            <div id="userTableContainer"></div>
        </div>
    `;
}

// --- EVENT ATTACHMENT FUNCTIONS ---

function attachGeneralEvents() {
    // Theme Toggle
    const themeSwitch = document.getElementById('themeToggleSettings');
    if (themeSwitch) {
        themeSwitch.addEventListener('change', () => {
            const isChecked = themeSwitch.checked;
            const nextTheme = isChecked ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', nextTheme);
            localStorage.setItem('theme', nextTheme);
            toast.show(`Theme switched to ${nextTheme}.`, 'info');
            
            // Update the slider styles manually to reflect immediate change
            const sliderSpan = themeSwitch.nextElementSibling;
            const circleSpan = sliderSpan.nextElementSibling;
            if(isChecked) {
                sliderSpan.style.backgroundColor = '#B91C1C';
                circleSpan.style.left = '26px';
            } else {
                sliderSpan.style.backgroundColor = '#ccc';
                circleSpan.style.left = '3px';
            }
        });
    }

    // Reset Database (Admin Only)
    const resetBtn = document.getElementById('resetDatabaseBtn');
    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            if (confirm("Are you sure you want to reset the database to its initial seed state? ALL current data will be lost!")) {
                localStorage.removeItem('ramYumDB');
                localStorage.removeItem('ramYumSession');
                toast.show('Database reset. Redirecting to login...', 'info');
                setTimeout(() => {
                    window.location.href = 'index.html';
                }, 1000);
            }
        });
    }
}

function attachProfileEvents() {
    const user = store.getState().user;
    if (!user) return;

    // Change Picture button triggers file input
    const changePicBtn = document.getElementById('changeProfilePicBtn');
    const fileInput = document.getElementById('settingsImageInput');
    
    if (changePicBtn && fileInput) {
        changePicBtn.addEventListener('click', () => fileInput.click());
        
        fileInput.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = (ev) => {
                    const preview = document.getElementById('settingsProfilePreview');
                    const placeholder = document.getElementById('settingsProfilePlaceholder');
                    if(preview && placeholder) {
                        preview.src = ev.target.result;
                        preview.style.display = 'block';
                        placeholder.style.display = 'none';
                    }
                };
                reader.readAsDataURL(file);
            }
        });
    }

    // Save Profile
    const saveBtn = document.getElementById('saveProfileBtn');
    if (saveBtn) {
        saveBtn.addEventListener('click', async () => {
            const newName = document.getElementById('settingsNameInput').value.trim();
            const previewImg = document.getElementById('settingsProfilePreview');
            let newImage = user.profilePicture || '';

            // If the user changed the image, it's already in the preview src
            if (previewImg.src && previewImg.src.startsWith('data:image')) {
                newImage = previewImg.src;
            }

            if (!newName) {
                toast.show('Name cannot be empty.', 'error');
                return;
            }

            // Update Database
            const db = JSON.parse(localStorage.getItem('ramYumDB'));
            const userIndex = db.users.findIndex(u => u.id === user.id);
            if (userIndex !== -1) {
                db.users[userIndex].name = newName;
                db.users[userIndex].profilePicture = newImage;
                localStorage.setItem('ramYumDB', JSON.stringify(db));

                // Update Store globally
                store.dispatch({ 
                    user: { ...user, name: newName, profilePicture: newImage } 
                });

                toast.show('Profile updated successfully!', 'success');
            }
        });
    }
}

function attachSecurityEvents() {
    // Change Password
    const changePassBtn = document.getElementById('changePasswordBtn');
    if (changePassBtn) {
        changePassBtn.addEventListener('click', () => {
            const formHTML = `
                <form id="changePassForm" style="display:grid; gap:16px;">
                    <div>
                        <label style="display:block; font-weight:500; margin-bottom:4px;">New Password *</label>
                        <input type="password" id="newPassInput" class="form-input" placeholder="Min. 8 characters" required>
                        <p style="font-size:0.8rem; color:var(--text-secondary); margin-top:4px;">Must include uppercase, lowercase, numbers, and special characters</p>
                    </div>
                    <div>
                        <label style="display:block; font-weight:500; margin-bottom:4px;">Confirm New Password *</label>
                        <input type="password" id="confirmPassInput" class="form-input" required>
                    </div>
                </form>
            `;

            modal.open('Change Password', formHTML, {
                confirmText: 'Update Password',
                onConfirm: async () => {
                    const newPass = document.getElementById('newPassInput').value.trim();
                    const confirmPass = document.getElementById('confirmPassInput').value.trim();

                    // Check password strength
                    const strengthCheck = Security.checkPasswordStrength(newPass);
                    if (!strengthCheck.valid) {
                        toast.show(strengthCheck.message, 'error');
                        return;
                    }
                    
                    if (newPass !== confirmPass) {
                        toast.show('Passwords do not match.', 'error');
                        return;
                    }

                    // Update Database with hashed password
                    const user = store.getState().user;
                    const { hash, salt } = await Security.hashPassword(newPass);
                    
                    const db = JSON.parse(localStorage.getItem('ramYumDB'));
                    const userIndex = db.users.findIndex(u => u.id === user.id);
                    if (userIndex !== -1) {
                        db.users[userIndex].passwordHash = hash;
                        db.users[userIndex].passwordSalt = salt;
                        delete db.users[userIndex].password; // Remove old password field if exists
                        localStorage.setItem('ramYumDB', JSON.stringify(db));
                        
                        Security.logSecurityEvent('PASSWORD_CHANGED', {
                            userId: user.id,
                            username: user.username
                        });
                        
                        toast.show('Password updated successfully! Please log in again.', 'success');
                        modal.close();
                        setTimeout(() => {
                            localStorage.removeItem('ramYumSession');
                            window.location.href = 'index.html';
                        }, 1500);
                    }
                }
            });
        });
    }

    // Logout Everywhere
    const logoutEverywhereBtn = document.getElementById('logoutEverywhereBtn');
    if (logoutEverywhereBtn) {
        logoutEverywhereBtn.addEventListener('click', () => {
            if (confirm("This will log you out from all devices. Continue?")) {
                const user = store.getState().user;
                Security.logSecurityEvent('LOGOUT_ALL_SESSIONS', {
                    userId: user?.id,
                    username: user?.username
                });
                
                localStorage.removeItem('ramYumSession');
                sessionStorage.clear();
                store.dispatch({ isAuthenticated: false, user: null, role: null });
                toast.show('Logged out from everywhere.', 'info');
                setTimeout(() => window.location.href = 'index.html', 500);
            }
        });
    }

    // Clear Login Attempts (Admin feature)
    const clearBlocksBtn = document.getElementById('clearLoginAttemptsBtn');
    if (clearBlocksBtn) {
        clearBlocksBtn.addEventListener('click', () => {
            if (confirm("Clear all login attempt tracking and unlock all accounts?")) {
                // Remove all login_attempts_* entries
                const keysToRemove = [];
                for (let i = 0; i < localStorage.length; i++) {
                    const key = localStorage.key(i);
                    if (key.startsWith('login_attempts_')) {
                        keysToRemove.push(key);
                    }
                }
                keysToRemove.forEach(key => localStorage.removeItem(key));
                
                Security.logSecurityEvent('ADMIN_CLEARED_LOGIN_BLOCKS', {
                    userId: store.getState().user?.id,
                    clearedCount: keysToRemove.length
                });
                
                toast.show(`Cleared ${keysToRemove.length} login blocks.`, 'success');
            }
        });
    }
}

// --- USER MANAGEMENT (ADMIN ONLY) ---

let currentUsers = [];
let userTable = null;

async function loadUsers() {
    // Guard: only admins may view or manage user accounts
    if (store.getState().role !== 'admin') return;

    try {
        currentUsers = await dataService.findAll('users');
        renderUserTable();
        document.getElementById('addUserBtn')?.addEventListener('click', () => openUserForm());
    } catch (error) {
        toast.show('Failed to load user accounts.', 'error');
        console.error(error);
    }
}

function renderUserTable() {
    const container = document.getElementById('userTableContainer');
    if (!container) return;

    // Guard: if a previous DataTable instance's container was detached
    // (e.g. user navigated away and back), rebuild it fresh.
    if (userTable && !document.body.contains(userTable.container)) {
        userTable = null;
    }

    const currentUserId = store.getState().user?.id;

    const columns = [
        { key: 'name', label: 'Full Name' },
        { key: 'username', label: 'Username' },
        { key: 'email', label: 'Email' },
        { key: 'role', label: 'Role' },
        { key: 'status', label: 'Status' },
        { key: 'actions', label: 'Actions' }
    ];

    const roleColors = { admin: '#B91C1C', manager: '#D97706', staff: '#3B82F6' };

    const formattedData = currentUsers.map(u => ({
        ...u,
        role: `<span style="background:${roleColors[u.role] || '#6B7280'}22; color:${roleColors[u.role] || '#6B7280'}; padding:4px 10px; border-radius:999px; font-size:0.8rem; font-weight:600; text-transform:capitalize;">${u.role}</span>`,
        status: u.verified === false 
            ? `<span style="background:#FEF3C7; color:#92400E; padding:4px 10px; border-radius:999px; font-size:0.8rem; font-weight:600;">⚠ Unverified</span>`
            : `<span style="background:#D1FAE5; color:#065F46; padding:4px 10px; border-radius:999px; font-size:0.8rem; font-weight:600;">✓ Verified</span>`,
        actions: u.verified === false 
            ? `<button onclick="window.manuallyVerifyUser('${u.id}')" style="background:#10B981; color:white; border:none; padding:4px 12px; border-radius:4px; cursor:pointer; font-size:0.85rem; font-weight:500;">Verify Now</button>`
            : ''
    }));

    if (!userTable) {
        userTable = new DataTable('userTableContainer', columns, formattedData, {
            actions: true,
            onEdit: (rowData) => openUserForm(currentUsers.find(u => u.id === rowData.id)),
            onDelete: (rowData) => {
                if (rowData.id === currentUserId) {
                    toast.show("You can't delete your own account while logged in.", 'error');
                    return;
                }
                confirmDeleteUser(currentUsers.find(u => u.id === rowData.id));
            }
        });
    } else {
        userTable.updateData(formattedData);
    }
}

// --- MANUALLY VERIFY USER (ADMIN ACTION) ---
window.manuallyVerifyUser = async function(userId) {
    if (!confirm('Manually verify this user\'s email address?')) {
        return;
    }
    
    try {
        const db = JSON.parse(localStorage.getItem('ramYumDB'));
        const userIndex = db.users.findIndex(u => u.id === userId);
        
        if (userIndex !== -1) {
            db.users[userIndex].verified = true;
            db.users[userIndex].verifiedAt = new Date().toISOString();
            db.users[userIndex].verifiedBy = 'admin';
            localStorage.setItem('ramYumDB', JSON.stringify(db));
            
            // Clear pending verification
            Security.clearPendingVerification(userId);
            
            Security.logSecurityEvent('ADMIN_MANUAL_EMAIL_VERIFICATION', {
                userId: userId,
                verifiedBy: store.getState().user?.username
            });
            
            toast.show('User email verified successfully!', 'success');
            currentUsers = await dataService.findAll('users');
            renderUserTable();
        }
    } catch (error) {
        toast.show('Failed to verify user.', 'error');
        console.error(error);
    }
};

// --- CRUD: USER FORM (ADD / EDIT) ---
function openUserForm(existingUser = null) {
    const isEdit = !!existingUser;
    const title = isEdit ? `Edit User: ${existingUser.name}` : 'Add New User';

    const formHTML = `
        <form id="userForm" style="display:grid; gap:16px;">
            <div>
                <label style="display:block; font-weight:500; margin-bottom:4px;">Full Name *</label>
                <input type="text" id="u_name" value="${isEdit ? existingUser.name : ''}" class="form-input" placeholder="e.g. Juan Dela Cruz" required>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">
                <div>
                    <label style="display:block; font-weight:500; margin-bottom:4px;">Email Address *</label>
                    <input type="email" id="u_email" value="${isEdit ? existingUser.email : ''}" class="form-input" placeholder="name@ramyum.com" required>
                </div>
                <div>
                    <label style="display:block; font-weight:500; margin-bottom:4px;">Username *</label>
                    <input type="text" id="u_username" value="${isEdit ? existingUser.username : ''}" class="form-input" placeholder="Choose a username" required>
                </div>
            </div>

            <div>
                <label style="display:block; font-weight:500; margin-bottom:4px;">Role *</label>
                <select id="u_role" class="form-input">
                    <option value="staff" ${isEdit && existingUser.role === 'staff' ? 'selected' : ''}>Staff</option>
                    <option value="manager" ${isEdit && existingUser.role === 'manager' ? 'selected' : ''}>Manager</option>
                    <option value="admin" ${isEdit && existingUser.role === 'admin' ? 'selected' : ''}>Administrator</option>
                </select>
            </div>

            <div>
                <label style="display:block; font-weight:500; margin-bottom:4px;">${isEdit ? 'Reset Password (leave blank to keep current)' : 'Temporary Password *'}</label>
                <input type="password" id="u_password" class="form-input" placeholder="8+ chars, uppercase, lowercase, number" ${isEdit ? '' : 'required'}>
            </div>
        </form>
    `;

    modal.open(title, formHTML, {
        confirmText: isEdit ? 'Update User' : 'Add User',
        onConfirm: async () => {
            const name = document.getElementById('u_name').value.trim();
            const email = document.getElementById('u_email').value.trim();
            const username = document.getElementById('u_username').value.trim();
            const role = document.getElementById('u_role').value;
            const password = document.getElementById('u_password').value.trim();

            const rules = { name: 'required', email: 'required|email', username: 'required' };
            const validation = Validator.validateForm({ name, email, username }, rules);
            if (!validation.isValid) {
                toast.show(Object.values(validation.errors)[0], 'error');
                return;
            }

            if (!isEdit && !Validator.password(password)) {
                toast.show('Password must be 8+ chars, include uppercase, lowercase, and number.', 'error');
                return;
            }
            if (isEdit && password && !Validator.password(password)) {
                toast.show('Password must be 8+ chars, include uppercase, lowercase, and number.', 'error');
                return;
            }

            // Check for duplicate username / email (excluding self when editing)
            const usernameTaken = currentUsers.find(u => u.username === username && (!isEdit || u.id !== existingUser.id));
            if (usernameTaken) {
                toast.show('That username is already taken.', 'error');
                return;
            }
            const emailTaken = currentUsers.find(u => u.email === email && (!isEdit || u.id !== existingUser.id));
            if (emailTaken) {
                toast.show('That email is already registered.', 'error');
                return;
            }

            const formData = { name, email, username, role };
            
            // Handle password (hash it for security)
            if (password) {
                const { hash, salt } = await Security.hashPassword(password);
                formData.passwordHash = hash;
                formData.passwordSalt = salt;
            }

            try {
                if (isEdit) {
                    // When editing, keep existing verified status unless explicitly changed
                    formData.verified = existingUser.verified;
                    await dataService.update('users', existingUser.id, formData);
                    toast.show('User account updated successfully!', 'success');
                } else {
                    // New users start as unverified
                    formData.verified = false;
                    const newUser = await dataService.create('users', formData);
                    
                    // Generate verification token
                    const verificationToken = Security.generateEmailVerificationToken(newUser.id, email);
                    Security.storePendingVerification(newUser.id, email, verificationToken);
                    
                    // Create verification link
                    const verificationLink = `${window.location.origin}/verify-email.html?token=${verificationToken}&userId=${newUser.id}`;
                    
                    // Try to send email via EmailJS
                    const emailResult = await EmailService.sendVerificationEmail({
                        toEmail: email,
                        toName: name,
                        verificationLink: verificationLink
                    });
                    
                    // Log the event
                    Security.logSecurityEvent('USER_CREATED_PENDING_VERIFICATION', {
                        userId: newUser.id,
                        username: username,
                        email: email,
                        createdBy: store.getState().user?.username,
                        emailSent: emailResult.success
                    });
                    
                    if (emailResult.success) {
                        // Email sent successfully
                        toast.show('User created! Verification email sent.', 'success');
                        
                        setTimeout(() => {
                            const successHTML = `
                                <div style="text-align:center;">
                                    <div style="width:60px; height:60px; margin:0 auto 16px; background:#D1FAE5; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:30px;">
                                        ✓
                                    </div>
                                    <h3 style="margin-bottom:12px; color:#065F46;">Verification Email Sent!</h3>
                                    <p style="margin-bottom:16px; color:var(--text-secondary);">
                                        A verification email has been sent to <strong>${email}</strong>
                                    </p>
                                    <p style="color:var(--text-secondary); font-size:0.9rem;">
                                        The user must click the verification link in their email before they can log in.
                                    </p>
                                </div>
                            `;
                            
                            modal.open('User Account Created', successHTML, {
                                confirmText: 'OK',
                                showCancel: false
                            });
                        }, 500);
                    } else if (emailResult.showLink) {
                        // Email service not configured, show link instead
                        toast.show('User created! Email service not configured.', 'warning');
                        
                        setTimeout(() => {
                            const instructionsHTML = `
                                <div style="text-align:left;">
                                    <p style="margin-bottom:12px;">The user account has been created successfully. The user must verify their email before they can log in.</p>
                                    <p style="margin-bottom:12px; font-weight:600; color:#F59E0B;">⚠️ Email Service Not Configured</p>
                                    <p style="margin-bottom:12px; color:var(--text-secondary); font-size:0.9rem;">
                                        EmailJS is not set up. Please configure it in <code>email-service.js</code> or share this verification link manually:
                                    </p>
                                    <div style="background:var(--bg-gray); padding:12px; border-radius:6px; margin-bottom:12px; word-break:break-all; font-size:0.85rem; font-family:monospace;">
                                        ${verificationLink}
                                    </div>
                                    <p style="color:var(--text-secondary); font-size:0.9rem;">
                                        <strong>Recipient:</strong> ${email}
                                    </p>
                                </div>
                            `;
                            
                            modal.open('Email Verification Required', instructionsHTML, {
                                confirmText: 'Copy Link',
                                cancelText: 'Close',
                                onConfirm: () => {
                                    navigator.clipboard.writeText(verificationLink).then(() => {
                                        toast.show('Verification link copied to clipboard!', 'success');
                                    }).catch(() => {
                                        toast.show('Failed to copy link. Please copy manually.', 'error');
                                    });
                                }
                            });
                        }, 500);
                    } else {
                        // Email sending failed
                        toast.show('User created, but email failed to send.', 'warning');
                        
                        setTimeout(() => {
                            const errorHTML = `
                                <div style="text-align:left;">
                                    <p style="margin-bottom:12px;">The user account was created, but we couldn't send the verification email.</p>
                                    <p style="margin-bottom:12px; font-weight:600; color:#EF4444;">❌ Email Sending Failed</p>
                                    <p style="margin-bottom:12px; color:var(--text-secondary); font-size:0.9rem;">
                                        Error: ${emailResult.message}
                                    </p>
                                    <p style="margin-bottom:12px; color:var(--text-secondary); font-size:0.9rem;">
                                        You can manually share this verification link:
                                    </p>
                                    <div style="background:var(--bg-gray); padding:12px; border-radius:6px; margin-bottom:12px; word-break:break-all; font-size:0.85rem; font-family:monospace;">
                                        ${verificationLink}
                                    </div>
                                    <p style="color:var(--text-secondary); font-size:0.9rem;">
                                        <strong>Recipient:</strong> ${email}
                                    </p>
                                </div>
                            `;
                            
                            modal.open('Verification Link', errorHTML, {
                                confirmText: 'Copy Link',
                                cancelText: 'Close',
                                onConfirm: () => {
                                    navigator.clipboard.writeText(verificationLink).then(() => {
                                        toast.show('Verification link copied to clipboard!', 'success');
                                    }).catch(() => {
                                        toast.show('Failed to copy link. Please copy manually.', 'error');
                                    });
                                }
                            });
                        }, 500);
                    }
                }
                modal.close();
                await loadUsers();
            } catch (error) {
                toast.show('Failed to save user account.', 'error');
                console.error(error);
            }
        }
    });
}

// --- CRUD: DELETE CONFIRMATION ---
function confirmDeleteUser(rowData) {
    modal.open(
        `Remove ${rowData.name}?`,
        `<p style="color:var(--text-secondary);">Are you sure you want to remove <strong>${rowData.name}</strong>'s account? They will no longer be able to log in.</p>`,
        {
            confirmText: 'Remove User',
            onConfirm: async () => {
                try {
                    await dataService.delete('users', rowData.id);
                    toast.show('User account removed.', 'info');
                    modal.close();
                    await loadUsers();
                } catch (error) {
                    toast.show('Failed to remove user account.', 'error');
                }
            }
        }
    );
}


// --- SECURITY LOGS TAB (ADMIN ONLY) ---
function renderSecurityLogsTab() {
    return `
        <div class="card" style="padding:24px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:16px;">
                <div>
                    <h3 style="margin-bottom:4px;">Security Audit Logs</h3>
                    <p style="color:var(--text-secondary); font-size:0.9rem;">Monitor system security events and user activity.</p>
                </div>
                <button id="clearLogsBtn" style="background:#EF4444; color:white; border:none; padding:8px 16px; border-radius:6px; cursor:pointer; font-weight:500;">Clear All Logs</button>
            </div>
            
            <div style="margin-bottom:16px;">
                <input type="text" id="logSearch" placeholder="Search logs by event, user, or details..." class="form-input" style="max-width:400px;">
            </div>
            
            <div id="securityLogsContainer" style="max-height:600px; overflow-y:auto;">
                <!-- Logs will be rendered here -->
            </div>
        </div>
    `;
}

function loadSecurityLogs() {
    const logs = Security.getSecurityLogs(100);
    renderSecurityLogs(logs);
    
    // Search functionality
    document.getElementById('logSearch')?.addEventListener('input', (e) => {
        const searchTerm = e.target.value.toLowerCase();
        const filtered = logs.filter(log => {
            return log.event.toLowerCase().includes(searchTerm) ||
                   JSON.stringify(log.details).toLowerCase().includes(searchTerm) ||
                   log.timestamp.includes(searchTerm);
        });
        renderSecurityLogs(filtered);
    });
    
    // Clear logs button
    document.getElementById('clearLogsBtn')?.addEventListener('click', () => {
        if (confirm('Are you sure you want to clear all security logs? This action cannot be undone.')) {
            localStorage.removeItem('security_logs');
            Security.logSecurityEvent('ADMIN_CLEARED_SECURITY_LOGS', {
                userId: store.getState().user?.id
            });
            toast.show('Security logs cleared.', 'info');
            loadSecurityLogs();
        }
    });
}

function renderSecurityLogs(logs) {
    const container = document.getElementById('securityLogsContainer');
    if (!container) return;
    
    if (logs.length === 0) {
        container.innerHTML = `
            <div style="text-align:center; padding:40px; color:var(--text-secondary);">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin:0 auto 12px; display:block; opacity:0.3;">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                </svg>
                <p>No security logs found.</p>
            </div>
        `;
        return;
    }
    
    const eventIcons = {
        'LOGIN_SUCCESS': '✅',
        'LOGIN_FAILED': '❌',
        'LOGIN_BLOCKED_LOCKED_ACCOUNT': '🔒',
        'USER_LOGOUT': '👋',
        'PASSWORD_CHANGED': '🔑',
        'PASSWORD_MIGRATION': '🔄',
        'SYSTEM_PASSWORD_MIGRATION': '🔄',
        'ACCESS_DENIED_NO_SESSION': '⛔',
        'ACCESS_DENIED_INVALID_SESSION': '⛔',
        'ACCESS_DENIED_FINGERPRINT_MISMATCH': '🚨',
        'ACCESS_DENIED_USER_NOT_FOUND': '⛔',
        'PAGE_ACCESS': '📄',
        'LOGOUT_ALL_SESSIONS': '🚪',
        'ADMIN_CLEARED_LOGIN_BLOCKS': '🔓',
        'ADMIN_CLEARED_SECURITY_LOGS': '🗑️'
    };
    
    const eventColors = {
        'LOGIN_SUCCESS': '#10B981',
        'LOGIN_FAILED': '#EF4444',
        'LOGIN_BLOCKED_LOCKED_ACCOUNT': '#F59E0B',
        'USER_LOGOUT': '#6B7280',
        'PASSWORD_CHANGED': '#3B82F6',
        'ACCESS_DENIED_NO_SESSION': '#DC2626',
        'ACCESS_DENIED_INVALID_SESSION': '#DC2626',
        'ACCESS_DENIED_FINGERPRINT_MISMATCH': '#DC2626',
        'PAGE_ACCESS': '#10B981'
    };
    
    container.innerHTML = logs.map(log => {
        const icon = eventIcons[log.event] || '📋';
        const color = eventColors[log.event] || '#6B7280';
        const date = new Date(log.timestamp);
        const formattedDate = date.toLocaleString();
        
        return `
            <div style="padding:12px; border-bottom:1px solid var(--border-color); display:flex; gap:12px; align-items:start;">
                <div style="font-size:24px; line-height:1;">${icon}</div>
                <div style="flex:1;">
                    <div style="display:flex; justify-content:space-between; align-items:start; margin-bottom:4px;">
                        <strong style="color:${color};">${log.event.replace(/_/g, ' ')}</strong>
                        <span style="color:var(--text-secondary); font-size:0.85rem;">${formattedDate}</span>
                    </div>
                    <p style="color:var(--text-secondary); font-size:0.9rem; margin:0;">
                        ${formatLogDetails(log.details)}
                    </p>
                </div>
            </div>
        `;
    }).join('');
}

function formatLogDetails(details) {
    if (!details || Object.keys(details).length === 0) return 'No additional details';
    
    const parts = [];
    if (details.username) parts.push(`User: ${details.username}`);
    if (details.userId) parts.push(`ID: ${details.userId}`);
    if (details.role) parts.push(`Role: ${details.role}`);
    if (details.reason) parts.push(`Reason: ${details.reason}`);
    if (details.page) parts.push(`Page: ${details.page}`);
    if (details.attempts) parts.push(`Attempts: ${details.attempts}`);
    if (details.migratedCount !== undefined) parts.push(`Migrated: ${details.migratedCount}`);
    if (details.clearedCount !== undefined) parts.push(`Cleared: ${details.clearedCount}`);
    
    return parts.length > 0 ? parts.join(' | ') : JSON.stringify(details);
}
