/*
 * RAM-YUM Template - Login Script
 * Customize the login logic as needed
 */

document.getElementById('loginForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const username = document.getElementById('username').value;
    const password = document.getElementById('password').value;
    const remember = document.getElementById('remember').checked;
    
    // TODO: Replace with your actual authentication logic
    // This is just a demo - DO NOT use in production!
    
    if (username && password) {
        // Example: Simple validation (CHANGE THIS!)
        if (username === 'admin' && password === 'admin') {
            // Store user info if "Remember me" is checked
            if (remember) {
                localStorage.setItem('username', username);
            }
            
            // Redirect to dashboard
            window.location.href = 'dashboard/dashboard.html';
        } else {
            alert('Invalid username or password!');
        }
    } else {
        alert('Please fill in all fields!');
    }
});

// Check if user is already logged in (from "Remember me")
window.addEventListener('load', function() {
    const savedUsername = localStorage.getItem('username');
    if (savedUsername) {
        document.getElementById('username').value = savedUsername;
        document.getElementById('remember').checked = true;
    }
});

// Clear "Remember me" on forgot password click
document.querySelector('.forgot').addEventListener('click', function(e) {
    e.preventDefault();
    
    // TODO: Add your forgot password logic here
    alert('Forgot password functionality - implement your own logic!');
    
    // Optional: Clear saved credentials
    // localStorage.removeItem('username');
});
