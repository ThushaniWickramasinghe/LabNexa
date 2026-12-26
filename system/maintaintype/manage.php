
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Maintenance Type Management';
$activePage = 'maintaintype';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =====================================================
   HANDLE MAINTENANCE TYPE ACTIONS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {

        $_SESSION['maintaintype_message'] = [
            'type' => 'danger',
            'text' => 'Invalid request. Please try again.'
        ];

        header('Location: manage.php');
        exit();
    }

    $action = $_POST['action'] ?? '';


    /* ADD MAINTENANCE TYPE */

    if ($action === 'add') {

        $maintenanceType = trim($_POST['mttype'] ?? '');

        if ($maintenanceType === '') {

            $_SESSION['maintaintype_message'] = [
                'type' => 'danger',
                'text' => 'Please enter a maintenance type.'
            ];

        } elseif (mb_strlen($maintenanceType) > 100) {

            $_SESSION['maintaintype_message'] = [
                'type' => 'danger',
                'text' => 'Maintenance type cannot exceed 100 characters.'
            ];

        } else {

            $check = $db->prepare("
                SELECT mtid
                FROM maintaintype
                WHERE LOWER(mttype) = LOWER(?)
            ");

            $check->bind_param('s', $maintenanceType);
            $check->execute();

            $existingType = $check->get_result()->fetch_assoc();
            $check->close();

            if ($existingType) {

                $_SESSION['maintaintype_message'] = [
                    'type' => 'warning',
                    'text' => 'This maintenance type already exists.'
                ];

            } else {

                $stmt = $db->prepare("
                    INSERT INTO maintaintype (mttype, status)
                    VALUES (?, 1)
                ");

                $stmt->bind_param('s', $maintenanceType);

                if ($stmt->execute()) {

                    $_SESSION['maintaintype_message'] = [
                        'type' => 'success',
                        'text' => 'Maintenance type added successfully.'
                    ];

                } else {

                    $_SESSION['maintaintype_message'] = [
                        'type' => 'danger',
                        'text' => 'Unable to add the maintenance type.'
                    ];
                }

                $stmt->close();
            }
        }

        header('Location: manage.php');
        exit();
    }


    /* ACTIVATE / DEACTIVATE MAINTENANCE TYPE */

    if ($action === 'activate' || $action === 'deactivate') {

        $maintenanceTypeId = filter_input(
            INPUT_POST,
            'maintenance_type_id',
            FILTER_VALIDATE_INT
        );

        if (!$maintenanceTypeId) {

            $_SESSION['maintaintype_message'] = [
                'type' => 'danger',
                'text' => 'Invalid maintenance type selected.'
            ];

        } else {

            $newStatus = ($action === 'activate') ? 1 : 0;
            $currentStatus = ($action === 'activate') ? 0 : 1;

            $stmt = $db->prepare("
                UPDATE maintaintype
                SET status = ?
                WHERE mtid = ?
                AND status = ?
            ");

            $stmt->bind_param(
                'iii',
                $newStatus,
                $maintenanceTypeId,
                $currentStatus
            );

            $stmt->execute();

            if ($stmt->affected_rows > 0) {

                $_SESSION['maintaintype_message'] = [
                    'type' => 'success',
                    'text' => ($action === 'activate')
                        ? 'Maintenance type activated successfully.'
                        : 'Maintenance type deactivated successfully.'
                ];

            } else {

                $_SESSION['maintaintype_message'] = [
                    'type' => 'warning',
                    'text' => 'The maintenance type status could not be changed. It may already have this status or may not exist.'
                ];
            }

            $stmt->close();
        }

        header('Location: manage.php');
        exit();
    }


    /* DELETE MAINTENANCE TYPE */

    if ($action === 'delete') {

        $maintenanceTypeId = filter_input(
            INPUT_POST,
            'maintenance_type_id',
            FILTER_VALIDATE_INT
        );

        if (!$maintenanceTypeId) {

            $_SESSION['maintaintype_message'] = [
                'type' => 'danger',
                'text' => 'Invalid maintenance type selected.'
            ];

        } else {

            try {

                $stmt = $db->prepare("
                    DELETE FROM maintaintype
                    WHERE mtid = ?
                ");

                $stmt->bind_param('i', $maintenanceTypeId);
                $stmt->execute();

                if ($stmt->affected_rows > 0) {

                    $_SESSION['maintaintype_message'] = [
                        'type' => 'success',
                        'text' => 'Maintenance type deleted successfully.'
                    ];

                } else {

                    $_SESSION['maintaintype_message'] = [
                        'type' => 'warning',
                        'text' => 'Maintenance type record not found.'
                    ];
                }

                $stmt->close();

            } catch (mysqli_sql_exception $e) {

                $_SESSION['maintaintype_message'] = [
                    'type' => 'danger',
                    'text' => 'This maintenance type cannot be deleted because it is linked to existing maintenance records.'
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
    SELECT mtid, mttype, status
    FROM maintaintype
    WHERE 1 = 1
";

$params = [];
$types = '';

if ($search !== '') {

    $sql .= " AND mttype LIKE ?";

    $params[] = '%' . $search . '%';
    $types .= 's';
}

if ($statusFilter !== '') {

    $sql .= " AND status = ?";

    $params[] = (int)$statusFilter;
    $types .= 'i';
}

$sql .= " ORDER BY mtid DESC";

$stmt = $db->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

$maintenanceTypeList = [];

while ($row = $result->fetch_assoc()) {
    $maintenanceTypeList[] = $row;
}

$stmt->close();


/* =====================================================
   MAINTENANCE TYPE STATISTICS
===================================================== */

$statsResult = $db->query("
    SELECT
        COUNT(*) AS total,

        SUM(CASE
            WHEN status = 1
            THEN 1 ELSE 0
        END) AS active,

        SUM(CASE
            WHEN status = 0
            THEN 1 ELSE 0
        END) AS inactive

    FROM maintaintype
");

$stats = $statsResult->fetch_assoc();

$totalTypes = (int)($stats['total'] ?? 0);
$activeTypes = (int)($stats['active'] ?? 0);
$inactiveTypes = (int)($stats['inactive'] ?? 0);


/* =====================================================
   SUCCESS / ERROR MESSAGE
===================================================== */

$message = $_SESSION['maintaintype_message'] ?? null;
unset($_SESSION['maintaintype_message']);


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


/* TABLE CARD */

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
            Maintenance Type Management
        </h3>

        <p class="category-description">
            Add, view and manage equipment maintenance types.
        </p>

    </div>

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


<!-- MAINTENANCE TYPE STATISTICS -->

<div class="row">

    <div class="col-xl-4 col-md-4 col-sm-6 col-12">

        <div class="category-stat-card">

            <div>
                <h3><?= number_format($totalTypes) ?></h3>
                <p>Total Maintenance Types</p>
            </div>

            <div class="category-stat-icon category-total-icon">
                <i class="fas fa-tools"></i>
            </div>

        </div>

    </div>


    <div class="col-xl-4 col-md-4 col-sm-6 col-12">

        <div class="category-stat-card">

            <div>
                <h3><?= number_format($activeTypes) ?></h3>
                <p>Active Maintenance Types</p>
            </div>

            <div class="category-stat-icon category-active-icon">
                <i class="fas fa-check-circle"></i>
            </div>

        </div>

    </div>


    <div class="col-xl-4 col-md-4 col-sm-6 col-12">

        <div class="category-stat-card">

            <div>
                <h3><?= number_format($inactiveTypes) ?></h3>
                <p>Inactive Maintenance Types</p>
            </div>

            <div class="category-stat-icon category-inactive-icon">
                <i class="fas fa-ban"></i>
            </div>

        </div>

    </div>

</div>


<!-- MAINTENANCE TYPE MANAGEMENT -->

<div class="row">


    <!-- ADD MAINTENANCE TYPE FORM -->

    <div class="col-lg-4 col-md-5 mb-4">

        <div class="category-card">

            <h5 class="category-card-title">
                Add New Maintenance Type
            </h5>

            <p class="category-card-description">
                Enter the details of the new maintenance type.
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

                    <label for="mttype">
                        Maintenance Type <span class="text-danger">*</span>
                    </label>

                    <input
                        type="text"
                        class="form-control"
                        id="mttype"
                        name="mttype"
                        placeholder="Enter maintenance type"
                        maxlength="100"
                        required
                    >

                </div>


                <button
                    type="submit"
                    class="btn btn-primary category-submit"
                    style="background-color: #245f87; border-color: #245f87;">

                    <i class="fas fa-plus me-2"></i>
                    Add Maintenance Type

                </button>

            </form>

        </div>

    </div>


    <!-- MAINTENANCE TYPE TABLE -->

    <div class="col-lg-8 col-md-7 mb-4">

        <div class="category-table-card">


            <!-- TABLE HEADER AND SEARCH -->

            <div class="d-flex flex-wrap justify-content-between align-items-center">

                <div>

                    <h5 class="category-table-title">
                        Registered Maintenance Types
                    </h5>

                    <small class="category-table-subtitle">
                        Maintenance type details and status information
                    </small>

                </div>


                <!-- SEARCH AND STATUS FILTER -->

                <form method="GET" action="manage.php" class="category-filter-toolbar">

                    <div class="category-search-box">

                        <i class="fas fa-search"></i>

                        <input
                            type="text"
                            name="search"
                            placeholder="Search maintenance types..."
                            value="<?= htmlspecialchars($search) ?>"
                            aria-label="Search maintenance types"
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


            <!-- MAINTENANCE TYPE TABLE -->

            <div class="table-responsive">

                <table class="table table-hover category-table">

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>MAINTENANCE TYPE</th>
                            <th>STATUS</th>
                            <th class="text-center">ACTIONS</th>
                        </tr>

                    </thead>


                    <tbody>

                    <?php if (count($maintenanceTypeList) > 0): ?>

                        <?php foreach ($maintenanceTypeList as $type): ?>

                            <tr>

                                <!-- MAINTENANCE TYPE ID -->

                                <td class="category-id">
                                    <?= (int)$type['mtid'] ?>
                                </td>


                                <!-- MAINTENANCE TYPE NAME -->

                                <td>

                                    <span class="category-name">
                                        <?= htmlspecialchars($type['mttype']) ?>
                                    </span>

                                </td>


                                <!-- MAINTENANCE TYPE STATUS -->

                                <td>

                                    <?php if ((int)$type['status'] === 1): ?>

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
                                        href="edit.php?id=<?= (int)$type['mtid'] ?>"
                                        class="category-action"
                                        title="Edit Maintenance Type"
                                        aria-label="Edit Maintenance Type">

                                        <i class="fas fa-edit"></i>

                                    </a>


                                    <!-- ACTIVATE / DEACTIVATE -->

                                    <?php if ((int)$type['status'] === 1): ?>

                                        <form
                                            method="POST"
                                            style="display:inline-block;"
                                            onsubmit="return confirm('Are you sure you want to deactivate this maintenance type?');">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="maintenance_type_id"
                                                value="<?= (int)$type['mtid'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="deactivate"
                                            >

                                            <button
                                                type="submit"
                                                class="category-action category-deactivate"
                                                title="Deactivate Maintenance Type"
                                                aria-label="Deactivate Maintenance Type">

                                                <i class="fas fa-toggle-on"></i>

                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <form
                                            method="POST"
                                            style="display:inline-block;"
                                            onsubmit="return confirm('Are you sure you want to activate this maintenance type?');">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="maintenance_type_id"
                                                value="<?= (int)$type['mtid'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="activate"
                                            >

                                            <button
                                                type="submit"
                                                class="category-action category-activate"
                                                title="Activate Maintenance Type"
                                                aria-label="Activate Maintenance Type">

                                                <i class="fas fa-toggle-off"></i>

                                            </button>

                                        </form>

                                    <?php endif; ?>


                                    <!-- DELETE -->

                                    <form
                                        method="POST"
                                        style="display:inline-block;"
                                        onsubmit="return confirm('Are you sure you want to delete this maintenance type?');">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="maintenance_type_id"
                                            value="<?= (int)$type['mtid'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete"
                                        >

                                        <button
                                            type="submit"
                                            class="category-action"
                                            title="Delete Maintenance Type"
                                            aria-label="Delete Maintenance Type">

                                            <i class="fas fa-trash-alt"></i>

                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>


                    <?php else: ?>

                        <tr>

                            <td colspan="4" class="category-empty">

                                <i class="fas fa-tools fa-2x mb-3"></i>

                                <br>

                                <?php if ($search !== '' || $statusFilter !== ''): ?>

                                    No maintenance types found matching the selected filters.

                                <?php else: ?>

                                    No maintenance types found.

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

// Automatically dismiss success messages after 2 seconds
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
