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
        if ($date && ($issues === false || ($issues['warning_count'] === 0 && $issues['error_count'] === 0))) {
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
                $stmt = $db->prepare('DELETE FROM lab_operating_days WHERE OperatingDayId = ?');
                $stmt->bind_param('i', $id);
                if ($stmt->execute()) $successMessage = 'Operating-day exception deleted successfully.';
                else $errors[] = 'Unable to delete the operating-day exception.';
                $stmt->close();
            }
        } elseif ($action === 'import_holidays') {
            $importYear = (int)($_POST['import_year'] ?? 0);
            $currentYear = (int)date('Y');
            if ($importYear < $currentYear || $importYear > $currentYear + 10) {
                $errors[] = 'Please select a valid holiday year.';
            } elseif (!isset($_FILES['holiday_csv']) || $_FILES['holiday_csv']['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Please choose a valid CSV file to import.';
            } elseif (strtolower(pathinfo((string)($_FILES['holiday_csv']['name'] ?? ''), PATHINFO_EXTENSION)) !== 'csv') {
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
                        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', trim((string)$header[0]));
                        $header[1] = trim((string)$header[1]);
                        if (strcasecmp($header[0], 'Date') !== 0 || strcasecmp($header[1], 'Holiday') !== 0) {
                            $errors[] = 'Invalid CSV headings. The first two columns must be Date,Holiday.';
                        }
                    }

                    $holidayRows = [];
                    $lineNumber = 1;
                    if (!$errors) {
                        while (($row = fgetcsv($handle)) !== false) {
                            $lineNumber++;
                            if (!isset($row[0], $row[1]) || (trim((string)$row[0]) === '' && trim((string)$row[1]) === '')) continue;
                            $holidayDate = operatingCalendarCsvDate((string)$row[0]);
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

                    if (!$errors && !$holidayRows) $errors[] = 'No valid holiday records were found in the CSV file.';
                    if (!$errors) {
                        $adminId = (int)($_SESSION['USERID'] ?? 0);
                        $stmt = $db->prepare("INSERT IGNORE INTO lab_operating_days (OperatingDate, DayType, Title, OpenTime, CloseTime, CreatedBy) VALUES (?, 'Closed', ?, NULL, NULL, ?)");
                        if (!$stmt) {
                            $errors[] = 'Unable to prepare the holiday import. Please try again.';
                        } else {
                            $importedCount = 0;
                            $skippedCount = 0;
                            $db->begin_transaction();
                            try {
                                foreach ($holidayRows as $holidayDate => $holidayName) {
                                    $stmt->bind_param('ssi', $holidayDate, $holidayName, $adminId);
                                    if (!$stmt->execute()) throw new RuntimeException('A holiday record could not be imported.');
                                    if ($stmt->affected_rows === 1) $importedCount++;
                                    else $skippedCount++;
                                }
                                $db->commit();
                                $successMessage = 'Annual holidays imported successfully. ' . $importedCount . ' date(s) added; ' . $skippedCount . ' existing date(s) skipped. Existing calendar settings were preserved.';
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

            if (!operatingCalendarValidDate($date)) $errors[] = 'Please select a valid date.';

            if (!in_array($type, ['Closed', 'Open'], true)) $errors[] = 'Please select a valid day status.';
            if ($title === '') $errors[] = 'Please enter a reason or description for this date.';
            elseif (strlen($title) > 150) $errors[] = 'The description must not exceed 150 characters.';

            if ($type === 'Open') {
                if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $openTime) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $closeTime)) {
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
                $stmt = $db->prepare("INSERT INTO lab_operating_days (OperatingDate, DayType, Title, OpenTime, CloseTime, CreatedBy) VALUES (?, ?, ?, NULLIF(?, ''), NULLIF(?, ''), ?) ON DUPLICATE KEY UPDATE DayType = VALUES(DayType), Title = VALUES(Title), OpenTime = VALUES(OpenTime), CloseTime = VALUES(CloseTime), CreatedBy = VALUES(CreatedBy), UpdatedAt = CURRENT_TIMESTAMP");
                $stmt->bind_param('sssssi', $date, $type, $title, $openTime, $closeTime, $adminId);
                if ($stmt->execute()) $successMessage = 'Laboratory operating calendar updated successfully.';
                else $errors[] = 'Unable to save this operating-day setting. Please try again.';
                $stmt->close();
            }
        }
    }
}

$result = $db->query('SELECT OperatingDayId, OperatingDate, DayType, Title, OpenTime, CloseTime, CreatedAt FROM lab_operating_days ORDER BY OperatingDate DESC');
$records = [];
if ($result) while ($row = $result->fetch_assoc()) $records[] = $row;

ob_start();
?>
<style>
.operating-calendar-page{padding:25px}.operating-calendar-page .page-heading{color:#102a43;font-size:26px;font-weight:700;margin-bottom:6px}.operating-calendar-page .page-subtitle{color:#71869d;margin-bottom:22px}.operating-calendar-page .content-card{background:#fff;border:1px solid #edf1f5;border-radius:13px;padding:24px;box-shadow:0 3px 15px rgba(16,42,67,.06);margin-bottom:22px}.operating-calendar-page .form-label{font-weight:600;color:#34495e}.operating-calendar-page .form-control,.operating-calendar-page .form-select{min-height:43px;border-radius:8px;border-color:#dce5ed}.operating-calendar-page .btn-primary{background:#1769aa;border-color:#1769aa}.operating-calendar-page table th{background:#f4f8fc;color:#34495e;font-weight:600;white-space:nowrap}.status-closed{background:#fdecec;color:#b42318;padding:5px 10px;border-radius:20px;font-size:12px;font-weight:700}.status-open{background:#e7f7ef;color:#16834a;padding:5px 10px;border-radius:20px;font-size:12px;font-weight:700}.operating-calendar-page .import-note{font-size:13px;color:#718096}.operating-calendar-page input[type=file]{padding:9px}
</style>
<div class="operating-calendar-page">
    <h2 class="page-heading">Laboratory Operating Calendar</h2>
    <p class="page-subtitle">Manage public holidays, laboratory closure dates and special opening hours.</p>

    <?php if ($successMessage): ?><div class="alert alert-success"><?= operatingCalendarEscape($successMessage) ?></div><?php endif; ?>
    <?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= operatingCalendarEscape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

    <div class="alert alert-info"><i class="fas fa-info-circle me-2"></i>Sundays are closed by default. Administrators may open an individual Sunday by selecting Open and setting its special hours. Regular Monday–Saturday hours are 7:30 AM–5:00 PM.</div>

    <div class="content-card">
        <h5 class="mb-2 fw-bold"><i class="fas fa-file-import me-2 text-primary"></i>Import Annual Holidays</h5>
        <p class="text-muted mb-3">Import Sri Lankan public, bank and Full Moon Poya holidays for an entire year using a CSV file. Imported dates are added as Closed days.</p>
        <form method="post" action="manage.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= operatingCalendarEscape($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="import_holidays">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="importYear">Holiday Year *</label>
                    <select class="form-select" id="importYear" name="import_year" required>
                        <?php for ($year = (int)date('Y'); $year <= (int)date('Y') + 10; $year++): ?>
                            <option value="<?= $year ?>" <?= $year === (int)date('Y') + 1 ? 'selected' : '' ?>><?= $year ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="holidayCsv">Holiday CSV File *</label>
                    <input class="form-control" type="file" id="holidayCsv" name="holiday_csv" accept=".csv,text/csv" required>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100" onclick="return confirm('Import the holidays from this CSV? Existing calendar settings will not be overwritten.');"><i class="fas fa-upload me-2"></i>Import Holidays</button>
                </div>
            </div>
            <div class="import-note mt-3">
                CSV format: <strong>Date,Holiday</strong>. Dates may use YYYY-MM-DD or DD/MM/YYYY. The selected year must match every date in the file. Maximum file size: 2 MB.
                <br>Download: <a href="../../database/templates/sri_lanka_holidays_template.csv" download>Blank CSV template</a> | <a href="../../database/templates/sri_lanka_holidays_2027.csv" download>2027 holiday list</a>.
                <br>Existing dates are skipped to protect any settings already entered by an administrator. Check the official Government holiday list before importing each year.
            </div>
        </form>
    </div>

    <div class="content-card">
        <h5 class="mb-3 fw-bold">Add / Update Operating Day</h5>
        <form method="post" action="manage.php">
            <input type="hidden" name="csrf_token" value="<?= operatingCalendarEscape($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="action" value="save">
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label" for="operatingDate">Date *</label><input type="date" class="form-control" id="operatingDate" name="operating_date" min="<?= date('Y-m-d') ?>" required></div>
                <div class="col-md-4"><label class="form-label" for="dayType">Day Status *</label><select class="form-select" id="dayType" name="day_type" required><option value="Closed">Closed (Holiday / Lab Closure)</option><option value="Open">Open (Special Hours)</option></select></div>
                <div class="col-md-4"><label class="form-label" for="title">Reason / Description *</label><input type="text" class="form-control" id="title" name="title" maxlength="150" placeholder="e.g. Public Holiday" required></div>
                <div class="col-md-3 special-hours d-none"><label class="form-label" for="openTime">Opening Time *</label><input type="time" class="form-control" id="openTime" name="open_time" value="07:30"></div>
                <div class="col-md-3 special-hours d-none"><label class="form-label" for="closeTime">Closing Time *</label><input type="time" class="form-control" id="closeTime" name="close_time" value="17:00"></div>
                <div class="col-md-6 d-flex align-items-end"><button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-2"></i>Save Operating Day</button></div>
            </div>
            <small class="text-muted d-block mt-3">Special opening hours override the regular 7:30 AM–5:00 PM schedule for that date. Choose any valid opening and closing times; closing must be later than opening. Adding the same date again updates its existing setting.</small>
        </form>
    </div>

    <div class="content-card">
        <h5 class="mb-3 fw-bold">Configured Dates</h5>
        <div class="table-responsive"><table class="table table-hover align-middle">
            <thead><tr><th>Date</th><th>Description</th><th>Status</th><th>Opening Time</th><th>Closing Time</th><th>Action</th></tr></thead>
            <tbody>
            <?php if (!$records): ?><tr><td colspan="6" class="text-center text-muted py-4">No holiday or special operating dates have been added.</td></tr>
            <?php else: foreach ($records as $record): ?>
                <tr>
                    <td><?= operatingCalendarEscape(date('d M Y', strtotime($record['OperatingDate']))) ?></td>
                    <td><?= operatingCalendarEscape($record['Title']) ?></td>
                    <td><?php if ($record['DayType'] === 'Closed'): ?><span class="status-closed">Closed</span><?php else: ?><span class="status-open">Special Opening</span><?php endif; ?></td>
                    <td><?= $record['DayType'] === 'Open' ? operatingCalendarEscape(date('g:i A', strtotime($record['OpenTime']))) : '—' ?></td>
                    <td><?= $record['DayType'] === 'Open' ? operatingCalendarEscape(date('g:i A', strtotime($record['CloseTime']))) : '—' ?></td>
                    <td><form method="post" action="manage.php" onsubmit="return confirm('Delete this calendar setting? The date will return to its regular schedule.');"><input type="hidden" name="csrf_token" value="<?= operatingCalendarEscape($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="operating_day_id" value="<?= (int)$record['OperatingDayId'] ?>"><button class="btn btn-sm btn-outline-danger" type="submit"><i class="fas fa-trash"></i> Delete</button></form></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table></div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function(){
 const type=document.getElementById('dayType');
 const boxes=document.querySelectorAll('.special-hours');
 const open=document.getElementById('openTime');
 const close=document.getElementById('closeTime');
 function toggle(){const show=type.value==='Open';boxes.forEach(x=>x.classList.toggle('d-none',!show));open.required=show;close.required=show;}
 type.addEventListener('change',toggle);toggle();
 document.querySelector('form[action="manage.php"]').addEventListener('submit',function(e){
   if(type.value==='Open'&&close.value<=open.value){alert('Closing time must be later than opening time.');e.preventDefault();}
 });
});
</script>
<?php
$content = ob_get_clean();
include __DIR__ . '/../layouts.php';
