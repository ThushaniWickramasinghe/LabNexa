
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Booking Management';
$activePage = 'booking';

date_default_timezone_set('Asia/Colombo');

/* =====================================
   SETTINGS
===================================== */

$FINE_PER_DAY = 500;
$DUE_SOON_DAYS = 2;

/* =====================================
   CSRF TOKEN
===================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$successMessage = '';
$errorMessage = '';

/* =====================================
   HELPER FUNCTIONS
===================================== */

function bookingEscape($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function getBookingDeadline($endDate, $returnTime)
{
    if (empty($endDate)) {
        return null;
    }

    try {
        return new DateTime(
            $endDate . ' ' . ($returnTime ?: '23:59:59')
        );
    } catch (Exception $e) {
        return null;
    }
}

function calculateBookingFine($deadline, $actualReturnDate, $rate)
{
    if (!$deadline) {
        return 0;
    }

    try {
        $comparisonDate = !empty($actualReturnDate)
            ? new DateTime($actualReturnDate)
            : new DateTime();

        if ($comparisonDate <= $deadline) {
            return 0;
        }

        $seconds = $comparisonDate->getTimestamp()
                 - $deadline->getTimestamp();

        $days = (int)ceil($seconds / 86400);

        return max(0, $days) * $rate;

    } catch (Exception $e) {
        return 0;
    }
}

function getBookingCategory($booking, $dueSoonDays)
{
    $status = strtolower(trim($booking['Status'] ?? ''));

    if (
        !empty($booking['ActualReturnDate']) ||
        $status === 'returned'
    ) {
        return 'Returned';
    }

    if ($status === 'cancelled') {
        return 'Cancelled';
    }

    if ($status !== 'approved') {
        return ucfirst($status);
    }

    $deadline = getBookingDeadline(
        $booking['EndDate'],
        $booking['ReturnTime']
    );

    if (!$deadline) {
        return 'Approved';
    }

    $now = new DateTime();

    if ($deadline < $now) {
        return 'Overdue';
    }

    $dueSoonLimit = (clone $now)->modify(
        '+' . $dueSoonDays . ' days'
    );

    if ($deadline <= $dueSoonLimit) {
        return 'Due Soon';
    }

    return 'Approved';
}

/* =====================================
   CONFIRM EQUIPMENT RETURN
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $errorMessage = 'Invalid security token. Please refresh the page.';

    } else {

        $action = $_POST['action'] ?? '';
        $reservationId = (int)($_POST['reservation_id'] ?? 0);

        if ($action !== 'return' || $reservationId <= 0) {

            $errorMessage = 'Invalid booking action.';

        } else {

            try {

                $db->begin_transaction();

                /* GET BOOKING */

                $stmt = $db->prepare("
                    SELECT
                        ReservationId,
                        UserId,
                        EquipmentId,
                        EndDate,
                        ReturnTime,
                        Status,
                        ActualReturnDate
                    FROM reservations
                    WHERE ReservationId = ?
                    FOR UPDATE
                ");

                $stmt->bind_param("i", $reservationId);
                $stmt->execute();

                $booking = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$booking) {
                    throw new Exception('Booking not found.');
                }

                if (
                    $booking['Status'] !== 'Approved' ||
                    !empty($booking['ActualReturnDate'])
                ) {
                    throw new Exception(
                        'This booking has already been returned or is not active.'
                    );
                }

                /* RECORD ACTUAL RETURN DATE AND TIME */

                $stmt = $db->prepare("
                    UPDATE reservations
                    SET
                        ActualReturnDate = NOW(),
                        Status = 'Returned'
                    WHERE ReservationId = ?
                      AND Status = 'Approved'
                      AND ActualReturnDate IS NULL
                ");

                $stmt->bind_param("i", $reservationId);
                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    throw new Exception(
                        'Unable to confirm the equipment return.'
                    );
                }

                $stmt->close();

                $db->commit();

                $successMessage =
                    'Equipment returned successfully. Booking #' .
                    $reservationId .
                    ' has been completed.';

            } catch (Exception $e) {

                $db->rollback();
                $errorMessage = $e->getMessage();

            }
        }
    }
}

/* =====================================
   FETCH BOOKING RECORDS
===================================== */

$sql = "
    SELECT
        r.ReservationId,
        r.UserId,
        r.EquipmentId,
        r.ReservationDate,
        r.StartDate,
        r.PickupTime,
        r.EndDate,
        r.ReturnTime,
        r.Purpose,
        r.Status,
        r.RequestedAt,
        r.ApprovedAt,
        r.ActualReturnDate,

        u.UserName,
        u.FirstName,
        u.LastName,
        u.Email,

        e.EquipmentName,
        e.SerialNumber,
        e.Category,
        e.AvailabilityStatus

    FROM reservations r

    INNER JOIN users u
        ON r.UserId = u.UserId

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    WHERE r.Status IN ('Approved', 'Returned')

    ORDER BY
        CASE
            WHEN r.Status = 'Approved' THEN 0
            ELSE 1
        END,
        r.EndDate ASC,
        r.ReturnTime ASC
";

$result = $db->query($sql);

if (!$result) {
    die('Unable to load bookings: ' . bookingEscape($db->error));
}

$bookings = [];

while ($row = $result->fetch_assoc()) {

    $row['BookingCategory'] = getBookingCategory(
        $row,
        $DUE_SOON_DAYS
    );

    $deadline = getBookingDeadline(
        $row['EndDate'],
        $row['ReturnTime']
    );

    $row['CalculatedFine'] = calculateBookingFine(
        $deadline,
        $row['ActualReturnDate'],
        $FINE_PER_DAY
    );

    $bookings[] = $row;
}

/* =====================================
   DASHBOARD STATISTICS
===================================== */

$totalBookings = count($bookings);
$activeBookings = 0;
$dueSoonCount = 0;
$overdueCount = 0;
$returnedCount = 0;
$totalFine = 0;

foreach ($bookings as $booking) {

    switch ($booking['BookingCategory']) {

        case 'Approved':
            $activeBookings++;
            break;

        case 'Due Soon':
            $activeBookings++;
            $dueSoonCount++;
            break;

        case 'Overdue':
            $activeBookings++;
            $overdueCount++;
            break;

        case 'Returned':
            $returnedCount++;
            break;
    }

    $totalFine += $booking['CalculatedFine'];
}

/* =====================================
   SEARCH AND FILTER
===================================== */

$filter = $_GET['status'] ?? 'All';
$search = trim($_GET['search'] ?? '');

$allowedFilters = [
    'All',
    'Approved',
    'Due Soon',
    'Overdue',
    'Returned'
];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'All';
}

$filteredBookings = [];

foreach ($bookings as $booking) {

    if (
        $filter !== 'All' &&
        $booking['BookingCategory'] !== $filter
    ) {
        continue;
    }

    $userName = trim(
        ($booking['FirstName'] ?? '') . ' ' .
        ($booking['LastName'] ?? '')
    );

    if ($userName === '') {
        $userName = $booking['UserName'] ?? '';
    }

    $searchText = strtolower(
        $booking['ReservationId'] . ' ' .
        $userName . ' ' .
        ($booking['Email'] ?? '') . ' ' .
        $booking['EquipmentName'] . ' ' .
        $booking['SerialNumber']
    );

    if (
        $search !== '' &&
        strpos($searchText, strtolower($search)) === false
    ) {
        continue;
    }

    $booking['DisplayUserName'] = $userName;

    $filteredBookings[] = $booking;
}

/* =====================================
   PAGE CONTENT
===================================== */

ob_start();
?>

<style>

.booking-page {
    color: #294766;
}

.booking-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 24px;
}

.booking-heading h2 {
    color: #102a43;
    font-size: 25px;
    font-weight: 700;
    margin-bottom: 5px;
}

.booking-heading p {
    color: #71869d;
    font-size: 14px;
    margin: 0;
}

/* STATISTICS */

.booking-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(165px, 1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.booking-stat {
    background: #fff;
    border: 1px solid #e5edf5;
    border-radius: 12px;
    padding: 17px;
    display: flex;
    align-items: center;
    gap: 12px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

.icon-blue {
    background: #eaf2f9;
    color: #1769aa;
}

.icon-green {
    background: #e5f6eb;
    color: #21834b;
}

.icon-orange {
    background: #fff3df;
    color: #d88916;
}

.icon-red {
    background: #fdeaea;
    color: #c03939;
}

.icon-purple {
    background: #f0eaff;
    color: #7952b3;
}

.stat-label {
    font-size: 12px;
    color: #71869d;
    margin-bottom: 4px;
}

.stat-value {
    font-size: 23px;
    font-weight: 700;
    color: #102a43;
}

/* PANELS */

.booking-panel {
    background: #fff;
    border: 1px solid #e5edf5;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.booking-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 18px;
}

.booking-toolbar h5 {
    color: #102a43;
    font-weight: 700;
    margin: 0;
}

/* SEARCH */

.booking-search {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.booking-search input {
    min-width: 230px;
    padding: 9px 12px;
    border: 1px solid #dce5ee;
    border-radius: 7px;
    outline: none;
}

.booking-search input:focus {
    border-color: #1769aa;
}

/* FILTERS */

.booking-filter {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    margin-bottom: 18px;
}

.booking-filter a {
    text-decoration: none;
    background: #f1f5f9;
    color: #526b82;
    border-radius: 7px;
    padding: 7px 12px;
    font-size: 12px;
    font-weight: 600;
}

.booking-filter a.active {
    background: #1769aa;
    color: #fff;
}

/* TABLE */

.booking-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.booking-table {
    width: 100%;
    min-width: 1100px;
    border-collapse: collapse;
}

.booking-table th {
    background: #f5f8fb;
    color: #526b82;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .4px;
    padding: 13px 11px;
    text-align: left;
    white-space: nowrap;
}

.booking-table td {
    padding: 13px 11px;
    border-bottom: 1px solid #edf1f5;
    font-size: 13px;
    vertical-align: middle;
}

.booking-table tbody tr:hover td {
    background: #fbfdff;
}

.booking-id {
    color: #1769aa;
    font-weight: 700;
}

.booking-primary {
    color: #102a43;
    font-weight: 600;
}

.booking-secondary {
    color: #8294a6;
    font-size: 11px;
    margin-top: 3px;
}

/* STATUS */

.booking-badge {
    display: inline-block;
    border-radius: 20px;
    padding: 5px 10px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.badge-approved {
    background: #eaf2f9;
    color: #1769aa;
}

.badge-due {
    background: #fff0d5;
    color: #bd7610;
}

.badge-overdue {
    background: #fde8e8;
    color: #c03939;
}

.badge-returned {
    background: #e5f6eb;
    color: #21834b;
}

/* FINE */

.fine-amount {
    color: #c03939;
    font-weight: 700;
}

/* RETURN BUTTON */

.btn-return {
    border: none;
    background: #e5f6eb;
    color: #21834b;
    border-radius: 6px;
    padding: 8px 11px;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
}

.btn-return:hover {
    background: #d2efdd;
}

.btn-return i {
    margin-right: 4px;
}

/* ALERTS */

.booking-alert {
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 13px;
}

.booking-alert.success {
    background: #e7f7ed;
    color: #21834b;
}

.booking-alert.error {
    background: #fdeaea;
    color: #bd4242;
}

/* EMPTY STATE */

.no-bookings {
    text-align: center;
    padding: 45px 15px;
    color: #8294a6;
}

.no-bookings i {
    font-size: 35px;
    display: block;
    margin-bottom: 10px;
}

.booking-note {
    color: #71869d;
    font-size: 12px;
    margin-top: 14px;
}

@media(max-width:768px) {

    .booking-heading h2 {
        font-size: 21px;
    }

    .booking-panel {
        padding: 13px;
    }

    .booking-search {
        width: 100%;
    }

    .booking-search input {
        width: 100%;
        min-width: 0;
    }

}

</style>

<div class="booking-page">

    <!-- PAGE HEADING -->

    <div class="booking-heading">

        <div>
            <h2>
                <i class="fas fa-calendar-check"></i>
                Booking Management
            </h2>

            <p>
                Monitor confirmed bookings, equipment returns and overdue fines.
            </p>
        </div>

    </div>

    <!-- ALERT MESSAGES -->

    <?php if ($successMessage): ?>

        <div class="booking-alert success">
            <i class="fas fa-check-circle"></i>
            <?= bookingEscape($successMessage) ?>
        </div>

    <?php endif; ?>

    <?php if ($errorMessage): ?>

        <div class="booking-alert error">
            <i class="fas fa-exclamation-circle"></i>
            <?= bookingEscape($errorMessage) ?>
        </div>

    <?php endif; ?>

    <!-- DASHBOARD STATISTICS -->

    <div class="booking-stats">

        <div class="booking-stat">

            <div class="stat-icon icon-blue">
                <i class="fas fa-calendar-alt"></i>
            </div>

            <div>
                <div class="stat-label">Total Bookings</div>
                <div class="stat-value"><?= $totalBookings ?></div>
            </div>

        </div>

        <div class="booking-stat">

            <div class="stat-icon icon-green">
                <i class="fas fa-check-circle"></i>
            </div>

            <div>
                <div class="stat-label">Active Bookings</div>
                <div class="stat-value"><?= $activeBookings ?></div>
            </div>

        </div>

        <div class="booking-stat">

            <div class="stat-icon icon-orange">
                <i class="fas fa-hourglass-half"></i>
            </div>

            <div>
                <div class="stat-label">Due Soon</div>
                <div class="stat-value"><?= $dueSoonCount ?></div>
            </div>

        </div>

        <div class="booking-stat">

            <div class="stat-icon icon-red">
                <i class="fas fa-exclamation-triangle"></i>
            </div>

            <div>
                <div class="stat-label">Overdue</div>
                <div class="stat-value"><?= $overdueCount ?></div>
            </div>

        </div>

        <div class="booking-stat">

            <div class="stat-icon icon-purple">
                <i class="fas fa-undo"></i>
            </div>

            <div>
                <div class="stat-label">Returned</div>
                <div class="stat-value"><?= $returnedCount ?></div>
            </div>

        </div>

    </div>

    <!-- FINE SUMMARY -->

    <div class="booking-panel">

        <div class="booking-toolbar">

            <div>
                <h5>
                    <i class="fas fa-money-bill-wave"></i>
                    Fine Summary
                </h5>

                <div class="booking-secondary">
                    Estimated fines for overdue and late-returned equipment.
                </div>
            </div>

            <div style="text-align:right;">

                <div class="booking-secondary">
                    Total calculated fines
                </div>

                <div style="font-size:25px;font-weight:700;color:#c03939;">
                    Rs. <?= number_format($totalFine, 2) ?>
                </div>

            </div>

        </div>

        <div class="booking-note">

            Fine rate: Rs. <?= number_format($FINE_PER_DAY) ?> per overdue day.

            Due-soon period: <?= (int)$DUE_SOON_DAYS ?> days.

            Fines are calculated using the scheduled return deadline and actual return time.

        </div>

    </div>

    <!-- BOOKING RECORDS -->

    <div class="booking-panel">

        <div class="booking-toolbar">

            <h5>
                <i class="fas fa-list"></i>
                Booking Records
            </h5>

            <form method="GET" class="booking-search">

                <input
                    type="text"
                    name="search"
                    placeholder="Search user or equipment..."
                    value="<?= bookingEscape($search) ?>"
                >

                <?php if ($filter !== 'All'): ?>

                    <input
                        type="hidden"
                        name="status"
                        value="<?= bookingEscape($filter) ?>"
                    >

                <?php endif; ?>

                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-search"></i>
                    Search
                </button>

                <a href="manage.php" class="btn btn-light btn-sm">
                    Reset
                </a>

            </form>

        </div>

        <!-- FILTERS -->

        <div class="booking-filter">

            <?php foreach ($allowedFilters as $status): ?>

                <a
                    href="?status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>"
                    class="<?= $filter === $status ? 'active' : '' ?>"
                >
                    <?= bookingEscape($status) ?>
                </a>

            <?php endforeach; ?>

        </div>

        <!-- BOOKING TABLE -->

        <div class="booking-table-wrapper">

            <table class="booking-table">

                <thead>

                    <tr>
                        <th>Booking ID</th>
                        <th>User</th>
                        <th>Equipment</th>
                        <th>Booking Period</th>
                        <th>Return Deadline</th>
                        <th>Actual Return</th>
                        <th>Status</th>
                        <th>Fine (LKR)</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($filteredBookings)): ?>

                    <tr>

                        <td colspan="9">

                            <div class="no-bookings">

                                <i class="fas fa-calendar-times"></i>

                                No booking records found.

                            </div>

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($filteredBookings as $booking): ?>

                        <?php

                        $category = $booking['BookingCategory'];

                        $badgeClass = 'badge-approved';

                        if ($category === 'Due Soon') {
                            $badgeClass = 'badge-due';
                        } elseif ($category === 'Overdue') {
                            $badgeClass = 'badge-overdue';
                        } elseif ($category === 'Returned') {
                            $badgeClass = 'badge-returned';
                        }

                        $deadline = getBookingDeadline(
                            $booking['EndDate'],
                            $booking['ReturnTime']
                        );

                        $deadlineText = $deadline
                            ? $deadline->format('d M Y, h:i A')
                            : 'Not available';

                        ?>

                        <tr>

                            <!-- BOOKING ID -->

                            <td>

                                <span class="booking-id">
                                    #<?= bookingEscape($booking['ReservationId']) ?>
                                </span>

                            </td>

                            <!-- USER -->

                            <td>

                                <div class="booking-primary">
                                    <?= bookingEscape($booking['DisplayUserName']) ?>
                                </div>

                                <div class="booking-secondary">
                                    <?= bookingEscape($booking['Email']) ?>
                                </div>

                            </td>

                            <!-- EQUIPMENT -->

                            <td>

                                <div class="booking-primary">
                                    <?= bookingEscape($booking['EquipmentName']) ?>
                                </div>

                                <div class="booking-secondary">
                                    <?= bookingEscape($booking['SerialNumber']) ?>
                                </div>

                            </td>

                            <!-- BOOKING PERIOD -->

                            <td>

                                <div>
                                    <strong>From:</strong>

                                    <?= bookingEscape(date(
                                        'd M Y',
                                        strtotime($booking['StartDate'])
                                    )) ?>
                                </div>

                                <div class="booking-secondary">
                                    <strong>To:</strong>

                                    <?= bookingEscape(date(
                                        'd M Y',
                                        strtotime($booking['EndDate'])
                                    )) ?>
                                </div>

                            </td>

                            <!-- RETURN DEADLINE -->

                            <td>
                                <?= bookingEscape($deadlineText) ?>
                            </td>

                            <!-- ACTUAL RETURN -->

                            <td>

                                <?php if (!empty($booking['ActualReturnDate'])): ?>

                                    <?= bookingEscape(date(
                                        'd M Y, h:i A',
                                        strtotime($booking['ActualReturnDate'])
                                    )) ?>

                                <?php else: ?>

                                    <span class="booking-secondary">
                                        Not returned
                                    </span>

                                <?php endif; ?>

                            </td>

                            <!-- STATUS -->

                            <td>

                                <span class="booking-badge <?= $badgeClass ?>">
                                    <?= bookingEscape($category) ?>
                                </span>

                            </td>

                            <!-- FINE -->

                            <td>

                                <?php if ($booking['CalculatedFine'] > 0): ?>

                                    <span class="fine-amount">
                                        <?= number_format(
                                            $booking['CalculatedFine'],
                                            2
                                        ) ?>
                                    </span>

                                <?php else: ?>

                                    <span style="color:#8294a6;">
                                        Rs. 0.00
                                    </span>

                                <?php endif; ?>

                            </td>

                            <!-- ACTION -->

                            <td>

                                <?php if (
                                    $booking['Status'] === 'Approved' &&
                                    empty($booking['ActualReturnDate'])
                                ): ?>

                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Confirm that the user has handed over this equipment to the laboratory? This action will complete the booking and record the actual return date and time.');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= bookingEscape($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="reservation_id"
                                            value="<?= bookingEscape($booking['ReservationId']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="return"
                                        >

                                        <button
                                            type="submit"
                                            class="btn-return"
                                        >
                                            <i class="fas fa-check-circle"></i>
                                            Confirm Return
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span class="booking-secondary">
                                        Completed
                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="booking-note">

            Showing <?= count($filteredBookings) ?>
            of <?= $totalBookings ?> booking records.

        </div>

    </div>

</div>

<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
