<?php
/**
 * Logout Endpoint
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/config/config.php';

logoutUser();

setFlash('info', 'You have been successfully signed out.');
redirect('login.php');
