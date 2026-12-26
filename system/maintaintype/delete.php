
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();


/* =====================================================
   VALIDATE REQUEST METHOD
===================================================== */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: manage.php');
    exit();
}


/* =====================================================
   CSRF VALIDATION
===================================================== */

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )
) {

    $_SESSION['maintaintype_message'] = [
        'type' => 'danger',
        'text' => 'Invalid request. Please try again.'
    ];

    header('Location: manage.php');
    exit();
}


/* =====================================================
   VALIDATE MAINTENANCE TYPE ID
===================================================== */

$maintenanceTypeId = filter_input(
    INPUT_POST,
    'maintaintype_id',
    FILTER_VALIDATE_INT
);

if (!$maintenanceTypeId) {

    $_SESSION['maintaintype_message'] = [
        'type' => 'danger',
        'text' => 'Invalid maintenance type selected.'
    ];

    header('Location: manage.php');
    exit();
}


/* =====================================================
   CHECK WHETHER MAINTENANCE TYPE EXISTS
===================================================== */

$stmt = $db->prepare("
    SELECT mtid, mttype
    FROM maintaintype
    WHERE mtid = ?
");

$stmt->bind_param('i', $maintenanceTypeId);
$stmt->execute();

$maintenanceType = $stmt->get_result()->fetch_assoc();
$stmt->close();


if (!$maintenanceType) {

    $_SESSION['maintaintype_message'] = [
        'type' => 'danger',
        'text' => 'Maintenance type not found.'
    ];

    header('Location: manage.php');
    exit();
}


/* =====================================================
   DELETE MAINTENANCE TYPE
===================================================== */

try {

    $stmt = $db->prepare("
        DELETE FROM maintaintype
        WHERE mtid = ?
    ");

    $stmt->bind_param('i', $maintenanceTypeId);

    if ($stmt->execute() && $stmt->affected_rows > 0) {

        $_SESSION['maintaintype_message'] = [
            'type' => 'success',
            'text' => 'Maintenance type deleted successfully.'
        ];

    } else {

        $_SESSION['maintaintype_message'] = [
            'type' => 'danger',
            'text' => 'Unable to delete the maintenance type.'
        ];
    }

    $stmt->close();

} catch (mysqli_sql_exception $e) {

    $_SESSION['maintaintype_message'] = [
        'type' => 'danger',
        'text' => 'This maintenance type cannot be deleted because it is being used in maintenance records.'
    ];

}


header('Location: manage.php');
exit();

?>
