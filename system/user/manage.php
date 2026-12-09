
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


/* Search users */
$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT
        UserId,
        UserName,
        FirstName,
        LastName,
        Email,
        UserType,
        Status,
        MobileNo,
        profile_image
    FROM users
    WHERE (UserType IS NULL OR LOWER(UserType) <> 'admin')
";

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
}

$sql .= " ORDER BY UserId DESC";

$stmt = $conn->prepare($sql);

if ($search !== '') {
    $searchValue = "%{$search}%";

    $stmt->bind_param(
        'sssss',
        $searchValue,
        $searchValue,
        $searchValue,
        $searchValue,
        $searchValue
    );
}

$stmt->execute();

$result = $stmt->get_result();

$users = [];

while ($row = $result->fetch_assoc()) {
    $users[] = $row;
}

$stmt->close();


/* User statistics */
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


/* Feedback message */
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

.user-avatar {
    height: 37px;
    width: 37px;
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
    height: 100%;
    width: 100%;
    object-fit: cover;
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

    .user-search {
        max-width: 100%;
        width: 100%;
        margin-top: 15px;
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

    <a href="add.php" class="btn btn-primary">
        <i class="fas fa-user-plus me-2"></i>
        Add New User
    </a>

</div>


<!-- FEEDBACK MESSAGE -->

<?php if ($message): ?>

    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">

        <?= htmlspecialchars($message['text']) ?>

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

        <form method="GET" class="user-search">

            <div class="input-group">

                <input
                    type="text"
                    name="search"
                    class="form-control"
                    placeholder="Search users..."
                    value="<?= htmlspecialchars($search) ?>"
                >

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i>
                </button>

            </div>

        </form>

    </div>


    <div class="table-responsive">

        <table class="table table-hover user-table">

            <thead>
                <tr>
                    <th>USER</th>
                    <th>USER ID</th>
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

                    $profileImage = $user['profile_image'] ?? '';

                    $imagePath = $profileImage !== ''
                        ? '../' . ltrim($profileImage, '/')
                        : '';

                    $imageFile = $profileImage !== ''
                        ? __DIR__ . '/../' . ltrim($profileImage, '/')
                        : '';

                    $isCurrentAdmin = (int)$user['UserId'] === (int)($_SESSION['USERID'] ?? 0);
                    ?>

                    <tr>

                        <td>
                            <div class="d-flex align-items-center">

                                <div class="user-avatar">

                                    <?php if ($imageFile !== '' && is_file($imageFile)): ?>

                                        <img src="<?= htmlspecialchars($imagePath) ?>" alt="Profile">

                                    <?php else: ?>

                                        <?= htmlspecialchars($initial) ?>

                                    <?php endif; ?>

                                </div>

                                <div>
                                    <div class="user-name">
                                        <?= htmlspecialchars($fullName !== '' ? $fullName : 'Not provided') ?>
                                    </div>

                                    <div class="user-email">
                                        <?= htmlspecialchars($user['Email'] ?? '') ?>
                                    </div>
                                </div>

                            </div>
                        </td>

                        <td>#<?= (int)$user['UserId'] ?></td>

                        <td><?= htmlspecialchars($userName) ?></td>

                        <td><?= htmlspecialchars($user['MobileNo'] ?? 'Not provided') ?></td>

                        <td><?= htmlspecialchars($user['UserType'] ?? 'Student') ?></td>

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

                                <a href="edit.php?id=<?= (int)$user['UserId'] ?>"
                                   class="user-action"
                                   title="Edit User">

                                    <i class="fas fa-edit"></i>

                                </a>


                                <!-- ACTIVATE / DEACTIVATE -->

                                <form method="POST"
                                      class="user-action-form"
                                      onsubmit="return confirm('Are you sure you want to <?= $isActive ? 'deactivate' : 'activate' ?> this account?');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                                    <input type="hidden" name="user_id"
                                           value="<?= (int)$user['UserId'] ?>">

                                    <input type="hidden" name="action"
                                           value="toggle_status">

                                    <button type="submit"
                                            class="user-action"
                                            title="<?= $isActive ? 'Deactivate User' : 'Activate User' ?>">

                                        <i class="fas <?= $isActive ? 'fa-user-slash' : 'fa-user-check' ?>"></i>

                                    </button>

                                </form>


                                <!-- DELETE -->

                                <form method="POST"
                                      class="user-action-form"
                                      onsubmit="return confirm('Are you sure you want to permanently delete this user?');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                                    <input type="hidden" name="user_id"
                                           value="<?= (int)$user['UserId'] ?>">

                                    <input type="hidden" name="action"
                                           value="delete_user">

                                    <button type="submit"
                                            class="user-action"
                                            title="Delete User">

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


<?php
$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
