
<?php
include 'dashboard_header.php';
include 'dashboard_sidebar.php';

$reservationId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
?>

<h2 class="page-heading">Reservation Details</h2>
<p class="page-subtitle">View information about your selected reservation.</p>

<div class="content-card">

    <?php if (!$reservationId): ?>

        <div class="alert alert-warning">
            Invalid reservation reference.
        </div>

    <?php else: ?>

        <h5>Reservation #<?= htmlspecialchars((string)$reservationId); ?></h5>

        <div class="row g-3">

            <div class="col-md-6">
                <label class="form-label">Equipment</label>
                <p>Digital Oscilloscope</p>
            </div>

            <div class="col-md-6">
                <label class="form-label">Reservation Status</label>
                <p><span class="status status-approved">Approved</span></p>
            </div>

            <div class="col-md-6">
                <label class="form-label">Borrow Date</label>
                <p>15 November 2026</p>
            </div>

            <div class="col-md-6">
                <label class="form-label">Expected Return Date</label>
                <p>17 November 2026</p>
            </div>

            <div class="col-md-12">
                <label class="form-label">Research Purpose</label>
                <p>Laboratory research and testing activities.</p>
            </div>

        </div>

    <?php endif; ?>

    <a href="my_reservations.php" class="btn btn-outline-secondary mt-3">
        Back to My Reservations
    </a>

</div>

<?php include 'dashboard_footer.php'; ?>
