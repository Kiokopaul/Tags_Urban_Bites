<?php
// config/mpesa_config.php

// M-Pesa API Credentials (Sandbox for testing)
define('MPESA_ENVIRONMENT', 'sandbox'); // 'sandbox' or 'production'

// Business Shortcode
define('MPESA_BUSINESS_SHORTCODE', '174379'); // Sandbox test shortcode
define('MPESA_PASSKEY', 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919'); // Sandbox passkey

// API URLs
if (MPESA_ENVIRONMENT === 'sandbox') {
    define('MPESA_API_URL', 'https://sandbox.safaricom.co.ke');
    define('MPESA_CONSUMER_KEY', 'YOUR_SANDBOX_CONSUMER_KEY'); // Replace with your sandbox key
    define('MPESA_CONSUMER_SECRET', 'YOUR_SANDBOX_CONSUMER_SECRET'); // Replace with your sandbox secret
} else {
    define('MPESA_API_URL', 'https://api.safaricom.co.ke');
    define('MPESA_CONSUMER_KEY', 'YOUR_PRODUCTION_CONSUMER_KEY');
    define('MPESA_CONSUMER_SECRET', 'YOUR_PRODUCTION_CONSUMER_SECRET');
}

// Callback URLs
define('MPESA_CALLBACK_URL', APP_URL . '/mpesa/callback.php');
define('MPESA_TIMEOUT_URL', APP_URL . '/mpesa/timeout.php');
define('MPESA_RESULT_URL', APP_URL . '/mpesa/result.php');

// Account Reference
define('MPESA_ACCOUNT_REFERENCE', 'TAG\'S URBAN');
define('MPESA_TRANSACTION_DESC', 'Food Payment');
?>