
<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../../mail.php';

echo "<h2>LabNexa Email Diagnostic</h2>";

$result = sendEmail(
    'thushaniprabodhani@gmail.com',
    'Test User',
    'LabNexa Password Reset Test',
    '<h2>Test Email</h2><p>Testing LabNexa password reset email.</p>'
);

echo "<hr>";
echo "<p>Test completed.</p>";
echo "<p>Return value: ";
var_dump($result);
echo "</p>";

?>
