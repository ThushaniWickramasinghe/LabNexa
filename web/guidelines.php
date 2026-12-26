
<?php
/**
 * LabNexa - User Rules & Guidelines
 * Displays active laboratory guidelines by category.
 */

date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['USERID'])) {
    header('Location: login.php');
    exit();
}

require_once __DIR__ . '/../function.php';

$db = dbConn();

if (!$db || !($db instanceof mysqli) || $db->connect_error) {
    die('Database connection failed. Please try again later.');
}

/* =========================================================
   RETRIEVE ACTIVE GUIDELINES
========================================================= */

$categories = [
    'Reservation Rules',
    'Equipment Usage',
    'Return Policy',
    'Overdue Equipment'
];

$guidelines = [];

foreach ($categories as $category) {
    $guidelines[$category] = [];
}

$stmt = $db->prepare("
    SELECT RuleId, Category, RuleDescription
    FROM rules_guidelines
    WHERE Status = 'Active'
    ORDER BY
        CASE Category
            WHEN 'Reservation Rules' THEN 1
            WHEN 'Equipment Usage' THEN 2
            WHEN 'Return Policy' THEN 3
            WHEN 'Overdue Equipment' THEN 4
            ELSE 5
        END,
        DisplayOrder ASC,
        RuleId ASC
");

if (!$stmt) {
    die('Unable to load the laboratory guidelines.');
}

$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    if (isset($guidelines[$row['Category']])) {
        $guidelines[$row['Category']][] = $row;
    }
}

$stmt->close();

/* =========================================================
   CATEGORY ICONS
========================================================= */

$categoryIcons = [
    'Reservation Rules' => 'bi-calendar-check',
    'Equipment Usage' => 'bi-tools',
    'Return Policy' => 'bi-arrow-return-left',
    'Overdue Equipment' => 'bi-clock-history'
];

$totalGuidelines = 0;

foreach ($guidelines as $items) {
    $totalGuidelines += count($items);
}

include __DIR__ . '/dashboard_header.php';
include __DIR__ . '/dashboard_sidebar.php';
?>

<style>

/* =========================================================
   PAGE CONTAINER
========================================================= */

.guidelines-page {
    padding: 5px;
    max-width: 1500px;
    margin: 0 auto;
    color: #24364b;
}

/* =========================================================
   PAGE BANNER - SAME STYLE AS FINE MANAGEMENT
========================================================= */

.guidelines-hero {
    background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
    border-radius: 14px;
    padding: 27px 30px;
    margin: 0 0 25px;
    color: #fff;
    box-shadow: 0 5px 16px rgba(16, 43, 80, .13);
}

.guidelines-hero-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.guidelines-hero-heading {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
}

.guidelines-hero-icon {
    width: 58px;
    height: 58px;
    min-width: 58px;
    flex: 0 0 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .30);
    border-radius: 14px;
    color: #fff;
    font-size: 27px;
}

.guidelines-hero-text {
    min-width: 0;
}

.guidelines-hero h2 {
    margin: 0 0 5px;
    color: #fff !important;
    font-size: 23px;
    font-weight: 700;
}

.guidelines-hero p {
    margin: 0;
    color: rgba(255, 255, 255, .82) !important;
    font-size: 13px;
    line-height: 1.6;
}

.guidelines-hero-actions {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-shrink: 0;
}

.guidelines-hero .banner-action-btn {
    min-height: 42px;
    padding: 10px 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: 1px solid rgba(255, 255, 255, .35);
    border-radius: 8px;
    color: #fff !important;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: background .2s ease;
    white-space: nowrap;
    cursor: pointer;
}

.guidelines-hero .banner-action-btn:hover {
    color: #fff !important;
    background: rgba(255, 255, 255, .14);
}

.guidelines-hero .banner-back-btn {
    background: rgba(255, 255, 255, .08);
}

.guidelines-hero .banner-home-btn {
    background: rgba(255, 255, 255, .16);
}

/* =========================================================
   INTRODUCTION CARD
========================================================= */

.guidelines-intro {
    display: flex;
    align-items: center;
    gap: 17px;
    padding: 21px 23px;
    margin-bottom: 23px;
    border: 1px solid #d7e6f4;
    border-left: 4px solid #2878bd;
    border-radius: 12px;
    background: #f3f8fd;
}

.guidelines-intro-icon {
    width: 49px;
    height: 49px;
    min-width: 49px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    color: #2878bd;
    background: #e1eefb;
    font-size: 22px;
}

.guidelines-intro-content {
    min-width: 0;
}

.guidelines-intro h4 {
    margin: 0 0 5px;
    color: #173f65;
    font-size: 16px;
    font-weight: 700;
}

.guidelines-intro p {
    margin: 0;
    color: #526b83;
    font-size: 13px;
    line-height: 1.65;
}

/* =========================================================
   GUIDELINE SUMMARY
========================================================= */

.guidelines-summary {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 17px 20px;
    margin-bottom: 23px;
    border: 1px solid #e8edf3;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 3px 13px rgba(25, 48, 75, .045);
}

.guidelines-summary-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    color: #2865a5;
    background: #eaf2fc;
    font-size: 19px;
}

.guidelines-summary-label {
    color: #738196;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 3px;
}

.guidelines-summary-value {
    color: #183653;
    font-size: 19px;
    font-weight: 750;
}

/* =========================================================
   GUIDELINE CATEGORY CARDS
========================================================= */

.guideline-card {
    margin-bottom: 19px;
    overflow: hidden;
    border: 1px solid #e8edf3;
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 3px 13px rgba(25, 48, 75, .055);
    transition: box-shadow .2s ease;
}

.guideline-card:hover {
    box-shadow: 0 5px 17px rgba(25, 48, 75, .08);
}

.guideline-card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 19px 22px;
    border-bottom: 1px solid #edf1f5;
    background: #fff;
}

.guideline-card-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    min-width: 0;
}

.guideline-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: #edf4fb;
    color: #27649d;
    font-size: 19px;
}

.guideline-card-header h4 {
    color: #193b5b;
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 4px;
}

.guideline-card-header p {
    color: #8491a1;
    font-size: 12px;
    margin: 0;
}

.guideline-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 29px;
    height: 27px;
    padding: 0 9px;
    border-radius: 20px;
    color: #526b83;
    background: #f0f3f7;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

/* =========================================================
   GUIDELINE LIST
========================================================= */

.guideline-list {
    padding: 9px 22px 16px;
    margin: 0;
    list-style: none;
}

.guideline-list li {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 13px 0;
    color: #40536a;
    font-size: 13px;
    line-height: 1.7;
    border-bottom: 1px solid #edf1f5;
}

.guideline-list li:last-child {
    border-bottom: none;
}

.guideline-list li i {
    flex: 0 0 16px;
    margin-top: 4px;
    color: #2784c4;
    font-size: 15px;
}

.guideline-list li span {
    flex: 1;
}

/* =========================================================
   EMPTY CATEGORY
========================================================= */

.guideline-empty {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 20px 22px;
    margin: 0;
    color: #8491a1;
    font-size: 13px;
}

.guideline-empty i {
    color: #9aa9b8;
    font-size: 17px;
}

/* =========================================================
   IMPORTANT NOTE
========================================================= */

.guidelines-note {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 16px 19px;
    margin-top: 23px;
    margin-bottom: 22px;
    border: 1px solid #dceaf6;
    border-left: 4px solid #2878bd;
    border-radius: 11px;
    color: #526b83;
    background: #f5f9fd;
    font-size: 13px;
    line-height: 1.65;
}

.guidelines-note > i {
    margin-top: 2px;
    color: #2878bd;
    font-size: 18px;
}

.guidelines-note strong {
    color: #244b70;
}

/* =========================================================
   RESPONSIVE DESIGN
========================================================= */

@media (max-width: 991px) {

    .guidelines-hero-content {
        gap: 15px;
    }

}

@media (max-width: 767px) {

    .guidelines-page {
        padding: 15px;
    }

    .guidelines-hero {
        padding: 23px 21px;
    }

    .guidelines-hero-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .guidelines-hero-heading {
        align-items: flex-start;
    }

    .guidelines-hero-icon {
        width: 48px;
        height: 48px;
        min-width: 48px;
        flex-basis: 48px;
        font-size: 23px;
    }

    .guidelines-hero h2 {
        font-size: 20px;
    }

    .guidelines-hero-actions {
        width: 100%;
    }

    .guidelines-hero .banner-action-btn {
        flex: 1;
    }

    .guidelines-intro {
        align-items: flex-start;
        padding: 17px;
    }

    .guidelines-summary {
        padding: 15px;
    }

    .guideline-card-header {
        padding: 16px;
    }

    .guideline-list {
        padding: 8px 16px 14px;
    }

    .guideline-empty {
        padding: 17px 16px;
    }

    .guidelines-note {
        padding: 14px;
    }

}

@media (max-width: 420px) {

    .guidelines-hero-heading {
        gap: 12px;
    }

    .guidelines-hero-actions {
        gap: 7px;
    }

    .guidelines-hero .banner-action-btn {
        padding: 9px 10px;
        font-size: 12px;
    }

    .guideline-card-header h4 {
        font-size: 14px;
    }

    .guideline-icon {
        width: 39px;
        height: 39px;
        min-width: 39px;
        font-size: 17px;
    }

}

</style>

<div class="container-fluid guidelines-page">

    <!-- =================================================
         PAGE BANNER
    ================================================== -->

    <section class="guidelines-hero">

        <div class="guidelines-hero-content">

            <div class="guidelines-hero-heading">

                <div class="guidelines-hero-icon" aria-hidden="true">
                    <i class="bi bi-shield-check"></i>
                </div>

                <div class="guidelines-hero-text">

                    <h2>Rules & Guidelines</h2>

                    <p>
                        Important information for reserving, using and returning
                        laboratory equipment.
                    </p>

                </div>

            </div>

            <div class="guidelines-hero-actions">

                <button
                    type="button"
                    class="banner-action-btn banner-back-btn"
                    onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href='user_dashboard.php'; }">

                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                    Back

                </button>

                <a
                    href="user_dashboard.php"
                    class="banner-action-btn banner-home-btn">

                    <i class="bi bi-house-door-fill" aria-hidden="true"></i>
                    Home

                </a>

            </div>

        </div>

    </section>

    <!-- =================================================
         INTRODUCTION
    ================================================== -->

    <section class="guidelines-intro">

        <div class="guidelines-intro-icon">
            <i class="bi bi-shield-check"></i>
        </div>

        <div class="guidelines-intro-content">

            <h4>Responsible Use of Laboratory Equipment</h4>

            <p>
                These guidelines help ensure the safe and fair use of laboratory
                resources. All users are expected to follow these rules when
                requesting, using and returning equipment.
            </p>

        </div>

    </section>

    <!-- =================================================
         GUIDELINE SUMMARY
    ================================================== -->

    <section class="guidelines-summary">

        <div class="guidelines-summary-icon">
            <i class="bi bi-list-check"></i>
        </div>

        <div>

            <div class="guidelines-summary-label">
                Active Guidelines
            </div>

            <div class="guidelines-summary-value">
                <?= (int) $totalGuidelines ?>
            </div>

        </div>

    </section>

    <!-- =================================================
         GUIDELINE CATEGORIES
    ================================================== -->

    <?php foreach ($categories as $category): ?>

        <section class="guideline-card">

            <!-- CATEGORY HEADER -->

            <div class="guideline-card-header">

                <div class="guideline-card-heading">

                    <div class="guideline-icon">

                        <i class="bi <?= htmlspecialchars(
                            $categoryIcons[$category],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"></i>

                    </div>

                    <div>

                        <h4>
                            <?= htmlspecialchars(
                                $category,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </h4>

                        <p>
                            Laboratory rules and important instructions
                        </p>

                    </div>

                </div>

                <span class="guideline-count">

                    <?= count($guidelines[$category]) ?>

                </span>

            </div>

            <!-- CATEGORY GUIDELINES -->

            <?php if (!empty($guidelines[$category])): ?>

                <ul class="guideline-list">

                    <?php foreach ($guidelines[$category] as $rule): ?>

                        <li>

                            <i class="bi bi-check-circle-fill"></i>

                            <span>
                                <?= htmlspecialchars(
                                    $rule['RuleDescription'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </span>

                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php else: ?>

                <div class="guideline-empty">

                    <i class="bi bi-info-circle"></i>

                    <span>
                        No guidelines have been added to this category yet.
                    </span>

                </div>

            <?php endif; ?>

        </section>

    <?php endforeach; ?>

    <!-- =================================================
         IMPORTANT NOTE
    ================================================== -->

    <div class="guidelines-note">

        <i class="bi bi-info-circle-fill"></i>

        <div>

            <strong>Important:</strong>

            Please contact the laboratory administrator or laboratory staff
            if you need clarification about any of these guidelines.

        </div>

    </div>

</div>

<?php include __DIR__ . '/dashboard_footer.php'; ?>
