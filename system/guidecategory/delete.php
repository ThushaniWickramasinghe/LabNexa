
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
   VALIDATE CSRF TOKEN
===================================================== */

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )
) {
    $_SESSION['category_message'] = [
        'type' => 'danger',
        'text' => 'Invalid request. Please try again.'
    ];

    header('Location: manage.php');
    exit();
}

/* =====================================================
   VALIDATE CATEGORY ID
===================================================== */

$categoryId = filter_input(
    INPUT_POST,
    'guide_category_id',
    FILTER_VALIDATE_INT
);

if (!$categoryId || $categoryId <= 0) {
    $_SESSION['category_message'] = [
        'type' => 'danger',
        'text' => 'Invalid guideline category selected.'
    ];

    header('Location: manage.php');
    exit();
}

/* =====================================================
   CHECK CATEGORY EXISTS
===================================================== */

try {

    $check = $db->prepare("
        SELECT g_id, g_name
        FROM guide_category
        WHERE g_id = ?
        LIMIT 1
    ");

    $check->bind_param('i', $categoryId);
    $check->execute();

    $category = $check->get_result()->fetch_assoc();

    $check->close();

    if (!$category) {
        $_SESSION['category_message'] = [
            'type' => 'warning',
            'text' => 'Guideline category not found.'
        ];

        header('Location: manage.php');
        exit();
    }

    /* =====================================================
       DELETE GUIDELINE CATEGORY
    ===================================================== */

    $delete = $db->prepare("
        DELETE FROM guide_category
        WHERE g_id = ?
    ");

    $delete->bind_param('i', $categoryId);
    $delete->execute();

    if ($delete->affected_rows > 0) {

        $_SESSION['category_message'] = [
            'type' => 'success',
            'text' => 'Guideline category deleted successfully.'
        ];

    } else {

        $_SESSION['category_message'] = [
            'type' => 'warning',
            'text' => 'Guideline category could not be deleted.'
        ];
    }

    $delete->close();

} catch (mysqli_sql_exception $e) {

    $_SESSION['category_message'] = [
        'type' => 'danger',
        'text' => 'This category cannot be deleted because it is linked to existing guideline records.'
    ];
}

/* =====================================================
   REDIRECT
===================================================== */

header('Location: manage.php');
exit();
