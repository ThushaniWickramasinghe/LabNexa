
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Edit Guideline Category';
$activePage = 'guidecategory';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$categoryName = '';
$categoryId = 0;


/* =====================================================
   GET GUIDELINE CATEGORY DETAILS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $categoryId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    if (!$categoryId) {
        header('Location: manage.php');
        exit();
    }

    $stmt = $db->prepare("
        SELECT g_id, g_name, g_status
        FROM guide_category
        WHERE g_id = ?
    ");

    $stmt->bind_param('i', $categoryId);
    $stmt->execute();

    $category = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$category) {
        $_SESSION['category_message'] = [
            'type' => 'danger',
            'text' => 'Guideline category not found.'
        ];

        header('Location: manage.php');
        exit();
    }

    $categoryName = $category['g_name'];
}


/* =====================================================
   UPDATE GUIDELINE CATEGORY
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $categoryId = filter_input(
        INPUT_POST,
        'id',
        FILTER_VALIDATE_INT
    );

    $categoryName = trim(dataClean($_POST['g_name'] ?? ''));

    /* CSRF VALIDATION */

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        $errors['general'] = 'Invalid request. Please try again.';
    }


    /* CATEGORY ID VALIDATION */

    if (!$categoryId) {
        $errors['general'] = 'Invalid guideline category selected.';
    }


    /* REQUIRED VALIDATION */

    if ($categoryName === '') {
        $errors['g_name'] = 'Please enter a guideline category.';
    } elseif (mb_strlen($categoryName) > 100) {
        $errors['g_name'] = 'Category name cannot exceed 100 characters.';
    }


    /* CHECK WHETHER CATEGORY EXISTS */

    if (empty($errors)) {

        $check = $db->prepare("
            SELECT g_id
            FROM guide_category
            WHERE g_id = ?
        ");

        $check->bind_param('i', $categoryId);
        $check->execute();

        $existingRecord = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$existingRecord) {
            $errors['general'] = 'Guideline category not found.';
        }
    }


    /* DUPLICATE CATEGORY VALIDATION */

    if (empty($errors)) {

        $check = $db->prepare("
            SELECT g_id
            FROM guide_category
            WHERE LOWER(g_name) = LOWER(?)
            AND g_id != ?
        ");

        $check->bind_param('si', $categoryName, $categoryId);
        $check->execute();

        $duplicate = $check->get_result()->fetch_assoc();
        $check->close();

        if ($duplicate) {
            $errors['g_name'] = 'This guideline category already exists.';
        }
    }


    /* UPDATE DATABASE */

    if (empty($errors)) {

        $stmt = $db->prepare("
            UPDATE guide_category
            SET g_name = ?
            WHERE g_id = ?
        ");

        $stmt->bind_param('si', $categoryName, $categoryId);

        if ($stmt->execute()) {

            $_SESSION['category_message'] = [
                'type' => 'success',
                'text' => 'Guideline category updated successfully.'
            ];

            $stmt->close();

            header('Location: manage.php');
            exit();

        } else {

            $errors['general'] = 'Unable to update the guideline category.';
        }

        $stmt->close();
    }
}


/* =====================================================
   PAGE CONTENT
===================================================== */

ob_start();
?>

<style>

/* PAGE HEADING */

.category-heading {
    color: #102a43;
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 5px;
}

.category-description {
    color: #71869d;
    font-size: 12px;
    font-weight: 400;
    margin-bottom: 0;
}


/* CATEGORY CARD */

.category-card {
    background: #ffffff;
    border: 1px solid #e4eaf1;
    border-radius: 10px;
    padding: 25px;
    box-shadow: 0 4px 15px rgba(16, 42, 67, 0.035);
}


/* CARD SECTION HEADING */

.category-card-title {
    color: #244e70;
    font-size: 13px;
    font-weight: 700;
    padding-bottom: 12px;
    margin: 0 0 22px;
    border-bottom: 1px solid #e8edf3;
}


/* FORM */

.category-form label {
    display: block;
    color: #344f68;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 8px;
}

.category-form .form-control {
    min-height: 43px;
    padding: 9px 12px;
    font-size: 13px;
    color: #344f68;
    background-color: #fbfcfe;
    border: 1px solid #dce4ed;
    border-radius: 6px;
    box-shadow: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.category-form .form-control:focus {
    background-color: #ffffff;
    border-color: #397da9;
    box-shadow: 0 0 0 3px rgba(57, 125, 169, 0.09);
}


/* VALIDATION MESSAGE */

.category-form .text-danger {
    display: block;
    font-size: 11px;
    margin-top: 6px;
}


/* BUTTONS */

.category-btn {
    min-height: 39px;
    padding: 9px 17px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}

.category-form .btn-primary {
    background-color: #245f87;
    border-color: #245f87;
}

.category-form .btn-primary:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}

.category-form .btn-secondary {
    color: #52677b;
    background-color: #f7f9fb;
    border-color: #dce4ed;
}

.category-form .btn-secondary:hover {
    color: #344f68;
    background-color: #edf2f6;
    border-color: #dce4ed;
}


/* RESPONSIVE DESIGN */

@media (max-width: 767px) {

    .category-card {
        padding: 18px;
    }

}

</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4">

    <div>

        <h2 class="category-heading">
            Edit Guideline Category
        </h2>

        <p class="category-description">
            Update the details of an existing guideline category.
        </p>

    </div>

</div>


<!-- GUIDELINE CATEGORY FORM -->

<div class="row">

    <div class="col-lg-6 col-md-8">

        <div class="category-card">

            <?php if (!empty($errors['general'])): ?>

                <div class="alert alert-danger">
                    <?= htmlspecialchars($errors['general']) ?>
                </div>

            <?php endif; ?>


            <form
                action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>"
                method="POST"
                class="category-form"
            >

                <input
                    type="hidden"
                    name="id"
                    value="<?= (int)$categoryId ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                >


                <!-- SECTION HEADING -->

                <h5 class="category-card-title">
                    Guideline Category Details
                </h5>


                <!-- CATEGORY NAME -->

                <div class="mb-4">

                    <label for="g_name">
                        Guideline Category <span class="text-danger">*</span>
                    </label>

                    <input
                        type="text"
                        class="form-control"
                        id="g_name"
                        name="g_name"
                        placeholder="Enter guideline category"
                        maxlength="100"
                        value="<?= htmlspecialchars($categoryName) ?>"
                        required
                    >

                    <?php if (!empty($errors['g_name'])): ?>

                        <small class="text-danger">
                            <?= htmlspecialchars($errors['g_name']) ?>
                        </small>

                    <?php endif; ?>

                </div>


                <!-- FORM BUTTONS -->

                <div class="d-flex justify-content-end gap-2">

                    <a href="manage.php" class="btn btn-secondary category-btn">
                        <i class="fas fa-chevron-left me-2"></i>
                        Back
                    </a>

                    <button type="submit" class="btn btn-primary category-btn">
                        <i class="fas fa-save me-2"></i>
                        Update Category
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
