<?php
session_start();

// Save remembered username before destroying session
$remembered_username = $_SESSION['username'] ?? '';

// Remove session data
$_SESSION = array();
session_destroy();

// Keep "remembered_username" cookie if it was previously set (for autofill)
if (isset($_COOKIE['remembered_username']) && !empty($remembered_username)) {
    setcookie('remembered_username', $remembered_username, time() + (86400 * 30), "/");
} else {
    // Optional: uncomment this to *always* remove it on logout
    // setcookie('remembered_username', '', time() - 3600, "/");
}

// Redirect to login
header("Location: loginpage.php");
exit;
?>
