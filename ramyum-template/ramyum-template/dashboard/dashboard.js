/*
 * RAM-YUM Template - Dashboard JavaScript
 * Customize functionality as needed
 */

// Logout function
function logout() {
    if (confirm('Are you sure you want to logout?')) {
        // Clear any stored session data
        localStorage.removeItem('username');
        
        // Redirect to login page
        window.location.href = '../index.html';
    }
}

// Toggle sidebar sections
function toggleSection(header) {
    const section = header.parentElement;
    section.classList.toggle('collapsed');
}

// Initialize on page load
document.addEventListener('DOMContentLoaded', function() {
    // Initialize Lucide icons
    lucide.createIcons();
    
    // Add click handlers for sidebar links with "#"
    const navItems = document.querySelectorAll('.nav-item');
    navItems.forEach(item => {
        const link = item.querySelector('.nav-link');
        const href = link ? link.getAttribute('href') : null;
        
        // Only add "coming soon" for placeholder links
        if (href === '#') {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                alert('This feature is coming soon!');
            });
        }
    });
    
    // Check if user is logged in (optional)
    checkAuth();
});

// Optional: Check authentication
function checkAuth() {
    const username = localStorage.getItem('username');
    
    // If you want to enforce login, uncomment this:
    // if (!username) {
    //     window.location.href = '../index.html';
    // }
    
    // Update user info in header if available
    if (username) {
        const userInfoElement = document.querySelector('.user-info');
        if (userInfoElement) {
            userInfoElement.textContent = `Welcome, ${username}!`;
        }
    }
}

// Utility: Show notification (you can customize this)
function showNotification(message, type = 'info') {
    // Simple alert for now - you can replace with a better notification system
    alert(message);
}

// Utility: Format date
function formatDate(date) {
    const options = { 
        weekday: 'long', 
        year: 'numeric', 
        month: 'long', 
        day: 'numeric' 
    };
    return new Date(date).toLocaleDateString('en-US', options);
}

// Example: Add current date to page (if you have a date element)
function updateCurrentDate() {
    const dateElement = document.getElementById('currentDate');
    if (dateElement) {
        dateElement.textContent = formatDate(new Date());
    }
}

// Call this if you want to show current date
updateCurrentDate();
