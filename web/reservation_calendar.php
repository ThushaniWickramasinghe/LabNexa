
<?php
session_start();

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';

$db = dbConn();

// Selected month
$monthInput = $_GET['month'] ?? date('Y-m');

if (!preg_match('/^\d{4}-\d{2}$/', $monthInput)) {
    $monthInput = date('Y-m');
}

$selectedMonth = DateTime::createFromFormat('!Y-m', $monthInput);

if (!$selectedMonth || $selectedMonth->format('Y-m') !== $monthInput) {
    $selectedMonth = new DateTime('first day of this month');
}

$monthStart = $selectedMonth->format('Y-m-01');
$monthEnd = $selectedMonth->format('Y-m-t');

$monthName = $selectedMonth->format('F Y');

$previousMonth = (clone $selectedMonth)
    ->modify('-1 month')
    ->format('Y-m');

$nextMonth = (clone $selectedMonth)
    ->modify('+1 month')
    ->format('Y-m');

// Retrieve reservations that overlap the selected month
$sql = "
    SELECT
        r.ReservationId,
        r.StartDate,
        r.EndDate,
        r.Status,
        e.EquipmentName,
        e.SerialNumber,
        u.FirstName,
        u.LastName
    FROM reservations r
    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId
    INNER JOIN users u
        ON r.UserId = u.UserId
    WHERE r.StartDate <= ?
      AND r.EndDate >= ?
      AND r.Status NOT IN ('Rejected', 'Cancelled')
    ORDER BY r.StartDate ASC
";

$stmt = $db->prepare($sql);
$stmt->bind_param("ss", $monthEnd, $monthStart);
$stmt->execute();

$result = $stmt->get_result();

$reservations = [];

while ($row = $result->fetch_assoc()) {
    $reservations[] = $row;
}

$stmt->close();

// Group reservations by calendar date
$calendarEvents = [];

foreach ($reservations as $reservation) {

    $eventStart = new DateTime($reservation['StartDate']);
    $eventEnd = new DateTime($reservation['EndDate']);

    // Limit displayed dates to the selected month
    $currentDate = clone $eventStart;

    if ($currentDate < new DateTime($monthStart)) {
        $currentDate = new DateTime($monthStart);
    }

    $lastDate = clone $eventEnd;

    if ($lastDate > new DateTime($monthEnd)) {
        $lastDate = new DateTime($monthEnd);
    }

    while ($currentDate <= $lastDate) {

        $dateKey = $currentDate->format('Y-m-d');

        $calendarEvents[$dateKey][] = $reservation;

        $currentDate->modify('+1 day');
    }
}

// Calendar layout: Monday to Sunday
$firstDay = (clone $selectedMonth)->modify('first day of this month');
$daysInMonth = (int)$selectedMonth->format('t');

// PHP: Sunday = 0. Convert to Monday = 0.
$startingDay = ((int)$firstDay->format('w') + 6) % 7;

$totalCells = $startingDay + $daysInMonth;
$totalWeeks = (int)ceil($totalCells / 7);

$today = date('Y-m-d');

function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function getCalendarStatusClass($status)
{
    switch ($status) {
        case 'Approved':
            return 'event-approved';

        case 'Pending':
            return 'event-pending';

        case 'Overdue':
            return 'event-overdue';

        case 'Returned':
            return 'event-returned';

        default:
            return 'event-default';
    }
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>
    .schedule-page {
        padding: 25px;
    }

    .schedule-heading {
        margin-bottom: 25px;
    }

    .schedule-heading h2 {
        color: #102a43;
        font-size: 27px;
        font-weight: 700;
        margin-bottom: 7px;
    }

    .schedule-heading p {
        color: #71869d;
        margin: 0;
    }

    /* Calendar container */
    .calendar-container {
        background: #ffffff;
        border: 1px solid #e8eef4;
        border-radius: 14px;
        padding: 22px;
        box-shadow: 0 3px 15px rgba(16, 42, 67, 0.05);
    }

    .calendar-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 22px;
        gap: 15px;
        flex-wrap: wrap;
    }

    .calendar-toolbar h3 {
        color: #102a43;
        font-size: 21px;
        font-weight: 700;
        margin: 0;
    }

    .calendar-navigation {
        display: flex;
        align-items: center;
        gap: 9px;
    }

    .calendar-navigation a {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        width: 37px;
        height: 37px;
        border: 1px solid #dce5ed;
        border-radius: 8px;
        color: #1769aa;
        text-decoration: none;
        font-size: 17px;
    }

    .calendar-navigation a:hover {
        background: #eaf2f9;
    }

    .today-button {
        padding: 8px 13px;
        background: #eaf2f9;
        color: #1769aa !important;
        font-size: 12px !important;
        font-weight: 600;
        width: auto !important;
    }

    /* Calendar grid */
    .calendar-grid {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
        border-top: 1px solid #e8eef4;
        border-left: 1px solid #e8eef4;
    }

    .calendar-weekday {
        background: #f3f7fb;
        color: #536b82;
        font-size: 12px;
        font-weight: 700;
        text-align: center;
        padding: 13px 5px;
        border-right: 1px solid #e8eef4;
        border-bottom: 1px solid #e8eef4;
    }

    .calendar-day {
        min-height: 145px;
        padding: 9px;
        background: #ffffff;
        border-right: 1px solid #e8eef4;
        border-bottom: 1px solid #e8eef4;
        min-width: 0;
    }

    .calendar-day.empty {
        background: #f8fafc;
    }

    .calendar-day.today {
        background: #f0f7ff;
    }

    .calendar-date-number {
        font-size: 13px;
        font-weight: 700;
        color: #536b82;
        margin-bottom: 8px;
    }

    .calendar-day.today .calendar-date-number {
        background: #1769aa;
        color: #ffffff;
        width: 26px;
        height: 26px;
        display: flex;
        justify-content: center;
        align-items: center;
        border-radius: 50%;
    }

    /* Reservation events */
    .calendar-event {
        display: block;
        padding: 6px 7px;
        margin-bottom: 5px;
        border-radius: 5px;
        font-size: 10px;
        line-height: 1.4;
        text-decoration: none;
        overflow-wrap: anywhere;
        border-left: 3px solid;
    }

    .calendar-event strong {
        display: block;
        font-size: 10px;
        margin-bottom: 2px;
    }

    .calendar-event small {
        font-size: 9px;
        opacity: 0.85;
    }

    .event-approved {
        background: #e7f7ef;
        color: #16834a;
        border-color: #16834a;
    }

    .event-pending {
        background: #fff2df;
        color: #b87512;
        border-color: #d98719;
    }

    .event-overdue {
        background: #fdecec;
        color: #c0392b;
        border-color: #c0392b;
    }

    .event-returned {
        background: #eaf2f9;
        color: #1769aa;
        border-color: #1769aa;
    }

    .event-default {
        background: #edf0f3;
        color: #596b7c;
        border-color: #71869d;
    }

    /* Legend */
    .calendar-legend {
        display: flex;
        flex-wrap: wrap;
        gap: 18px;
        margin-top: 20px;
        padding-top: 17px;
        border-top: 1px solid #edf1f5;
    }

    .legend-item {
        display: flex;
        align-items: center;
        gap: 7px;
        color: #536b82;
        font-size: 12px;
    }

    .legend-dot {
        width: 10px;
        height: 10px;
        border-radius: 3px;
    }

    .dot-approved {
        background: #16834a;
    }

    .dot-pending {
        background: #d98719;
    }

    .dot-overdue {
        background: #c0392b;
    }

    .dot-returned {
        background: #1769aa;
    }

    /* Summary */
    .schedule-summary {
        margin-top: 22px;
        background: #f3f7fb;
        padding: 17px;
        border-radius: 10px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }

    .schedule-summary p {
        color: #536b82;
        margin: 0;
        font-size: 13px;
    }

    .schedule-summary strong {
        color: #102a43;
    }

    .no-events {
        background: #ffffff;
        border: 1px solid #e8eef4;
        border-radius: 12px;
        padding: 45px 20px;
        text-align: center;
        margin-top: 20px;
    }

    .no-events i {
        color: #9aafc1;
        font-size: 45px;
        margin-bottom: 12px;
    }

    .no-events h5 {
        color: #102a43;
        font-weight: 700;
    }

    .no-events p {
        color: #71869d;
        font-size: 13px;
    }

    @media (max-width: 900px) {
        .calendar-day {
            min-height: 110px;
            padding: 5px;
        }

        .calendar-event {
            padding: 4px;
        }

        .calendar-event strong {
            font-size: 9px;
        }

        .calendar-event small {
            display: none;
        }
    }

    @media (max-width: 600px) {
        .schedule-page {
            padding: 12px;
        }

        .calendar-container {
            padding: 10px;
            overflow-x: auto;
        }

        .calendar-grid {
            min-width: 650px;
        }

        .calendar-day {
            min-height: 100px;
        }

        .calendar-toolbar h3 {
            font-size: 18px;
        }
    }
</style>

<div class="schedule-page">

    <div class="schedule-heading">
        <h2>Usage Schedule</h2>
        <p>View the laboratory equipment reservation schedule and usage dates.</p>
    </div>

    <div class="calendar-container">

        <!-- Calendar toolbar -->
        <div class="calendar-toolbar">

            <h3>
                <i class="bi bi-calendar3 me-2"></i>
                <?= e($monthName); ?>
            </h3>

            <div class="calendar-navigation">

                <a href="reservation_calendar.php?month=<?= e($previousMonth); ?>"
                   aria-label="Previous month">
                    <i class="bi bi-chevron-left"></i>
                </a>

                <a href="reservation_calendar.php?month=<?= e(date('Y-m')); ?>"
                   class="today-button">
                    Current Month
                </a>

                <a href="reservation_calendar.php?month=<?= e($nextMonth); ?>"
                   aria-label="Next month">
                    <i class="bi bi-chevron-right"></i>
                </a>

            </div>

        </div>

        <!-- Calendar -->
        <div class="calendar-grid">

            <?php
            $weekDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday',
                         'Friday', 'Saturday', 'Sunday'];

            foreach ($weekDays as $day):
            ?>
                <div class="calendar-weekday">
                    <?= e($day); ?>
                </div>
            <?php endforeach; ?>

            <?php
            for ($cell = 0; $cell < ($totalWeeks * 7); $cell++):

                $dayNumber = $cell - $startingDay + 1;

                if ($dayNumber < 1 || $dayNumber > $daysInMonth):
            ?>

                    <div class="calendar-day empty"></div>

                <?php
                    continue;
                endif;

                $dateKey = $selectedMonth->format('Y-m-')
                    . str_pad($dayNumber, 2, '0', STR_PAD_LEFT);

                $isToday = ($dateKey === $today);
                ?>

                <div class="calendar-day <?= $isToday ? 'today' : ''; ?>">

                    <div class="calendar-date-number">
                        <?= $dayNumber; ?>
                    </div>

                    <?php if (!empty($calendarEvents[$dateKey])): ?>

                        <?php foreach ($calendarEvents[$dateKey] as $event): ?>

                            <a
                                href="reservation_details.php?id=<?= (int)$event['ReservationId']; ?>"
                                class="calendar-event <?= getCalendarStatusClass($event['Status']); ?>"
                                title="<?= e($event['EquipmentName']); ?> - <?= e($event['Status']); ?>"
                            >

                                <strong>
                                    <?= e($event['EquipmentName']); ?>
                                </strong>

                                <small>
                                    <?= e($event['Status']); ?>
                                </small>

                            </a>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            <?php endfor; ?>

        </div>

        <!-- Calendar legend -->
        <div class="calendar-legend">

            <div class="legend-item">
                <span class="legend-dot dot-approved"></span>
                Approved
            </div>

            <div class="legend-item">
                <span class="legend-dot dot-pending"></span>
                Pending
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

        <!-- Summary -->
        <div class="schedule-summary">

            <p>
                <i class="bi bi-calendar-check me-2"></i>
                Reservations displayed for
                <strong><?= e($monthName); ?></strong>
            </p>

            <p>
                <strong><?= count($reservations); ?></strong>
                reservation(s) found
            </p>

        </div>

    </div>

    <?php if (empty($reservations)): ?>

        <div class="no-events">
            <i class="bi bi-calendar-x"></i>
            <h5>No Reservations Scheduled</h5>
            <p>There are no reservations recorded for this month.</p>
        </div>

    <?php endif; ?>

</div>

<?php
include 'dashboard_footer.php';
?>
