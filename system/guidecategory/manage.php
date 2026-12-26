
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Guideline Category Management';
$activePage = 'guidecategory';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =====================================================
   HANDLE CATEGORY ACTIONS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {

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

        $categoryName = trim($_POST['g_name'] ?? '');

        if ($categoryName === '') {

            $_SESSION['category_message'] = [
                'type' => 'danger',
                'text' => 'Please enter a guideline category.'
            ];

        } elseif (mb_strlen($categoryName) > 100) {

            $_SESSION['category_message'] = [
                'type' => 'danger',
                'text' => 'Category name cannot exceed 100 characters.'
            ];

        } else {

            $check = $db->prepare("
                SELECT g_id
                FROM guide_category
                WHERE LOWER(g_name) = LOWER(?)
            ");

            $check->bind_param('s', $categoryName);
            $check->execute();

            $existingCategory = $check->get_result()->fetch_assoc();
            $check->close();

            if ($existingCategory) {

                $_SESSION['category_message'] = [
                    'type' => 'warning',
                    'text' => 'This guideline category already exists.'
                ];

            } else {

                $stmt = $db->prepare("
                    INSERT INTO guide_category (g_name, g_status)
                    VALUES (?, 1)
                ");

                $stmt->bind_param('s', $categoryName);

                if ($stmt->execute()) {

                    $_SESSION['category_message'] = [
                        'type' => 'success',
                        'text' => 'Guideline category added successfully.'
                    ];

                } else {

                    $_SESSION['category_message'] = [
                        'type' => 'danger',
                        'text' => 'Unable to add the guideline category.'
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
            'guide_category_id',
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
                UPDATE guide_category
                SET g_status = ?
                WHERE g_id = ?
                AND g_status = ?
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
                        ? 'Guideline category activated successfully.'
                        : 'Guideline category deactivated successfully.'
                ];

            } else {

                $_SESSION['category_message'] = [
                    'type' => 'warning',
                    'text' => 'The category status could not be changed. It may already have this status or may not exist.'
                ];
            }

            $stmt->close();
        }

        header('Location: manage.php');
        exit();
    }


    /* DELETE CATEGORY */

    if ($action === 'delete') {

        $categoryId = filter_input(
            INPUT_POST,
            'guide_category_id',
            FILTER_VALIDATE_INT
        );

        if (!$categoryId) {

            $_SESSION['category_message'] = [
                'type' => 'danger',
                'text' => 'Invalid category selected.'
            ];

        } else {

            try {

                $stmt = $db->prepare("
                    DELETE FROM guide_category
                    WHERE g_id = ?
                ");

                $stmt->bind_param('i', $categoryId);
                $stmt->execute();

                if ($stmt->affected_rows > 0) {

                    $_SESSION['category_message'] = [
                        'type' => 'success',
                        'text' => 'Guideline category deleted successfully.'
                    ];

                } else {

                    $_SESSION['category_message'] = [
                        'type' => 'warning',
                        'text' => 'Category record not found.'
                    ];
                }

                $stmt->close();

            } catch (mysqli_sql_exception $e) {

                $_SESSION['category_message'] = [
                    'type' => 'danger',
                    'text' => 'This category cannot be deleted because it is linked to existing guideline records.'
                ];
            }
        }

        header('Location: manage.php');
        exit();
    }
}


/* =====================================================
   SEARCH AND STATUS FILTER
===================================================== */

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$allowedStatuses = ['1', '0'];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$sql = "
    SELECT g_id, g_name, g_status
    FROM guide_category
    WHERE 1=1
";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND g_name LIKE ?";
    $params[] = '%' . $search . '%';
    $types .= 's';
}

if ($statusFilter !== '') {
    $sql .= " AND g_status = ?";
    $params[] = (int)$statusFilter;
    $types .= 'i';
}

$sql .= " ORDER BY g_id DESC";

$stmt = $db->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

$guideCategoryList = [];

while ($row = $result->fetch_assoc()) {
    $guideCategoryList[] = $row;
}

$stmt->close();


/* =====================================================
   CATEGORY STATISTICS
===================================================== */

$statsResult = $db->query("
    SELECT
        COUNT(*) AS total,

        SUM(CASE
            WHEN g_status = 1
            THEN 1 ELSE 0
        END) AS active,

        SUM(CASE
            WHEN g_status = 0
            THEN 1 ELSE 0
        END) AS inactive

    FROM guide_category
");

$stats = $statsResult->fetch_assoc();

$totalGuideCategories = (int)($stats['total'] ?? 0);
$activeGuideCategories = (int)($stats['active'] ?? 0);
$inactiveGuideCategories = (int)($stats['inactive'] ?? 0);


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


/* MAIN CARDS */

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


/* CATEGORY TABLE CARD */

.category-table-card {
    background: #ffffff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
    height: 100%;
}

.category-table-title {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 5px;
}

.category-table-subtitle {
    color: #71869d;
    font-size: 12px;
}


/* SEARCH AND FILTER TOOLBAR */

.category-filter-toolbar {
    display: flex;
    align-items: center;
    gap: 8px;
    max-width: 100%;
}

.category-search-box {
    position: relative;
    width: 210px;
    max-width: 100%;
}

.category-search-box input {
    width: 100%;
    height: 40px;
    padding: 8px 12px 8px 35px;
    border: 1px solid #dce6f0;
    border-radius: 7px;
    font-size: 12px;
    outline: none;
    color: #294766;
}

.category-search-box input:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 2px rgba(23,105,170,.08);
}

.category-search-box i {
    position: absolute;
    left: 12px;
    top: 13px;
    color: #8798a9;
    font-size: 13px;
}

.category-status-filter {
    height: 40px;
    min-width: 125px;
    padding: 7px 30px 7px 10px;
    border: 1px solid #dce6f0;
    border-radius: 7px;
    background-color: #ffffff;
    color: #52677d;
    font-size: 12px;
    outline: none;
    cursor: pointer;
}

.category-status-filter:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 2px rgba(23,105,170,.08);
}

.category-search-btn,
.category-reset-btn {
    width: 40px;
    height: 40px;
    min-width: 40px;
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

.category-search-btn:hover,
.category-reset-btn:hover {
    background: #f0f5fa;
    color: #1769aa;
    border-color: #cbddeb;
}


/* TABLE */

.category-table {
    margin-top: 18px;
    margin-bottom: 0;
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
    padding: 13px 12px;
    vertical-align: middle;
    color: #294766;
    font-size: 12px;
    border-bottom: 1px solid #edf1f5;
}

.category-table tbody tr:hover {
    background: #f9fbfd;
}

.category-table tbody tr:last-child td {
    border-bottom: none;
}

.category-id {
    color: #71869d;
    font-weight: 600;
}

.category-name {
    color: #294766;
    font-weight: 600;
}


/* STATUS */

.category-status {
    display: inline-block;
    padding: 6px 11px;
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
    padding: 45px 15px !important;
    color: #8798a9 !important;
}

.category-empty i {
    color: #aab8c6;
}


/* RESPONSIVE */

@media (max-width: 768px) {

    .category-card,
    .category-table-card {
        padding: 16px;
    }

    .category-filter-toolbar {
        width: 100%;
        margin-top: 15px;
    }

    .category-search-box {
        flex: 1;
        width: auto;
    }

}

@media (max-width: 480px) {

    .category-filter-toolbar {
        flex-wrap: wrap;
    }

    .category-search-box {
        width: 100%;
        flex-basis: 100%;
    }

    .category-status-filter {
        flex: 1;
    }

}

</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>

        <h3 class="category-heading">
            Guideline Category Management
        </h3>

        <p class="category-description">
            Add, view and manage laboratory guideline categories.
        </p>

    </div>

    <!-- HOME BUTTON -->
    <div class="ms-auto">
        <a href="../dashboard.php"
           class="btn btn-primary"
           style="
               background-color: #245f87;
               border-color: #245f87;
               border-radius: 7px;
               font-size: 12px;
               font-weight: 600;
               padding: 9px 17px;
               text-decoration: none;
           ">
            <i class="fas fa-home me-2"></i>
            Home
        </a>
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
                <h3><?= number_format($totalGuideCategories) ?></h3>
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
                <h3><?= number_format($activeGuideCategories) ?></h3>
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
                <h3><?= number_format($inactiveGuideCategories) ?></h3>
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
                Add New Guideline Category
            </h5>

            <p class="category-card-description">
                Enter the details of the new guideline category.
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
                        required
                    >

                </div>


                <button type="submit" class="btn btn-primary category-submit"
                        style="background-color: #245f87; border-color: #245f87;">

                    <i class="fas fa-plus me-2"></i>
                    Add Category

                </button>

            </form>

        </div>

    </div>


    <!-- CATEGORY TABLE -->

    <div class="col-lg-8 col-md-7 mb-4">

        <div class="category-table-card">


            <!-- TABLE HEADER AND SEARCH -->

            <div class="d-flex flex-wrap justify-content-between align-items-center">

                <div>

                    <h5 class="category-table-title">
                        Registered Guideline Categories
                    </h5>

                    <small class="category-table-subtitle">
                        Guideline category details and status information
                    </small>

                </div>


                <!-- SEARCH AND STATUS FILTER -->

                <form method="GET" action="manage.php" class="category-filter-toolbar">

                    <div class="category-search-box">

                        <i class="fas fa-search"></i>

                        <input
                            type="text"
                            name="search"
                            placeholder="Search categories..."
                            value="<?= htmlspecialchars($search) ?>"
                            aria-label="Search guideline categories"
                        >

                    </div>


                    <select
                        name="status"
                        class="category-status-filter"
                        aria-label="Filter by status"
                        onchange="this.form.submit()">

                        <option value="">All Statuses</option>

                        <option
                            value="1"
                            <?= $statusFilter === '1' ? 'selected' : '' ?>>

                            Active

                        </option>

                        <option
                            value="0"
                            <?= $statusFilter === '0' ? 'selected' : '' ?>>

                            Inactive

                        </option>

                    </select>


                    <button
                        type="submit"
                        class="category-search-btn"
                        title="Search"
                        aria-label="Search">

                        <i class="fas fa-search"></i>

                    </button>


                    <?php if ($search !== '' || $statusFilter !== ''): ?>

                        <a
                            href="manage.php"
                            class="category-reset-btn"
                            title="Reset Filters"
                            aria-label="Reset Filters">

                            <i class="fas fa-undo"></i>

                        </a>

                    <?php endif; ?>

                </form>

            </div>


            <!-- CATEGORY TABLE -->

            <div class="table-responsive">

                <table class="table table-hover category-table">

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>GUIDELINE CATEGORY</th>
                            <th>STATUS</th>
                            <th class="text-center">ACTIONS</th>
                        </tr>

                    </thead>


                    <tbody>

                    <?php if (count($guideCategoryList) > 0): ?>

                        <?php foreach ($guideCategoryList as $category): ?>

                            <tr>

                                <!-- CATEGORY ID -->

                                <td class="category-id">
                                    <?= (int)$category['g_id'] ?>
                                </td>


                                <!-- CATEGORY NAME -->

                                <td>

                                    <span class="category-name">
                                        <?= htmlspecialchars($category['g_name']) ?>
                                    </span>

                                </td>


                                <!-- CATEGORY STATUS -->

                                <td>

                                    <?php if ((int)$category['g_status'] === 1): ?>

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

                                <td class="text-center text-nowrap">

                                    <!-- EDIT -->

                                    <a
                                        href="edit.php?id=<?= (int)$category['g_id'] ?>"
                                        class="category-action"
                                        title="Edit Category"
                                        aria-label="Edit Category">

                                        <i class="fas fa-edit"></i>

                                    </a>


                                    <!-- ACTIVATE / DEACTIVATE -->

                                    <?php if ((int)$category['g_status'] === 1): ?>

                                        <form
                                            method="POST"
                                            style="display:inline-block;"
                                            onsubmit="return confirm('Are you sure you want to deactivate this category?');">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="guide_category_id"
                                                value="<?= (int)$category['g_id'] ?>"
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
                                            style="display:inline-block;"
                                            onsubmit="return confirm('Are you sure you want to activate this category?');">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="guide_category_id"
                                                value="<?= (int)$category['g_id'] ?>"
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
                                        style="display:inline-block;"
                                        onsubmit="return confirm('Are you sure you want to delete this category?');">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="guide_category_id"
                                            value="<?= (int)$category['g_id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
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

                                <?php if ($search !== '' || $statusFilter !== ''): ?>

                                    No guideline categories found matching the selected filters.

                                <?php else: ?>

                                    No guideline categories found.

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>
<script>
// Automatically dismiss success messages after 3 seconds
setTimeout(function () {
    const alerts = document.querySelectorAll('.alert-success');

    alerts.forEach(function (alert) {
        alert.style.transition = 'opacity 0.5s ease';
        alert.style.opacity = '0';

        setTimeout(function () {
            alert.remove();
        }, 500);
    });
}, 2000);
    
    
</script>

<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
