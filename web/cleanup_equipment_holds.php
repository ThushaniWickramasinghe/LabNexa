<?php
// Run from a scheduled task every minute, or invoke from the LabNexa web folder.
date_default_timezone_set('Asia/Colombo');
require_once '../function.php';
require_once 'reservation_hold_functions.php';
$db = dbConn();
$db->query("SET time_zone = '+05:30'");
labnexaReleaseExpiredEquipmentHolds($db);
echo "Expired LabNexa equipment holds released." . PHP_EOL;
