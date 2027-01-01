
<?php
require_once __DIR__ . '/../init.php';

$pageTitle = 'User Management';
$activePage = 'users';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* Handle account actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $_SESSION['user_message'] = [
            'type' => 'error',
            'text' => 'Invalid request. Please try again.'
        ];

        header('Location: manage.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

    if (!$userId || $userId <= 0) {
        $_SESSION['user_message'] = [
            'type' => 'error',
            'text' => 'Invalid user selected.'
        ];

        header('Location: manage.php');
        exit();
    }

    // Prevent changing or deleting the logged-in administrator.
    if ($userId === (int)($_SESSION['USERID'] ?? 0)) {
        $_SESSION['user_message'] = [
            'type' => 'error',
            'text' => 'You cannot change or delete your own account here.'
        ];

        header('Location: manage.php');
        exit();
    }

    // Check selected user
    $check = $conn->prepare("
        SELECT UserId, UserType, Status
        FROM users
        WHERE UserId = ?
        AND (UserType IS NULL OR LOWER(UserType) <> 'admin')
        LIMIT 1
    ");

    $check->bind_param('i', $userId);
    $check->execute();

    $selectedUser = $check->get_result()->fetch_assoc();

    $check->close();

    if (!$selectedUser) {
        $_SESSION['user_message'] = [
            'type' => 'error',
            'text' => 'User not found or cannot be managed.'
        ];

        header('Location: manage.php');
        exit();
    }

    // Activate or deactivate
    if ($action === 'toggle_status') {

        $newStatus = ((string)$selectedUser['Status'] === '1') ? '0' : '1';

        $stmt = $conn->prepare("
            UPDATE users
            SET Status = ?
            WHERE UserId = ?
        ");

        $stmt->bind_param('si', $newStatus, $userId);

        if ($stmt->execute()) {

            $_SESSION['user_message'] = [
                'type' => 'success',
                'text' => $newStatus === '1'
                    ? 'User account activated successfully.'
                    : 'User account deactivated successfully.'
            ];

        } else {

            $_SESSION['user_message'] = [
                'type' => 'error',
                'text' => 'Unable to update account status.'
            ];
        }

        $stmt->close();

    } elseif ($action === 'delete_user') {

        $stmt = $conn->prepare("
            DELETE FROM users
            WHERE UserId = ?
            AND (UserType IS NULL OR LOWER(UserType) <> 'admin')
        ");

        $stmt->bind_param('i', $userId);

        if ($stmt->execute() && $stmt->affected_rows > 0) {

            $_SESSION['user_message'] = [
                'type' => 'success',
                'text' => 'User account deleted successfully.'
            ];

        } else {

            $_SESSION['user_message'] = [
                'type' => 'error',
                'text' => 'Unable to delete this user. The account may be linked to other records.'
            ];
        }

        $stmt->close();

    } else {

        $_SESSION['user_message'] = [
            'type' => 'error',
            'text' => 'Invalid action.'
        ];
    }

    header('Location: manage.php');
    exit();
}


/* =====================================================
   SEARCH AND FILTER USERS
===================================================== */

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$genderFilter = $_GET['gender'] ?? '';

$allowedStatuses = ['', '1', '0'];
$allowedGenders = ['', 'Male', 'Female', 'Other'];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

if (!in_array($genderFilter, $allowedGenders, true)) {
    $genderFilter = '';
}


/* =====================================================
   FETCH USERS
===================================================== */

$sql = "
    SELECT
        UserId,
        UserName,
        FirstName,
        LastName,
        Email,
        UserType,
        Status,
        Gender,
        MobileNo,
        profile_image
    FROM users
    WHERE (UserType IS NULL OR LOWER(UserType) <> 'admin')
";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= "
        AND (
            FirstName LIKE ?
            OR LastName LIKE ?
            OR UserName LIKE ?
            OR Email LIKE ?
            OR MobileNo LIKE ?
        )
    ";

    $searchValue = "%{$search}%";

    $params = array_merge($params, [
        $searchValue,
        $searchValue,
        $searchValue,
        $searchValue,
        $searchValue
    ]);

    $types .= 'sssss';
}

if ($statusFilter !== '') {
    $sql .= " AND Status = ? ";

    $params[] = $statusFilter;
    $types .= 's';
}

if ($genderFilter !== '') {
    $sql .= " AND Gender = ? ";

    $params[] = $genderFilter;
    $types .= 's';
}

$sql .= " ORDER BY UserId DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

$users = [];

while ($row = $result->fetch_assoc()) {
    $users[] = $row;
}

$stmt->close();


/* =====================================================
   USER STATISTICS
===================================================== */

$statisticsResult = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN Status = '1' THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN Status <> '1' OR Status IS NULL THEN 1 ELSE 0 END) AS inactive
    FROM users
    WHERE UserType IS NULL OR LOWER(UserType) <> 'admin'
");

$statistics = $statisticsResult
    ? $statisticsResult->fetch_assoc()
    : ['total' => 0, 'active' => 0, 'inactive' => 0];

$userCount = (int)$statistics['total'];
$activeCount = (int)$statistics['active'];
$inactiveCount = (int)$statistics['inactive'];


/* =====================================================
   FEEDBACK MESSAGE
===================================================== */

$message = $_SESSION['user_message'] ?? null;
unset($_SESSION['user_message']);

ob_start();
?>

<style>
.user-page-title {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.user-page-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}

.user-stat-card {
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

.user-stat-card h3 {
    color: #102a43;
    font-size: 27px;
    font-weight: 700;
    margin-bottom: 4px;
}

.user-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.user-stat-icon {
    height: 48px;
    width: 48px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.user-total-icon {
    background: #eaf2ff;
    color: #1769aa;
}

.user-active-icon {
    background: #e7f7ef;
    color: #15966b;
}

.user-inactive-icon {
    background: #fff2e6;
    color: #d9822b;
}

.user-table-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.user-table-title {
    font-size: 16px;
    font-weight: 700;
    color: #102a43;
}

.user-search {
    max-width: 340px;
}

.user-search .form-control {
    height: 40px;
    font-size: 12px;
    border-color: #dce6f0;
    border-radius: 8px 0 0 8px;
    box-shadow: none;
}

.user-search .btn {
    border-radius: 0 8px 8px 0;
}

.user-filter-toolbar {
    width: 100%;
    max-width: 470px;
    margin-left: auto;
}

.user-add-btn {
    min-height: 39px;
    padding: 9px 17px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    background-color: #245f87;
    border-color: #245f87;
}

.user-add-btn:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}

.user-filter-toolbar .form-control {
    height: 40px;
    font-size: 12px;
    border-color: #dce6f0;
    box-shadow: none;
}

.user-filter-toolbar .input-group-text {
    background: #fff;
    color: #71869d;
    border-color: #dce6f0;
}

.user-filter-icon-btn {
    width: 40px;
    height: 40px;
    border: 1px solid #dce6f0;
    border-radius: 8px;
    background: #fff;
    color: #52677d;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
}

.user-filter-icon-btn:hover,
.user-filter-icon-btn[aria-expanded="true"] {
    background: #f0f5fb;
    color: #1769aa;
    border-color: #b9cfe3;
}

.user-filter-panel {
    margin-top: 13px;
    padding: 15px;
    background: #f8fafc;
    border: 1px solid #e5edf5;
    border-radius: 9px;
}

.user-filter-panel .form-label {
    color: #52677d;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 6px;
}

.user-filter-panel .form-select {
    height: 39px;
    font-size: 12px;
    border-color: #dce6f0;
    box-shadow: none;
}

.user-filter-panel .btn {
    height: 39px;
    font-size: 12px;
}

/* STATUS TABS */

.user-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 22px;
    margin-bottom: 18px;
    border-bottom: 1px solid #e9eff5;
}

.user-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 10px 16px;
    color: #71869d;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    transition: all .2s ease;
}

.user-tab:hover {
    color: #1769aa;
}

.user-tab.active {
    color: #1769aa;
    border-bottom-color: #1769aa;
}

.user-tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 21px;
    height: 21px;
    padding: 0 6px;
    border-radius: 20px;
    background: #edf2f7;
    color: #52677d;
    font-size: 10px;
}

.user-tab.active .user-tab-count {
    background: #eaf2ff;
    color: #1769aa;
}

.user-table {
    margin-top: 18px;
}

.user-table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
    border-bottom: 1px solid #e9eff5;
}

.user-table tbody td {
    padding: 13px 12px;
    vertical-align: middle;
    font-size: 12px;
    color: #294766;
}

/* USER PROFILE IMAGE */

.user-avatar {
    height: 37px;
    width: 37px;
    min-width: 37px;
    flex: 0 0 37px;
    border-radius: 50%;
    background: #eaf2f9;
    color: #1769aa;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    margin-right: 9px;
    overflow: hidden;
}

.user-avatar img {
    display: block;
    height: 100%;
    width: 100%;
    object-fit: cover;
    border-radius: 50%;
}

.user-name {
    color: #102a43;
    font-weight: 600;
    font-size: 12px;
}

.user-email {
    color: #8798a9;
    font-size: 10px;
    margin-top: 3px;
}

.user-status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.user-status-active {
    color: #168052;
    background: #e4f5ed;
}

.user-status-inactive {
    color: #b77908;
    background: #fff4df;
}

.user-action {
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

.user-action:hover {
    background: #f5f8fc;
}

.user-action-form {
    display: inline-block;
    margin: 0 2px;
}

.user-empty {
    text-align: center;
    padding: 45px 15px !important;
    color: #8798a9 !important;
}

@media(max-width: 768px) {
    .user-table-card {
        padding: 15px;
    }

    .user-filter-toolbar {
        max-width: 100%;
        margin-top: 15px;
    }

    .user-tabs {
        gap: 3px;
    }

    .user-tab {
        padding: 9px 10px;
    }
}
</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>
        <h3 class="user-page-title">User Management</h3>

        <p class="user-page-description">
            View, add and manage registered user accounts.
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

        <a href="add.php" class="btn btn-primary user-add-btn">
            <i class="fas fa-user-plus me-2"></i>
            Add New User
        </a>
    </div>

</div>


<!-- FEEDBACK MESSAGE -->

<?php if ($message): ?>

    <div class="alert alert-<?= ($message['type'] ?? '') === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">

        <?= htmlspecialchars($message['text'] ?? '', ENT_QUOTES, 'UTF-8') ?>

        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

    </div>

<?php endif; ?>


<!-- USER STATISTICS -->

<div class="row">

    <div class="col-lg-4 col-md-6 col-12">
        <div class="user-stat-card">
            <div>
                <h3><?= number_format($userCount) ?></h3>
                <p>Total Registered Users</p>
            </div>

            <div class="user-stat-icon user-total-icon">
                <i class="fas fa-users"></i>
            </div>
        </div>
    </div>

    <div class="col-lg-4 col-md-6 col-12">
        <div class="user-stat-card">
            <div>
                <h3><?= number_format($activeCount) ?></h3>
                <p>Active Users</p>
            </div>

            <div class="user-stat-icon user-active-icon">
                <i class="fas fa-user-check"></i>
            </div>
        </div>
    </div>

    <div class="col-lg-4 col-md-6 col-12">
        <div class="user-stat-card">
            <div>
                <h3><?= number_format($inactiveCount) ?></h3>
                <p>Inactive Users</p>
            </div>

            <div class="user-stat-icon user-inactive-icon">
                <i class="fas fa-user-times"></i>
            </div>
        </div>
    </div>

</div>


<!-- USER TABLE -->

<div class="user-table-card">

    <div class="d-flex flex-wrap justify-content-between align-items-center">

        <div>
            <h5 class="user-table-title mb-1">Registered Users</h5>
            <small class="text-muted">User account details</small>
        </div>

        <!-- SEARCH AND GENDER FILTER -->

        <form method="GET" class="user-filter-toolbar">

            <input
                type="hidden"
                name="status"
                value="<?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="d-flex align-items-center gap-2">

                <div class="input-group flex-grow-1">

                    <span class="input-group-text">
                        <i class="fas fa-search"></i>
                    </span>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search users..."
                        value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
                        aria-label="Search users"
                    >

                </div>

                <button
                    type="button"
                    class="user-filter-icon-btn"
                    id="toggleUserFilters"
                    aria-label="Show filters"
                    aria-expanded="<?= $genderFilter !== '' ? 'true' : 'false' ?>"
                    title="Filter users"
                >
                    <i class="fas fa-sliders-h"></i>
                </button>

                <a
                    href="manage.php"
                    class="user-filter-icon-btn"
                    aria-label="Clear search and filters"
                    title="Clear search and filters"
                >
                    <i class="fas fa-redo-alt"></i>
                </a>

            </div>


            <!-- GENDER FILTER PANEL -->

            <div
                class="user-filter-panel"
                id="userFilterPanel"
                style="display: <?= $genderFilter !== '' ? 'block' : 'none' ?>;"
            >

                <div class="row g-3 align-items-end">

                    <div class="col-md-10">

                        <label for="genderFilter" class="form-label">
                            Gender
                        </label>

                        <select
                            name="gender"
                            id="genderFilter"
                            class="form-select"
                        >

                            <option value="" <?= $genderFilter === '' ? 'selected' : '' ?>>
                                All Genders
                            </option>

                            <option value="Male" <?= $genderFilter === 'Male' ? 'selected' : '' ?>>
                                Male
                            </option>

                            <option value="Female" <?= $genderFilter === 'Female' ? 'selected' : '' ?>>
                                Female
                            </option>

                            <option value="Other" <?= $genderFilter === 'Other' ? 'selected' : '' ?>>
                                Other
                            </option>

                        </select>

                    </div>

                    <div class="col-md-2 d-grid">

                        <button type="submit" class="btn btn-primary" title="Apply Filter">
                            <i class="fas fa-filter me-1"></i>
                        </button>

                    </div>

                </div>

            </div>

        </form>

    </div>


    <!-- STATUS TABS -->

    <div class="user-tabs">

        <a
            href="manage.php?<?= http_build_query([
                'search' => $search,
                'gender' => $genderFilter
            ]) ?>"
            class="user-tab <?= $statusFilter === '' ? 'active' : '' ?>"
        >
            All

            <span class="user-tab-count">
                <?= number_format($userCount) ?>
            </span>
        </a>


        <a
            href="manage.php?<?= http_build_query([
                'search' => $search,
                'gender' => $genderFilter,
                'status' => '1'
            ]) ?>"
            class="user-tab <?= $statusFilter === '1' ? 'active' : '' ?>"
        >
            Active

            <span class="user-tab-count">
                <?= number_format($activeCount) ?>
            </span>
        </a>


        <a
            href="manage.php?<?= http_build_query([
                'search' => $search,
                'gender' => $genderFilter,
                'status' => '0'
            ]) ?>"
            class="user-tab <?= $statusFilter === '0' ? 'active' : '' ?>"
        >
            Inactive

            <span class="user-tab-count">
                <?= number_format($inactiveCount) ?>
            </span>
        </a>

    </div>


    <!-- TABLE -->

    <div class="table-responsive">

        <table class="table table-hover user-table">

            <thead>
                <tr>
                    <th>USER ID</th>
                    <th>USER</th>
                    <th>USERNAME</th>
                    <th>CONTACT NUMBER</th>
                    <th>USER TYPE</th>
                    <th>ACCOUNT STATUS</th>
                    <th>ACTIONS</th>
                </tr>
            </thead>

            <tbody>

            <?php if (count($users) > 0): ?>

                <?php foreach ($users as $user): ?>

                    <?php
                    $fullName = trim(
                        ($user['FirstName'] ?? '') . ' ' .
                        ($user['LastName'] ?? '')
                    );

                    $userName = $user['UserName'] ?? '';

                    $initial = strtoupper(substr(
                        $fullName !== '' ? $fullName : $userName,
                        0,
                        1
                    ));

                    $isActive = (string)$user['Status'] === '1';

                    /*
                     * PROFILE IMAGE PATH
                     */

                    $profileImage = trim($user['profile_image'] ?? '');

                    $imagePath = '';
                    $imageFile = '';

                    if ($profileImage !== '') {

                        $profileImage = str_replace('\\', '/', $profileImage);
                        $profileImage = ltrim($profileImage, '/');

                        // Project root directory.
                        $projectRoot = dirname(__DIR__, 2);

                        $possibleImages = [];

                        // Stored path already contains web/
                        if (strpos($profileImage, 'web/') === 0) {

                            $possibleImages[] = [
                                'file' => $projectRoot . '/' . $profileImage,
                                'url' => '../../' . $profileImage
                            ];

                        } else {

                            // Relative path inside web directory.
                            $possibleImages[] = [
                                'file' => $projectRoot . '/web/' . $profileImage,
                                'url' => '../../web/' . $profileImage
                            ];

                            // Common profile image folder.
                            $possibleImages[] = [
                                'file' => $projectRoot . '/web/profile/profile_image/' . basename($profileImage),
                                'url' => '../../web/profile/profile_image/' . basename($profileImage)
                            ];

                            // Alternative profile image folder.
                            $possibleImages[] = [
                                'file' => $projectRoot . '/web/assets/profile_images/' . basename($profileImage),
                                'url' => '../../web/assets/profile_images/' . basename($profileImage)
                            ];

                            // Common uploads folder.
                            $possibleImages[] = [
                                'file' => $projectRoot . '/web/uploads/profile_images/' . basename($profileImage),
                                'url' => '../../web/uploads/profile_images/' . basename($profileImage)
                            ];

                            // Another common uploads folder.
                            $possibleImages[] = [
                                'file' => $projectRoot . '/web/uploads/profiles/' . basename($profileImage),
                                'url' => '../../web/uploads/profiles/' . basename($profileImage)
                            ];
                        }

                        foreach ($possibleImages as $possibleImage) {

                            if (is_file($possibleImage['file'])) {
                                $imageFile = $possibleImage['file'];
                                $imagePath = $possibleImage['url'];
                                break;
                            }
                        }
                    }

                    $isCurrentAdmin = (int)$user['UserId'] === (int)($_SESSION['USERID'] ?? 0);
                    ?>

                    <tr>

                        <td>
                            <?= (int)$user['UserId'] ?>
                        </td>

                        <td>

                            <div class="d-flex align-items-center">

                                <div class="user-avatar">

                                    <?php if ($imageFile !== '' && $imagePath !== ''): ?>

                                        <img
                                            src="<?= htmlspecialchars($imagePath, ENT_QUOTES, 'UTF-8') ?>"
                                            alt="User Profile"
                                            onerror="this.style.display='none'; this.parentElement.textContent='<?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>';"
                                        >

                                    <?php else: ?>

                                        <?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?>

                                    <?php endif; ?>

                                </div>

                                <div>

                                    <div class="user-name">
                                        <?= htmlspecialchars($fullName !== '' ? $fullName : 'Not provided', ENT_QUOTES, 'UTF-8') ?>
                                    </div>

                                    <div class="user-email">
                                        <?= htmlspecialchars($user['Email'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                    </div>

                                </div>

                            </div>

                        </td>

                        <td>
                            <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($user['MobileNo'] ?? 'Not provided', ENT_QUOTES, 'UTF-8') ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($user['UserType'] ?? 'Student', ENT_QUOTES, 'UTF-8') ?>
                        </td>

                        <td>

                            <?php if ($isActive): ?>

                                <span class="user-status user-status-active">
                                    <i class="fas fa-check-circle me-1"></i>
                                    Active
                                </span>

                            <?php else: ?>

                                <span class="user-status user-status-inactive">
                                    <i class="fas fa-ban me-1"></i>
                                    Inactive
                                </span>

                            <?php endif; ?>

                        </td>

                        <td class="text-nowrap">

                            <?php if (!$isCurrentAdmin): ?>

                                <!-- EDIT -->

                                <a
                                    href="edit.php?id=<?= (int)$user['UserId'] ?>"
                                    class="user-action"
                                    title="Edit User"
                                >
                                    <i class="fas fa-edit"></i>
                                </a>


                                <!-- ACTIVATE / DEACTIVATE -->

                                <form
                                    method="POST"
                                    class="user-action-form"
                                    onsubmit="return confirm('Are you sure you want to <?= $isActive ? 'deactivate' : 'activate' ?> this account?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int)$user['UserId'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="toggle_status"
                                    >

                                    <button
                                        type="submit"
                                        class="user-action"
                                        title="<?= $isActive ? 'Deactivate User' : 'Activate User' ?>"
                                    >
                                        <i class="fas <?= $isActive ? 'fa-user-slash' : 'fa-user-check' ?>"></i>
                                    </button>

                                </form>


                                <!-- DELETE -->

                                <form
                                    method="POST"
                                    class="user-action-form"
                                    onsubmit="return confirm('Are you sure you want to permanently delete this user?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int)$user['UserId'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete_user"
                                    >

                                    <button
                                        type="submit"
                                        class="user-action"
                                        title="Delete User"
                                    >
                                        <i class="fas fa-trash-alt"></i>
                                    </button>

                                </form>

                            <?php else: ?>

                                <small class="text-muted">Current account</small>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="7" class="user-empty">

                        <i class="fas fa-users fa-2x mb-3"></i>

                        <br>

                        No users found.

                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<script>

/* Automatically dismiss success messages after 2 seconds */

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


/* Toggle gender filter */

document.addEventListener('DOMContentLoaded', function () {

    const toggleButton = document.getElementById('toggleUserFilters');
    const filterPanel = document.getElementById('userFilterPanel');

    if (toggleButton && filterPanel) {

        toggleButton.addEventListener('click', function () {

            const isHidden = filterPanel.style.display === 'none';

            filterPanel.style.display = isHidden ? 'block' : 'none';

            toggleButton.setAttribute(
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
