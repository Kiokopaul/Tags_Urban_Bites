// assets/js/main.js

// Initialize AOS
AOS.init({ duration: 800, once: true });

// Constants (will be set from PHP in index.php)
const TAX_RATE = typeof window.TAX_RATE !== 'undefined' ? window.TAX_RATE : 0.16;
const CSRF_TOKEN = typeof window.CSRF_TOKEN !== 'undefined' ? window.CSRF_TOKEN : '';

// State Management
const AppState = {
    cart: [],
    menu: [],
    user: {
        isLoggedIn: false,
        name: 'Customer',
        phone: ''
    },
    // ... (include all AppState functions from index.php)
};

// Include all functions from index.php script section
// (loadMenuItems, renderMenuItems, toggleFoodItem, etc.)