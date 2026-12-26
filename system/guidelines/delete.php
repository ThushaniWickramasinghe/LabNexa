
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Delete Guideline';
$activePage = 'guidelines';

/* ---------------------------------
   CSRF TOKEN
--------------------------------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ---------------------------------
   ESCAPE FUNCTION
--------------------------------- */
if (!function_exists('deleteGuidelineEscape')) {
    function deleteGuidelineEscape($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/* ---------------------------------
   GET GUIDELINE ID
--------------------------------- */
$ruleId = filter_var(
    $_POST['rule_id'] ?? $_GET['id'] ?? '',
    FILTER_VALIDATE_INT
);

if (!$ruleId || $ruleId <= 0) {
    header("Location: manage.php");
    exit;
}

/* ---------------------------------
   GET GUIDELINE DETAILS
--------------------------------- */
$stmt = $db->prepare("
    SELECT
        RuleId,
        Category,
        RuleDescription,
        DisplayOrder,
        Status,
        CreatedAt
    FROM rules_guidelines
    WHERE RuleId = ?
");

$stmt->bind_param("i", $ruleId);
$stmt->execute();

$result = $stmt->get_result();
$guideline = $result->fetch_assoc();

$stmt->close();

if (!$guideline) {
    header("Location: manage.php");
    exit;
}

$error = '';

/* ---------------------------------
   DELETE GUIDELINE
--------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        )
    ) {
        die('Invalid security token.');
    }

    $stmt = $db->prepare("
        DELETE FROM rules_guidelines
        WHERE RuleId = ?
    ");

    if ($stmt) {

        $stmt->bind_param("i", $ruleId);

        if ($stmt->execute()) {

            $stmt->close();

            header("Location: manage.php?success=deleted");
            exit;

        } else {

            $error = 'Unable to delete this guideline. Please try again.';
            $stmt->close();
        }

    } else {

        $error = 'Unable to prepare the delete request. Please try again.';
    }
}

ob_start();
?>

<style>

/* ---------------------------------
   PAGE HEADING
--------------------------------- */
.guideline-delete-heading {
    color: #173b57;
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 5px;
}

.guideline-delete-subtitle {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 0;
}

/* ---------------------------------
   BACK BUTTON
--------------------------------- */
.guideline-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #ffffff;
    color: #245f87;
    border: 1px solid #245f87;
    border-radius: 7px;
    padding: 9px 17px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s ease;
}

.guideline-back-btn:hover {
    background: #245f87;
    color: #ffffff;
}

/* ---------------------------------
   CARD DESIGN
--------------------------------- */
.guideline-delete-card {
    background: #ffffff;
    border: 1px solid #e7edf3;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(16, 42, 67, 0.04);
    overflow: hidden;
}

.guideline-delete-card-header {
    background: #f5f9fc;
    border-bottom: 1px solid #e7edf3;
    padding: 17px 24px;
}

.guideline-delete-card-header h6 {
    color: #173b57;
    font-size: 14px;
    font-weight: 700;
    margin: 0;
}

.guideline-delete-card-body {
    padding: 25px;
}

/* ---------------------------------
   WARNING
--------------------------------- */
.guideline-delete-warning {
    background: #fff8e9;
    border: 1px solid #f3dfae;
    color: #856404;
    border-radius: 8px;
    padding: 15px 17px;
    font-size: 12px;
    line-height: 1.7;
}

.guideline-delete-warning i {
    color: #d99a20;
    font-size: 17px;
}

/* ---------------------------------
   DETAILS
--------------------------------- */
.guideline-detail-label {
    display: block;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 7px;
}

.guideline-detail-value {
    color: #344f68;
    font-size: 13px;
    font-weight: 500;
    margin-bottom: 0;
}

.guideline-description-box {
    background: #f7f9fc;
    border: 1px solid #e8eef4;
    border-radius: 8px;
    padding: 15px;
    color: #52677d;
    font-size: 12px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

/* ---------------------------------
   STATUS
--------------------------------- */
.guideline-status-badge {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
}

.guideline-status-active {
    color: #168052;
    background: #e4f5ed;
}

.guideline-status-inactive {
    color: #b77908;
    background: #fff4df;
}

/* ---------------------------------
   BUTTONS
--------------------------------- */
.guideline-delete-btn {
    background: #dc3545;
    border: 1px solid #dc3545;
    color: #ffffff;
    border-radius: 7px;
    padding: 10px 20px;
    font-size: 12px;
    font-weight: 600;
}

.guideline-delete-btn:hover {
    background: #bb2d3b;
    border-color: #bb2d3b;
    color: #ffffff;
}

.guideline-cancel-btn {
    border: 1px solid #d5dee7;
    color: #52677d;
    background: #ffffff;
    border-radius: 7px;
    padding: 10px 20px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
}

.guideline-cancel-btn:hover {
    background: #f5f8fb;
    color: #344f68;
}

/* ---------------------------------
   RESPONSIVE
--------------------------------- */
@media (max-width: 576px) {

    .guideline-delete-card-body {
        padding: 17px;
    }

}

</style>


<div class="container-fluid">

    <!-- ---------------------------------
         PAGE HEADING AND BACK BUTTON
    --------------------------------- -->
    <div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

        <div>

            <h4 class="guideline-delete-heading">
                Delete Guideline
            </h4>

            <p class="guideline-delete-subtitle">
                Review the guideline details before confirming deletion.
            </p>

        </div>

        <a href="manage.php" class="guideline-back-btn">

            <i class="fas fa-arrow-left"></i>

            Back to Guidelines

        </a>

    </div>


    <!-- ---------------------------------
         ERROR MESSAGE
    --------------------------------- -->
    <?php if ($error !== ''): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <i class="fas fa-exclamation-circle me-2"></i>

            <?= deleteGuidelineEscape($error) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>


    <!-- ---------------------------------
         DELETE CARD
    --------------------------------- -->
    <div class="guideline-delete-card">

        <div class="guideline-delete-card-header">

            <h6>
                <i class="fas fa-trash-alt me-2"></i>
                Guideline Information
            </h6>

        </div>


        <div class="guideline-delete-card-body">


            <!-- WARNING MESSAGE -->
            <div class="guideline-delete-warning mb-4">

                <div class="d-flex align-items-start gap-3">

                    <i class="fas fa-exclamation-triangle mt-1"></i>

                    <div>

                        <strong>Confirm Guideline Deletion</strong>

                        <div>
                            Are you sure you want to permanently delete this guideline?
                            This action cannot be undone.
                        </div>

                    </div>

                </div>

            </div>


            <!-- GUIDELINE ID -->
            <div class="mb-4">

                <label class="guideline-detail-label">
                    Rule ID
                </label>

                <p class="guideline-detail-value">
                    <?= (int)$guideline['RuleId'] ?>
                </p>

            </div>


            <!-- CATEGORY -->
            <div class="mb-4">

                <label class="guideline-detail-label">
                    Category
                </label>

                <p class="guideline-detail-value">
                    <?= deleteGuidelineEscape($guideline['Category']) ?>
                </p>

            </div>


            <!-- DESCRIPTION -->
            <div class="mb-4">

                <label class="guideline-detail-label">
                    Rule Description
                </label>

                <div class="guideline-description-box">

                    <?= nl2br(deleteGuidelineEscape(
                        $guideline['RuleDescription']
                    )) ?>

                </div>

            </div>


            <div class="row">

                <!-- DISPLAY ORDER -->
                <div class="col-md-6 mb-4">

                    <label class="guideline-detail-label">
                        Display Order
                    </label>

                    <p class="guideline-detail-value">
                        <?= (int)$guideline['DisplayOrder'] ?>
                    </p>

                </div>


                <!-- STATUS -->
                <div class="col-md-6 mb-4">

                    <label class="guideline-detail-label">
                        Status
                    </label>

                    <p class="mb-0">

                        <?php if ($guideline['Status'] === 'Active'): ?>

                            <span class="guideline-status-badge guideline-status-active">

                                <i class="fas fa-check-circle me-1"></i>
                                Active

                            </span>

                        <?php else: ?>

                            <span class="guideline-status-badge guideline-status-inactive">

                                <i class="fas fa-ban me-1"></i>
                                Inactive

                            </span>

                        <?php endif; ?>

                    </p>

                </div>

            </div>


            <hr class="my-3">


            <!-- ---------------------------------
                 CONFIRMATION FORM
            --------------------------------- -->
            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= deleteGuidelineEscape($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="rule_id"
                       value="<?= (int)$ruleId ?>">

                <div class="d-flex flex-wrap gap-2 mt-3">

                    <button
                        type="submit"
                        class="btn guideline-delete-btn"
                        onclick="return confirm('Are you sure you want to permanently delete this guideline?');"
                    >

                        <i class="fas fa-trash-alt me-2"></i>

                        Delete Guideline

                    </button>


                    <a href="manage.php" class="btn guideline-cancel-btn">

                        Cancel

                    </a>

                </div>

            </form>

        </div>

    </div>

</div>


<?php
$content = ob_get_clean();
include __DIR__ . '/../layouts.php';
?>
