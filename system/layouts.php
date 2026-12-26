
<?php

$pageTitle = $pageTitle ?? 'Dashboard';
$activePage = $activePage ?? 'dashboard';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($pageTitle) ?> | LabNexa</title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Font Awesome -->
    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- Google Font -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap"
          rel="stylesheet">

    <!-- Admin CSS -->
    <link rel="stylesheet"
          href="/labnexa/system/assets/css/admin.css">

</head>

<body>

<div class="admin-page">

    <!-- HEADER -->
    <?php include __DIR__ . '/header.php'; ?>


    <!-- SIDEBAR AND CONTENT -->
    <div class="admin-middle">

        <!-- SIDEBAR -->
        <?php include __DIR__ . '/sidebar.php'; ?>


        <!-- PAGE CONTENT -->
        <div class="main-area">

            <main class="page-content">

                <?= $content ?? '' ?>

            </main>

        </div>

    </div>


    <!-- FOOTER -->
    <?php include __DIR__ . '/footer.php'; ?>

</div>


<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const menuButton = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('adminSidebar');

    if (menuButton && sidebar) {

        menuButton.addEventListener('click', function () {

            sidebar.classList.toggle('show');

        });

    }

});

</script>

</body>
</html>
