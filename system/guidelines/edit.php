
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Edit Guideline';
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
if (!function_exists('editGuidelineEscape')) {
    function editGuidelineEscape($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/* ---------------------------------
   GET ACTIVE CATEGORIES FROM DATABASE
--------------------------------- */
$categories = [];

$categoryResult = $db->query("
    SELECT g_id, g_name
    FROM guide_category
    WHERE LOWER(TRIM(CAST(g_status AS CHAR))) IN ('active', '1')
    ORDER BY g_name ASC
");

if ($categoryResult) {
    while ($row = $categoryResult->fetch_assoc()) {
        $categories[] = $row;
    }
}

/* ---------------------------------
   VALIDATE GUIDELINE ID
--------------------------------- */
$ruleId = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);

if (!$ruleId || $ruleId <= 0) {
    header("Location: manage.php");
    exit;
}

/* ---------------------------------
   GET EXISTING GUIDELINE
--------------------------------- */
$stmt = $db->prepare("
    SELECT RuleId, Category, RuleDescription, DisplayOrder, Status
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

/* ---------------------------------
   INITIAL FORM VALUES
--------------------------------- */
$errors = [];

$category = $guideline['Category'];
$description = $guideline['RuleDescription'];
$displayOrder = $guideline['DisplayOrder'];
$status = $guideline['Status'];

/* ---------------------------------
   UPDATE GUIDELINE
--------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die('Invalid security token.');
    }

    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $displayOrder = trim($_POST['display_order'] ?? '');
    $status = $_POST['status'] ?? '';

    /* Validate category against active database categories */
    $validCategory = false;

    foreach ($categories as $availableCategory) {
        if ($category === $availableCategory['g_name']) {
            $validCategory = true;
            break;
        }
    }

    if (!$validCategory) {
        $errors[] = 'Please select a valid active category.';
    }

    if ($description === '') {
        $errors[] = 'Please enter the guideline description.';
    }

    if (
        !filter_var($displayOrder, FILTER_VALIDATE_INT) ||
        (int)$displayOrder < 0
    ) {
        $errors[] = 'Please enter a valid display order.';
    }

    if (!in_array($status, ['Active', 'Inactive'], true)) {
        $errors[] = 'Invalid guideline status.';
    }

    /* ---------------------------------
       SAVE UPDATED GUIDELINE
    --------------------------------- */
    if (empty($errors)) {

        $order = (int)$displayOrder;

        $stmt = $db->prepare("
            UPDATE rules_guidelines
            SET Category = ?,
                RuleDescription = ?,
                DisplayOrder = ?,
                Status = ?
            WHERE RuleId = ?
        ");

        if ($stmt) {

            $stmt->bind_param(
                "ssisi",
                $category,
                $description,
                $order,
                $status,
                $ruleId
            );

            if ($stmt->execute()) {

                $stmt->close();

                header("Location: manage.php?success=updated");
                exit;

            } else {

                $errors[] = 'Unable to update the guideline. Please try again.';
            }

            $stmt->close();

        } else {

            $errors[] = 'Unable to prepare the update. Please try again.';
        }
    }
}

ob_start();
?>

<style>

/* ---------------------------------
   PAGE HEADING
--------------------------------- */
.guideline-edit-heading {
    color: #173b57;
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 5px;
}

.guideline-edit-subtitle {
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
    background: #245f87;
    color: #ffffff;
    border: 1px solid #245f87;
    border-radius: 7px;
    padding: 9px 17px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s ease;
}

.guideline-back-btn:hover {
    background: #194b6e;
    border-color: #194b6e;
    color: #ffffff;
}

/* ---------------------------------
   FORM CARD
--------------------------------- */
.guideline-edit-card {
    background: #ffffff;
    border: 1px solid #e7edf3;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(16, 42, 67, 0.04);
    overflow: hidden;
}

.guideline-edit-card-header {
    background: #f5f9fc;
    border-bottom: 1px solid #e7edf3;
    padding: 17px 24px;
}

.guideline-edit-card-header h6 {
    color: #173b57;
    font-size: 14px;
    font-weight: 700;
    margin: 0;
}

.guideline-edit-card-body {
    padding: 25px;
}

/* ---------------------------------
   FORM CONTROLS
--------------------------------- */
.guideline-edit-form .form-label {
    color: #344f68;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 8px;
}

.guideline-edit-form .form-control,
.guideline-edit-form .form-select {
    min-height: 42px;
    border: 1px solid #dce6ef;
    border-radius: 7px;
    font-size: 12px;
    color: #344f68;
    box-shadow: none;
}

.guideline-edit-form textarea.form-control {
    min-height: 120px;
    resize: vertical;
}

.guideline-edit-form .form-control:focus,
.guideline-edit-form .form-select:focus {
    border-color: #6b9fc2;
    box-shadow: 0 0 0 3px rgba(36, 95, 135, 0.08);
}

/* ---------------------------------
   BUTTONS
--------------------------------- */
.guideline-save-btn {
    background: #245f87;
    border: 1px solid #245f87;
    color: #ffffff;
    border-radius: 7px;
    padding: 10px 20px;
    font-size: 12px;
    font-weight: 600;
}

.guideline-save-btn:hover {
    background: #194b6e;
    border-color: #194b6e;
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

@media (max-width: 576px) {
    .guideline-edit-card-body {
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
            <h4 class="guideline-edit-heading">
                Edit Guideline
            </h4>

            <p class="guideline-edit-subtitle">
                Update the selected laboratory rule or guideline.
            </p>
        </div>

        <a href="manage.php" class="guideline-back-btn">
            <i class="fas fa-chevron-left me-2"></i>
            Back
        </a>

    </div>


    <!-- ---------------------------------
         ERROR MESSAGES
    --------------------------------- -->
    <?php if (!empty($errors)): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <i class="fas fa-exclamation-circle me-2"></i>

            <ul class="mb-0 ps-4">

                <?php foreach ($errors as $error): ?>

                    <li><?= editGuidelineEscape($error) ?></li>

                <?php endforeach; ?>

            </ul>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>


    <!-- ---------------------------------
         EDIT FORM CARD
    --------------------------------- -->
    <div class="guideline-edit-card">

        <div class="guideline-edit-card-header">

            <h6>
                <i class="fas fa-edit me-2"></i>
                Guideline Information
            </h6>

        </div>


        <div class="guideline-edit-card-body">

            <form method="POST" class="guideline-edit-form">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= editGuidelineEscape($_SESSION['csrf_token']) ?>">


                <!-- CATEGORY -->
                <div class="mb-4">

                    <label class="form-label">
                        Category <span class="text-danger">*</span>
                    </label>

                    <select name="category"
                            class="form-select"
                            required>

                        <option value="">Select Category</option>

                        <?php foreach ($categories as $availableCategory): ?>

                            <option
                                value="<?= editGuidelineEscape($availableCategory['g_name']) ?>"
                                <?= $category === $availableCategory['g_name'] ? 'selected' : '' ?>
                            >
                                <?= editGuidelineEscape($availableCategory['g_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <?php if (empty($categories)): ?>

                        <small class="text-danger d-block mt-2">
                            No active categories are available. Please activate a category first.
                        </small>

                    <?php endif; ?>

                </div>


                <!-- DESCRIPTION -->
                <div class="mb-4">

                    <label class="form-label">
                        Rule Description <span class="text-danger">*</span>
                    </label>

                    <textarea
                        name="description"
                        class="form-control"
                        rows="5"
                        placeholder="Enter guideline description..."
                        required
                    ><?= editGuidelineEscape($description) ?></textarea>

                </div>


                <div class="row">

                    <!-- DISPLAY ORDER -->
                    <div class="col-md-6 mb-4">

                        <label class="form-label">
                            Display Order <span class="text-danger">*</span>
                        </label>

                        <input
                            type="number"
                            name="display_order"
                            class="form-control"
                            min="0"
                            value="<?= editGuidelineEscape($displayOrder) ?>"
                            required
                        >

                    </div>


                    <!-- STATUS -->
                    <div class="col-md-6 mb-4">

                        <label class="form-label">
                            Status <span class="text-danger">*</span>
                        </label>

                        <select name="status" class="form-select" required>

                            <option value="Active"
                                <?= $status === 'Active' ? 'selected' : '' ?>>
                                Active
                            </option>

                            <option value="Inactive"
                                <?= $status === 'Inactive' ? 'selected' : '' ?>>
                                Inactive
                            </option>

                        </select>

                    </div>

                </div>


                <!-- BUTTONS -->
                <div class="d-flex flex-wrap gap-2 mt-2">

                    <button type="submit" class="btn guideline-save-btn">
                        <i class="fas fa-save me-2"></i>
                        Update Guideline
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
