
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Rules & Guidelines Management';
$activePage = 'guidelines';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function guidelineEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* ACTIVATE / DEACTIVATE GUIDELINE */
if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['toggle_status'])) {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        die('Invalid security token.');
    }

    $ruleId = filter_var($_POST['rule_id'] ?? '', FILTER_VALIDATE_INT);
    $newStatus = $_POST['new_status'] ?? '';

    if ($ruleId && in_array($newStatus, ['Active', 'Inactive'], true)) {

        $stmt = $db->prepare("
            UPDATE rules_guidelines
            SET Status = ?
            WHERE RuleId = ?
        ");

        $stmt->bind_param("si", $newStatus, $ruleId);
        $stmt->execute();
        $stmt->close();

        header("Location: manage.php?success=status");
        exit;
    }
}

/* SEARCH AND FILTER */
$search = trim($_GET['search'] ?? '');
$category = trim($_GET['category'] ?? '');
$status = trim($_GET['status'] ?? '');

$sql = "
    SELECT RuleId, Category, RuleDescription,
           DisplayOrder, Status, CreatedAt
    FROM rules_guidelines
    WHERE 1=1
";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (Category LIKE ? OR RuleDescription LIKE ?)";
    $searchValue = "%{$search}%";
    $params[] = $searchValue;
    $params[] = $searchValue;
    $types .= "ss";
}

if ($category !== '') {
    $sql .= " AND Category = ?";
    $params[] = $category;
    $types .= "s";
}

if (in_array($status, ['Active', 'Inactive'], true)) {
    $sql .= " AND Status = ?";
    $params[] = $status;
    $types .= "s";
}

$sql .= " ORDER BY DisplayOrder ASC, RuleId DESC";

$stmt = $db->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$guidelines = [];
while ($row = $result->fetch_assoc()) {
    $guidelines[] = $row;
}
$stmt->close();

/* STATISTICS */
$statsResult = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(Status = 'Active') AS active,
        SUM(Status = 'Inactive') AS inactive
    FROM rules_guidelines
");

$stats = $statsResult->fetch_assoc();

ob_start();
?>

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Rules & Guidelines</h4>
            <p class="text-muted mb-0">
                Manage the rules and guidelines displayed in the system.
            </p>
        </div>

        <a href="add.php" class="btn btn-primary">
            <i class="fas fa-plus me-2"></i>Add Guideline
        </a>
    </div>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?php
            $messages = [
                'added' => 'Guideline added successfully.',
                'updated' => 'Guideline updated successfully.',
                'deleted' => 'Guideline deleted successfully.',
                'status' => 'Guideline status updated successfully.'
            ];

            echo guidelineEscape(
                $messages[$_GET['success']] ?? 'Operation completed successfully.'
            );
            ?>
            <button type="button" class="btn-close"
                    data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- STATISTICS -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <p class="text-muted mb-1">Total Guidelines</p>
                    <h3 class="fw-bold mb-0">
                        <?= (int)$stats['total'] ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <p class="text-muted mb-1">Active Guidelines</p>
                    <h3 class="fw-bold text-success mb-0">
                        <?= (int)$stats['active'] ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <p class="text-muted mb-1">Inactive Guidelines</p>
                    <h3 class="fw-bold text-secondary mb-0">
                        <?= (int)$stats['inactive'] ?>
                    </h3>
                </div>
            </div>
        </div>

    </div>

    <!-- SEARCH AND FILTER -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">

            <form method="GET" class="row g-3">

                <div class="col-md-5">
                    <input type="text"
                           name="search"
                           class="form-control"
                           placeholder="Search guidelines..."
                           value="<?= guidelineEscape($search) ?>">
                </div>

                <div class="col-md-3">
                    <input type="text"
                           name="category"
                           class="form-control"
                           placeholder="Category"
                           value="<?= guidelineEscape($category) ?>">
                </div>

                <div class="col-md-2">
                    <select name="status" class="form-select">
                        <option value="">All Statuses</option>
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

                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i>
                    </button>

                    <a href="manage.php" class="btn btn-outline-secondary">
                        Reset
                    </a>
                </div>

            </form>

        </div>
    </div>

    <!-- GUIDELINES TABLE -->
    <div class="card border-0 shadow-sm">
        <div class="card-body">

            <div class="table-responsive">
                <table class="table table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>Order</th>
                            <th>Category</th>
                            <th>Rule / Guideline</th>
                            <th>Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($guidelines)): ?>

                        <tr>
                            <td colspan="5" class="text-center py-4 text-muted">
                                No guidelines found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($guidelines as $guideline): ?>

                            <tr>
                                <td>
                                    <?= (int)$guideline['DisplayOrder'] ?>
                                </td>

                                <td>
                                    <span class="fw-semibold">
                                        <?= guidelineEscape($guideline['Category']) ?>
                                    </span>
                                </td>

                                <td style="min-width:300px; white-space:normal;">
                                    <?= nl2br(guidelineEscape(
                                        $guideline['RuleDescription']
                                    )) ?>
                                </td>

                                <td>
                                    <?php if ($guideline['Status'] === 'Active'): ?>
                                        <span class="badge bg-success">
                                            Active
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">
                                            Inactive
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">

                                    <div class="d-flex justify-content-center gap-2">

                                        <a href="edit.php?id=<?= (int)$guideline['RuleId'] ?>"
                                           class="btn btn-sm btn-outline-primary"
                                           title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>

                                        <form method="POST" class="d-inline"
                                              onsubmit="return confirm('Are you sure you want to change this guideline status?');">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= guidelineEscape($_SESSION['csrf_token']) ?>">

                                            <input type="hidden" name="rule_id"
                                                   value="<?= (int)$guideline['RuleId'] ?>">

                                            <input type="hidden" name="new_status"
                                                   value="<?= $guideline['Status'] === 'Active' ? 'Inactive' : 'Active' ?>">

                                            <button type="submit"
                                                    name="toggle_status"
                                                    class="btn btn-sm <?= $guideline['Status'] === 'Active' ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                                    title="<?= $guideline['Status'] === 'Active' ? 'Deactivate' : 'Activate' ?>">

                                                <i class="fas <?= $guideline['Status'] === 'Active' ? 'fa-ban' : 'fa-check' ?>"></i>

                                            </button>
                                        </form>

                                        <a href="delete.php?id=<?= (int)$guideline['RuleId'] ?>"
                                           class="btn btn-sm btn-outline-danger"
                                           title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </a>

                                    </div>

                                </td>
                            </tr>

                        <?php endforeach; ?>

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
