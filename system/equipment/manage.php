
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Equipment Management';
$activePage = 'equipment';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =====================================================
   HANDLE EQUIPMENT ACTIONS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    // Validate CSRF token
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {

        $_SESSION['equipment_message'] = [
            'type' => 'danger',
            'text' => 'Invalid request. Please try again.'
        ];

        header('Location: manage.php');
        exit();
    }

    $equipmentId = filter_input(INPUT_POST, 'equipment_id', FILTER_VALIDATE_INT);

    if (!$equipmentId) {

        $_SESSION['equipment_message'] = [
            'type' => 'danger',
            'text' => 'Invalid equipment selected.'
        ];

        header('Location: manage.php');
        exit();
    }


    /* ACTIVATE / DEACTIVATE EQUIPMENT */

    if ($action === 'activate' || $action === 'deactivate') {

        $newStatus = ($action === 'activate') ? 'Available' : 'Unavailable';

        $stmt = $db->prepare("
            UPDATE equipment
            SET AvailabilityStatus = ?
            WHERE EquipmentId = ?
            AND AvailabilityStatus IN ('Available', 'Unavailable')
        ");

        $stmt->bind_param('si', $newStatus, $equipmentId);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {

            $_SESSION['equipment_message'] = [
                'type' => 'success',
                'text' => ($action === 'activate')
                    ? 'Equipment activated successfully. It is now available.'
                    : 'Equipment deactivated successfully. It is now unavailable.'
            ];

        } else {

            $_SESSION['equipment_message'] = [
                'type' => 'warning',
                'text' => 'The equipment status could not be changed. It may already have this status or may be reserved or under maintenance.'
            ];
        }

        $stmt->close();

        header('Location: manage.php');
        exit();
    }


    /* DELETE EQUIPMENT */

    if ($action === 'delete') {

        $stmt = $db->prepare("
            SELECT EquipmentImage
            FROM equipment
            WHERE EquipmentId = ?
        ");

        $stmt->bind_param('i', $equipmentId);
        $stmt->execute();

        $equipment = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$equipment) {

            $_SESSION['equipment_message'] = [
                'type' => 'danger',
                'text' => 'Equipment record not found.'
            ];

            header('Location: manage.php');
            exit();
        }

        try {

            $delete = $db->prepare("
                DELETE FROM equipment
                WHERE EquipmentId = ?
            ");

            $delete->bind_param('i', $equipmentId);
            $delete->execute();

            if ($delete->affected_rows > 0) {

                $image = $equipment['EquipmentImage'] ?? '';

                if ($image !== '') {

                    $imagePath = realpath(__DIR__ . '/../' . $image);
                    $uploadDirectory = realpath(__DIR__ . '/../uploads/equipment');

                    if (
                        $imagePath &&
                        $uploadDirectory &&
                        strpos($imagePath, $uploadDirectory . DIRECTORY_SEPARATOR) === 0 &&
                        is_file($imagePath)
                    ) {
                        unlink($imagePath);
                    }
                }

                $_SESSION['equipment_message'] = [
                    'type' => 'success',
                    'text' => 'Equipment deleted successfully.'
                ];

            } else {

                $_SESSION['equipment_message'] = [
                    'type' => 'danger',
                    'text' => 'Unable to delete equipment.'
                ];
            }

            $delete->close();

        } catch (mysqli_sql_exception $e) {

            $_SESSION['equipment_message'] = [
                'type' => 'danger',
                'text' => 'This equipment cannot be deleted because it is linked to existing reservations or other records.'
            ];
        }

        header('Location: manage.php');
        exit();
    }
}


/* =====================================================
   SEARCH EQUIPMENT
===================================================== */

$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT
        EquipmentId,
        SerialNumber,
        EquipmentName,
        Category,
        Description,
        EquipmentImage,
        AvailabilityStatus,
        Location,
        CreatedAt
    FROM equipment
";

if ($search !== '') {

    $sql .= "
        WHERE EquipmentName LIKE ?
        OR SerialNumber LIKE ?
        OR Category LIKE ?
        OR Location LIKE ?
    ";
}

$sql .= " ORDER BY EquipmentId DESC";

$stmt = $db->prepare($sql);

if ($search !== '') {

    $searchValue = "%{$search}%";

    $stmt->bind_param(
        'ssss',
        $searchValue,
        $searchValue,
        $searchValue,
        $searchValue
    );
}

$stmt->execute();

$result = $stmt->get_result();

$equipmentList = [];

while ($row = $result->fetch_assoc()) {
    $equipmentList[] = $row;
}

$stmt->close();


/* =====================================================
   EQUIPMENT STATISTICS
===================================================== */

$statsResult = $db->query("
    SELECT
        COUNT(*) AS total,

        SUM(CASE
            WHEN AvailabilityStatus = 'Available'
            THEN 1 ELSE 0
        END) AS available,

        SUM(CASE
            WHEN AvailabilityStatus = 'Reserved'
            THEN 1 ELSE 0
        END) AS reserved,

        SUM(CASE
            WHEN AvailabilityStatus = 'Unavailable'
            THEN 1 ELSE 0
        END) AS unavailable,

        SUM(CASE
            WHEN AvailabilityStatus = 'Under Maintenance'
            THEN 1 ELSE 0
        END) AS maintenance

    FROM equipment
");

$stats = $statsResult->fetch_assoc();

$totalEquipment = (int)($stats['total'] ?? 0);
$availableEquipment = (int)($stats['available'] ?? 0);
$reservedEquipment = (int)($stats['reserved'] ?? 0);
$unavailableEquipment = (int)($stats['unavailable'] ?? 0);
$maintenanceEquipment = (int)($stats['maintenance'] ?? 0);


/* =====================================================
   SUCCESS / ERROR MESSAGE
===================================================== */

$message = $_SESSION['equipment_message'] ?? null;
unset($_SESSION['equipment_message']);


/* =====================================================
   PAGE CONTENT
===================================================== */

ob_start();
?>

<style>

/* PAGE HEADING */

.equipment-heading {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.equipment-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}


/* STATISTICS CARDS */

.equipment-stat-card {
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

.equipment-stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 16px rgba(16,42,67,.08);
}

.equipment-stat-card h3 {
    color: #102a43;
    font-size: 26px;
    font-weight: 700;
    margin-bottom: 4px;
}

.equipment-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.equipment-stat-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;
    border-radius: 11px;

    display: flex;
    justify-content: center;
    align-items: center;

    font-size: 18px;
}

.equipment-total-icon {
    color: #1769aa;
    background: #eaf2ff;
}

.equipment-available-icon {
    color: #15966b;
    background: #e7f7ef;
}

.equipment-reserved-icon {
    color: #1769aa;
    background: #e5f1ff;
}

.equipment-unavailable-icon {
    color: #d9822b;
    background: #fff2e6;
}

.equipment-maintenance-icon {
    color: #7952b3;
    background: #f1eaff;
}


/* EQUIPMENT TABLE */

.equipment-table-card {
    background: #ffffff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.equipment-table-title {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
}

.equipment-search {
    max-width: 350px;
}

.equipment-search .form-control {
    height: 40px;
    font-size: 12px;
    border-color: #dce6f0;
    border-radius: 8px 0 0 8px;
    box-shadow: none;
}

.equipment-search .form-control:focus {
    border-color: #1769aa;
}

.equipment-search .btn {
    border-radius: 0 8px 8px 0;
}

.equipment-table {
    margin-top: 18px;
}

.equipment-table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
    border-bottom: 1px solid #e9eff5;
}

.equipment-table tbody td {
    padding: 13px 12px;
    vertical-align: middle;
    color: #294766;
    font-size: 12px;
}

.equipment-table tbody tr:hover {
    background: #f9fbfd;
}


/* EQUIPMENT IMAGE */

.equipment-thumb {
    width: 48px;
    height: 43px;
    border-radius: 7px;
    object-fit: cover;
    background: #eaf2f9;
    border: 1px solid #e9eff5;
}

.equipment-placeholder {
    width: 48px;
    height: 43px;
    border-radius: 7px;

    display: inline-flex;
    align-items: center;
    justify-content: center;

    background: #eaf2f9;
    color: #1769aa;
    font-size: 18px;
}


/* EQUIPMENT NAME */

.equipment-name {
    color: #102a43;
    font-weight: 600;
}


/* STATUS LABELS */

.equipment-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.status-available {
    background: #e4f5ed;
    color: #168052;
}

.status-reserved {
    background: #e5f1ff;
    color: #1769aa;
}

.status-unavailable {
    background: #fff4df;
    color: #b77908;
}

.status-maintenance {
    background: #f1eaff;
    color: #7952b3;
}


/* ACTION BUTTONS */

.equipment-action {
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

.equipment-action:hover {
    background: #f0f5fa;
    color: #1769aa;
    border-color: #cbddeb;
}


/* ACTIVATE / DEACTIVATE BUTTONS */

.equipment-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;

    border: none;
    border-radius: 6px;
    padding: 7px 9px;

    font-size: 10px;
    font-weight: 600;

    cursor: pointer;
    white-space: nowrap;
    transition: all .2s ease;
}

.equipment-activate {
    background: #e4f5ed;
    color: #168052;
}

.equipment-activate:hover {
    background: #168052;
    color: #ffffff;
}

.equipment-deactivate {
    background: #fff0ed;
    color: #d9534f;
}

.equipment-deactivate:hover {
    background: #d9534f;
    color: #ffffff;
}


/* EMPTY MESSAGE */

.equipment-empty {
    text-align: center;
    padding: 45px 15px !important;
    color: #8798a9 !important;
}


/* RESPONSIVE DESIGN */

@media (max-width: 991px) {
    .equipment-stat-card {
        padding: 15px;
    }

    .equipment-stat-card h3 {
        font-size: 23px;
    }
}

@media (max-width: 768px) {
    .equipment-table-card {
        padding: 15px;
    }

    .equipment-search {
        max-width: 100%;
        width: 100%;
        margin-top: 15px;
    }
}

</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>

        <h3 class="equipment-heading">
            Equipment Management
        </h3>

        <p class="equipment-description">
            Add, view and manage laboratory equipment.
        </p>

    </div>

    <a href="add.php" class="btn btn-primary">

        <i class="fas fa-plus me-2"></i>
        Add Equipment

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


<!-- EQUIPMENT STATISTICS -->

<div class="row">

    <div class="col-xl col-lg-4 col-md-4 col-sm-6 col-12">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format($totalEquipment) ?></h3>
                <p>Total Equipment</p>
            </div>
            <div class="equipment-stat-icon equipment-total-icon">
                <i class="fas fa-microscope"></i>
            </div>
        </div>
    </div>


    <div class="col-xl col-lg-4 col-md-4 col-sm-6 col-12">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format($availableEquipment) ?></h3>
                <p>Available</p>
            </div>
            <div class="equipment-stat-icon equipment-available-icon">
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
    </div>


    <div class="col-xl col-lg-4 col-md-4 col-sm-6 col-12">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format($reservedEquipment) ?></h3>
                <p>Reserved</p>
            </div>
            <div class="equipment-stat-icon equipment-reserved-icon">
                <i class="fas fa-calendar-check"></i>
            </div>
        </div>
    </div>


    <div class="col-xl col-lg-4 col-md-4 col-sm-6 col-12">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format($unavailableEquipment) ?></h3>
                <p>Unavailable</p>
            </div>
            <div class="equipment-stat-icon equipment-unavailable-icon">
                <i class="fas fa-ban"></i>
            </div>
        </div>
    </div>


    <div class="col-xl col-lg-4 col-md-4 col-sm-6 col-12">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format($maintenanceEquipment) ?></h3>
                <p>Under Maintenance</p>
            </div>
            <div class="equipment-stat-icon equipment-maintenance-icon">
                <i class="fas fa-tools"></i>
            </div>
        </div>
    </div>

</div>


<!-- REGISTERED EQUIPMENT TABLE -->

<div class="equipment-table-card">

    <div class="d-flex flex-wrap justify-content-between align-items-center">

        <div>
            <h5 class="equipment-table-title mb-1">
                Registered Equipment
            </h5>

            <small class="text-muted">
                Laboratory equipment records
            </small>
        </div>


        <!-- SEARCH -->

        <form method="GET" class="equipment-search">

            <div class="input-group">

                <input
                    type="text"
                    name="search"
                    class="form-control"
                    placeholder="Search equipment..."
                    value="<?= htmlspecialchars($search) ?>"
                >

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i>
                </button>

            </div>

        </form>

    </div>


    <!-- EQUIPMENT TABLE -->

    <div class="table-responsive">

        <table class="table table-hover equipment-table">

            <thead>

                <tr>
                    <th>IMAGE</th>
                    <th>EQUIPMENT</th>
                    <th>SERIAL NUMBER</th>
                    <th>CATEGORY</th>
                    <th>LOCATION</th>
                    <th>STATUS</th>
                    <th>ACTIONS</th>
                </tr>

            </thead>


            <tbody>

            <?php if (count($equipmentList) > 0): ?>

                <?php foreach ($equipmentList as $item): ?>

                    <?php

                    $image = $item['EquipmentImage'] ?? '';

                    $imageFile = $image !== ''
                        ? __DIR__ . '/../' . $image
                        : '';

                    $imageUrl = $image !== ''
                        ? '../' . ltrim($image, '/')
                        : '';

                    $status = $item['AvailabilityStatus'] ?? '';

                    $statusClass = 'status-unavailable';

                    if ($status === 'Available') {
                        $statusClass = 'status-available';
                    } elseif ($status === 'Reserved') {
                        $statusClass = 'status-reserved';
                    } elseif ($status === 'Under Maintenance') {
                        $statusClass = 'status-maintenance';
                    }

                    ?>

                    <tr>

                        <!-- IMAGE -->

                        <td>

                            <?php if ($imageFile !== '' && is_file($imageFile)): ?>

                                <img
                                    src="<?= htmlspecialchars($imageUrl) ?>"
                                    class="equipment-thumb"
                                    alt="Equipment"
                                >

                            <?php else: ?>

                                <span class="equipment-placeholder">
                                    <i class="fas fa-microscope"></i>
                                </span>

                            <?php endif; ?>

                        </td>


                        <!-- EQUIPMENT NAME -->

                        <td>

                            <div class="equipment-name">
                                <?= htmlspecialchars($item['EquipmentName']) ?>
                            </div>

                            <small class="text-muted">
                                ID: #<?= (int)$item['EquipmentId'] ?>
                            </small>

                        </td>


                        <!-- SERIAL NUMBER -->

                        <td>
                            <?= htmlspecialchars($item['SerialNumber']) ?>
                        </td>


                        <!-- CATEGORY -->

                        <td>
                            <?= htmlspecialchars($item['Category']) ?>
                        </td>


                        <!-- LOCATION -->

                        <td>
                            <?= htmlspecialchars($item['Location']) ?>
                        </td>


                        <!-- STATUS -->

                        <td>

                            <span class="equipment-status <?= $statusClass ?>">
                                <?= htmlspecialchars($status) ?>
                            </span>

                        </td>


                        <!-- ACTIONS -->

                        <td class="text-nowrap">

                            <!-- EDIT -->

                            <a
                                href="edit.php?id=<?= (int)$item['EquipmentId'] ?>"
                                class="equipment-action"
                                title="Edit Equipment"
                            >
                                <i class="fas fa-edit"></i>
                            </a>


                            <!-- ACTIVATE / DEACTIVATE -->

                            <?php if ($status === 'Available'): ?>

                                <form
                                    method="POST"
                                    style="display:inline-block;"
                                    onsubmit="return confirm('Are you sure you want to deactivate this equipment? It will no longer be available for reservation.');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="equipment_id"
                                        value="<?= (int)$item['EquipmentId'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="deactivate"
                                    >

                                    <button
                                        type="submit"
                                        class="equipment-toggle equipment-deactivate"
                                        title="Deactivate Equipment"
                                    >
                                        <i class="fas fa-toggle-on"></i>
                                        Deactivate
                                    </button>

                                </form>


                            <?php elseif ($status === 'Unavailable'): ?>

                                <form
                                    method="POST"
                                    style="display:inline-block;"
                                    onsubmit="return confirm('Are you sure you want to activate this equipment? It will become available for reservation.');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="equipment_id"
                                        value="<?= (int)$item['EquipmentId'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="activate"
                                    >

                                    <button
                                        type="submit"
                                        class="equipment-toggle equipment-activate"
                                        title="Activate Equipment"
                                    >
                                        <i class="fas fa-toggle-off"></i>
                                        Activate
                                    </button>

                                </form>

                            <?php endif; ?>


                            <!-- DELETE -->

                            <form
                                method="POST"
                                style="display:inline-block;"
                                onsubmit="return confirm('Are you sure you want to delete this equipment?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="equipment_id"
                                    value="<?= (int)$item['EquipmentId'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="delete"
                                >

                                <button
                                    type="submit"
                                    class="equipment-action"
                                    title="Delete Equipment"
                                >
                                    <i class="fas fa-trash-alt"></i>
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>


            <?php else: ?>

                <tr>

                    <td colspan="7" class="equipment-empty">

                        <i class="fas fa-microscope fa-2x mb-3"></i>

                        <br>

                        No equipment found.

                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
