<?php
require_once dirname(__DIR__) . '/includes/auth.php';

if (isAdminLoggedIn()) {
    header('Location: pricing.php');
} else {
    header('Location: login.php');
}
exit;
