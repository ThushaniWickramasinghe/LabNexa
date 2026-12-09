
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Add Guideline';
$activePage = 'guidelines';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function addGuidelineEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$allowedCategories = [
    'Reservation Rules',
    'Equipment Usage',
    'Return Policy',
    'Overdue Equipment'
];

$errors = [];

$category = '';
$description = '';
$displayOrder = '1';
$status = 'Active';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        die('Invalid security token.');
    }

    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $displayOrder = trim($_POST['display_order'] ?? '1');
    $status = $_POST['status'] ?? 'Active';

    if (!in_array($category, $allowedCategories, true)) {
        $errors[] = 'Please select a valid category.';
    }

    if ($description === '') {
        $errors[] = 'Please enter the guideline description.';
    }

    if (!filter_var($displayOrder, FILTER_VALIDATE_INT) ||
        (int)$displayOrder < 0) {
        $errors[] = 'Please enter a valid display order.';
    }

    if (!in_array($status, ['Active', 'Inactive'], true)) {
        $errors[] = 'Invalid guideline status.';
    }

    if (empty($errors)) {

        $order = (int)$displayOrder;

        $stmt = $db->prepare("
            INSERT INTO rules_guidelines
                (Category, RuleDescription, DisplayOrder, Status)
            VALUES (?, ?, ?, ?)
        ");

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
        }

        $stmt->close();
    }
}

ob_start();
?>

<div class="container-fluid">

    <div class="mb-4">
        <h4 class="fw-bold">Add Guideline</h4>
        <p class="text-muted mb-0">
            Add a new rule or guideline to the system.
        </p>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">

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
                <div class="mb-3">

                    <label class="form-label fw-semibold">
                        Category <span class="text-danger">*</span>
                    </label>

                    <select name="category" class="form-select" required>

                        <option value="">Select Category</option>

                        <?php foreach ($allowedCategories as $allowedCategory): ?>

                            <option value="<?= addGuidelineEscape($allowedCategory) ?>"
                                <?= $category === $allowedCategory ? 'selected' : '' ?>>
                                <?= addGuidelineEscape($allowedCategory) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- DESCRIPTION -->
                <div class="mb-3">

                    <label class="form-label fw-semibold">
                        Rule Description <span class="text-danger">*</span>
                    </label>

                    <textarea name="description"
                              class="form-control"
                              rows="5"
                              placeholder="Enter the rule or guideline..."
                              required><?= addGuidelineEscape($description) ?></textarea>

                </div>

                <div class="row">

                    <!-- DISPLAY ORDER -->
                    <div class="col-md-6 mb-3">

                        <label class="form-label fw-semibold">
                            Display Order
                        </label>

                        <input type="number"
                               name="display_order"
                               class="form-control"
                               min="0"
                               value="<?= addGuidelineEscape($displayOrder) ?>"
                               required>

                    </div>

                    <!-- STATUS -->
                    <div class="col-md-6 mb-3">

                        <label class="form-label fw-semibold">
                            Status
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
                <div class="d-flex gap-2 mt-3">

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>
                        Save Guideline
                    </button>

                    <a href="manage.php" class="btn btn-outline-secondary">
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
