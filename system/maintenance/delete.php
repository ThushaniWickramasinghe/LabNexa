
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Delete Maintenance Record';
$activePage = 'maintenance';


/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$maintenanceId = (int)($_GET['id'] ?? $_POST['maintenance_id'] ?? 0);

if ($maintenanceId <= 0) {
    header('Location: manage.php');
    exit;
}

$errorMessage = '';


/* =====================================================
   FETCH MAINTENANCE RECORD
===================================================== */

$stmt = $db->prepare("
    SELECT
        m.*,
        e.EquipmentName,
        e.SerialNumber,
        e.EquipmentImage,
        e.Category,
        e.AvailabilityStatus
    FROM maintenance m
    INNER JOIN equipment e
        ON m.EquipmentId = e.EquipmentId
    WHERE m.MaintenanceId = ?
");

$stmt->bind_param("i", $maintenanceId);
$stmt->execute();

$maintenance = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$maintenance) {
    header('Location: manage.php?error=notfound');
    exit;
}


/* =====================================================
   DELETE MAINTENANCE RECORD
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_SESSION['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )
    ) {

        $errorMessage = 'Invalid security token. Please refresh the page.';

    } else {

        $transactionStarted = false;

        try {

            $db->begin_transaction();
            $transactionStarted = true;


            /* LOCK MAINTENANCE RECORD */

            $stmt = $db->prepare("
                SELECT EquipmentId
                FROM maintenance
                WHERE MaintenanceId = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $maintenanceId);
            $stmt->execute();

            $record = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$record) {
                throw new Exception('Maintenance record not found.');
            }

            $equipmentId = (int)$record['EquipmentId'];


            /* LOCK EQUIPMENT RECORD */

            $stmt = $db->prepare("
                SELECT EquipmentId
                FROM equipment
                WHERE EquipmentId = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $equipmentId);
            $stmt->execute();

            $equipment = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$equipment) {
                throw new Exception('Equipment record not found.');
            }


            /* DELETE MAINTENANCE RECORD */

            $stmt = $db->prepare("
                DELETE FROM maintenance
                WHERE MaintenanceId = ?
            ");

            $stmt->bind_param("i", $maintenanceId);
            $stmt->execute();

            $stmt->close();


            /* SET EQUIPMENT STATUS TO AVAILABLE */

            $stmt = $db->prepare("
                UPDATE equipment
                SET AvailabilityStatus = 'Available'
                WHERE EquipmentId = ?
            ");

            $stmt->bind_param("i", $equipmentId);
            $stmt->execute();

            $stmt->close();


            /* COMMIT TRANSACTION */

            $db->commit();
            $transactionStarted = false;

            header('Location: manage.php?success=deleted');
            exit;


        } catch (Throwable $e) {

            if ($transactionStarted) {
                $db->rollback();
            }

            $errorMessage = $e->getMessage();
        }
    }
}


/* =====================================================
   PAGE CONTENT
===================================================== */

ob_start();
?>

<style>

/* PAGE WRAPPER */

.delete-page-wrapper {
    width: 100%;
    padding: 5px 0 25px;
}


/* PAGE HEADING */

.delete-page-heading {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.delete-page-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}


/* MAIN CARD */

.delete-card {
    width: 100%;
    max-width: 680px;
    margin: 0 auto;
    background: #ffffff;
    border: 1px solid #e4eaf1;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 5px 20px rgba(16, 42, 67, 0.05);
}


/* CARD HEADER */

.delete-card-header {
    padding: 24px 25px;
    background: #f8fafc;
    border-bottom: 1px solid #e8edf3;
    text-align: center;
}

.delete-icon-wrapper {
    width: 65px;
    height: 65px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 14px;
    background: #fff0f0;
    border: 1px solid #f5d0d0;
    border-radius: 50%;
    color: #dc3545;
    font-size: 25px;
}

.delete-card-title {
    color: #102a43;
    font-size: 19px;
    font-weight: 700;
    margin-bottom: 7px;
}

.delete-card-subtitle {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}


/* CARD BODY */

.delete-card-body {
    padding: 25px;
}


/* WARNING */

.delete-warning {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    margin-bottom: 22px;
    background: #fff8eb;
    border: 1px solid #f5dfb8;
    border-left: 4px solid #e6a23c;
    border-radius: 7px;
    color: #805b20;
    font-size: 12px;
    line-height: 1.7;
}

.delete-warning i {
    font-size: 16px;
    margin-top: 2px;
}


/* EQUIPMENT INFORMATION */

.delete-section-title {
    color: #244e70;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 14px;
}

.delete-equipment-box {
    display: flex;
    align-items: center;
    gap: 17px;
    padding: 17px;
    background: #f8fafc;
    border: 1px solid #e4eaf1;
    border-radius: 9px;
    margin-bottom: 20px;
}

.delete-equipment-image-wrapper {
    width: 95px;
    height: 90px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background: #ffffff;
    border: 1px solid #e0e7ef;
    border-radius: 8px;
}

.delete-equipment-image {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.delete-image-placeholder {
    color: #a4b2c0;
    font-size: 25px;
}

.delete-equipment-name {
    color: #173e5c;
    font-size: 15px;
    font-weight: 700;
    margin-bottom: 7px;
}

.delete-equipment-meta {
    color: #71869d;
    font-size: 11px;
    margin-top: 4px;
}


/* DETAILS GRID */

.delete-details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    padding: 17px;
    background: #ffffff;
    border: 1px solid #e4eaf1;
    border-radius: 9px;
    margin-bottom: 22px;
}

.delete-detail-item {
    min-width: 0;
}

.delete-detail-label {
    display: block;
    color: #8798a9;
    font-size: 10px;
    font-weight: 600;
    margin-bottom: 5px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}

.delete-detail-value {
    display: block;
    color: #344f68;
    font-size: 12px;
    font-weight: 600;
    overflow-wrap: anywhere;
}


/* STATUS */

.delete-status {
    display: inline-block;
    padding: 5px 10px;
    background: #fff3df;
    color: #a66b14;
    border-radius: 5px;
    font-size: 10px;
    font-weight: 700;
}


/* AVAILABILITY INFORMATION */

.delete-availability-info {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    margin-bottom: 22px;
    background: #eef6fc;
    border: 1px solid #dceaf5;
    border-radius: 7px;
    color: #345c7b;
    font-size: 11px;
    line-height: 1.7;
}

.delete-availability-info i {
    color: #245f87;
    margin-top: 2px;
}


/* ERROR MESSAGE */

.delete-error {
    padding: 11px 14px;
    margin-bottom: 20px;
    border-radius: 7px;
    font-size: 12px;
}


/* ACTION BUTTONS */

.delete-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding-top: 19px;
    border-top: 1px solid #e8edf3;
}

.delete-actions .btn {
    min-height: 40px;
    padding: 9px 18px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}

.delete-actions .btn-danger {
    background: #dc3545;
    border-color: #dc3545;
}

.delete-actions .btn-danger:hover {
    background: #bb2d3b;
    border-color: #bb2d3b;
}

.delete-actions .btn-secondary {
    color: #52677b;
    background: #f7f9fb;
    border-color: #dce4ed;
}

.delete-actions .btn-secondary:hover {
    background: #edf2f6;
}


/* RESPONSIVE */

@media (max-width: 575px) {

    .delete-card-header {
        padding: 20px 16px;
    }

    .delete-card-body {
        padding: 18px;
    }

    .delete-equipment-box {
        align-items: flex-start;
        gap: 12px;
        padding: 12px;
    }

    .delete-equipment-image-wrapper {
        width: 75px;
        height: 75px;
    }

    .delete-equipment-name {
        font-size: 13px;
    }

    .delete-details {
        grid-template-columns: 1fr;
        gap: 14px;
    }

    .delete-actions {
        flex-direction: column-reverse;
    }

    .delete-actions .btn {
        width: 100%;
    }

}

</style>


<!-- PAGE HEADING -->

<div class="delete-page-wrapper">

    <div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

        <div>

            <h2 class="delete-page-heading">
                Delete Maintenance Record
            </h2>

            <p class="delete-page-description">
                Review the maintenance information before deleting this record.
            </p>

        </div>

       <a href="manage.php"
       class="btn btn-primary"
       style="background-color: #245f87; border-color: #245f87; font-size: 12px; font-weight: 600; padding: 10px 20px;">

        <i class="fas fa-chevron-left me-2"></i>
        Back

    </a>

    </div>


    <!-- DELETE CONFIRMATION CARD -->

    <div class="delete-card">


        <!-- CARD HEADER -->

        <div class="delete-card-header">

            <div class="delete-icon-wrapper">
                <i class="fas fa-trash-alt"></i>
            </div>

            <h4 class="delete-card-title">
                Confirm Deletion
            </h4>

            <p class="delete-card-subtitle">
                Are you sure you want to delete this maintenance record?
            </p>

        </div>


        <!-- CARD BODY -->

        <div class="delete-card-body">


            <!-- ERROR MESSAGE -->

            <?php if ($errorMessage): ?>

                <div class="alert alert-danger delete-error">

                    <i class="fas fa-exclamation-circle me-2"></i>

                    <?= htmlspecialchars($errorMessage) ?>

                </div>

            <?php endif; ?>


            <!-- WARNING -->

            <div class="delete-warning">

                <i class="fas fa-exclamation-triangle"></i>

                <div>
                    <strong>Warning: This action cannot be undone.</strong>
                    Deleting this maintenance record will permanently remove
                    its information from the system.
                </div>

            </div>


            <!-- EQUIPMENT DETAILS -->

            <h5 class="delete-section-title">
                <i class="fas fa-microscope me-2"></i>
                Equipment Information
            </h5>


            <div class="delete-equipment-box">

                <div class="delete-equipment-image-wrapper">

                    <?php if (!empty($maintenance['EquipmentImage'])): ?>

                        <img
                            src="/labnexa/system/uploads/equipment/<?= rawurlencode(basename($maintenance['EquipmentImage'])) ?>"
                            class="delete-equipment-image"
                            alt="Equipment image"
                            onerror="this.style.display='none';"
                        >

                    <?php else: ?>

                        <i class="fas fa-image delete-image-placeholder"></i>

                    <?php endif; ?>

                </div>


                <div>

                    <div class="delete-equipment-name">
                        <?= htmlspecialchars($maintenance['EquipmentName']) ?>
                    </div>

                    <div class="delete-equipment-meta">
                        <i class="fas fa-barcode me-1"></i>
                        <?= htmlspecialchars($maintenance['SerialNumber']) ?>
                    </div>

                    <div class="delete-equipment-meta">
                        <i class="fas fa-layer-group me-1"></i>
                        <?= htmlspecialchars($maintenance['Category'] ?? 'Uncategorized') ?>
                    </div>

                </div>

            </div>


            <!-- MAINTENANCE DETAILS -->

            <h5 class="delete-section-title">
                <i class="fas fa-tools me-2"></i>
                Maintenance Information
            </h5>


            <div class="delete-details">

                <div class="delete-detail-item">

                    <span class="delete-detail-label">
                        Maintenance ID
                    </span>

                    <span class="delete-detail-value">
                        #<?= (int)$maintenance['MaintenanceId'] ?>
                    </span>

                </div>


                <div class="delete-detail-item">

                    <span class="delete-detail-label">
                        Maintenance Type
                    </span>

                    <span class="delete-detail-value">
                        <?= htmlspecialchars($maintenance['MaintenanceType']) ?>
                    </span>

                </div>


                <div class="delete-detail-item">

                    <span class="delete-detail-label">
                        Start Date
                    </span>

                    <span class="delete-detail-value">
                        <?= htmlspecialchars($maintenance['StartDate']) ?>
                    </span>

                </div>


                <div class="delete-detail-item">

                    <span class="delete-detail-label">
                        Expected End Date
                    </span>

                    <span class="delete-detail-value">
                        <?= htmlspecialchars($maintenance['EndDate'] ?? '-') ?>
                    </span>

                </div>


                <div class="delete-detail-item">

                    <span class="delete-detail-label">
                        Maintenance Status
                    </span>

                    <span class="delete-detail-value">

                        <span class="delete-status">
                            <?= htmlspecialchars($maintenance['Status']) ?>
                        </span>

                    </span>

                </div>

            </div>


            <!-- EQUIPMENT AVAILABILITY INFORMATION -->

            <div class="delete-availability-info">

                <i class="fas fa-info-circle"></i>

                <div>
                    After deleting this record, the equipment availability
                    status will automatically be changed to
                    <strong>Available</strong>.
                </div>

            </div>


            <!-- DELETE FORM -->

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="maintenance_id"
                    value="<?= (int)$maintenanceId ?>"
                >


                <div class="delete-actions">

                    <a href="manage.php" class="btn btn-secondary">
                  
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="btn btn-danger"
                        onclick="return confirm('Are you sure you want to permanently delete this maintenance record?');"
                    >
                        <i class="fas fa-trash-alt me-2"></i>
                        Delete Record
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
