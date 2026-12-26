
<?php
/**
 * LabNexa - Reservation Calendar
 * Displays reservations except Cancelled and Rejected.
 */

date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';

$db = dbConn();

if (!$db || !($db instanceof mysqli) || $db->connect_error) {
    die("Database connection failed.");
}

$userId = (int)$_SESSION['USERID'];

/* =====================================================
   MONTH SELECTION AND VALIDATION
===================================================== */

$selectedMonth = $_GET['month'] ?? date('Y-m');

if (!preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
    $selectedMonth = date('Y-m');
}

try {
    $monthDate = DateTime::createFromFormat('!Y-m', $selectedMonth);

    if (!$monthDate || $monthDate->format('Y-m') !== $selectedMonth) {
        $monthDate = new DateTime('first day of this month');
    }
} catch (Exception $e) {
    $monthDate = new DateTime('first day of this month');
}

$monthStart = $monthDate->format('Y-m-01');
$monthEnd = $monthDate->format('Y-m-t');
$monthName = $monthDate->format('F Y');

$previousMonth = (clone $monthDate)
    ->modify('-1 month')
    ->format('Y-m');

$nextMonth = (clone $monthDate)
    ->modify('+1 month')
    ->format('Y-m');

$today = date('Y-m-d');

/* =====================================================
   HELPER FUNCTION
===================================================== */

function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/* =====================================================
   RESERVATION STATUS CLASS
===================================================== */

function getCalendarStatusClass($status)
{
    switch (strtolower(trim((string)$status))) {

        case 'pending':
            return 'event-pending';

        case 'approved':
            return 'event-approved';

        case 'handed over':
            return 'event-handed-over';

        case 'overdue':
            return 'event-overdue';

        case 'returned':
            return 'event-returned';

        default:
            return 'event-default';
    }
}

/* =====================================================
   FETCH RESERVATIONS FOR SELECTED MONTH

   Cancelled and Rejected reservations are excluded.
===================================================== */

$reservations = [];
$calendarEvents = [];
$errorMessage = '';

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
        CASE
            WHEN TRIM(r.Status) IN ('Handed Over', 'Overdue')
             AND r.ActualReturnDate IS NULL
             AND r.ActualHandoverDate IS NOT NULL
             AND TIMESTAMP(r.EndDate, COALESCE(TIME(r.ReturnTime), '23:59:59')) < NOW()
            THEN 'Overdue'
            WHEN TRIM(r.Status) = 'Overdue' AND r.ActualReturnDate IS NULL THEN 'Overdue'
            ELSE TRIM(r.Status)
        END AS Status,
        r.RequestedAt,
        r.ApprovedAt,
        r.ActualHandoverDate,
        r.ActualReturnDate,

        COALESCE(
            e.EquipmentName,
            CONCAT('Equipment #', r.EquipmentId)
        ) AS EquipmentName,

        e.SerialNumber,
        u.FirstName,
        u.LastName

    FROM reservations r

    LEFT JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    LEFT JOIN users u
        ON r.UserId = u.UserId

    WHERE r.UserId = ?
      AND r.StartDate <= ?
      AND r.EndDate >= ?
      AND LOWER(TRIM(r.Status)) NOT IN ('cancelled', 'rejected')

    ORDER BY r.StartDate ASC, r.PickupTime ASC
";

$stmt = $db->prepare($sql);

if (!$stmt) {

    $errorMessage = "Unable to prepare the reservation query.";

} else {

    $stmt->bind_param(
        "iss",
        $userId,
        $monthEnd,
        $monthStart
    );

    if (!$stmt->execute()) {

        $errorMessage = "Unable to retrieve reservations.";

    } else {

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $reservations[] = $row;
        }
    }

    $stmt->close();
}

/* =====================================================
   GROUP RESERVATIONS BY CALENDAR DATE
===================================================== */

foreach ($reservations as $reservation) {

    $startDate = $reservation['StartDate'];
    $endDate = $reservation['EndDate'];

    if (
        empty($startDate) ||
        empty($endDate) ||
        strtotime($startDate) === false ||
        strtotime($endDate) === false
    ) {
        continue;
    }

    $displayStart = new DateTime(
        max($startDate, $monthStart)
    );

    $displayEnd = new DateTime(
        min($endDate, $monthEnd)
    );

    while ($displayStart <= $displayEnd) {

        $dateKey = $displayStart->format('Y-m-d');

        $calendarEvents[$dateKey][] = $reservation;

        $displayStart->modify('+1 day');
    }
}

/* =====================================================
   CALENDAR GRID SETTINGS
   Monday to Sunday
===================================================== */

$firstDayOfMonth = (int)$monthDate->format('N');
$daysInMonth = (int)$monthDate->format('t');

$previousDays = $firstDayOfMonth - 1;

$totalCells = $previousDays + $daysInMonth;
$totalRows = (int)ceil($totalCells / 7);
$totalCells = $totalRows * 7;

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>

/* =====================================================
   PAGE LAYOUT
===================================================== */

.calendar-page {
    padding: 5px 2px 2px;
    min-height: 80vh;
    background: #f4f7fb;
}

/* =====================================================
   PAGE BANNER - MATCHING MY RESERVATIONS PAGE
===================================================== */

.calendar-banner {
    background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
    color: #ffffff;
    border-radius: 14px;
    padding: 27px 30px;
    margin-top: 0;
    margin-bottom: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    box-shadow: 0 5px 16px rgba(16, 43, 80, .13);
}

.banner-content {
    width: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}

.banner-title-area {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
}

.banner-icon {
    width: 58px;
    height: 58px;
    min-width: 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .30);
    border-radius: 14px;
    color: #ffffff;
    font-size: 25px;
}

.banner-text {
    min-width: 0;
}

.banner-title-area h2 {
    color: #ffffff;
    font-size: 25px;
    font-weight: 700;
    letter-spacing: -.3px;
    margin: 0 0 6px;
}

.banner-title-area p {
    color: #d6e5f4;
    font-size: 13px;
    margin: 0;
    line-height: 1.6;
    max-width: 570px;
}

.banner-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.banner-action-btn {
    min-height: 42px;
    padding: 10px 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none !important;
    transition: all .2s ease;
    white-space: nowrap;
}

.banner-back-btn {
    color: #ffffff !important;
    border: 1px solid rgba(255, 255, 255, .45);
    background: rgba(255, 255, 255, .08);
}

.banner-back-btn:hover {
    color: #102b50 !important;
    background: #ffffff;
    border-color: #ffffff;
    transform: translateY(-2px);
}

.banner-home-btn {
    color: #ffffff !important;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .35);
}

.banner-home-btn:hover {
    color: #ffffff !important;
    background: rgba(255, 255, 255, .14);
    border-color: rgba(255, 255, 255, .35);
}

/* =====================================================
   CALENDAR CONTAINER
===================================================== */

.calendar-card {
    background: #ffffff;
    border-radius: 13px;
    padding: 22px;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
    border: 1px solid #e8eef4;
}

.calendar-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
    flex-wrap: wrap;
}

.calendar-toolbar h3 {
    font-size: 21px;
    font-weight: 700;
    color: #102a43;
    margin: 0;
}

.month-navigation {
    display: flex;
    align-items: center;
    gap: 8px;
}

.month-navigation a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 38px;
    height: 36px;
    padding: 0 12px;
    border: 1px solid #dce4ec;
    border-radius: 7px;
    text-decoration: none;
    color: #1769aa;
    font-size: 13px;
    font-weight: 600;
    background: #ffffff;
    transition: all .2s ease;
}

.month-navigation a:hover {
    background: #edf5fc;
    border-color: #1769aa;
}

.month-navigation .today-btn {
    background: #1769aa;
    color: #ffffff;
    border-color: #1769aa;
}

/* =====================================================
   CALENDAR GRID
===================================================== */

.calendar-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    border-top: 1px solid #e5eaf0;
    border-left: 1px solid #e5eaf0;
}

.calendar-day-heading {
    background: #f0f4f8;
    color: #34495e;
    text-align: center;
    padding: 13px 5px;
    font-size: 12px;
    font-weight: 700;
    border-right: 1px solid #e5eaf0;
    border-bottom: 1px solid #e5eaf0;
}

.calendar-day {
    min-height: 125px;
    padding: 8px;
    border-right: 1px solid #e5eaf0;
    border-bottom: 1px solid #e5eaf0;
    background: #ffffff;
    overflow: hidden;
}

.calendar-day.empty-day {
    background: #f8fafc;
}

.calendar-day.today {
    background: #f0f7ff;
}

.day-number {
    display: flex;
    justify-content: flex-end;
    margin-bottom: 8px;
}

.day-number span {
    width: 27px;
    height: 27px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #526477;
    font-size: 12px;
    font-weight: 600;
}

.calendar-day.today .day-number span {
    background: #1769aa;
    color: #ffffff;
}

/* =====================================================
   RESERVATION EVENTS
===================================================== */

.calendar-event {
    display: block;
    padding: 7px 8px;
    margin-bottom: 6px;
    border-left: 3px solid;
    border-radius: 5px;
    text-decoration: none;
    font-size: 11px;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.calendar-event:hover {
    filter: brightness(.97);
    text-decoration: none;
}

.calendar-event strong {
    display: block;
    font-size: 11px;
    font-weight: 700;
    margin-bottom: 3px;
}

.calendar-event small {
    display: block;
    font-size: 10px;
    font-weight: 600;
}

/* Pending */

.event-pending {
    background: #fff2df;
    color: #b87512;
    border-color: #d98719;
}

/* Approved */

.event-approved {
    background: #e7f7ef;
    color: #16834a;
    border-color: #16834a;
}

/* Handed Over */

.event-handed-over {
    background: #eaf2ff;
    color: #1769aa;
    border-color: #1769aa;
}

/* Overdue */

.event-overdue {
    background: #fdecec;
    color: #c0392b;
    border-color: #c0392b;
}

/* Returned */

.event-returned {
    background: #eaf2f9;
    color: #1769aa;
    border-color: #1769aa;
}

.event-default {
    background: #f1f3f5;
    color: #495057;
    border-color: #8995a1;
}

/* =====================================================
   LEGEND
===================================================== */

.calendar-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 18px;
    margin-top: 22px;
    padding-top: 18px;
    border-top: 1px solid #e8edf3;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 7px;
    font-size: 12px;
    color: #526477;
    font-weight: 600;
}

.legend-dot {
    width: 11px;
    height: 11px;
    border-radius: 3px;
    display: inline-block;
}

.dot-pending {
    background: #d98719;
}

.dot-approved {
    background: #16834a;
}

.dot-handed-over {
    background: #1769aa;
}

.dot-overdue {
    background: #c0392b;
}

.dot-returned {
    background: #1769aa;
}

/* =====================================================
   SUMMARY AND EMPTY STATE
===================================================== */

.calendar-summary {
    margin-top: 17px;
    color: #68798a;
    font-size: 13px;
}

.calendar-summary strong {
    color: #1769aa;
}

.empty-calendar {
    text-align: center;
    padding: 55px 20px;
    color: #718096;
}

.empty-calendar i {
    font-size: 42px;
    color: #b7c5d3;
    margin-bottom: 15px;
}

.empty-calendar h4 {
    color: #34495e;
    font-size: 18px;
    font-weight: 700;
    margin-bottom: 8px;
}

.empty-calendar p {
    font-size: 13px;
    margin: 0;
}

.calendar-error {
    padding: 14px 17px;
    border-radius: 7px;
    background: #fff0f0;
    color: #b83232;
    margin-bottom: 18px;
    font-size: 13px;
}

/* =====================================================
   RESPONSIVE DESIGN
===================================================== */

@media (max-width: 992px) {

    .calendar-day {
        min-height: 110px;
        padding: 5px;
    }

    .calendar-event {
        padding: 5px;
    }
}

@media (max-width: 768px) {

    .calendar-page {
        padding: 15px 16px 25px;
    }

    .calendar-banner {
        padding: 23px 21px;
    }

    .banner-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .banner-title-area {
        align-items: flex-start;
    }

    .banner-title-area h2 {
        font-size: 21px;
    }

    .banner-title-area p {
        font-size: 12px;
    }

    .banner-icon {
        width: 48px;
        height: 48px;
        min-width: 48px;
        font-size: 22px;
    }

    .banner-actions {
        width: 100%;
    }

    .banner-action-btn {
        flex: 1;
    }

    .calendar-card {
        padding: 12px;
        overflow-x: auto;
    }

    .calendar-grid {
        min-width: 650px;
    }

    .calendar-toolbar {
        align-items: flex-start;
    }

    .calendar-toolbar h3 {
        font-size: 18px;
    }

    .calendar-legend {
        gap: 12px;
    }
}

@media (max-width: 420px) {

    .banner-title-area {
        gap: 12px;
    }

    .banner-title-area h2 {
        font-size: 18px;
    }

    .banner-title-area p {
        font-size: 12px;
    }

    .banner-icon {
        width: 46px;
        height: 46px;
        min-width: 46px;
        font-size: 21px;
    }

    .banner-action-btn {
        padding: 9px 10px;
        font-size: 12px;
    }

    .calendar-toolbar h3 {
        font-size: 17px;
    }

    .month-navigation a {
        padding: 0 9px;
        font-size: 11px;
    }
}

</style>

<div class="calendar-page">

    <!-- PAGE BANNER - MATCHING MY RESERVATIONS -->

    <div class="calendar-banner">

        <div class="banner-content">

            <div class="banner-title-area">

                <div class="banner-icon">
                    <i class="bi bi-calendar2-check"></i>
                </div>

                <div class="banner-text">

                    <h2>Usage Schedule</h2>

                    <p>
                        View your equipment reservation schedule,
                        track booking dates, and check the status
                        of your laboratory equipment reservations.
                    </p>

                </div>

            </div>

            <div class="banner-actions">

                <a href="javascript:void(0)"
                   class="banner-action-btn banner-back-btn"
                   onclick="if (history.length > 1) { history.back(); } else { window.location.href='user_dashboard.php'; }">

                    <i class="bi bi-arrow-left"></i>
                    Back

                </a>

                <a href="user_dashboard.php"
                   class="banner-action-btn banner-home-btn">

                    <i class="bi bi-house-door-fill"></i>
                    Home

                </a>

            </div>

        </div>

    </div>

    <?php if ($errorMessage !== ''): ?>

        <div class="calendar-error">

            <i class="bi bi-exclamation-circle me-2"></i>

            <?= e($errorMessage); ?>

        </div>

    <?php else: ?>

        <!-- CALENDAR CARD -->

        <div class="calendar-card">

            <!-- MONTH TOOLBAR -->

            <div class="calendar-toolbar">

                <h3>
                    <i class="bi bi-calendar-month me-2"
                       style="color:#1769aa;"></i>

                    <?= e($monthName); ?>
                </h3>

                <div class="month-navigation">

                    <a href="?month=<?= e($previousMonth); ?>"
                       title="Previous Month">

                        <i class="bi bi-chevron-left"></i>

                    </a>

                    <a href="?month=<?= date('Y-m'); ?>"
                       class="today-btn">

                        Current Month

                    </a>

                    <a href="?month=<?= e($nextMonth); ?>"
                       title="Next Month">

                        <i class="bi bi-chevron-right"></i>

                    </a>

                </div>

            </div>

            <?php if (empty($reservations)): ?>

                <!-- EMPTY STATE -->

                <div class="empty-calendar">

                    <i class="bi bi-calendar-x"></i>

                    <h4>No Reservations Scheduled</h4>

                    <p>
                        There are no reservations for this month under your account.
                    </p>

                </div>

            <?php else: ?>

                <!-- CALENDAR GRID -->

                <div class="calendar-grid">

                    <?php
                    $weekDays = [
                        'Monday',
                        'Tuesday',
                        'Wednesday',
                        'Thursday',
                        'Friday',
                        'Saturday',
                        'Sunday'
                    ];
                    ?>

                    <!-- WEEKDAY HEADINGS -->

                    <?php foreach ($weekDays as $weekDay): ?>

                        <div class="calendar-day-heading">
                            <?= e($weekDay); ?>
                        </div>

                    <?php endforeach; ?>

                    <!-- CALENDAR DATES -->

                    <?php for ($cell = 0; $cell < $totalCells; $cell++): ?>

                        <?php
                        $dayNumber = $cell - $previousDays + 1;
                        ?>

                        <?php if ($dayNumber < 1 || $dayNumber > $daysInMonth): ?>

                            <div class="calendar-day empty-day"></div>

                        <?php else: ?>

                            <?php
                            $dateKey = $monthDate->format('Y-m-') .
                                str_pad($dayNumber, 2, '0', STR_PAD_LEFT);

                            $isToday = ($dateKey === $today);
                            ?>

                            <div class="calendar-day <?= $isToday ? 'today' : ''; ?>">

                                <div class="day-number">
                                    <span><?= $dayNumber; ?></span>
                                </div>

                                <?php if (!empty($calendarEvents[$dateKey])): ?>

                                    <?php foreach ($calendarEvents[$dateKey] as $event): ?>

                                        <?php
                                        $status = trim((string)$event['Status']);

                                        $statusClass = getCalendarStatusClass($status);

                                        $equipmentName = $event['EquipmentName']
                                            ?? 'Equipment';

                                        $reservationId = (int)$event['ReservationId'];
                                        ?>

                                        <a
                                            href="reservation_details.php?id=<?= $reservationId; ?>"
                                            class="calendar-event <?= e($statusClass); ?>"
                                            title="<?= e($equipmentName . ' - ' . $status); ?>"
                                        >

                                            <strong>
                                                <?= e($equipmentName); ?>
                                            </strong>

                                            <small>
                                                <?= e($status); ?>
                                            </small>

                                        </a>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>

                    <?php endfor; ?>

                </div>

                <!-- STATUS LEGEND -->

                <div class="calendar-legend">

                    <div class="legend-item">
                        <span class="legend-dot dot-pending"></span>
                        Pending
                    </div>

                    <div class="legend-item">
                        <span class="legend-dot dot-approved"></span>
                        Approved
                    </div>

                    <div class="legend-item">
                        <span class="legend-dot dot-handed-over"></span>
                        Handed Over
                    </div>

                    <div class="legend-item">
                        <span class="legend-dot dot-overdue"></span>
                        Overdue
                    </div>

                    <div class="legend-item">
                        <span class="legend-dot dot-returned"></span>
                        Returned
                    </div>

                </div>

            <?php endif; ?>

            <!-- CALENDAR SUMMARY -->

            <div class="calendar-summary">

                <i class="bi bi-info-circle me-1"></i>

                Reservations displayed for

                <strong><?= e($monthName); ?></strong>:

                <strong><?= count($reservations); ?></strong>

            </div>

        </div>

    <?php endif; ?>

</div>

<?php include 'dashboard_footer.php'; ?>
