<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../function.php';

if (!defined('ADMIN_BASE_URL')) {
    define('ADMIN_BASE_URL', '/labnexa/system/admin/');
}

if (
    !isset($_SESSION['USERID']) ||
    !isset($_SESSION['USERTYPE']) ||
    strtolower($_SESSION['USERTYPE']) !== 'admin'
) {
    header("Location: " . ADMIN_BASE_URL . "login.php");
    exit();
}

$conn = dbConn();

if (!$conn) {
    die("Database connection failed.");
}