
<?php
date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['USERID'])) {
    header('Location: login.php');
    exit();
}

require_once '../function.php';
require_once 'reservation_hold_functions.php';

$db = dbConn();
$db->query("SET time_zone = '+05:30'");

$userId = (int)$_SESSION['USERID'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

labnexaReleaseExpiredEquipmentHolds($db);

function browseEscape($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================================================
   EQUIPMENT IMAGE PATH
========================================================= */

function browseEquipmentImageUrl($storedPath): string
{
    $fallback = 'assets/images/default-equipment.png';

    $storedPath = trim((string)$storedPath);

    if ($storedPath === '') {
        return $fallback;
    }

    $storedPath = str_replace('\\', '/', $storedPath);

    if (preg_match('/^https?:\/\//i', $storedPath)) {
        return $storedPath;
    }

    $pathForCheck = preg_replace('/[?#].*$/', '', $storedPath);
    $pathForCheck = ltrim($pathForCheck, '/');

    $basename = basename($pathForCheck);

    $candidates = [];

    $candidates[] = [
        'relative' => $pathForCheck,
        'url' => $pathForCheck
    ];

    $candidates[] = [
        'relative' => '../' . $pathForCheck,
        'url' => '../' . $pathForCheck
    ];

    if ($basename !== '' && $basename !== '.' && $basename !== '..') {

        $commonPaths = [
            '../system/uploads/equipment/' . $basename,
            '../system/equipment/uploads/equipment/' . $basename,
            '../system/equipment/uploads/' . $basename,
            '../system/uploads/' . $basename,
            'uploads/equipment/' . $basename
        ];

        foreach ($commonPaths as $candidate) {
            $candidates[] = [
                'relative' => $candidate,
                'url' => $candidate
            ];
        }
    }

    foreach ($candidates as $candidate) {

        $absolutePath = realpath(__DIR__ . '/' . $candidate['relative']);

        if (
            $absolutePath !== false &&
            is_file($absolutePath) &&
            is_readable($absolutePath)
        ) {
            return $candidate['url'];
        }
    }

    return $fallback;
}

/* =========================================================
   SEARCH FILTERS
========================================================= */

$search = trim((string)($_GET['search'] ?? ''));
$category = trim((string)($_GET['category'] ?? ''));

$pickupDate = trim((string)($_GET['pickup_date'] ?? ''));
$pickupTime = trim((string)($_GET['pickup_time'] ?? ''));
$returnDate = trim((string)($_GET['return_date'] ?? ''));
$returnTime = trim((string)($_GET['return_time'] ?? ''));

$availabilitySearch = isset($_GET['availability_search']);

$dateSearch = (
    $availabilitySearch ||
    $pickupDate !== '' ||
    $pickupTime !== '' ||
    $returnDate !== '' ||
    $returnTime !== ''
);

$errors = [];

$flashMessage = (string)($_SESSION['browse_message'] ?? '');
unset($_SESSION['browse_message']);

$today = (new DateTimeImmutable(
    'today',
    new DateTimeZone('Asia/Colombo')
))->format('Y-m-d');

/* =========================================================
   LOAD LABORATORY OPERATING CALENDAR
========================================================= */

$operatingDays = [];
$operatingCalendarReady = false;

$tc = $db->query("SHOW TABLES LIKE 'lab_operating_days'");

if ($tc && $tc->num_rows) {

    $operatingCalendarReady = true;

    $cr = $db->query("
        SELECT OperatingDate, DayType, Title, OpenTime, CloseTime
        FROM lab_operating_days
    ");

    if ($cr) {
        while ($r = $cr->fetch_assoc()) {

            $operatingDays[$r['OperatingDate']] = [
                'type' => $r['DayType'],
                'title' => $r['Title'],
                'open' => $r['OpenTime'] ? substr($r['OpenTime'], 0, 5) : null,
                'close' => $r['CloseTime'] ? substr($r['CloseTime'], 0, 5) : null
            ];
        }
    }
}

$latestPickupDate = labnexaLatestPickupDate($today, $operatingDays);

/* =========================================================
   DATE AND TIME VALIDATION
========================================================= */

if ($availabilitySearch && (
    $pickupDate === '' ||
    $pickupTime === '' ||
    $returnDate === '' ||
    $returnTime === ''
)) {

    $errors[] = 'Please select the pickup date, pickup time, return date and return time before checking equipment availability.';

} elseif ($dateSearch) {

    if (!$operatingCalendarReady) {
        $errors[] = 'The laboratory operating calendar is not configured.';
    }

    if (
        !labnexaReservationDateValid($pickupDate) ||
        !labnexaReservationTimeValid($pickupTime) ||
        !labnexaReservationDateValid($returnDate) ||
        !labnexaReservationTimeValid($returnTime)
    ) {

        $errors[] = 'Please select valid pickup and return dates and times.';

    } else {

        if ($pickupDate < $today || $pickupDate > $latestPickupDate) {
            $errors[] = 'Pickup must be within the next 3 open laboratory working days.';
        }

        if (
            $returnDate < $pickupDate ||
            labnexaWorkingDaysCount($pickupDate, $returnDate, $operatingDays) > 14
        ) {
            $errors[] = 'Return must be on or after pickup and within 14 laboratory working days.';
        }

        $ph = labnexaOperatingHoursForDate($pickupDate, $operatingDays);
        $rh = labnexaOperatingHoursForDate($returnDate, $operatingDays);

        if (!$ph['open'] || !$rh['open']) {

            $errors[] = 'Pickup and return dates must be open laboratory working days.';

        } elseif (
            $pickupTime < $ph['start'] ||
            $pickupTime > $ph['end'] ||
            $returnTime < $rh['start'] ||
            $returnTime > $rh['end']
        ) {

            $errors[] = 'Selected times must be within the laboratory opening hours.';
        }

        $tz = new DateTimeZone('Asia/Colombo');

        $s = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $pickupDate . ' ' . $pickupTime,
            $tz
        );

        $e = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $returnDate . ' ' . $returnTime,
            $tz
        );

        if (!$s || !$e || $s <= new DateTimeImmutable('now', $tz)) {
            $errors[] = 'Pickup date and time must be in the future.';
        }

        if ($s && $e && $e <= $s) {
            $errors[] = 'Return date and time must be later than pickup date and time.';
        }
    }
}

/* =========================================================
   CATEGORY LIST
========================================================= */

$categories = [];

$catResult = $db->query("
    SELECT c_id, c_name
    FROM category
    WHERE c_status = 1
      AND c_name IS NOT NULL
      AND TRIM(c_name) <> ''
    ORDER BY c_name ASC
");

if ($catResult) {

    while ($r = $catResult->fetch_assoc()) {

        $categories[] = [
            'id' => $r['c_id'],
            'name' => $r['c_name']
        ];
    }
}

/* =========================================================
   EQUIPMENT STATISTICS
========================================================= */

$statsResult = $db->query("
    SELECT
        COUNT(*) TotalEquipment,
        SUM(AvailabilityStatus = 'Available') AvailableEquipment,
        SUM(AvailabilityStatus = 'Reserved') ReservedEquipment,
        SUM(AvailabilityStatus = 'Under Maintenance') MaintenanceEquipment
    FROM equipment
");

$stats = $statsResult ? $statsResult->fetch_assoc() : [];

$totalEquipment = (int)($stats['TotalEquipment'] ?? 0);
$availableEquipment = (int)($stats['AvailableEquipment'] ?? 0);
$reservedEquipment = (int)($stats['ReservedEquipment'] ?? 0);
$maintenanceEquipment = (int)($stats['MaintenanceEquipment'] ?? 0);

/* =========================================================
   EQUIPMENT SEARCH
========================================================= */

$sql = "
    SELECT
        e.EquipmentId,
        e.SerialNumber,
        e.EquipmentName,
        e.Category,
        e.Description,
        e.EquipmentImage,
        e.AvailabilityStatus
    FROM equipment e
    WHERE e.AvailabilityStatus = 'Available'
      AND (
          e.EquipmentName LIKE ?
          OR e.SerialNumber LIKE ?
          OR e.Category LIKE ?
      )
";

$params = [
    '%' . $search . '%',
    '%' . $search . '%',
    '%' . $search . '%'
];

$types = 'sss';

if ($category !== '') {

    $sql .= " AND TRIM(e.Category) = ?";

    $params[] = $category;
    $types .= 's';
}

/* =========================================================
   CHECK EQUIPMENT AVAILABILITY FOR SELECTED PERIOD
========================================================= */

if ($dateSearch && !$errors) {

    $sql .= "
        AND e.AvailabilityStatus = 'Available'

        AND NOT EXISTS (
            SELECT 1
            FROM reservations r
            WHERE r.EquipmentId = e.EquipmentId
              AND r.Status IN ('Pending', 'Approved', 'Handed Over', 'Overdue')
              AND CONCAT(
                    r.StartDate,
                    ' ',
                    COALESCE(r.PickupTime, '00:00:00')
                  ) < ?
              AND CONCAT(
                    r.EndDate,
                    ' ',
                    COALESCE(r.ReturnTime, '23:59:59')
                  ) > ?
        )

        AND NOT EXISTS (
            SELECT 1
            FROM maintenance m
            WHERE m.EquipmentId = e.EquipmentId
              AND m.Status = 'In Progress'
              AND m.StartDate <= ?
              AND (
                    m.EndDate IS NULL
                    OR m.EndDate >= ?
                  )
        )

        AND NOT EXISTS (
            SELECT 1
            FROM equipment_reservation_holds h
            WHERE h.EquipmentId = e.EquipmentId
              AND h.ExpiresAt > NOW()
        )
    ";

    $params[] = $returnDate . ' ' . $returnTime . ':00';
    $params[] = $pickupDate . ' ' . $pickupTime . ':00';
    $params[] = $returnDate;
    $params[] = $pickupDate;

    $types .= 'ssss';
}

/* =========================================================
   HIDE RESULTS IF VALIDATION ERRORS EXIST
========================================================= */

if ($dateSearch && $errors) {
    $sql .= ' AND 1 = 0';
}

$sql .= ' ORDER BY e.EquipmentName ASC';

$stmt = $db->prepare($sql);

if (!$stmt) {
    die('Unable to prepare equipment search. Please check the database query.');
}

$bindArgs = [$types];

foreach ($params as $key => &$value) {
    $bindArgs[] = &$value;
}

unset($value);

call_user_func_array([$stmt, 'bind_param'], $bindArgs);

$stmt->execute();

$res = $stmt->get_result();

$equipmentList = [];

while ($r = $res->fetch_assoc()) {
    $equipmentList[] = $r;
}

$stmt->close();

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

<style>
/* =========================================================
   PAGE LAYOUT
========================================================= */

.equipment-page {
    padding: 5px 2px 2px;
    background: #f4f7fb;
    min-height: 100vh;
}

/* =========================================================
   RESERVATION DETAILS STYLE BANNER
========================================================= */

.browse-banner {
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

.banner-label {
    color: #b9d9f7;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.5px;
    margin-bottom: 6px;
    text-transform: uppercase;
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

.banner-home-btn:hover {
    color: #102b50 !important;
    background: #e9f2fa;
    border-color: #e9f2fa;
    transform: translateY(-2px);
}

/* =========================================================
   ALERT MESSAGES
========================================================= */

.browse-message {
    margin-bottom: 22px;
    padding: 15px 18px;
    border-radius: 10px;
    font-size: 14px;
}

/* =========================================================
   STATISTICS
========================================================= */

.equipment-stat-card {
    background: #ffffff;
    border-radius: 13px;
    padding: 20px;
    height: 100%;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
    border: 1px solid #eaf0f6;
    display: flex;
    align-items: center;
    gap: 15px;
    transition: transform .2s ease, box-shadow .2s ease;
}

.equipment-stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 20px rgba(16,42,67,.09);
}

.equipment-stat-icon {
    width: 49px;
    height: 49px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
    flex-shrink: 0;
}

.stat-blue {
    background: #eaf2f9;
    color: #1769aa;
}

.stat-green {
    background: #e7f7ef;
    color: #16834a;
}

.stat-orange {
    background: #fff2df;
    color: #d98719;
}

.stat-red {
    background: #fdecec;
    color: #d9534f;
}

.equipment-stat-card h3 {
    font-size: 24px;
    color: #102a43;
    font-weight: 700;
    margin: 0;
}

.equipment-stat-card p {
    font-size: 13px;
    color: #71869d;
    margin: 4px 0 0;
}

/* =========================================================
   SEARCH SECTION
========================================================= */

.equipment-search-section {
    background: #ffffff;
    padding: 25px;
    border-radius: 14px;
    margin: 27px 0;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
    border: 1px solid #eaf0f6;
}

.search-section-heading {
    display: flex;
    align-items: center;
    gap: 11px;
    margin-bottom: 20px;
}

.search-section-heading .heading-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: #eaf2f9;
    color: #1769aa;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.search-section-heading h5 {
    color: #102a43;
    font-size: 17px;
    font-weight: 700;
    margin: 0 0 3px;
}

.search-section-heading p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.equipment-search-section .form-control,
.equipment-search-section .form-select {
    min-height: 45px;
    border-radius: 8px;
    border-color: #dce5ed;
    font-size: 13px;
    color: #34495e;
}

.equipment-search-section .form-control:focus,
.equipment-search-section .form-select:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 3px rgba(23,105,170,.10);
}

.equipment-search-section .form-label {
    color: #34495e;
    font-size: 13px;
    margin-bottom: 8px;
}

.search-btn {
    background: #1769aa;
    color: #ffffff;
    border: 1px solid #1769aa;
    border-radius: 8px;
    padding: 10px 20px;
    min-height: 45px;
    font-size: 13px;
    font-weight: 600;
    transition: all .2s ease;
}

.search-btn:hover {
    background: #123d73;
    border-color: #123d73;
    color: #ffffff;
}

.reset-btn {
    min-height: 45px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 18px;
    border-radius: 8px;
    font-size: 13px;
}

.search-divider {
    border: 0;
    border-top: 1px solid #eaf0f6;
    margin: 25px 0;
}

/* =========================================================
   DATE AVAILABILITY SECTION
========================================================= */

.availability-heading {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 20px;
}

.availability-heading .heading-icon {
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    border-radius: 10px;
    background: #eaf2f9;
    color: #1769aa;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.availability-heading h5 {
    color: #102a43;
    font-size: 17px;
    font-weight: 700;
    margin: 0 0 5px;
}

.availability-heading p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
    line-height: 1.5;
}

.availability-submit {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 5px;
}

.calendar-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 18px;
    margin: 17px 0 0;
    color: #536b82;
    font-size: 12px;
}

.calendar-legend span {
    display: inline-flex;
    align-items: center;
    gap: 7px;
}

.calendar-legend i {
    width: 12px;
    height: 12px;
    display: inline-block;
    border-radius: 3px;
}

.legend-working {
    background: #e7f7ef;
    border: 1px solid #b8e6cb;
}

.legend-special {
    background: #e8f1ff;
    border: 1px solid #b8d2ff;
}

.legend-closed {
    background: #fdecec;
    border: 1px solid #f5c6c6;
}

.calendar-note {
    display: block;
    color: #71869d;
    font-size: 11px;
    line-height: 1.6;
    margin-top: 12px;
}

/* =========================================================
   FLATPICKR CALENDAR
========================================================= */

.flatpickr-day.lab-open-day:not(.selected) {
    background: #e7f7ef;
    border-color: #b8e6cb;
    color: #16834a;
    font-weight: 700;
}

.flatpickr-day.lab-special-open-day:not(.selected) {
    background: #e8f1ff;
    border-color: #b8d2ff;
    color: #1769aa;
    font-weight: 700;
}

.flatpickr-day.lab-closed-day {
    background: #fdecec !important;
    border-color: #f5c6c6 !important;
    color: #b42318 !important;
    text-decoration: line-through;
    opacity: .75;
}

/* =========================================================
   EQUIPMENT RESULTS HEADING
========================================================= */

.equipment-results-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin: 30px 0 18px;
}

.equipment-section-title {
    color: #102a43;
    font-size: 20px;
    font-weight: 700;
    margin: 0;
}

.equipment-result-count {
    background: #eaf2f9;
    color: #1769aa;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

/* =========================================================
   EQUIPMENT CARDS
========================================================= */

.equipment-card {
    background: #ffffff;
    border: 1px solid #e8eef4;
    border-radius: 14px;
    overflow: hidden;
    height: 100%;
    box-shadow: 0 4px 15px rgba(16,42,67,.05);
    transition: transform .2s ease, box-shadow .2s ease;
}

.equipment-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 9px 24px rgba(16,42,67,.11);
}

.equipment-image-container {
    width: 100%;
    height: 210px;
    background: #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.equipment-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform .3s ease;
}

.equipment-card:hover .equipment-image {
    transform: scale(1.035);
}

.equipment-card-body {
    padding: 19px 19px 12px;
}

.equipment-card h5 {
    color: #102a43;
    font-size: 17px;
    font-weight: 700;
    margin-bottom: 9px;
}

.equipment-category {
    display: inline-block;
    background: #eaf2f9;
    color: #1769aa;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 13px;
}

.equipment-description {
    color: #71869d;
    font-size: 13px;
    line-height: 1.65;
    min-height: 42px;
    margin-bottom: 14px;
}

.equipment-info {
    border-top: 1px solid #edf1f5;
    padding-top: 13px;
    margin-top: 12px;
}

.equipment-info p {
    color: #536b82;
    font-size: 12px;
    margin-bottom: 7px;
}

.equipment-info i {
    color: #1769aa;
    width: 19px;
}

.equipment-status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.status-available {
    background: #e7f7ef;
    color: #16834a;
}

.status-reserved {
    background: #fff2df;
    color: #b66b08;
}

.status-maintenance,
.status-unavailable {
    background: #fdecec;
    color: #c0392b;
}

.equipment-card-footer {
    padding: 5px 19px 19px;
}

.reserve-btn {
    width: 100%;
    background: #1769aa;
    color: #ffffff;
    border: 0;
    border-radius: 8px;
    padding: 11px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    display: block;
    text-align: center;
    transition: background .2s ease;
}

.reserve-btn:hover {
    background: #123d73;
    color: #ffffff;
}

.reserve-btn:disabled {
    opacity: .7;
    cursor: not-allowed;
}

.reserve-disabled {
    width: 100%;
    background: #e9eef3;
    color: #718096;
    border: 0;
    border-radius: 8px;
    padding: 11px;
    font-size: 13px;
    font-weight: 600;
}

/* =========================================================
   EMPTY RESULTS
========================================================= */

.empty-equipment {
    background: #ffffff;
    border-radius: 14px;
    padding: 55px 20px;
    text-align: center;
    border: 1px solid #edf1f5;
    box-shadow: 0 3px 15px rgba(16,42,67,.04);
}

.empty-equipment > i {
    font-size: 52px;
    color: #a9bbcb;
    margin-bottom: 17px;
    display: block;
}

.empty-equipment h4 {
    color: #102a43;
    font-weight: 700;
    font-size: 19px;
    margin-bottom: 9px;
}

.empty-equipment p {
    color: #71869d;
    font-size: 13px;
    margin-bottom: 20px;
}

.empty-equipment .btn {
    background: #1769aa;
    border-color: #1769aa;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    padding: 10px 18px;
}

.empty-equipment .btn:hover {
    background: #123d73;
    border-color: #123d73;
}

/* =========================================================
   RESPONSIVE DESIGN
========================================================= */

@media (max-width: 768px) {

    .equipment-page {
        padding: 15px 16px 25px;
    }

    .browse-banner {
        padding: 23px 21px;
        margin-bottom: 22px;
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

    .equipment-search-section {
        padding: 18px;
    }

    .equipment-image-container {
        height: 190px;
    }

    .equipment-results-heading {
        align-items: flex-start;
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

    .equipment-stat-card {
        padding: 16px;
    }
}
</style>

<div class="equipment-page">

    <div class="browse-banner">

        <div class="banner-content">

            <div class="banner-title-area">

                <div class="banner-icon">
                    <i class="bi bi-cpu"></i>
                </div>

                <div class="banner-text">

                  

                    <h2>Browse Laboratory Equipment</h2>

                    <p>
                        Discover laboratory resources, explore equipment by category,
                        and check availability for your research needs.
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

    <?php if ($flashMessage !== ''): ?>

        <div class="alert alert-warning browse-message" role="alert">

            <i class="bi bi-exclamation-triangle-fill me-2"></i>

            <?= browseEscape($flashMessage) ?>

        </div>

    <?php endif; ?>

    <?php if (!empty($errors)): ?>

        <div class="alert alert-danger browse-message" role="alert">

            <strong>
                <i class="bi bi-exclamation-circle-fill me-2"></i>
                Please check your search:
            </strong>

            <ul class="mb-0 mt-2">

                <?php foreach ($errors as $error): ?>

                    <li><?= browseEscape($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>

    <div class="row g-3">

        <div class="col-xl-3 col-md-6">

            <div class="equipment-stat-card">

                <div class="equipment-stat-icon stat-blue">
                    <i class="bi bi-tools"></i>
                </div>

                <div>
                    <h3><?= $totalEquipment ?></h3>
                    <p>Total Equipment</p>
                </div>

            </div>

        </div>

        <div class="col-xl-3 col-md-6">

            <div class="equipment-stat-card">

                <div class="equipment-stat-icon stat-green">
                    <i class="bi bi-check-circle"></i>
                </div>

                <div>
                    <h3><?= $availableEquipment ?></h3>
                    <p>Available Equipment</p>
                </div>

            </div>

        </div>

        <div class="col-xl-3 col-md-6">

            <div class="equipment-stat-card">

                <div class="equipment-stat-icon stat-orange">
                    <i class="bi bi-calendar-check"></i>
                </div>

                <div>
                    <h3><?= $reservedEquipment ?></h3>
                    <p>Reserved Equipment</p>
                </div>

            </div>

        </div>

        <div class="col-xl-3 col-md-6">

            <div class="equipment-stat-card">

                <div class="equipment-stat-icon stat-red">
                    <i class="bi bi-wrench-adjustable"></i>
                </div>

                <div>
                    <h3><?= $maintenanceEquipment ?></h3>
                    <p>Under Maintenance</p>
                </div>

            </div>

        </div>

    </div>

    <div class="equipment-search-section">

        <form method="get"
              action="browse_equipment.php"
              id="browseSearchForm">

            <div class="search-section-heading">

                <div class="heading-icon">
                    <i class="bi bi-search"></i>
                </div>

                <div>
                    <h5>Find Equipment</h5>
                    <p>Search by equipment name, serial number or category.</p>
                </div>

            </div>

            <div class="row g-3 align-items-end">

                <div class="col-lg-4">

                    <label class="form-label fw-semibold">
                        Search Equipment
                    </label>

                    <input type="text"
                           name="search"
                           class="form-control"
                           placeholder="Equipment name, serial number..."
                           value="<?= browseEscape($search) ?>">

                </div>

                <div class="col-lg-4">

                    <label class="form-label fw-semibold">
                        Browse by Category
                    </label>

                    <select name="category" class="form-select">

                        <option value="">All Categories</option>

                        <?php foreach ($categories as $cat): ?>

                            <option value="<?= browseEscape($cat['name']) ?>"
                                <?= $category === $cat['name'] ? 'selected' : '' ?>>

                                <?= browseEscape($cat['name']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-lg-4 d-flex gap-2">

                    <button type="submit" class="search-btn">

                        <i class="bi bi-search me-1"></i>
                        Search

                    </button>

                    <a href="browse_equipment.php"
                       class="btn btn-outline-secondary reset-btn">

                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                        Reset

                    </a>

                </div>

            </div>

            <hr class="search-divider">

            <div class="availability-heading">

                <div class="heading-icon">
                    <i class="bi bi-calendar2-check"></i>
                </div>

                <div>

                    <h5>Check Equipment Availability</h5>

                    <p>
                        Select your required pickup and return dates and times.
                        Only equipment available for the entire period will be displayed.
                    </p>

                </div>

            </div>

            <div class="row g-3 align-items-end">

                <div class="col-lg-3 col-md-6">

                    <label class="form-label fw-semibold">
                        Pickup Date
                    </label>

                    <input type="text"
                           id="pickupDate"
                           name="pickup_date"
                           class="form-control"
                           placeholder="Select pickup date"
                           value="<?= browseEscape($pickupDate) ?>"
                           autocomplete="off"
                           readonly>

                </div>

                <div class="col-lg-3 col-md-6">

                    <label class="form-label fw-semibold">
                        Pickup Time
                    </label>

                    <input type="text"
                           id="pickupTime"
                           name="pickup_time"
                           class="form-control"
                           placeholder="Select pickup time"
                           value="<?= browseEscape($pickupTime) ?>"
                           autocomplete="off"
                           readonly>

                </div>

                <div class="col-lg-3 col-md-6">

                    <label class="form-label fw-semibold">
                        Return Date
                    </label>

                    <input type="text"
                           id="returnDate"
                           name="return_date"
                           class="form-control"
                           placeholder="Select return date"
                           value="<?= browseEscape($returnDate) ?>"
                           autocomplete="off"
                           readonly>

                </div>

                <div class="col-lg-3 col-md-6">

                    <label class="form-label fw-semibold">
                        Return Time
                    </label>

                    <input type="text"
                           id="returnTime"
                           name="return_time"
                           class="form-control"
                           placeholder="Select return time"
                           value="<?= browseEscape($returnTime) ?>"
                           autocomplete="off"
                           readonly>

                </div>

                <div class="col-12">

                    <div class="availability-submit">

                        <button type="submit"
                                name="availability_search"
                                value="1"
                                class="search-btn">

                            <i class="bi bi-calendar2-check me-1"></i>
                            Find Available Equipment

                        </button>

                        <a href="browse_equipment.php"
                           class="btn btn-outline-secondary reset-btn">

                            <i class="bi bi-x-circle me-1"></i>
                            Clear Filters

                        </a>

                    </div>

                </div>

            </div>

            <div class="calendar-legend">

                <span>
                    <i class="legend-working"></i>
                    Working day (7:30 AM–5:00 PM)
                </span>

                <span>
                    <i class="legend-special"></i>
                    Special opening hours
                </span>

                <span>
                    <i class="legend-closed"></i>
                    Sunday / Holiday / Lab closed
                </span>

            </div>

            <small class="calendar-note">

                Pickup must be within the next 3 open working days.
                Maximum reservation duration: 14 working days.
                Times can be selected minute by minute within the day's opening hours.

            </small>

        </form>

    </div>

    <div class="equipment-results-heading">

        <h4 class="equipment-section-title">

            <?= $dateSearch && !$errors
                ? 'Available Equipment for Selected Period'
                : 'Available Laboratory Equipment' ?>

        </h4>

        <span class="equipment-result-count">

            <i class="bi bi-box-seam me-1"></i>

            <?= count($equipmentList) ?> equipment item(s) found

        </span>

    </div>

    <?php if ($equipmentList): ?>

        <div class="row g-4">

            <?php foreach ($equipmentList as $equipment):

                $imagePath = browseEquipmentImageUrl(
                    $equipment['EquipmentImage'] ?? ''
                );

                $availability = $equipment['AvailabilityStatus'];
                $available = $availability === 'Available';

            ?>

                <div class="col-xl-4 col-lg-6 col-md-6">

                    <div class="equipment-card">

                        <div class="equipment-image-container">

                            <img src="<?= browseEscape($imagePath) ?>"
                                 alt="<?= browseEscape($equipment['EquipmentName']) ?>"
                                 class="equipment-image"
                                 onerror="this.onerror=null;this.src='assets/images/default-equipment.png';">

                        </div>

                        <div class="equipment-card-body">

                            <h5>
                                <?= browseEscape($equipment['EquipmentName']) ?>
                            </h5>

                            <span class="equipment-category">

                                <i class="bi bi-tag-fill me-1"></i>

                                <?= browseEscape(
                                    $equipment['Category'] ?: 'General Equipment'
                                ) ?>

                            </span>

                            <p class="equipment-description">

                                <?= browseEscape(
                                    $equipment['Description'] ?: 'No description available for this equipment.'
                                ) ?>

                            </p>

                            <div class="mb-3">

                                <span class="equipment-status <?= $available
                                    ? 'status-available'
                                    : ($availability === 'Reserved'
                                        ? 'status-reserved'
                                        : 'status-maintenance') ?>">

                                    <i class="bi bi-circle-fill me-1"
                                       style="font-size:7px"></i>

                                    <?= browseEscape($availability) ?>

                                </span>

                            </div>

                            <div class="equipment-info">

                                <p>

                                    <i class="bi bi-upc-scan"></i>

                                    <strong>Serial No:</strong>

                                    <?= browseEscape($equipment['SerialNumber']) ?>

                                </p>

                            </div>

                        </div>

                        <div class="equipment-card-footer">

                            <?php if ($dateSearch && !$errors): ?>

                                <button type="button"
                                        class="reserve-btn js-hold-equipment"
                                        data-equipment-id="<?= (int)$equipment['EquipmentId'] ?>"
                                        <?= !$available ? 'disabled' : '' ?>>

                                    <i class="bi bi-calendar-plus me-1"></i>
                                    Reserve Equipment

                                </button>

                            <?php elseif ($available): ?>

                                <button type="button"
                                        class="reserve-btn js-select-requirements"
                                        onclick="document.getElementById('pickupDate').scrollIntoView({behavior:'smooth',block:'center'});document.getElementById('pickupDate').focus();">

                                    <i class="bi bi-calendar-plus me-1"></i>
                                    Select Dates to Reserve

                                </button>

                            <?php else: ?>

                                <button type="button"
                                        class="reserve-disabled"
                                        disabled>

                                    <?= $availability === 'Reserved'
                                        ? 'Currently Reserved'
                                        : 'Not Available for Reservation' ?>

                                </button>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-equipment">

            <i class="bi bi-search"></i>

            <h4>

                <?= $dateSearch && !$errors
                    ? 'No Equipment Available for This Period'
                    : 'No Equipment Found' ?>

            </h4>

            <p>

                <?= $dateSearch && !$errors
                    ? 'No equipment matches your selected dates, times and filters. Try another period or category.'
                    : 'No equipment matches your search. Try another keyword or category.' ?>

            </p>

            <a href="browse_equipment.php" class="btn btn-primary">

                <i class="bi bi-arrow-repeat me-1"></i>
                Browse All Equipment

            </a>

        </div>

    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<script>
(function(){

    const pD = document.getElementById('pickupDate');
    const rD = document.getElementById('returnDate');
    const pT = document.getElementById('pickupTime');
    const rT = document.getElementById('returnTime');

    if (!pD || !rD || !pT || !rT || typeof flatpickr === 'undefined') {
        return;
    }

    const today = '<?= $today ?>';
    const latest = '<?= $latestPickupDate ?>';
    const nowTime = '<?= date('H:i') ?>';

    const days = <?= json_encode(
        $operatingDays,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?>;

    const defOpen = '07:30';
    const defClose = '17:00';

    let pPicker, rPicker, pTime, rTime;

    function ds(d) {

        return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`;

    }

    function schedule(s) {

        if (!s) {
            return {open:false,kind:'closed'};
        }

        let x = days[s];

        if (x && x.type === 'Closed') {

            return {
                open:false,
                kind:'closed',
                reason:x.title || 'Laboratory closed'
            };
        }

        if (x && x.type === 'Open') {

            return {
                open:true,
                kind:'special',
                start:x.open,
                end:x.close,
                title:x.title || 'Special opening'
            };
        }

        let d = new Date(s + 'T12:00:00');

        if (d.getDay() === 0) {

            return {
                open:false,
                kind:'closed',
                reason:'Sunday - laboratory closed'
            };
        }

        return {
            open:true,
            kind:'working',
            start:defOpen,
            end:defClose
        };
    }

    function disabled(d, isPickup) {

        let s = ds(d);

        return s < today ||
               (isPickup && s > latest) ||
               !schedule(s).open;
    }

    function fmt(t) {

        if (!t) return '';

        let [h,m] = t.split(':').map(Number);

        return `${h%12||12}:${String(m).padStart(2,'0')} ${h>=12?'PM':'AM'}`;
    }

    function mins(t) {

        let [h,m] = t.split(':').map(Number);

        return h*60+m;
    }

    function from(n) {

        return `${String(Math.floor(n/60)).padStart(2,'0')}:${String(n%60).padStart(2,'0')}`;
    }

    function dayCreate(_,__,___,el) {

        let s = ds(el.dateObj);
        let sc = schedule(s);

        el.classList.remove(
            'lab-open-day',
            'lab-special-open-day',
            'lab-closed-day'
        );

        if (s < today) return;

        if (sc.kind === 'working') {

            el.classList.add('lab-open-day');
            el.title = 'Working day: 7:30 AM–5:00 PM';

        } else if (sc.kind === 'special') {

            el.classList.add('lab-special-open-day');
            el.title = `${sc.title}: ${fmt(sc.start)} – ${fmt(sc.end)}`;

        } else {

            el.classList.add('lab-closed-day');
            el.title = sc.reason || 'Laboratory closed';
        }
    }

    function mkTime(input) {

        return flatpickr(input, {

            enableTime:true,
            noCalendar:true,
            dateFormat:'H:i',
            altInput:true,
            altFormat:'h:i K',
            time_24hr:false,
            minuteIncrement:1,
            allowInput:false,
            disableMobile:true

        });
    }

    pTime = mkTime(pT);
    rTime = mkTime(rT);

    function setTime(input, date, label) {

        let sc = schedule(date);
        let picker = input === pT ? pTime : rTime;

        if (!date || !sc.open) {

            picker.clear();
            picker.set('minTime', null);
            picker.set('maxTime', null);

            input.disabled = true;

            if (picker.altInput) {
                picker.altInput.disabled = true;
            }

            return;
        }

        let min = sc.start;
        let max = sc.end;

        if (label === 'Pickup' && date === today && nowTime > min) {
            min = nowTime;
        }

        if (
            label === 'Return' &&
            pD.value === date &&
            pT.value &&
            from(mins(pT.value) + 1) > min
        ) {
            min = from(mins(pT.value) + 1);
        }

        if (mins(min) > mins(max)) {

            picker.clear();

            input.disabled = true;

            if (picker.altInput) {
                picker.altInput.disabled = true;
            }

            return;
        }

        input.disabled = false;

        if (picker.altInput) {
            picker.altInput.disabled = false;
        }

        picker.set('minTime', min);
        picker.set('maxTime', max);

        if (input.value && (input.value < min || input.value > max)) {
            picker.clear();
        }
    }

    function count(a,b) {

        let d = new Date(a + 'T12:00:00');
        let e = new Date(b + 'T12:00:00');
        let n = 0;

        while (d <= e) {

            if (schedule(ds(d)).open) {
                n++;
            }

            d.setDate(d.getDate() + 1);
        }

        return n;
    }

    function maxReturn(a) {

        let d = new Date(a + 'T12:00:00');
        let n = 0;

        for (let i = 0; i < 120; i++) {

            if (schedule(ds(d)).open && ++n === 14) {
                return ds(d);
            }

            d.setDate(d.getDate() + 1);
        }

        return ds(d);
    }

    const opts = {
        dateFormat:'Y-m-d',
        minDate:today,
        onDayCreate:dayCreate
    };

    pPicker = flatpickr(pD, {

        ...opts,

        maxDate:latest,

        disable:[d => disabled(d,true)],

        onChange:(d,s) => {

            setTime(pT,s,'Pickup');

            if (rD.value && (rD.value < s || count(s,rD.value) > 14)) {
                rPicker.clear();
            }

            rPicker.set('minDate',s);
            rPicker.set('maxDate',maxReturn(s));

            setTime(rT,rD.value,'Return');
        }

    });

    rPicker = flatpickr(rD, {

        ...opts,

        disable:[d => disabled(d,false)],

        onChange:(d,s) => setTime(rT,s,'Return')

    });

    pT.addEventListener('change', () => {
        setTime(rT,rD.value,'Return');
    });

    if (pD.value) {

        rPicker.set('minDate',pD.value);
        rPicker.set('maxDate',maxReturn(pD.value));
    }

    setTime(pT,pD.value,'Pickup');
    setTime(rT,rD.value,'Return');

    /* =====================================================
       TEMPORARY EQUIPMENT HOLD
    ====================================================== */

    document.querySelectorAll('.js-hold-equipment').forEach(btn => {

        btn.addEventListener('click', async () => {

            if (!pD.value || !pT.value || !rD.value || !rT.value) {

                alert('Please select pickup and return dates and times first.');
                return;
            }

            btn.disabled = true;

            let old = btn.innerHTML;

            btn.innerHTML =
                '<span class="spinner-border spinner-border-sm me-2"></span>Holding equipment...';

            try {

                let body = new URLSearchParams({

                    csrf_token: '<?= browseEscape($_SESSION['csrf_token']) ?>',

                    equipment_id: btn.dataset.equipmentId,

                    pickup_date: pD.value,
                    pickup_time: pT.value,

                    return_date: rD.value,
                    return_time: rT.value

                });

                let response = await fetch('create_equipment_hold.php', {

                    method:'POST',

                    headers:{
                        'Content-Type':'application/x-www-form-urlencoded'
                    },

                    body

                });

                let data = await response.json();

                if (!response.ok || !data.ok) {
                    throw new Error(data.message || 'Unable to hold this equipment.');
                }

                window.location.href = data.redirect;

            } catch (err) {

                alert(err.message);

                btn.disabled = false;
                btn.innerHTML = old;
            }

        });

    });

})();
</script>

<?php include 'dashboard_footer.php'; ?>
