
<?php
session_start();

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';

$db = dbConn();

// Retrieve active guidelines from database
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
        END,
        DisplayOrder ASC,
        RuleId ASC
");

$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    if (isset($guidelines[$row['Category']])) {
        $guidelines[$row['Category']][] = $row;
    }
}

$stmt->close();

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>
.guidelines-page {
    padding: 25px;
    background: #f5f8fc;
    min-height: 100vh;
}

.guidelines-heading {
    margin-bottom: 25px;
}

.guidelines-heading h2 {
    color: #102a43;
    font-weight: 700;
    margin-bottom: 6px;
}

.guidelines-heading p {
    color: #71869d;
    margin-bottom: 0;
}

.guidelines-intro {
    background: linear-gradient(135deg, #123d73, #1769aa);
    color: white;
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 18px;
}

.guidelines-intro .intro-icon {
    width: 58px;
    height: 58px;
    min-width: 58px;
    background: rgba(255,255,255,.15);
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 27px;
}

.guidelines-intro h4 {
    font-weight: 700;
    margin-bottom: 6px;
}

.guidelines-intro p {
    margin: 0;
    color: #eaf2f9;
    line-height: 1.6;
}

.guideline-card {
    background: #fff;
    border-radius: 13px;
    margin-bottom: 18px;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
    overflow: hidden;
}

.guideline-card-header {
    padding: 18px 22px;
    display: flex;
    align-items: center;
    gap: 14px;
    border-bottom: 1px solid #edf1f5;
}

.guideline-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;
    border-radius: 11px;
    background: #eaf2f9;
    color: #1769aa;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.guideline-card-header h4 {
    color: #123d73;
    font-size: 17px;
    font-weight: 700;
    margin: 0;
}

.guideline-card-header span {
    color: #71869d;
    font-size: 12px;
}

.guideline-list {
    padding: 12px 22px 18px;
    margin: 0;
    list-style: none;
}

.guideline-list li {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 0;
    color: #294766;
    line-height: 1.6;
    border-bottom: 1px solid #f0f3f7;
}

.guideline-list li:last-child {
    border-bottom: none;
}

.guideline-list li i {
    color: #1685d9;
    margin-top: 4px;
    font-size: 15px;
}

.guideline-empty {
    padding: 18px 22px;
    color: #71869d;
    font-size: 14px;
    margin: 0;
}

.guidelines-note {
    background: #eaf2f9;
    border-left: 4px solid #1769aa;
    border-radius: 8px;
    padding: 16px 18px;
    color: #294766;
    margin-top: 22px;
    line-height: 1.6;
}

@media(max-width: 768px) {
    .guidelines-page {
        padding: 15px;
    }

    .guidelines-intro {
        padding: 18px;
    }

    .guideline-card-header {
        padding: 15px;
    }

    .guideline-list {
        padding: 8px 15px 15px;
    }
}
</style>

<div class="guidelines-page">

    <!-- Page Heading -->
    <div class="guidelines-heading">
        <h2>Rules & Guidelines</h2>
        <p>Please read and follow the laboratory rules before reserving and using equipment.</p>
    </div>

    <!-- Introduction -->
    <div class="guidelines-intro">
        <div class="intro-icon">
            <i class="bi bi-shield-check"></i>
        </div>

        <div>
            <h4>Responsible Use of Laboratory Equipment</h4>
            <p>
                These guidelines help ensure the safe and fair use of laboratory
                resources. All users are expected to follow these rules when
                requesting, using and returning equipment.
            </p>
        </div>
    </div>

    <!-- Guidelines Categories -->
    <?php
    $categoryIcons = [
        'Reservation Rules' => 'bi-calendar-check',
        'Equipment Usage' => 'bi-tools',
        'Return Policy' => 'bi-arrow-return-left',
        'Overdue Equipment' => 'bi-clock-history'
    ];
    ?>

    <?php foreach ($categories as $category): ?>

        <div class="guideline-card">

            <div class="guideline-card-header">

                <div class="guideline-icon">
                    <i class="bi <?= $categoryIcons[$category] ?>"></i>
                </div>

                <div>
                    <h4><?= htmlspecialchars($category) ?></h4>
                    <span>
                        <?= count($guidelines[$category]) ?>
                        <?= count($guidelines[$category]) === 1 ? 'guideline' : 'guidelines' ?>
                    </span>
                </div>

            </div>

            <?php if (!empty($guidelines[$category])): ?>

                <ul class="guideline-list">

                    <?php foreach ($guidelines[$category] as $rule): ?>

                        <li>
                            <i class="bi bi-check-circle-fill"></i>

                            <span>
                                <?= htmlspecialchars($rule['RuleDescription']) ?>
                            </span>
                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php else: ?>

                <p class="guideline-empty">
                    No guidelines have been added to this category yet.
                </p>

            <?php endif; ?>

        </div>

    <?php endforeach; ?>

    <!-- Note -->
    <div class="guidelines-note">
        <i class="bi bi-info-circle me-2"></i>
        <strong>Important:</strong>
        Please contact the laboratory administrator or laboratory staff
        if you need clarification about any of these guidelines.
    </div>

</div>

<?php include 'dashboard_footer.php'; ?>
