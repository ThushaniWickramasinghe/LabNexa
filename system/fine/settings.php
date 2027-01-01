<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/fine_functions.php';

date_default_timezone_set('Asia/Colombo');

$db = dbConn();

$pageTitle = 'Fine Settings';
$activePage = 'fine-management';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success = '';
$error = '';

/* ---------------------------------
   ENSURE FINE SETTINGS RECORD EXISTS
--------------------------------- */

$exists = $db->query("
    SELECT SettingId, DailyFineRate
    FROM fine_settings
    WHERE SettingId = 1
    LIMIT 1
");

if (!$exists || !$exists->num_rows) {
    $db->query("
        INSERT INTO fine_settings (SettingId, DailyFineRate)
        VALUES (1, 0.00)
    ");
}

/* ---------------------------------
   HANDLE RATE UPDATE
--------------------------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['csrf_token'],
        (string)($_POST['csrf_token'] ?? '')
    )) {
        $error = 'Invalid request token.';
    } else {

        $rate = filter_var(
            $_POST['daily_fine_rate'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $adminId = (int)($_SESSION['USERID'] ?? 0);

        if ($rate === false || $rate < 0) {

            $error = 'Enter a valid non-negative daily fine rate.';

        } else {

            $old = getLabNexaDailyFineRate($db);

            try {

                $db->begin_transaction();

                // Update current daily fine rate
                $up = $db->prepare("
                    UPDATE fine_settings
                    SET DailyFineRate = ?
                    WHERE SettingId = 1
                ");

                if (!$up) {
                    throw new Exception('Unable to prepare fine rate update.');
                }

                $up->bind_param('d', $rate);

                if (!$up->execute()) {
                    throw new Exception('Unable to update fine rate.');
                }

                $up->close();

                // Record rate change in history
                if ($old != $rate) {

                    $hist = $db->prepare("
                        INSERT INTO fine_rate_history
                        (OldRate, NewRate, ChangedBy, EffectiveAt)
                        VALUES (?, ?, ?, NOW())
                    ");

                    if (!$hist) {
                        throw new Exception('Unable to prepare fine rate history.');
                    }

                    $hist->bind_param('ddi', $old, $rate, $adminId);

                    if (!$hist->execute()) {
                        throw new Exception('Unable to save fine rate history.');
                    }

                    $hist->close();
                }

                $db->commit();

                $success = 'Daily fine rate updated successfully.';

            } catch (Throwable $e) {

                $db->rollback();

                $error = $e->getMessage();
            }
        }
    }
}

/* ---------------------------------
   GET CURRENT FINE RATE
--------------------------------- */

$current = getLabNexaDailyFineRate($db);

/* ---------------------------------
   GET RATE CHANGE HISTORY
--------------------------------- */

$history = $db->query("
    SELECT
        h.*,
        u.UserName
    FROM fine_rate_history h
    LEFT JOIN users u
        ON u.UserId = h.ChangedBy
    ORDER BY h.EffectiveAt DESC
    LIMIT 100
");

/* ---------------------------------
   PAGE CONTENT
--------------------------------- */

ob_start();
?>

<style>
    .fine-settings-page {
        padding: 25px;
        color: #294766;
    }

    /* PAGE HEADER */
    .fine-page-title {
        color: #102a43;
        font-size: 23px;
        font-weight: 700;
        margin-bottom: 5px;
    }

    .fine-page-subtitle {
        color: #71869d;
        font-size: 12px;
        margin-bottom: 0;
    }

    /* BACK BUTTON */
    .fine-back-btn {
        background: #245f87;
        color: #fff;
        border: 1px solid #245f87;
        border-radius: 7px;
        padding: 9px 17px;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        transition: 0.2s ease;
    }

    .fine-back-btn:hover {
        background: #194b6e;
        border-color: #194b6e;
        color: #fff;
    }

    /* CONTENT CARDS */
    .fine-card {
        background: #fff;
        border: 1px solid #e9eff5;
        border-radius: 12px;
        box-shadow: 0 3px 12px rgba(16, 42, 67, 0.04);
        overflow: hidden;
        margin-bottom: 22px;
    }

    .fine-card-body {
        padding: 22px;
    }

    .fine-card-header {
        background: #fff;
        border-bottom: 1px solid #edf1f5;
        padding: 17px 22px;
    }

    .fine-card-title {
        color: #102a43;
        font-size: 15px;
        font-weight: 700;
        margin: 0;
    }

    .fine-card-description {
        color: #71869d;
        font-size: 11px;
        margin: 5px 0 0;
    }

    /* FORM */
    .fine-settings-page .form-label {
        color: #294766;
        font-size: 12px;
        font-weight: 600;
        margin-bottom: 7px;
    }

    .fine-settings-page .form-control {
        height: 40px;
        border: 1px solid #dce5ee;
        border-radius: 7px;
        color: #294766;
        font-size: 12px;
        box-shadow: none;
    }

    .fine-settings-page .form-control:focus {
        border-color: #245f87;
        box-shadow: 0 0 0 3px rgba(36, 95, 135, 0.10);
    }

    .fine-save-btn {
        height: 40px;
        padding: 0 20px;
        background: #245f87;
        border: 1px solid #245f87;
        border-radius: 7px;
        color: #fff;
        font-size: 12px;
        font-weight: 600;
        transition: 0.2s ease;
    }

    .fine-save-btn:hover {
        background: #194b6e;
        border-color: #194b6e;
        color: #fff;
    }

    /* CURRENT RATE DISPLAY */
    .fine-rate-display {
        background: #f5f8fc;
        border: 1px solid #e9eff5;
        border-radius: 9px;
        padding: 15px 18px;
        margin-bottom: 22px;
    }

    .fine-rate-label {
        color: #71869d;
        font-size: 11px;
        font-weight: 600;
        margin-bottom: 5px;
    }

    .fine-rate-value {
        color: #102a43;
        font-size: 24px;
        font-weight: 700;
        margin: 0;
    }

    /* INFORMATION ALERT */
    .fine-info-alert {
        background: #eaf3fa;
        color: #245f87;
        border: none;
        border-left: 4px solid #245f87;
        border-radius: 7px;
        padding: 12px 15px;
        font-size: 11px;
        line-height: 1.6;
    }

    /* ALERTS */
    .fine-settings-page .alert {
        border-radius: 8px;
        font-size: 12px;
        padding: 12px 15px;
    }

    /* TABLE */
    .fine-settings-page .table-responsive {
        width: 100%;
    }

    .fine-settings-page .table {
        margin-bottom: 0;
        color: #294766;
    }

    .fine-settings-page .table thead th {
        background: #f5f8fc;
        color: #71869d;
        font-size: 11px;
        font-weight: 700;
        padding: 13px 12px;
        border-bottom: 1px solid #e9eff5;
        white-space: nowrap;
    }

    .fine-settings-page .table tbody td {
        color: #294766;
        font-size: 12px;
        padding: 13px 12px;
        vertical-align: middle;
        border-bottom: 1px solid #edf1f5;
    }

    .fine-settings-page .table tbody tr:last-child td {
        border-bottom: none;
    }

    .fine-settings-page .table tbody tr:hover {
        background: #f8fbfe;
    }

    .fine-rate-amount {
        font-weight: 600;
        color: #245f87;
    }

    .fine-admin-name {
        font-weight: 600;
        color: #294766;
    }

    .fine-date {
        color: #71869d;
        white-space: nowrap;
    }

    .fine-empty-state {
        padding: 30px 15px !important;
        color: #71869d !important;
        text-align: center;
    }

    /* RESPONSIVE */
    @media (max-width: 768px) {
        .fine-settings-page {
            padding: 15px;
        }

        .fine-page-title {
            font-size: 20px;
        }

        .fine-card-body {
            padding: 17px;
        }

        .fine-card-header {
            padding: 15px 17px;
        }

        .fine-back-btn {
            padding: 8px 13px;
        }

        .fine-save-btn {
            width: 100%;
        }
    }
</style>

<div class="container-fluid fine-settings-page">

    <!-- PAGE HEADER -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="fine-page-title">Fine Settings</h3>
            <p class="fine-page-subtitle">
                Set the daily overdue fine rate for new fine calculations.
            </p>
        </div>

        <a href="manage.php" class="fine-back-btn">
            <i class="fas fa-chevron-left me-2"></i>
            Fine Management
        </a>

    </div>

    <!-- SUCCESS MESSAGE -->
    <?php if ($success): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle me-2"></i>
            <?= labnexaFineEscape($success) ?>
        </div>
    <?php endif; ?>

    <!-- ERROR MESSAGE -->
    <?php if ($error): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?= labnexaFineEscape($error) ?>
        </div>
    <?php endif; ?>

    <!-- CURRENT FINE RATE -->
    <div class="fine-card">

        <div class="fine-card-body">

            <div class="mb-4">
                <h5 class="fine-card-title">Current Daily Fine Rate</h5>
                <p class="fine-card-description">
                    Update the amount charged for each overdue day.
                </p>
            </div>

            <div class="fine-rate-display">
                <div class="fine-rate-label">CURRENT DAILY RATE</div>
                <p class="fine-rate-value">
                    <?= formatLabNexaLkr($current) ?>
                </p>
            </div>

            <form method="post" class="row g-3 align-items-end">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= labnexaFineEscape($_SESSION['csrf_token']) ?>"
                >

                <div class="col-md-5">

                    <label class="form-label">
                        Daily Fine Rate (LKR)
                    </label>

                    <input
                        type="number"
                        min="0"
                        step="0.01"
                        name="daily_fine_rate"
                        class="form-control"
                        value="<?= number_format($current, 2, '.', '') ?>"
                        required
                    >

                </div>

                <div class="col-md-3">

                    <button type="submit" class="fine-save-btn">
                        <i class="fas fa-save me-2"></i>
                        Save Rate
                    </button>

                </div>

            </form>

            <div class="fine-info-alert mt-4 mb-0">
                <i class="fas fa-info-circle me-2"></i>
                The updated rate applies to new fine calculations.
                Existing fine records retain their saved daily rate.
            </div>

        </div>

    </div>

    <!-- RATE CHANGE HISTORY -->
    <div class="fine-card">

        <div class="fine-card-header">

            <h5 class="fine-card-title">
                <i class="fas fa-history me-2" style="color:#245f87;"></i>
                Rate Change History
            </h5>

            <p class="fine-card-description">
                View the previous daily fine rates and the administrators who updated them.
            </p>

        </div>

        <div class="table-responsive">

            <table class="table table-hover">

                <thead>
                    <tr>
                        <th>Previous Rate</th>
                        <th>New Rate</th>
                        <th>Changed By</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($history && $history->num_rows > 0): ?>

                        <?php while ($h = $history->fetch_assoc()): ?>

                            <tr>

                                <td>
                                    <span class="fine-rate-amount">
                                        <?= formatLabNexaLkr($h['OldRate']) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="fine-rate-amount">
                                        <?= formatLabNexaLkr($h['NewRate']) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="fine-admin-name">
                                        <?= labnexaFineEscape(
                                            $h['UserName'] ?? 'Administrator'
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="fine-date">
                                        <?= labnexaFineEscape(
                                            $h['EffectiveAt']
                                        ) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4" class="fine-empty-state">
                                <i class="fas fa-history mb-2 d-block"
                                   style="font-size:22px;color:#aab8c6;"></i>
                                No rate changes recorded.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php
$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>