
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Guidelines Management';
$activePage = 'guidelines';

/* ---------------------------------
   HELPER FUNCTION
--------------------------------- */
if (!function_exists('guidelineEscape')) {
    function guidelineEscape($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/* ---------------------------------
   CSRF TOKEN
--------------------------------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/* ---------------------------------
   CATEGORIES
--------------------------------- */
$categories = [
    'Reservation Rules',
    'Equipment Usage',
    'Return Policy',
    'Overdue Equipment'
];

/* ---------------------------------
   HANDLE POST ACTIONS
--------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        die('Invalid request. Please refresh the page and try again.');
    }

    $action = $_POST['action'] ?? '';
    $ruleId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

    if ($ruleId && $ruleId > 0) {

        /* ACTIVATE / DEACTIVATE GUIDELINE */
        if ($action === 'toggle_status') {

            $newStatus = $_POST['status'] ?? '';

            if (in_array($newStatus, ['Active', 'Inactive'], true)) {

                $stmt = $db->prepare("
                    UPDATE rules_guidelines
                    SET Status = ?
                    WHERE RuleId = ?
                ");

                if ($stmt) {

                    $stmt->bind_param("si", $newStatus, $ruleId);

                    if ($stmt->execute()) {

                        $stmt->close();

                        if ($newStatus === 'Active') {
                            header('Location: manage.php?success=activated');
                        } else {
                            header('Location: manage.php?success=deactivated');
                        }

                        exit;
                    }

                    $stmt->close();
                }

                header('Location: manage.php?success=error');
                exit;
            }
        }

        /* DELETE GUIDELINE */
        elseif ($action === 'delete') {

            $stmt = $db->prepare("
                DELETE FROM rules_guidelines
                WHERE RuleId = ?
            ");

            if ($stmt) {

                $stmt->bind_param("i", $ruleId);

                if ($stmt->execute()) {

                    $stmt->close();

                    header('Location: manage.php?success=deleted');
                    exit;
                }

                $stmt->close();
            }

            header('Location: manage.php?success=error');
            exit;
        }
    }
}

/* ---------------------------------
   SEARCH AND FILTER VALUES
--------------------------------- */
$search = trim($_GET['search'] ?? '');
$selectedCategory = trim($_GET['category'] ?? '');
$activeTab = $_GET['status'] ?? 'All';

if (!in_array($activeTab, ['All', 'Active', 'Inactive'], true)) {
    $activeTab = 'All';
}

if (!in_array($selectedCategory, $categories, true)) {
    $selectedCategory = '';
}

$searchPattern = '%' . $search . '%';

/* ---------------------------------
   STATISTICS
--------------------------------- */
$statsResult = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN Status = 'Active' THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN Status = 'Inactive' THEN 1 ELSE 0 END) AS inactive
    FROM rules_guidelines
");

$stats = $statsResult ? $statsResult->fetch_assoc() : [];

$totalGuidelines = (int)($stats['total'] ?? 0);
$activeGuidelines = (int)($stats['active'] ?? 0);
$inactiveGuidelines = (int)($stats['inactive'] ?? 0);

/* ---------------------------------
   STATUS TAB URL GENERATOR
--------------------------------- */
function guidelineTabUrl($status, $search, $category) {

    $params = [
        'status' => $status
    ];

    if ($search !== '') {
        $params['search'] = $search;
    }

    if ($category !== '') {
        $params['category'] = $category;
    }

    return 'manage.php?' . http_build_query($params);
}

/* ---------------------------------
   FETCH GUIDELINES
--------------------------------- */
$sql = "
    SELECT
        RuleId,
        Category,
        RuleDescription,
        DisplayOrder,
        Status,
        CreatedAt
    FROM rules_guidelines
    WHERE
        (? = '' OR Category = ?)
        AND
        (? = '' OR Category LIKE ? OR RuleDescription LIKE ?)
        AND
        (? = 'All' OR Status = ?)
    ORDER BY DisplayOrder ASC, RuleId DESC
";

$stmt = $db->prepare($sql);

$stmt->bind_param(
    "sssssss",
    $selectedCategory,
    $selectedCategory,
    $search,
    $searchPattern,
    $searchPattern,
    $activeTab,
    $activeTab
);

$stmt->execute();

$result = $stmt->get_result();

$guidelines = [];

while ($row = $result->fetch_assoc()) {
    $guidelines[] = $row;
}

$stmt->close();

/* ---------------------------------
   SUCCESS AND ERROR MESSAGES
--------------------------------- */
$successMessage = '';
$messageType = 'success';

if (isset($_GET['success'])) {

    if ($_GET['success'] === 'activated') {

        $successMessage = 'Guideline activated successfully.';

    } elseif ($_GET['success'] === 'deactivated') {

        $successMessage = 'Guideline deactivated successfully.';

    } elseif ($_GET['success'] === 'updated') {

        $successMessage = 'Guideline updated successfully.';

    } elseif ($_GET['success'] === 'deleted') {

        $successMessage = 'Guideline deleted successfully.';

    } elseif ($_GET['success'] === 'added') {

        $successMessage = 'Guideline added successfully.';

    } elseif ($_GET['success'] === 'error') {

        $successMessage = 'Unable to complete the action. Please try again.';
        $messageType = 'danger';
    }
}

ob_start();
?>

<style>

/* ---------------------------------
   PAGE HEADING
--------------------------------- */
.guideline-page-title {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.guideline-page-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}

/* ---------------------------------
   ADD BUTTON
--------------------------------- */
.guideline-add-btn {
    min-height: 39px;
    padding: 9px 17px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    background-color: #245f87;
    border: 1px solid #245f87;
    color: #fff;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
}

.guideline-add-btn:hover {
    background-color: #194b6e;
    border-color: #194b6e;
    color: #fff;
}

/* ---------------------------------
   STAT CARDS
--------------------------------- */
.guideline-stat-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 21px;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.guideline-stat-card h3 {
    color: #102a43;
    font-size: 27px;
    font-weight: 700;
    margin-bottom: 4px;
}

.guideline-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.guideline-stat-icon {
    height: 48px;
    width: 48px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}

/* ---------------------------------
   SEARCH AND FILTERS
--------------------------------- */
.guideline-filter-toolbar {
    width: 100%;
    max-width: 470px;
    margin-left: auto;
}

.guideline-filter-toolbar .form-control {
    height: 40px;
    font-size: 12px;
    border-color: #dce6f0;
    box-shadow: none;
}

.guideline-filter-toolbar .input-group-text {
    background: #fff;
    color: #71869d;
    border-color: #dce6f0;
}

.guideline-filter-icon-btn {
    width: 40px;
    height: 40px;
    border: 1px solid #dce6f0;
    border-radius: 8px;
    background: #fff;
    color: #52677d;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    text-decoration: none;
    cursor: pointer;
}

.guideline-filter-icon-btn:hover,
.guideline-filter-icon-btn[aria-expanded="true"] {
    background: #f0f5fb;
    color: #1769aa;
    border-color: #b9cfe3;
}

.guideline-filter-panel {
    margin-top: 13px;
    padding: 15px;
    background: #f8fafc;
    border: 1px solid #e5edf5;
    border-radius: 9px;
}

.guideline-filter-panel .form-label {
    color: #52677d;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 6px;
}

.guideline-filter-panel .form-select {
    height: 39px;
    font-size: 12px;
    border-color: #dce6f0;
    box-shadow: none;
}

.guideline-filter-panel .btn {
    height: 39px;
    font-size: 12px;
}

/* ---------------------------------
   STATUS TABS - NO SCROLLING
--------------------------------- */
.guideline-status-tabs {
    display: flex;
    align-items: center;
    gap: 25px;
    border-bottom: 1px solid #e9eff5;
    margin-top: 22px;
    overflow: visible;
    white-space: normal;
    flex-wrap: wrap;
}

.guideline-status-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 11px 2px;
    margin-bottom: -1px;
    color: #71869d;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    border-bottom: 2px solid transparent;
    transition: all .2s ease;
}

.guideline-status-tab:hover {
    color: #1769aa;
}

.guideline-status-tab.active {
    color: #1769aa;
    border-bottom-color: #1769aa;
}

.guideline-tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 21px;
    height: 20px;
    padding: 0 6px;
    border-radius: 12px;
    background: #f0f4f8;
    color: #71869d;
    font-size: 10px;
    font-weight: 600;
}

.guideline-status-tab.active .guideline-tab-count {
    background: #e8f2fc;
    color: #1769aa;
}

/* ---------------------------------
   TABLE CARD
--------------------------------- */
.guideline-table-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.guideline-table-title {
    font-size: 16px;
    font-weight: 700;
    color: #102a43;
}

.guideline-table-subtitle {
    color: #71869d;
    font-size: 11px;
}

/* ---------------------------------
   TABLE
--------------------------------- */
.guideline-table {
    margin-top: 18px;
    width: 100%;
}

.guideline-table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: normal;
    border-bottom: 1px solid #e9eff5;
}

.guideline-table tbody td {
    padding: 13px 12px;
    vertical-align: middle;
    font-size: 12px;
    color: #294766;
}

.guideline-order {
    color: #71869d;
    font-weight: 600;
}

.guideline-category {
    color: #52677d;
    font-size: 12px;
    font-weight: 600;
}

.guideline-description {
    color: #52677d;
    line-height: 1.6;
    min-width: 0;
    max-width: 500px;
    overflow-wrap: anywhere;
}

/* ---------------------------------
   STATUS BADGES
--------------------------------- */
.guideline-status-badge {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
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
   ACTION BUTTONS
--------------------------------- */
.guideline-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border: 1px solid #e5edf5;
    border-radius: 7px;
    background: #fff;
    color: #52677d;
    text-decoration: none;
    cursor: pointer;
}

.guideline-action:hover {
    background: #f5f8fc;
    color: #1769aa;
}

.guideline-action-form {
    display: inline-block;
    margin: 0 2px;
}

.guideline-actions {
    white-space: nowrap;
}

/* ---------------------------------
   EMPTY TABLE
--------------------------------- */
.guideline-empty {
    text-align: center;
    padding: 45px 15px !important;
    color: #8798a9 !important;
}

/* ---------------------------------
   RESPONSIVE
--------------------------------- */
@media (max-width: 768px) {

    .guideline-table-card {
        padding: 15px;
    }

    .guideline-filter-toolbar {
        max-width: 100%;
        margin-top: 15px;
    }

    .guideline-stat-card {
        padding: 15px;
    }

    .guideline-stat-card h3 {
        font-size: 23px;
    }

    .guideline-status-tabs {
        gap: 18px;
    }

    .guideline-status-tab {
        font-size: 11px;
    }

    .guideline-table thead th,
    .guideline-table tbody td {
        padding: 10px 7px;
    }
}

</style>


<!-- ---------------------------------
   PAGE HEADING
--------------------------------- -->
<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>
        <h3 class="guideline-page-title">Guidelines Management</h3>

        <p class="guideline-page-description">
            Manage laboratory rules, equipment usage guidelines and return policies.
        </p>
    </div>

    <div class="d-flex align-items-center gap-2 ms-auto">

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

        <a href="add.php" class="btn guideline-add-btn">
            <i class="fas fa-plus me-2"></i>
            Add Guideline
        </a>

    </div>

</div>


<!-- ---------------------------------
   SUCCESS / ERROR MESSAGE
--------------------------------- -->
<?php if ($successMessage !== ''): ?>

    <div class="alert alert-<?= guidelineEscape($messageType) ?> alert-dismissible fade show">

        <?php if ($messageType === 'success'): ?>
            <i class="fas fa-check-circle me-2"></i>
        <?php else: ?>
            <i class="fas fa-exclamation-circle me-2"></i>
        <?php endif; ?>

        <?= guidelineEscape($successMessage) ?>

        <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"></button>

    </div>

<?php endif; ?>


<!-- ---------------------------------
   STATISTICS
--------------------------------- -->
<div class="row">

    <div class="col-lg-4 col-md-4 col-6">

        <div class="guideline-stat-card">

            <div>
                <h3><?= number_format($totalGuidelines) ?></h3>
                <p>Total Guidelines</p>
            </div>

            <div class="guideline-stat-icon"
                 style="background:#eaf2ff;color:#1769aa;">
                <i class="fas fa-book-open"></i>
            </div>

        </div>

    </div>


    <div class="col-lg-4 col-md-4 col-6">

        <div class="guideline-stat-card">

            <div>
                <h3><?= number_format($activeGuidelines) ?></h3>
                <p>Active Guidelines</p>
            </div>

            <div class="guideline-stat-icon"
                 style="background:#e7f7ef;color:#15966b;">
                <i class="fas fa-check-circle"></i>
            </div>

        </div>

    </div>


    <div class="col-lg-4 col-md-4 col-6">

        <div class="guideline-stat-card">

            <div>
                <h3><?= number_format($inactiveGuidelines) ?></h3>
                <p>Inactive Guidelines</p>
            </div>

            <div class="guideline-stat-icon"
                 style="background:#fff2e6;color:#d9822b;">
                <i class="fas fa-ban"></i>
            </div>

        </div>

    </div>

</div>


<!-- ---------------------------------
   GUIDELINES TABLE CARD
--------------------------------- -->
<div class="guideline-table-card">

    <!-- TABLE HEADING AND SEARCH -->
    <div class="d-flex flex-wrap justify-content-between align-items-center">

        <div>
            <h5 class="guideline-table-title mb-1">
                Laboratory Guidelines
            </h5>

            <small class="guideline-table-subtitle">
                View and manage all laboratory guidelines.
            </small>
        </div>


        <!-- SEARCH AND FILTERS -->
        <form method="GET"
              action="manage.php"
              class="guideline-filter-toolbar">

            <input type="hidden"
                   name="status"
                   value="<?= guidelineEscape($activeTab) ?>">

            <div class="d-flex align-items-center gap-2">

                <div class="input-group flex-grow-1">

                    <span class="input-group-text">
                        <i class="fas fa-search"></i>
                    </span>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search guidelines..."
                        value="<?= guidelineEscape($search) ?>"
                        aria-label="Search guidelines"
                    >

                </div>

                <button
                    type="button"
                    class="guideline-filter-icon-btn"
                    id="guidelineFilterToggle"
                    aria-label="Show filters"
                    aria-expanded="<?= $selectedCategory !== '' ? 'true' : 'false' ?>"
                    title="Filter guidelines"
                >
                    <i class="fas fa-sliders-h"></i>
                </button>

                <a
                    href="manage.php?status=<?= urlencode($activeTab) ?>"
                    class="guideline-filter-icon-btn"
                    aria-label="Clear search and filters"
                    title="Clear search and filters"
                >
                    <i class="fas fa-redo-alt"></i>
                </a>

            </div>


            <!-- FILTER PANEL -->
            <div
                class="guideline-filter-panel"
                id="guidelineFilterPanel"
                style="display: <?= $selectedCategory !== '' ? 'block' : 'none' ?>;"
            >

                <div class="row g-3 align-items-end">

                    <div class="col-md-10">

                        <label for="categoryFilter" class="form-label">
                            Guideline Category
                        </label>

                        <select
                            name="category"
                            id="categoryFilter"
                            class="form-select"
                        >

                            <option value="">All Categories</option>

                            <?php foreach ($categories as $category): ?>

                                <option
                                    value="<?= guidelineEscape($category) ?>"
                                    <?= $selectedCategory === $category ? 'selected' : '' ?>
                                >
                                    <?= guidelineEscape($category) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2 d-grid">

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter me-1"></i>
                           
                        </button>

                    </div>

                </div>

            </div>

        </form>

    </div>


    <!-- ---------------------------------
       STATUS TABS
    --------------------------------- -->
    <div class="guideline-status-tabs">

        <a href="<?= guidelineTabUrl('All', $search, $selectedCategory) ?>"
           class="guideline-status-tab <?= $activeTab === 'All' ? 'active' : '' ?>">

            All

            <span class="guideline-tab-count">
                <?= number_format($totalGuidelines) ?>
            </span>

        </a>


        <a href="<?= guidelineTabUrl('Active', $search, $selectedCategory) ?>"
           class="guideline-status-tab <?= $activeTab === 'Active' ? 'active' : '' ?>">

            Active

            <span class="guideline-tab-count">
                <?= number_format($activeGuidelines) ?>
            </span>

        </a>


        <a href="<?= guidelineTabUrl('Inactive', $search, $selectedCategory) ?>"
           class="guideline-status-tab <?= $activeTab === 'Inactive' ? 'active' : '' ?>">

            Inactive

            <span class="guideline-tab-count">
                <?= number_format($inactiveGuidelines) ?>
            </span>

        </a>

    </div>


    <!-- ---------------------------------
       GUIDELINES DATA TABLE
       NO TABLE SCROLLING
    --------------------------------- -->
    <div>

        <table class="table table-hover guideline-table">

            <thead>

                <tr>
                    <th>ORDER</th>
                    <th>CATEGORY</th>
                    <th>GUIDELINE DESCRIPTION</th>
                    <th>STATUS</th>
                    <th class="text-center">ACTIONS</th>
                </tr>

            </thead>

            <tbody>

                <?php if (!empty($guidelines)): ?>

                    <?php foreach ($guidelines as $guideline): ?>

                        <tr>

                            <td class="guideline-order">
                                <?= guidelineEscape($guideline['DisplayOrder']) ?>
                            </td>

                            <td class="guideline-category">
                                <?= guidelineEscape($guideline['Category']) ?>
                            </td>

                            <td class="guideline-description">
                                <?= nl2br(guidelineEscape($guideline['RuleDescription'])) ?>
                            </td>

                            <td>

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

                            </td>

                            <td class="text-center">

                                <div class="guideline-actions">

                                    <!-- EDIT -->
                                    <a
                                        href="edit.php?id=<?= (int)$guideline['RuleId'] ?>"
                                        class="guideline-action"
                                        title="Edit Guideline"
                                    >
                                        <i class="fas fa-edit"></i>
                                    </a>


                                    <!-- ACTIVATE / DEACTIVATE -->
                                    <form method="POST"
                                          action="manage.php"
                                          class="guideline-action-form">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= guidelineEscape($csrfToken) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="toggle_status">

                                        <input type="hidden"
                                               name="id"
                                               value="<?= (int)$guideline['RuleId'] ?>">

                                        <?php if ($guideline['Status'] === 'Active'): ?>

                                            <input type="hidden"
                                                   name="status"
                                                   value="Inactive">

                                            <button
                                                type="submit"
                                                class="guideline-action"
                                                title="Deactivate Guideline"
                                                onclick="return confirm('Are you sure you want to deactivate this guideline?');"
                                            >
                                                <i class="fas fa-ban"></i>
                                            </button>

                                        <?php else: ?>

                                            <input type="hidden"
                                                   name="status"
                                                   value="Active">

                                            <button
                                                type="submit"
                                                class="guideline-action"
                                                title="Activate Guideline"
                                                onclick="return confirm('Are you sure you want to activate this guideline?');"
                                            >
                                                <i class="fas fa-check"></i>
                                            </button>

                                        <?php endif; ?>

                                    </form>


                                    <!-- DELETE -->
                                    <form method="POST"
                                          action="manage.php"
                                          class="guideline-action-form"
                                          onsubmit="return confirm('Are you sure you want to permanently delete this guideline?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= guidelineEscape($csrfToken) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="delete">

                                        <input type="hidden"
                                               name="id"
                                               value="<?= (int)$guideline['RuleId'] ?>">

                                        <button
                                            type="submit"
                                            class="guideline-action"
                                            title="Delete Guideline"
                                        >
                                            <i class="fas fa-trash-alt"></i>
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="5" class="guideline-empty">

                            <i class="fas fa-book-open fa-2x mb-3"></i>

                            <br>

                            No guidelines found.

                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<!-- ---------------------------------
   JAVASCRIPT
--------------------------------- -->
<script>

// Auto dismiss success and error messages after 2 seconds
setTimeout(function () {

    const alerts = document.querySelectorAll(
        '.alert-success, .alert-danger'
    );

    alerts.forEach(function (alert) {

        if (typeof bootstrap !== 'undefined') {
            bootstrap.Alert.getOrCreateInstance(alert).close();
        } else {
            alert.remove();
        }

    });

}, 2000);


document.addEventListener('DOMContentLoaded', function () {

    const filterToggle = document.getElementById('guidelineFilterToggle');
    const filterPanel = document.getElementById('guidelineFilterPanel');

    if (filterToggle && filterPanel) {

        filterToggle.addEventListener('click', function () {

            const isHidden = filterPanel.style.display === 'none';

            filterPanel.style.display = isHidden ? 'block' : 'none';

            filterToggle.setAttribute(
                'aria-expanded',
                isHidden ? 'true' : 'false'
            );

        });

    }

});

</script>

<?php
$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
