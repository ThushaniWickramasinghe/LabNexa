
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>LabNexa | Laboratory Equipment Reservation System</title>

    <!-- Bootstrap CSS -->
    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.css" rel="stylesheet">

    <!-- Other stylesheets -->
    <link href="assets/vendor/aos/aos.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/mystyle.css" rel="stylesheet">

    <style>
        /* Header */
        #header {
            background: #ffffff;
            height: 85px;
            display: flex;
            align-items: center;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.07);
            z-index: 997;
        }

        /* Navbar */
        #header .container {
            display: flex;
            align-items: center;
        }

        #header .navbar {
            width: 100%;
            padding: 0;
        }

        /* LabNexa Logo */
        .navbar-brand {
            font-size: 34px !important;
            font-weight: 800;
            letter-spacing: -1.5px;
            color: #102a43 !important;
            display: flex;
            align-items: center;
            white-space: nowrap;
            margin-right: 0;
        }

        .navbar-brand .brand-icon {
            font-size: 34px;
            margin-right: 9px;
            color: #1769aa;
        }

        .navbar-brand .brand-nexa {
            color: #1685d9;
        }

        .navbar-brand:hover {
            color: #102a43 !important;
        }

        /* Navigation alignment */
        .navbar-collapse {
            justify-content: flex-end;
        }

        .navbar-nav {
            margin-left: auto;
            align-items: center;
            gap: 5px;
        }

        .navbar-nav .nav-link {
            color: #334155 !important;
            font-size: 14px;
            font-weight: 600;
            padding: 10px 12px !important;
            transition: 0.3s;
        }

        .navbar-nav .nav-link:hover,
        .navbar-nav .nav-link.active {
            color: #1685d9 !important;
        }

        /* Login button */
        .navbar-nav .login-btn {
            background: #1769aa;
            color: #ffffff !important;
            padding: 10px 23px !important;
            border-radius: 7px;
            margin-left: 8px;
            transition: 0.3s;
        }

        .navbar-nav .login-btn:hover {
            background: #10558e;
            color: #ffffff !important;
        }

        /* Register button */
        .navbar-nav .register-btn {
            border: 1px solid #1769aa;
            color: #1769aa !important;
            padding: 9px 20px !important;
            border-radius: 7px;
            margin-left: 5px;
            transition: 0.3s;
        }

        .navbar-nav .register-btn:hover {
            background: #1769aa;
            color: #ffffff !important;
        }

        /* Mobile view */
        @media (max-width: 991px) {
            #header {
                height: auto;
                min-height: 75px;
                padding: 12px 0;
            }

            .navbar-brand {
                font-size: 29px !important;
            }

            .navbar-brand .brand-icon {
                font-size: 29px;
            }

            .navbar-collapse {
                padding-top: 15px;
            }

            .navbar-nav {
                align-items: stretch;
                gap: 2px;
            }

            .navbar-nav .nav-link {
                padding: 10px 5px !important;
            }

            .navbar-nav .login-btn,
            .navbar-nav .register-btn {
                margin: 5px 0;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<header id="header" class="fixed-top">
    <div class="container">

        <nav class="navbar navbar-expand-lg">

            <!-- LabNexa Logo -->
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-cpu brand-icon"></i>
                Lab<span class="brand-nexa">Nexa</span>
            </a>

            <!-- Mobile Menu Button -->
            <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navbarContent"
                aria-controls="navbarContent"
                aria-expanded="false"
                aria-label="Toggle navigation">

                <i class="bi bi-list" style="font-size: 28px;"></i>
            </button>

            <!-- Navigation Links -->
            <div class="collapse navbar-collapse" id="navbarContent">

                <ul class="navbar-nav ms-auto">

                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">Home</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="index.php#labnexa-about">About</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="index.php#features">Features</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="index.php#equipment">Equipment</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="index.php#feedback">Feedback</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="index.php#contact">Contact</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link login-btn" href="login.php">Login</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link register-btn" href="register_user.php">Register</a>
                    </li>

                </ul>

            </div>

        </nav>

    </div>
</header>

<!-- Bootstrap JS -->
<script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
