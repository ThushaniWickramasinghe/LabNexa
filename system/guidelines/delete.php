
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Delete Guideline';
$activePage = 'guidelines';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function deleteGuidelineEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* GET GUIDELINE ID */
$ruleId = filter_var(
    $_POST['rule_id'] ?? $_GET['id'] ?? '',
    FILTER_VALIDATE_INT
);

if (!$ruleId || $ruleId <= 0) {
    header("Location: manage.php");
    exit;
}

/* GET GUIDELINE DETAILS */
$stmt = $db->prepare("
    SELECT RuleId, Category, RuleDescription,
           DisplayOrder, Status, CreatedAt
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

/* DELETE GUIDELINE */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        die('Invalid security token.');
    }

    $stmt = $db->prepare("
        DELETE FROM rules_guidelines
        WHERE RuleId = ?
    ");

    $stmt->bind_param("i", $ruleId);

    if ($stmt->execute()) {

        $stmt->close();

        header("Location: manage.php?success=deleted");
        exit;

    } else {

        $error = 'Unable to delete this guideline. Please try again.';
        $stmt->close();
    }
}

ob_start();
?>

<div class="container-fluid">

    <!-- PAGE HEADER -->
    <div class="mb-4">
        <h4 class="fw-bold">Delete Guideline</h4>

        <p class="text-muted mb-0">
            Review the guideline before confirming deletion.
        </p>
    </div>

    <div class="card border-0 shadow-sm">

        <div class="card-body p-4">

            <?php if ($error !== ''): ?>

                <div class="alert alert-danger">
                    <?= deleteGuidelineEscape($error) ?>
                </div>

            <?php endif; ?>

            <!-- WARNING -->
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>

                Are you sure you want to permanently delete this guideline?
                This action cannot be undone.
            </div>

            <!-- GUIDELINE DETAILS -->
            <div class="mb-3">

                <label class="form-label fw-semibold">
                    Rule ID
                </label>

                <p>
                    <?= (int)$guideline['RuleId'] ?>
                </p>

            </div>

            <div class="mb-3">

                <label class="form-label fw-semibold">
                    Category
                </label>

                <p>
                    <?= deleteGuidelineEscape($guideline['Category']) ?>
                </p>

            </div>

            <div class="mb-3">

                <label class="form-label fw-semibold">
                    Rule Description
                </label>

                <div class="p-3 bg-light rounded">
                    <?= nl2br(deleteGuidelineEscape(
                        $guideline['RuleDescription']
                    )) ?>
                </div>

            </div>

            <div class="row">

                <div class="col-md-6 mb-3">

                    <label class="form-label fw-semibold">
                        Display Order
                    </label>

                    <p>
                        <?= (int)$guideline['DisplayOrder'] ?>
                    </p>

                </div>

                <div class="col-md-6 mb-3">

                    <label class="form-label fw-semibold">
                        Status
                    </label>

                    <p>
                        <?php if ($guideline['Status'] === 'Active'): ?>

                            <span class="badge bg-success">
                                Active
                            </span>

                        <?php else: ?>

                            <span class="badge bg-secondary">
                                Inactive
                            </span>

                        <?php endif; ?>
                    </p>

                </div>

            </div>

            <hr>

            <!-- CONFIRMATION FORM -->
            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= deleteGuidelineEscape($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="rule_id"
                       value="<?= (int)$ruleId ?>">

                <div class="d-flex gap-2">

                    <button type="submit"
                            class="btn btn-danger"
                            onclick="return confirm('Are you sure you want to permanently delete this guideline?');">

                        <i class="fas fa-trash me-2"></i>
                        Delete Guideline

                    </button>

                    <a href="manage.php"
                       class="btn btn-outline-secondary">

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
