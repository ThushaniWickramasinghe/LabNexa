
<?php
require_once __DIR__ . '/../init.php';

date_default_timezone_set('Asia/Colombo');
$db = dbConn();
$pageTitle = 'Laboratory Operating Calendar';
$activePage = 'operatingcalendar';
$errors = [];
$successMessage = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function operatingCalendarEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function operatingCalendarValidDate(string $date): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function operatingCalendarCsvDate(string $value): ?string
{
    $value = trim($value);

    foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y'] as $format) {
        $date = DateTime::createFromFormat($format, $value);
        $issues = DateTime::getLastErrors();

        if (
            $date &&
            (
                $issues === false ||
                (
                    $issues['warning_count'] === 0 &&
                    $issues['error_count'] === 0
                )
            )
        ) {
            return $date->format('Y-m-d');
        }
    }

    return null;
}

$tableCheck = $db->query("SHOW TABLES LIKE 'lab_operating_days'");

if (!$tableCheck || $tableCheck->num_rows === 0) {
    die('The laboratory operating calendar table is missing. Please import database/lab_operating_calendar.sql first.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $errors[] = 'Session validation failed. Please refresh the page.';

    } else {

        $action = $_POST['action'] ?? 'save';

        if ($action === 'delete') {

            $id = (int)($_POST['operating_day_id'] ?? 0);

            if ($id <= 0) {

                $errors[] = 'Invalid calendar record.';

            } else {

                $stmt = $db->prepare(
                    'DELETE FROM lab_operating_days WHERE OperatingDayId = ?'
                );

                $stmt->bind_param('i', $id);

                if ($stmt->execute()) {
                    $successMessage = 'Operating-day exception deleted successfully.';
                } else {
                    $errors[] = 'Unable to delete the operating-day exception.';
                }

                $stmt->close();
            }

        } elseif ($action === 'import_holidays') {

            $importYear = (int)($_POST['import_year'] ?? 0);
            $currentYear = (int)date('Y');

            if ($importYear < $currentYear || $importYear > $currentYear + 10) {

                $errors[] = 'Please select a valid holiday year.';

            } elseif (
                !isset($_FILES['holiday_csv']) ||
                $_FILES['holiday_csv']['error'] !== UPLOAD_ERR_OK
            ) {

                $errors[] = 'Please choose a valid CSV file to import.';

            } elseif (
                strtolower(
                    pathinfo(
                        (string)($_FILES['holiday_csv']['name'] ?? ''),
                        PATHINFO_EXTENSION
                    )
                ) !== 'csv'
            ) {

                $errors[] = 'Please upload a file with the .csv extension.';

            } elseif ((int)$_FILES['holiday_csv']['size'] > 2 * 1024 * 1024) {

                $errors[] = 'The CSV file must not exceed 2 MB.';

            } else {

                $handle = fopen($_FILES['holiday_csv']['tmp_name'], 'r');

                if ($handle === false) {

                    $errors[] = 'Unable to read the uploaded CSV file.';

                } else {

                    $header = fgetcsv($handle);

                    if (!$header || count($header) < 2) {

                        $errors[] = 'The CSV must contain two columns: Date and Holiday.';

                    } else {

                        $header[0] = preg_replace(
                            '/^\xEF\xBB\xBF/',
                            '',
                            trim((string)$header[0])
                        );

                        $header[1] = trim((string)$header[1]);

                        if (
                            strcasecmp($header[0], 'Date') !== 0 ||
                            strcasecmp($header[1], 'Holiday') !== 0
                        ) {
                            $errors[] = 'Invalid CSV headings. The first two columns must be Date,Holiday.';
                        }
                    }

                    $holidayRows = [];
                    $lineNumber = 1;

                    if (!$errors) {

                        while (($row = fgetcsv($handle)) !== false) {

                            $lineNumber++;

                            if (
                                !isset($row[0], $row[1]) ||
                                (
                                    trim((string)$row[0]) === '' &&
                                    trim((string)$row[1]) === ''
                                )
                            ) {
                                continue;
                            }

                            $holidayDate = operatingCalendarCsvDate(
                                (string)$row[0]
                            );

                            $holidayName = trim((string)$row[1]);

                            if (!$holidayDate) {

                                $errors[] = 'Invalid date on CSV row ' . $lineNumber . '. Use YYYY-MM-DD or DD/MM/YYYY.';
                                break;

                            }

                            if ((int)substr($holidayDate, 0, 4) !== $importYear) {

                                $errors[] = 'The date on CSV row ' . $lineNumber . ' does not belong to the selected year ' . $importYear . '.';
                                break;

                            }

                            if ($holidayName === '' || strlen($holidayName) > 150) {

                                $errors[] = 'The holiday name on CSV row ' . $lineNumber . ' must contain 1–150 characters.';
                                break;

                            }

                            $holidayRows[$holidayDate] = $holidayName;

                            if (count($holidayRows) > 100) {

                                $errors[] = 'A maximum of 100 holiday dates can be imported at once.';
                                break;

                            }
                        }
                    }

                    fclose($handle);

                    if (!$errors && !$holidayRows) {
                        $errors[] = 'No valid holiday records were found in the CSV file.';
                    }

                    if (!$errors) {

                        $adminId = (int)($_SESSION['USERID'] ?? 0);

                        $stmt = $db->prepare("
                            INSERT IGNORE INTO lab_operating_days
                            (
                                OperatingDate,
                                DayType,
                                Title,
                                OpenTime,
                                CloseTime,
                                CreatedBy
                            )
                            VALUES (?, 'Closed', ?, NULL, NULL, ?)
                        ");

                        if (!$stmt) {

                            $errors[] = 'Unable to prepare the holiday import. Please try again.';

                        } else {

                            $importedCount = 0;
                            $skippedCount = 0;

                            $db->begin_transaction();

                            try {

                                foreach ($holidayRows as $holidayDate => $holidayName) {

                                    $stmt->bind_param(
                                        'ssi',
                                        $holidayDate,
                                        $holidayName,
                                        $adminId
                                    );

                                    if (!$stmt->execute()) {
                                        throw new RuntimeException(
                                            'A holiday record could not be imported.'
                                        );
                                    }

                                    if ($stmt->affected_rows === 1) {
                                        $importedCount++;
                                    } else {
                                        $skippedCount++;
                                    }
                                }

                                $db->commit();

                                $successMessage =
                                    'Annual holidays imported successfully. ' .
                                    $importedCount .
                                    ' date(s) added; ' .
                                    $skippedCount .
                                    ' existing date(s) skipped. Existing calendar settings were preserved.';

                            } catch (Throwable $e) {

                                $db->rollback();

                                $errors[] = 'The holiday import could not be completed. No changes were saved.';
                            }

                            $stmt->close();
                        }
                    }
                }
            }

        } else {

            $date = trim($_POST['operating_date'] ?? '');
            $type = $_POST['day_type'] ?? 'Closed';
            $title = trim($_POST['title'] ?? '');
            $openTime = trim($_POST['open_time'] ?? '');
            $closeTime = trim($_POST['close_time'] ?? '');

            if (!operatingCalendarValidDate($date)) {
                $errors[] = 'Please select a valid date.';
            }

            if (!in_array($type, ['Closed', 'Open'], true)) {
                $errors[] = 'Please select a valid day status.';
            }

            if ($title === '') {
                $errors[] = 'Please enter a reason or description for this date.';
            } elseif (strlen($title) > 150) {
                $errors[] = 'The description must not exceed 150 characters.';
            }

            if ($type === 'Open') {

                if (
                    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $openTime) ||
                    !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $closeTime)
                ) {

                    $errors[] = 'Please enter valid opening and closing times.';

                } elseif ($closeTime <= $openTime) {

                    $errors[] = 'Closing time must be later than opening time.';

                }

            } else {

                $openTime = '';
                $closeTime = '';
            }

            if (!$errors) {

                $adminId = (int)$_SESSION['USERID'];

                $stmt = $db->prepare("
                    INSERT INTO lab_operating_days
                    (
                        OperatingDate,
                        DayType,
                        Title,
                        OpenTime,
                        CloseTime,
                        CreatedBy
                    )
                    VALUES (?, ?, ?, NULLIF(?, ''), NULLIF(?, ''), ?)

                    ON DUPLICATE KEY UPDATE
                        DayType = VALUES(DayType),
                        Title = VALUES(Title),
                        OpenTime = VALUES(OpenTime),
                        CloseTime = VALUES(CloseTime),
                        CreatedBy = VALUES(CreatedBy),
                        UpdatedAt = CURRENT_TIMESTAMP
                ");

                $stmt->bind_param(
                    'sssssi',
                    $date,
                    $type,
                    $title,
                    $openTime,
                    $closeTime,
                    $adminId
                );

                if ($stmt->execute()) {
                    $successMessage = 'Laboratory operating calendar updated successfully.';
                } else {
                    $errors[] = 'Unable to save this operating-day setting. Please try again.';
                }

                $stmt->close();
            }
        }
    }
}

/* =========================================================
   RETRIEVE OPERATING CALENDAR RECORDS
========================================================= */

$result = $db->query("
    SELECT
        OperatingDayId,
        OperatingDate,
        DayType,
        Title,
        OpenTime,
        CloseTime,
        CreatedAt
    FROM lab_operating_days
    ORDER BY OperatingDate DESC
");

$records = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $records[] = $row;
    }
}

$totalConfiguredDates = count($records);

$closedDays = count(
    array_filter(
        $records,
        fn($r) => $r['DayType'] === 'Closed'
    )
);

$specialOpeningDays = count(
    array_filter(
        $records,
        fn($r) => $r['DayType'] === 'Open'
    )
);

ob_start();
?>

<style>
.operating-calendar-page {
    padding: 25px;
    color: #294766;
}

/* PAGE HEADING */

.operating-calendar-page .page-heading {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.operating-calendar-page .page-subtitle {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 0;
}

/* TOP ACTION BUTTONS */

.operating-calendar-page .top-action {
    background: #245f87;
    border: 1px solid #245f87;
    color: #fff;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    padding: 9px 17px;
    text-decoration: none;
    white-space: nowrap;
}

.operating-calendar-page .top-action:hover {
    background: #194b6e;
    border-color: #194b6e;
    color: #fff;
}

.operating-calendar-page .top-action.secondary-action {
    background: #fff;
    color: #245f87;
    border-color: #245f87;
}

.operating-calendar-page .top-action.secondary-action:hover {
    background: #245f87;
    color: #fff;
}

/* STATISTIC CARDS */

.operating-calendar-page .stat-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 18px;
    min-height: 100px;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.operating-calendar-page .stat-card h3 {
    color: #102a43;
    font-size: 25px;
    font-weight: 700;
    margin-bottom: 4px;
}

.operating-calendar-page .stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.operating-calendar-page .stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.operating-calendar-page .icon-total {
    background: #eaf2ff;
    color: #1769aa;
}

.operating-calendar-page .icon-closed {
    background: #fff0ed;
    color: #d9534f;
}

.operating-calendar-page .icon-open {
    background: #e4f5ed;
    color: #168052;
}

/* CONTENT CARDS */

.operating-calendar-page .content-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.operating-calendar-page .card-title {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
}

/* ALERTS */

.operating-calendar-page .calendar-alert {
    border: none;
    border-radius: 9px;
    padding: 14px 17px;
    font-size: 12px;
    line-height: 1.7;
}

.operating-calendar-page .calendar-info {
    background: #eaf3fa;
    color: #245f87;
    border-left: 4px solid #245f87;
}

.operating-calendar-page .alert-success,
.operating-calendar-page .alert-danger {
    font-size: 12px;
    border-radius: 9px;
    padding: 14px 17px;
}

/* FORMS */

.operating-calendar-page .form-label {
    color: #52677d;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 7px;
}

.operating-calendar-page .form-control,
.operating-calendar-page .form-select {
    min-height: 40px;
    border: 1px solid #dce5ee;
    border-radius: 7px;
    font-size: 12px;
    color: #294766;
    box-shadow: none;
}

.operating-calendar-page .form-control:focus,
.operating-calendar-page .form-select:focus {
    border-color: #245f87;
    box-shadow: 0 0 0 3px rgba(36,95,135,.10);
}

.operating-calendar-page input[type="file"] {
    padding: 8px 10px;
}

.operating-calendar-page .btn-primary {
    background: #245f87;
    border-color: #245f87;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    padding: 9px 15px;
}

.operating-calendar-page .btn-primary:hover {
    background: #194b6e;
    border-color: #194b6e;
}

.operating-calendar-page .btn-outline-danger {
    color: #c0392b;
    border-color: #e4b5b1;
    background: #fff;
}

.operating-calendar-page .btn-outline-danger:hover {
    color: #fff;
    background: #c0392b;
    border-color: #c0392b;
}

/* IMPORT INFORMATION */

.operating-calendar-page .import-note {
    color: #71869d;
    font-size: 11px;
    line-height: 1.8;
}

.operating-calendar-page .import-note a {
    color: #245f87;
    font-weight: 600;
    text-decoration: none;
}

.operating-calendar-page .import-note a:hover {
    text-decoration: underline;
}

.operating-calendar-page .text-muted {
    color: #8295a8 !important;
}

/* SEARCH AND FILTER */

.operating-calendar-page .calendar-search-filter {
    margin-bottom: 18px;
}

.operating-calendar-page .input-group-text {
    border-color: #dce5ee;
    border-radius: 7px 0 0 7px;
}

.operating-calendar-page .input-group .form-control {
    border-radius: 0 7px 7px 0;
}

.operating-calendar-page .result-count {
    color: #8295a8;
    font-size: 11px;
}

/* TABLE */

.operating-calendar-page .table-responsive {
    border-radius: 8px;
}

.operating-calendar-page table {
    margin-bottom: 0;
    min-width: 750px;
}

.operating-calendar-page table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
    border-bottom: 1px solid #e9eff5;
}

.operating-calendar-page table tbody td {
    padding: 13px 12px;
    vertical-align: middle;
    font-size: 12px;
    color: #294766;
    border-bottom: 1px solid #edf1f5;
}

.operating-calendar-page table tbody tr:last-child td {
    border-bottom: none;
}

.operating-calendar-page table tbody tr:hover {
    background: #f8fbfe;
}

/* STATUS LABELS */

.operating-calendar-page .status-closed,
.operating-calendar-page .status-open {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.operating-calendar-page .status-closed {
    background: #fdebea;
    color: #b42318;
}

.operating-calendar-page .status-open {
    background: #e4f5ed;
    color: #168052;
}

/* RESPONSIVE */

@media (max-width: 768px) {

    .operating-calendar-page {
        padding: 15px;
    }

    .operating-calendar-page .content-card {
        padding: 15px;
    }

    .operating-calendar-page .page-heading {
        font-size: 20px;
    }

    .operating-calendar-page .stat-card {
        padding: 16px;
    }

    .operating-calendar-page .calendar-search-filter > div {
        margin-bottom: 8px;
    }
}
</style>

<div class="operating-calendar-page">

    <!-- PAGE HEADING AND NAVIGATION -->

    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">

        <div>
            <h3 class="page-heading">Laboratory Operating Calendar</h3>

            <p class="page-subtitle">
                Manage public holidays, laboratory closure dates and special opening hours.
            </p>
        </div>

        <div class="d-flex align-items-center flex-wrap gap-2 ms-auto">

            <a href="../dashboard.php"
               class="btn top-action secondary-action"
               onclick="if (document.referrer && new URL(document.referrer).origin === window.location.origin) { history.back(); return false; }">

                <i class="fas fa-chevron-left me-2"></i>
                Back

            </a>

            <a href="../dashboard.php" class="btn top-action">

                <i class="fas fa-home me-2"></i>
                Home

            </a>

        </div>

    </div>

    <!-- STATISTICS -->

    <div class="row">

        <div class="col-xl-4 col-md-6 col-sm-6">

            <div class="stat-card">

                <div>
                    <h3><?= number_format($totalConfiguredDates) ?></h3>
                    <p>Total Configured Dates</p>
                </div>

                <div class="stat-icon icon-total">
                    <i class="fas fa-calendar-alt"></i>
                </div>

            </div>

        </div>

        <div class="col-xl-4 col-md-6 col-sm-6">

            <div class="stat-card">

                <div>
                    <h3><?= number_format($closedDays) ?></h3>
                    <p>Closed Days</p>
                </div>

                <div class="stat-icon icon-closed">
                    <i class="fas fa-calendar-times"></i>
                </div>

            </div>

        </div>

        <div class="col-xl-4 col-md-6 col-sm-6">

            <div class="stat-card">

                <div>
                    <h3><?= number_format($specialOpeningDays) ?></h3>
                    <p>Special Opening Days</p>
                </div>

                <div class="stat-icon icon-open">
                    <i class="fas fa-calendar-check"></i>
                </div>

            </div>

        </div>

    </div>

    <!-- SUCCESS AND ERROR MESSAGES -->

    <?php if ($successMessage): ?>

        <div class="alert alert-success calendar-alert">
            <i class="fas fa-check-circle me-2"></i>
            <?= operatingCalendarEscape($successMessage) ?>
        </div>

    <?php endif; ?>

    <?php if ($errors): ?>

        <div class="alert alert-danger calendar-alert">

            <ul class="mb-0 ps-3">

                <?php foreach ($errors as $error): ?>

                    <li><?= operatingCalendarEscape($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>

    <!-- CALENDAR INFORMATION -->

    <div class="alert calendar-alert calendar-info mb-4">

        <i class="fas fa-info-circle me-2"></i>

        <strong>Operating Schedule:</strong>

        Sundays are closed by default. Administrators may open an individual Sunday by selecting Open and setting its special hours. Regular Monday–Saturday hours are 7:30 AM–5:00 PM.

    </div>

    <!-- IMPORT ANNUAL HOLIDAYS -->

    <div class="content-card">

        <h5 class="card-title mb-2">

            <i class="fas fa-file-import me-2"></i>
            Import Annual Holidays

        </h5>

        <p class="text-muted mb-3" style="font-size:12px;">

            Import Sri Lankan public, bank and Full Moon Poya holidays for an entire year using a CSV file. Imported dates are added as Closed days.

        </p>

        <form method="post"
              action="manage.php"
              enctype="multipart/form-data">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= operatingCalendarEscape($_SESSION['csrf_token']) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="import_holidays"
            >

            <div class="row g-3 align-items-end">

                <div class="col-md-3">

                    <label class="form-label" for="importYear">
                        Holiday Year *
                    </label>

                    <select
                        class="form-select"
                        id="importYear"
                        name="import_year"
                        required
                    >

                        <?php for (
                            $year = (int)date('Y');
                            $year <= (int)date('Y') + 10;
                            $year++
                        ): ?>

                            <option
                                value="<?= $year ?>"
                                <?= $year === (int)date('Y') + 1 ? 'selected' : '' ?>
                            >
                                <?= $year ?>
                            </option>

                        <?php endfor; ?>

                    </select>

                </div>

                <div class="col-md-6">

                    <label class="form-label" for="holidayCsv">
                        Holiday CSV File *
                    </label>

                    <input
                        class="form-control"
                        type="file"
                        id="holidayCsv"
                        name="holiday_csv"
                        accept=".csv,text/csv"
                        required
                    >

                </div>

                <div class="col-md-3">

                    <button
                        type="submit"
                        class="btn btn-primary w-100"
                        onclick="return confirm('Import the holidays from this CSV? Existing calendar settings will not be overwritten.');"
                    >

                        <i class="fas fa-upload me-2"></i>
                        Import Holidays

                    </button>

                </div>

            </div>

            <div class="import-note mt-3">

                CSV format: <strong>Date,Holiday</strong>. Dates may use YYYY-MM-DD or DD/MM/YYYY. The selected year must match every date in the file. Maximum file size: 2 MB.

                <br>

                Download:
                <a href="../../database/templates/sri_lanka_holidays_template.csv" download>
                    Blank CSV template
                </a>
                |
                <a href="../../database/templates/sri_lanka_holidays_2027.csv" download>
                    2027 holiday list
                </a>.

                <br>

                Existing dates are skipped to protect any settings already entered by an administrator. Check the official Government holiday list before importing each year.

            </div>

        </form>

    </div>

    <!-- ADD / UPDATE OPERATING DAY -->

    <div class="content-card">

        <h5 class="card-title mb-3">

            <i class="fas fa-calendar-plus me-2"></i>
            Add / Update Operating Day

        </h5>

        <form method="post"
              action="manage.php"
              id="operatingDayForm">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= operatingCalendarEscape($_SESSION['csrf_token']) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="save"
            >

            <div class="row g-3">

                <div class="col-md-4">

                    <label class="form-label" for="operatingDate">
                        Date *
                    </label>

                    <input
                        type="date"
                        class="form-control"
                        id="operatingDate"
                        name="operating_date"
                        min="<?= date('Y-m-d') ?>"
                        required
                    >

                </div>

                <div class="col-md-4">

                    <label class="form-label" for="dayType">
                        Day Status *
                    </label>

                    <select
                        class="form-select"
                        id="dayType"
                        name="day_type"
                        required
                    >

                        <option value="Closed">
                            Closed (Holiday / Lab Closure)
                        </option>

                        <option value="Open">
                            Open (Special Hours)
                        </option>

                    </select>

                </div>

                <div class="col-md-4">

                    <label class="form-label" for="title">
                        Reason / Description *
                    </label>

                    <input
                        type="text"
                        class="form-control"
                        id="title"
                        name="title"
                        maxlength="150"
                        placeholder="e.g. Public Holiday"
                        required
                    >

                </div>

                <div class="col-md-3 special-hours d-none">

                    <label class="form-label" for="openTime">
                        Opening Time *
                    </label>

                    <input
                        type="time"
                        class="form-control"
                        id="openTime"
                        name="open_time"
                        value="07:30"
                    >

                </div>

                <div class="col-md-3 special-hours d-none">

                    <label class="form-label" for="closeTime">
                        Closing Time *
                    </label>

                    <input
                        type="time"
                        class="form-control"
                        id="closeTime"
                        name="close_time"
                        value="17:00"
                    >

                </div>

                <div class="col-md-6 d-flex align-items-end">

                    <button
                        type="submit"
                        class="btn btn-primary px-4"
                    >

                        <i class="fas fa-save me-2"></i>
                        Save Operating Day

                    </button>

                </div>

            </div>

            <small class="text-muted d-block mt-3" style="font-size:11px;line-height:1.7;">

                Special opening hours override the regular 7:30 AM–5:00 PM schedule for that date. Choose any valid opening and closing times; closing must be later than opening. Adding the same date again updates its existing setting.

            </small>

        </form>

    </div>

    <!-- CONFIGURED DATES -->

    <div class="content-card">

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">

            <div>

                <h5 class="card-title mb-1">
                    <i class="fas fa-calendar-alt me-2"></i>
                    Configured Dates
                </h5>

                <small class="text-muted" style="font-size:11px;">
                    Laboratory holidays and special operating hours
                </small>

            </div>

            <small class="result-count" id="configuredDateCount">
                Showing <?= count($records) ?> of <?= count($records) ?> records
            </small>

        </div>

        <!-- SEARCH AND FILTER -->

        <div class="calendar-search-filter">

            <div class="row g-2">

                <div class="col-lg-6 col-md-12">

                    <div class="input-group">

                        <span class="input-group-text bg-white">

                            <i class="fas fa-search text-muted"></i>

                        </span>

                        <input
                            type="search"
                            class="form-control"
                            id="calendarSearch"
                            placeholder="Search by description or date..."
                            aria-label="Search configured dates"
                        >

                    </div>

                </div>

                <div class="col-lg-3 col-md-6">

                    <select
                        class="form-select"
                        id="calendarStatusFilter"
                        aria-label="Filter by day status"
                    >

                        <option value="all">All Day Statuses</option>
                        <option value="closed">Closed</option>
                        <option value="open">Special Opening</option>

                    </select>

                </div>

                <div class="col-lg-3 col-md-6">

                    <select
                        class="form-select"
                        id="calendarYearFilter"
                        aria-label="Filter by year"
                    >

                        <option value="all">All Years</option>

                        <?php

                        $calendarYears = array_unique(
                            array_map(
                                static fn($r) => date(
                                    'Y',
                                    strtotime($r['OperatingDate'])
                                ),
                                $records
                            )
                        );

                        rsort($calendarYears);

                        foreach ($calendarYears as $calendarYear):

                        ?>

                            <option value="<?= operatingCalendarEscape($calendarYear) ?>">
                                <?= operatingCalendarEscape($calendarYear) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            </div>

        </div>

        <!-- CONFIGURED DATES TABLE -->

        <div class="table-responsive">

            <table class="table table-hover align-middle"
                   id="configuredDatesTable">

                <thead>

                    <tr>
                        <th>Date</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Opening Time</th>
                        <th>Closing Time</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody id="configuredDatesBody">

                <?php if (!$records): ?>

                    <tr class="empty-row">

                        <td colspan="6" class="text-center text-muted py-4">

                            No holiday or special operating dates have been added.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($records as $record): ?>

                        <tr
                            class="configured-date-row"
                            data-search="<?= operatingCalendarEscape(
                                strtolower(
                                    $record['Title'] . ' ' .
                                    date(
                                        'd M Y',
                                        strtotime($record['OperatingDate'])
                                    ) . ' ' .
                                    $record['OperatingDate']
                                )
                            ) ?>"
                            data-status="<?= $record['DayType'] === 'Closed' ? 'closed' : 'open' ?>"
                            data-year="<?= operatingCalendarEscape(
                                date('Y', strtotime($record['OperatingDate']))
                            ) ?>"
                        >

                            <td>

                                <strong>
                                    <?= operatingCalendarEscape(
                                        date(
                                            'd M Y',
                                            strtotime($record['OperatingDate'])
                                        )
                                    ) ?>
                                </strong>

                            </td>

                            <td>
                                <?= operatingCalendarEscape($record['Title']) ?>
                            </td>

                            <td>

                                <?php if ($record['DayType'] === 'Closed'): ?>

                                    <span class="status-closed">
                                        <i class="fas fa-times-circle me-1"></i>
                                        Closed
                                    </span>

                                <?php else: ?>

                                    <span class="status-open">
                                        <i class="fas fa-check-circle me-1"></i>
                                        Special Opening
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <?= $record['DayType'] === 'Open'
                                    ? operatingCalendarEscape(
                                        date(
                                            'g:i A',
                                            strtotime($record['OpenTime'])
                                        )
                                    )
                                    : '—' ?>

                            </td>

                            <td>

                                <?= $record['DayType'] === 'Open'
                                    ? operatingCalendarEscape(
                                        date(
                                            'g:i A',
                                            strtotime($record['CloseTime'])
                                        )
                                    )
                                    : '—' ?>

                            </td>

                            <td>

                                <form
                                    method="post"
                                    action="manage.php"
                                    onsubmit="return confirm('Delete this calendar setting? The date will return to its regular schedule.');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= operatingCalendarEscape($_SESSION['csrf_token']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete"
                                    >

                                    <input
                                        type="hidden"
                                        name="operating_day_id"
                                        value="<?= (int)$record['OperatingDayId'] ?>"
                                    >

                                    <button
                                        class="btn btn-sm btn-outline-danger"
                                        type="submit"
                                        title="Delete"
                                    >

                                        <i class="fas fa-trash-alt"></i>

                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <tr id="noCalendarMatches" style="display:none">

                        <td colspan="6" class="text-center text-muted py-4">

                            <i class="fas fa-search me-1"></i>
                            No matching configured dates found.

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* SPECIAL OPENING HOURS */

    const type = document.getElementById('dayType');
    const boxes = document.querySelectorAll('.special-hours');
    const open = document.getElementById('openTime');
    const close = document.getElementById('closeTime');

    function toggle() {

        const show = type.value === 'Open';

        boxes.forEach(function (box) {
            box.classList.toggle('d-none', !show);
        });

        open.required = show;
        close.required = show;
    }

    type.addEventListener('change', toggle);

    toggle();

    const operatingForm = document.getElementById('operatingDayForm');

    if (operatingForm) {

        operatingForm.addEventListener('submit', function (e) {

            if (
                type.value === 'Open' &&
                close.value <= open.value
            ) {

                alert('Closing time must be later than opening time.');

                e.preventDefault();
            }

        });

    }

    /* SEARCH AND FILTER CONFIGURED DATES */

    const searchInput = document.getElementById('calendarSearch');
    const statusFilter = document.getElementById('calendarStatusFilter');
    const yearFilter = document.getElementById('calendarYearFilter');

    const rows = Array.from(
        document.querySelectorAll('.configured-date-row')
    );

    const countLabel = document.getElementById('configuredDateCount');
    const noMatches = document.getElementById('noCalendarMatches');

    function filterConfiguredDates() {

        const query = (searchInput?.value || '')
            .trim()
            .toLowerCase();

        const selectedStatus = statusFilter?.value || 'all';
        const selectedYear = yearFilter?.value || 'all';

        let visible = 0;

        rows.forEach(function (row) {

            const matchesSearch =
                (row.dataset.search || '').includes(query);

            const matchesStatus =
                selectedStatus === 'all' ||
                row.dataset.status === selectedStatus;

            const matchesYear =
                selectedYear === 'all' ||
                row.dataset.year === selectedYear;

            const show =
                matchesSearch &&
                matchesStatus &&
                matchesYear;

            row.style.display = show ? '' : 'none';

            if (show) {
                visible++;
            }

        });

        if (noMatches) {
            noMatches.style.display =
                (rows.length > 0 && visible === 0) ? '' : 'none';
        }

        if (countLabel) {
            countLabel.textContent =
                'Showing ' + visible +
                ' of ' + rows.length + ' records';
        }
    }

    [searchInput, statusFilter, yearFilter].forEach(function (control) {

        if (control) {

            control.addEventListener(
                control === searchInput ? 'input' : 'change',
                filterConfiguredDates
            );

        }

    });

});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../layouts.php';
?>
