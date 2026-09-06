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
// ============================================================
// DRIVER MOBILE PORTAL
// Paste this at the BOTTOM of dashboard.js
// ============================================================

// ------------------------------------------------------------
// 1. SWITCH BETWEEN MOBILE DRIVER SCREENS
// Home / Trips / Details / History
// ------------------------------------------------------------
function showDriverScreen(screen) {

    // Hide/show the correct screen
    document.querySelectorAll(".driver-mobile-screen").forEach((el) => {
        el.classList.toggle(
            "active",
            el.dataset.driverScreen === screen
        );
    });

    // Update active icon in bottom navigation
    document.querySelectorAll(
        ".driver-bottom-nav [data-driver-nav]"
    ).forEach((btn) => {

        btn.classList.toggle(
            "active",
            btn.dataset.driverNav === screen
        );
    });

    // Go back to top when changing screen
    window.scrollTo({
        top: 0,
        behavior: "smooth"
    });

    // Reload Lucide icons
    if (window.lucide) {
        lucide.createIcons();
    }
}


// ------------------------------------------------------------
// 2. FILTER DRIVER TRIPS
// Active / Completed / All
// ------------------------------------------------------------
function filterDriverTrips(filter, button) {

    // Remove active style from all filter buttons
    document.querySelectorAll(
        ".driver-tab-row button"
    ).forEach((btn) => {
        btn.classList.remove("active");
    });

    // Add active style to clicked button
    if (button) {
        button.classList.add("active");
    }

    // Filter trip cards
    document.querySelectorAll(
        "#driverTripList [data-trip-kind]"
    ).forEach((card) => {

        const kind = card.dataset.tripKind;

        if (filter === "all" || kind === filter) {
            card.style.display = "";
        } else {
            card.style.display = "none";
        }
    });
}


// ------------------------------------------------------------
// 3. OPEN / CLOSE DRIVER MENU
// ------------------------------------------------------------
function toggleDriverSheet(forceOpen) {

    const sheet = document.getElementById("driverSheet");

    if (!sheet) {
        return;
    }

    let shouldOpen;

    if (typeof forceOpen === "boolean") {
        shouldOpen = forceOpen;
    } else {
        shouldOpen = !sheet.classList.contains("open");
    }

    sheet.classList.toggle("open", shouldOpen);

    // Prevent background scrolling
    document.body.style.overflow =
        shouldOpen ? "hidden" : "";
}


// ------------------------------------------------------------
// 4. OPEN REPORT INCIDENT MODAL
// ------------------------------------------------------------
function openMobileAccidentModal() {

    const modal =
        document.getElementById("mobileAccidentModal");

    if (!modal) {
        console.warn(
            "Mobile accident modal was not found."
        );
        return;
    }

    modal.classList.add("open");

    // Stop background from scrolling
    document.body.style.overflow = "hidden";

    // Reload icons inside modal
    if (window.lucide) {
        lucide.createIcons();
    }
}


// ------------------------------------------------------------
// 5. CLOSE REPORT INCIDENT MODAL
// ------------------------------------------------------------
function closeMobileAccidentModal() {

    const modal =
        document.getElementById("mobileAccidentModal");

    if (!modal) {
        return;
    }

    modal.classList.remove("open");

    document.body.style.overflow = "";
}


// ------------------------------------------------------------
// 6. CLOSE MENU / MODAL USING ESC KEY
// ------------------------------------------------------------
document.addEventListener("keydown", function (event) {

    if (event.key !== "Escape") {
        return;
    }

    closeMobileAccidentModal();

    toggleDriverSheet(false);
});


// ------------------------------------------------------------
// 7. INITIALIZE MOBILE DRIVER UI
// ------------------------------------------------------------
document.addEventListener(
    "DOMContentLoaded",
    function () {

        // Check if this is Driver Mobile Mode
        if (
            document.body.classList.contains(
                "mobile-driver-mode"
            )
        ) {

            // Default screen = Home
            showDriverScreen("home");

            // Initialize Lucide icons
            if (window.lucide) {
                lucide.createIcons();
            }
        }
    }
);