
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../function.php';

// Check login
if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

$db = dbConn();

$userId = $_SESSION['USERID'];
$userName = $_SESSION['FIRSTNAME'] ?? 'User';
$profileImage = 'assets/images/default-profile.png';

// Get current user's profile picture and name
$sql = "SELECT FirstName, LastName, profile_image
        FROM users
        WHERE UserId = ?";

$stmt = $db->prepare($sql);
$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $userName = $row['FirstName'];
    $_SESSION['FIRSTNAME'] = $userName;

    if (!empty($row['profile_image'])) {
        $profileImage = $row['profile_image'];
    }
}

$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>LabNexa | Laboratory Equipment Reservation System</title>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Dashboard CSS -->
    <link rel="stylesheet" href="assets/css/dashboard.css">

    <style>
        .dashboard-navbar {
            background: #ffffff;
            border-bottom: 1px solid #e5edf5;
            padding: 12px 25px;
            box-shadow: 0 2px 8px rgba(16, 42, 67, 0.04);
        }

        .dashboard-navbar .navbar-brand {
            color: #102a43;
            font-size: 27px;
            font-weight: 800;
            letter-spacing: -0.8px;
        }

        .dashboard-navbar .brand-nexa {
            color: #1685d9;
        }

        .dashboard-navbar .brand-icon {
            color: #1769aa;
            font-size: 27px;
            margin-right: 7px;
        }

        .navbar-user {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .navbar-profile-image {
            width: 38px;
            height: 38px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid #eaf2f9;
        }

        .navbar-profile-name {
            color: #294766;
            font-weight: 600;
            font-size: 14px;
        }

        .navbar-icon-link {
            color: #294766;
            font-size: 20px;
            text-decoration: none;
            margin-right: 18px;
        }

        .navbar-icon-link:hover {
            color: #1769aa;
        }

        .profile-dropdown {
            border: 1px solid #e1eaf3;
            border-radius: 10px;
            box-shadow: 0 8px 25px rgba(16, 42, 67, 0.12);
            padding: 8px;
            min-width: 190px;
        }

        .profile-dropdown .dropdown-item {
            border-radius: 7px;
            padding: 9px 12px;
            color: #294766;
            font-size: 14px;
        }

        .profile-dropdown .dropdown-item:hover {
            background: #eaf2f9;
            color: #1769aa;
        }

        @media(max-width: 576px) {
            .dashboard-navbar {
                padding: 10px 14px;
            }

            .dashboard-navbar .navbar-brand {
                font-size: 23px;
            }

            .navbar-profile-name {
                display: none;
            }
        }
    </style>
</head>

<body>

<nav class="navbar navbar-expand-lg dashboard-navbar">
    <div class="container-fluid">

        <!-- Brand -->
        <a class="navbar-brand" href="user_dashboard.php">
            <i class="bi bi-cpu brand-icon"></i>
            Lab<span class="brand-nexa">Nexa</span>
        </a>

        <div class="d-flex align-items-center ms-auto">

            <!-- Notifications -->
            <a href="notifications.php"
               class="navbar-icon-link"
               title="Notifications">
                <i class="bi bi-bell"></i>
            </a>

            <!-- User Profile Dropdown -->
            <div class="dropdown">

                <button class="btn border-0 dropdown-toggle d-flex align-items-center gap-2"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-expanded="false">

                    <img src="<?= htmlspecialchars($profileImage); ?>"
                         alt="Profile"
                         class="navbar-profile-image"
                         onerror="this.onerror=null;this.src='assets/images/default-profile.png';">

                    <span class="navbar-profile-name">
                        <?= htmlspecialchars($userName); ?>
                    </span>

                </button>

                <ul class="dropdown-menu dropdown-menu-end profile-dropdown">

                    <li>
                        <a class="dropdown-item" href="profile.php">
                            <i class="bi bi-person me-2"></i>
                            My Profile
                        </a>
                    </li>

                    <li>
                        <a class="dropdown-item" href="user_dashboard.php">
                            <i class="bi bi-speedometer2 me-2"></i>
                            Dashboard
                        </a>
                    </li>

                    <li><hr class="dropdown-divider"></li>

                    <li>
                        <a class="dropdown-item text-danger" href="logout.php">
                            <i class="bi bi-box-arrow-right me-2"></i>
                            Logout
                        </a>
                    </li>

                </ul>
            </div>

        </div>
    </div>
</nav>
