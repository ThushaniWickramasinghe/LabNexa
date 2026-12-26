
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Equipment Category Management';
$activePage = 'category';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =====================================================
   HANDLE CATEGORY ACTIONS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {

        $_SESSION['category_message'] = [
            'type' => 'danger',
            'text' => 'Invalid request. Please try again.'
        ];

        header('Location: manage.php');
        exit();
    }

    $action = $_POST['action'] ?? '';


    /* ADD CATEGORY */

    if ($action === 'add') {

        $categoryName = trim(dataClean($_POST['c_name'] ?? ''));

        if ($categoryName === '') {

            $_SESSION['category_message'] = [
                'type' => 'danger',
                'text' => 'Please enter an equipment category.'
            ];

        } elseif (mb_strlen($categoryName) > 100) {

            $_SESSION['category_message'] = [
                'type' => 'danger',
                'text' => 'Category name cannot exceed 100 characters.'
            ];

        } else {

            // Check duplicate category

            $check = $db->prepare("
                SELECT c_id
                FROM category
                WHERE LOWER(c_name) = LOWER(?)
            ");

            $check->bind_param('s', $categoryName);
            $check->execute();

            $existingCategory = $check->get_result()->fetch_assoc();
            $check->close();


            if ($existingCategory) {

                $_SESSION['category_message'] = [
                    'type' => 'warning',
                    'text' => 'This equipment category already exists.'
                ];

            } else {

                $stmt = $db->prepare("
                    INSERT INTO category (c_name, c_status)
                    VALUES (?, 1)
                ");

                $stmt->bind_param('s', $categoryName);

                if ($stmt->execute()) {

                    $_SESSION['category_message'] = [
                        'type' => 'success',
                        'text' => 'Equipment category added successfully.'
                    ];

                } else {

                    $_SESSION['category_message'] = [
                        'type' => 'danger',
                        'text' => 'Unable to add the equipment category.'
                    ];
                }

                $stmt->close();
            }
        }

        header('Location: manage.php');
        exit();
    }


    /* ACTIVATE / DEACTIVATE CATEGORY */

    if ($action === 'activate' || $action === 'deactivate') {

        $categoryId = filter_input(
            INPUT_POST,
            'category_id',
            FILTER_VALIDATE_INT
        );

        if (!$categoryId) {

            $_SESSION['category_message'] = [
                'type' => 'danger',
                'text' => 'Invalid category selected.'
            ];

        } else {

            $newStatus = ($action === 'activate') ? 1 : 0;
            $currentStatus = ($action === 'activate') ? 0 : 1;

            $stmt = $db->prepare("
                UPDATE category
                SET c_status = ?
                WHERE c_id = ?
                AND c_status = ?
            ");

            $stmt->bind_param(
                'iii',
                $newStatus,
                $categoryId,
                $currentStatus
            );

            $stmt->execute();

            if ($stmt->affected_rows > 0) {

                $_SESSION['category_message'] = [
                    'type' => 'success',
                    'text' => ($action === 'activate')
                        ? 'Equipment category activated successfully.'
                        : 'Equipment category deactivated successfully.'
                ];

            } else {

                $_SESSION['category_message'] = [
                    'type' => 'warning',
                    'text' => 'Category status could not be changed.'
                ];
            }

            $stmt->close();
        }

        header('Location: manage.php');
        exit();
    }
}


/* =====================================================
   FETCH EQUIPMENT CATEGORIES
===================================================== */

$stmt = $db->prepare("
    SELECT c_id, c_name, c_status
    FROM category
    ORDER BY c_id DESC
");

$stmt->execute();

$result = $stmt->get_result();

$categoryList = [];

while ($row = $result->fetch_assoc()) {
    $categoryList[] = $row;
}

$stmt->close();


/* =====================================================
   CATEGORY STATISTICS
===================================================== */

$statsResult = $db->query("
    SELECT
        COUNT(*) AS total,

        SUM(CASE
            WHEN c_status = 1
            THEN 1 ELSE 0
        END) AS active,

        SUM(CASE
            WHEN c_status = 0
            THEN 1 ELSE 0
        END) AS inactive

    FROM category
");

$stats = $statsResult->fetch_assoc();

$totalCategories = (int)($stats['total'] ?? 0);
$activeCategories = (int)($stats['active'] ?? 0);
$inactiveCategories = (int)($stats['inactive'] ?? 0);


/* =====================================================
   SUCCESS / ERROR MESSAGE
===================================================== */

$message = $_SESSION['category_message'] ?? null;
unset($_SESSION['category_message']);


/* =====================================================
   PAGE CONTENT
===================================================== */

ob_start();
?>

<style>

/* PAGE HEADING */

.category-heading {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.category-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}


/* STATISTICS CARDS */

.category-stat-card {
    background: #ffffff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 18px 15px;
    margin-bottom: 20px;

    display: flex;
    align-items: center;
    justify-content: space-between;

    min-height: 105px;

    box-shadow: 0 3px 12px rgba(16,42,67,.04);
    transition: transform .2s ease, box-shadow .2s ease;
}

.category-stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 16px rgba(16,42,67,.08);
}

.category-stat-card h3 {
    color: #102a43;
    font-size: 26px;
    font-weight: 700;
    margin-bottom: 4px;
}

.category-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.category-stat-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;
    border-radius: 11px;

    display: flex;
    justify-content: center;
    align-items: center;

    font-size: 18px;
}

.category-total-icon {
    color: #1769aa;
    background: #eaf2ff;
}

.category-active-icon {
    color: #15966b;
    background: #e7f7ef;
}

.category-inactive-icon {
    color: #d9822b;
    background: #fff2e6;
}


/* CATEGORY CARDS */

.category-card {
    background: #ffffff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;

    box-shadow: 0 3px 12px rgba(16,42,67,.04);
    height: 100%;
}

.category-card-title {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 5px;
}

.category-card-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 22px;
}


/* FORM */

.category-form label {
    color: #294766;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 7px;
}

.category-form .form-control {
    height: 42px;
    font-size: 12px;
    border-color: #dce6f0;
    border-radius: 8px;
    box-shadow: none;
}

.category-form .form-control:focus {
    border-color: #1769aa;
}

.category-submit {
    border-radius: 7px;
    font-size: 12px;
    padding: 9px 18px;
    font-weight: 600;
}


/* CATEGORY TABLE */

.category-table {
    margin-top: 15px;
}

.category-table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
    border-bottom: 1px solid #e9eff5;
}

.category-table tbody td {
    padding: 14px 12px;
    vertical-align: middle;
    color: #294766;
    font-size: 12px;
}

.category-table tbody tr:hover {
    background: #f9fbfd;
}


/* STATUS */

.category-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.category-active {
    background: #e4f5ed;
    color: #168052;
}

.category-inactive {
    background: #fff2e6;
    color: #b77908;
}


/* ACTION BUTTONS */

.category-action {
    width: 32px;
    height: 32px;

    border: 1px solid #e5edf5;
    border-radius: 7px;

    background: #ffffff;
    color: #52677d;

    display: inline-flex;
    align-items: center;
    justify-content: center;

    text-decoration: none;
    cursor: pointer;

    transition: all .2s ease;
}

.category-action:hover {
    background: #f0f5fa;
    color: #1769aa;
    border-color: #cbddeb;
}


/* ACTIVATE / DEACTIVATE */

.category-action.category-activate {
    color: #168052;
}

.category-action.category-activate:hover {
    background: #e4f5ed;
    color: #168052;
    border-color: #b8e5d0;
}

.category-action.category-deactivate {
    color: #d9534f;
}

.category-action.category-deactivate:hover {
    background: #fff0ed;
    color: #d9534f;
    border-color: #f5c6c3;
}


/* EMPTY MESSAGE */

.category-empty {
    text-align: center;
    padding: 40px 15px !important;
    color: #8798a9 !important;
}


/* RESPONSIVE */

@media (max-width: 768px) {

    .category-card {
        padding: 16px;
    }

}

</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>

        <h3 class="category-heading">
            Equipment Category Management
        </h3>

        <p class="category-description">
            Add, view and manage laboratory equipment categories.
        </p>

    </div>

</div>


<!-- SUCCESS / ERROR MESSAGE -->

<?php if ($message): ?>

    <div class="alert alert-<?= htmlspecialchars($message['type']) ?> alert-dismissible fade show">

        <?= htmlspecialchars($message['text']) ?>

        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert"
            aria-label="Close">
        </button>

    </div>

<?php endif; ?>


<!-- CATEGORY STATISTICS -->

<div class="row">

    <div class="col-xl-4 col-md-4 col-sm-6 col-12">

        <div class="category-stat-card">

            <div>
                <h3><?= number_format($totalCategories) ?></h3>
                <p>Total Categories</p>
            </div>

            <div class="category-stat-icon category-total-icon">
                <i class="fas fa-layer-group"></i>
            </div>

        </div>

    </div>


    <div class="col-xl-4 col-md-4 col-sm-6 col-12">

        <div class="category-stat-card">

            <div>
                <h3><?= number_format($activeCategories) ?></h3>
                <p>Active Categories</p>
            </div>

            <div class="category-stat-icon category-active-icon">
                <i class="fas fa-check-circle"></i>
            </div>

        </div>

    </div>


    <div class="col-xl-4 col-md-4 col-sm-6 col-12">

        <div class="category-stat-card">

            <div>
                <h3><?= number_format($inactiveCategories) ?></h3>
                <p>Inactive Categories</p>
            </div>

            <div class="category-stat-icon category-inactive-icon">
                <i class="fas fa-ban"></i>
            </div>

        </div>

    </div>

</div>


<!-- CATEGORY MANAGEMENT -->

<div class="row">


    <!-- ADD CATEGORY FORM -->

    <div class="col-lg-4 col-md-5 mb-4">

        <div class="category-card">

            <h5 class="category-card-title">
                Add New Equipment Category
            </h5>

            <p class="category-card-description">
                Enter the details of the new equipment category.
            </p>


            <form method="POST" action="manage.php" class="category-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="add"
                >


                <div class="mb-3">

                    <label for="c_name">
                        Equipment Category <span class="text-danger">*</span>
                    </label>

                    <input
                        type="text"
                        class="form-control"
                        id="c_name"
                        name="c_name"
                        placeholder="Enter equipment category"
                        maxlength="100"
                        required
                    >

                </div>


                <button type="submit" class="btn btn-primary category-submit">

                    <i class="fas fa-plus me-2"></i>
                    Add Category

                </button>

            </form>

        </div>

    </div>


    <!-- CATEGORY TABLE -->

    <div class="col-lg-8 col-md-7 mb-4">

        <div class="category-card">

            <h5 class="category-card-title">
                All Equipment Categories
            </h5>

            <p class="category-card-description">
                View and manage registered equipment categories.
            </p>


            <div class="table-responsive">

                <table class="table table-hover category-table">

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>EQUIPMENT CATEGORY</th>
                            <th>STATUS</th>
                            <th>ACTIONS</th>
                        </tr>

                    </thead>


                    <tbody>

                    <?php if (count($categoryList) > 0): ?>

                        <?php foreach ($categoryList as $category): ?>

                            <tr>

                                <!-- CATEGORY ID -->

                                <td>
                                    #<?= (int)$category['c_id'] ?>
                                </td>


                                <!-- CATEGORY NAME -->

                                <td>
                                    <strong>
                                        <?= htmlspecialchars($category['c_name']) ?>
                                    </strong>
                                </td>


                                <!-- CATEGORY STATUS -->

                                <td>

                                    <?php if ((int)$category['c_status'] === 1): ?>

                                        <span class="category-status category-active">
                                            Active
                                        </span>

                                    <?php else: ?>

                                        <span class="category-status category-inactive">
                                            Inactive
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- ACTIONS -->

                                <td class="text-nowrap">


                                    <!-- EDIT -->

                                    <a
                                        href="edit.php?id=<?= (int)$category['c_id'] ?>"
                                        class="category-action"
                                        title="Edit Category">

                                        <i class="fas fa-edit"></i>

                                    </a>


                                    <!-- ACTIVATE / DEACTIVATE -->

                                    <?php if ((int)$category['c_status'] === 1): ?>

                                        <form
                                            method="POST"
                                            action="manage.php"
                                            style="display:inline-block;"
                                            onsubmit="return confirm('Are you sure you want to deactivate this category?');">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="category_id"
                                                value="<?= (int)$category['c_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="deactivate"
                                            >

                                            <button
                                                type="submit"
                                                class="category-action category-deactivate"
                                                title="Deactivate Category"
                                                aria-label="Deactivate Category">

                                                <i class="fas fa-toggle-on"></i>

                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <form
                                            method="POST"
                                            action="manage.php"
                                            style="display:inline-block;"
                                            onsubmit="return confirm('Are you sure you want to activate this category?');">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="category_id"
                                                value="<?= (int)$category['c_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="activate"
                                            >

                                            <button
                                                type="submit"
                                                class="category-action category-activate"
                                                title="Activate Category"
                                                aria-label="Activate Category">

                                                <i class="fas fa-toggle-off"></i>

                                            </button>

                                        </form>

                                    <?php endif; ?>


                                    <!-- DELETE -->

                                    <form
                                        method="POST"
                                        action="delete.php"
                                        style="display:inline-block;"
                                        onsubmit="return confirm('Are you sure you want to delete this category?');">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="category_id"
                                            value="<?= (int)$category['c_id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="category-action"
                                            title="Delete Category"
                                            aria-label="Delete Category">

                                            <i class="fas fa-trash-alt"></i>

                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>


                    <?php else: ?>

                        <tr>

                            <td colspan="4" class="category-empty">

                                <i class="fas fa-layer-group fa-2x mb-3"></i>

                                <br>

                                No equipment categories found.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>


<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
