
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Add Guideline';
$activePage = 'guidelines';

/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =====================================================
   ESCAPE FUNCTION
===================================================== */

function addGuidelineEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =====================================================
   FETCH ACTIVE CATEGORIES FROM DATABASE
===================================================== */

$allowedCategories = [];

$categoryQuery = $db->prepare("
    SELECT g_id, g_name
    FROM guide_category
    WHERE LOWER(TRIM(CAST(g_status AS CHAR))) IN ('active', '1')
    ORDER BY g_name ASC
");

if ($categoryQuery) {

    $categoryQuery->execute();

    $categoryResult = $categoryQuery->get_result();

    while ($row = $categoryResult->fetch_assoc()) {
        $allowedCategories[] = $row;
    }

    $categoryQuery->close();
}

/* =====================================================
   FORM DEFAULT VALUES
===================================================== */

$errors = [];

$category = '';
$description = '';
$displayOrder = '1';

/* =====================================================
   HANDLE FORM SUBMISSION
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* CSRF VALIDATION */

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die('Invalid security token.');
    }

    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $displayOrder = trim($_POST['display_order'] ?? '1');

    /* CATEGORY VALIDATION */

    $validCategory = false;

    foreach ($allowedCategories as $allowedCategory) {

        if ($category === $allowedCategory['g_name']) {
            $validCategory = true;
            break;
        }
    }

    if (!$validCategory) {
        $errors[] = 'Please select a valid active category.';
    }

    /* DESCRIPTION VALIDATION */

    if ($description === '') {
        $errors[] = 'Please enter the guideline description.';
    }

    /* DISPLAY ORDER VALIDATION */

    if (
        !filter_var($displayOrder, FILTER_VALIDATE_INT) ||
        (int)$displayOrder < 0
    ) {
        $errors[] = 'Please enter a valid display order.';
    }

    /* =================================================
       INSERT GUIDELINE
       STATUS IS AUTOMATICALLY ACTIVE
    ================================================= */

    if (empty($errors)) {

        $order = (int)$displayOrder;
        $status = 'Active';

        $stmt = $db->prepare("
            INSERT INTO rules_guidelines
                (Category, RuleDescription, DisplayOrder, Status)
            VALUES (?, ?, ?, ?)
        ");

        if ($stmt) {

            $stmt->bind_param(
                "ssis",
                $category,
                $description,
                $order,
                $status
            );

            if ($stmt->execute()) {

                $stmt->close();

                header("Location: manage.php?success=added");
                exit;

            } else {

                $errors[] = 'Unable to add the guideline. Please try again.';

                $stmt->close();
            }

        } else {

            $errors[] = 'Unable to prepare the database query.';
        }
    }
}

ob_start();
?>

<style>
    .guideline-page {
        max-width: 1050px;
        margin: 0 auto;
    }

    .guideline-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        margin-bottom: 25px;
    }

    .guideline-title {
        color: #173b57;
        font-size: 24px;
        font-weight: 700;
        margin-bottom: 5px;
    }

    .guideline-subtitle {
        color: #718096;
        font-size: 13px;
        margin-bottom: 0;
    }

    .guideline-back-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: #173b57;
        color: #ffffff;
        border: 1px solid #173b57;
        border-radius: 8px;
        padding: 10px 18px;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s ease;
    }

    .guideline-back-btn:hover {
        background: #245f87;
        border-color: #245f87;
        color: #ffffff;
        transform: translateY(-1px);
    }

    .guideline-card {
        border: 1px solid #e5edf3;
        border-radius: 12px;
        box-shadow: 0 4px 18px rgba(23, 59, 87, 0.06);
        overflow: hidden;
    }

    .guideline-card-header {
        background: #f4f8fb;
        border-bottom: 1px solid #e5edf3;
        padding: 17px 24px;
    }

    .guideline-card-header h5 {
        color: #173b57;
        font-size: 15px;
        font-weight: 700;
        margin: 0;
    }

    .guideline-card-body {
        padding: 28px;
    }

    .guideline-form-label {
        color: #34495e;
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 8px;
    }

    .guideline-form-control {
        border: 1px solid #dce5ed;
        border-radius: 7px;
        font-size: 13px;
        padding: 11px 13px;
    }

    .guideline-form-control:focus {
        border-color: #4285b4;
        box-shadow: 0 0 0 3px rgba(66, 133, 180, 0.12);
    }

    .guideline-save-btn {
        background: #245f87;
        border: 1px solid #245f87;
        color: #ffffff;
        border-radius: 7px;
        padding: 10px 19px;
        font-size: 13px;
        font-weight: 600;
    }

    .guideline-save-btn:hover {
        background: #173b57;
        border-color: #173b57;
        color: #ffffff;
    }

    .guideline-save-btn:disabled {
        background: #9aabb8;
        border-color: #9aabb8;
        cursor: not-allowed;
    }

    .guideline-cancel-btn {
        border: 1px solid #cbd5df;
        color: #526477;
        border-radius: 7px;
        padding: 10px 19px;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
    }

    .guideline-cancel-btn:hover {
        background: #f1f5f8;
        color: #173b57;
    }

    .guideline-required {
        color: #dc3545;
    }

    @media (max-width: 576px) {
        .guideline-card-body {
            padding: 18px;
        }

        .guideline-heading {
            align-items: flex-start;
        }
    }
</style>

<div class="container-fluid guideline-page">

    <!-- PAGE HEADING -->

    <div class="guideline-heading">

        <div>
            <h4 class="guideline-title">Add Guideline</h4>

            <p class="guideline-subtitle">
                Create a new rule or guideline for the LabNexa system.
            </p>
        </div>

        <a href="manage.php" class="guideline-back-btn">
              <i class="fas fa-chevron-left me-2"></i>
            Back
        </a>

    </div>

    <!-- FORM CARD -->

    <div class="card guideline-card">

        <div class="guideline-card-header">
            <h5>
                <i class="fas fa-clipboard-list me-2"></i>
                Guideline Information
            </h5>
        </div>

        <div class="guideline-card-body">

            <!-- ERROR MESSAGES -->

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger">
                    <ul class="mb-0">

                        <?php foreach ($errors as $error): ?>
                            <li><?= addGuidelineEscape($error) ?></li>
                        <?php endforeach; ?>

                    </ul>
                </div>

            <?php endif; ?>

            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= addGuidelineEscape($_SESSION['csrf_token']) ?>">

                <!-- CATEGORY -->

                <div class="mb-4">

                    <label class="form-label guideline-form-label">
                        Category <span class="guideline-required">*</span>
                    </label>

                    <select name="category"
                            class="form-select guideline-form-control"
                            required>

                        <option value="">Select Category</option>

                        <?php foreach ($allowedCategories as $allowedCategory): ?>

                            <option
                                value="<?= addGuidelineEscape($allowedCategory['g_name']) ?>"
                                <?= $category === $allowedCategory['g_name'] ? 'selected' : '' ?>>

                                <?= addGuidelineEscape($allowedCategory['g_name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <?php if (empty($allowedCategories)): ?>

                        <small class="text-danger d-block mt-2">
                            No active categories found. Please add or activate a category first.
                        </small>

                    <?php endif; ?>

                </div>

                <!-- DESCRIPTION -->

                <div class="mb-4">

                    <label class="form-label guideline-form-label">
                        Rule Description <span class="guideline-required">*</span>
                    </label>

                    <textarea name="description"
                              class="form-control guideline-form-control"
                              rows="5"
                              placeholder="Enter the rule or guideline..."
                              required><?= addGuidelineEscape($description) ?></textarea>

                </div>

                <!-- DISPLAY ORDER -->

                <div class="mb-4">

                    <label class="form-label guideline-form-label">
                        Display Order
                    </label>

                    <input type="number"
                           name="display_order"
                           class="form-control guideline-form-control"
                           min="0"
                           value="<?= addGuidelineEscape($displayOrder) ?>"
                           required>

                </div>

                <!-- FORM BUTTONS -->

                <div class="d-flex flex-wrap gap-2 mt-2">

                    <button type="submit"
                            class="btn guideline-save-btn"
                            <?= empty($allowedCategories) ? 'disabled' : '' ?>>

                        <i class="fas fa-save me-2"></i>
                        Save Guideline

                    </button>

                    <a href="manage.php" class="guideline-cancel-btn">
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
