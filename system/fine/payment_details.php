<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/fine_functions.php';
$db=dbConn(); $pageTitle='Fine Payment History'; $activePage='fine-management';
$search=trim((string)($_GET['q']??''));
$sql="SELECT fp.PaymentId,fp.PaymentReference,fp.ReservationId,fp.Amount,fp.PaymentMethod,fp.PaidAt,fp.Notes,
u.UserName,u.FirstName,u.LastName,eq.EquipmentName
FROM fine_payments fp
LEFT JOIN users u ON u.UserId=fp.UserId
LEFT JOIN reservations r ON r.ReservationId=fp.ReservationId
LEFT JOIN equipment eq ON eq.EquipmentId=r.EquipmentId
WHERE (?='' OR fp.PaymentReference LIKE CONCAT('%',?,'%') OR CAST(fp.ReservationId AS CHAR) LIKE CONCAT('%',?,'%') OR u.UserName LIKE CONCAT('%',?,'%') OR u.FirstName LIKE CONCAT('%',?,'%') OR u.LastName LIKE CONCAT('%',?,'%'))
ORDER BY fp.PaidAt DESC,fp.PaymentId DESC";
$stmt=$db->prepare($sql); $stmt->bind_param('ssssss',$search,$search,$search,$search,$search,$search); $stmt->execute(); $rows=$stmt->get_result();
ob_start(); ?>
<div class="container-fluid py-3">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><div><h3>Fine Payment History</h3><p class="text-muted mb-0">All recorded fine payments and receipt references.</p></div><a href="manage.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Fine Management</a></div>
<form class="mb-3" method="get"><div class="input-group"><input class="form-control" name="q" value="<?= labnexaFineEscape($search) ?>" placeholder="Search reference, reservation or user"><button class="btn btn-primary">Search</button></div></form>
<div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Payment Reference</th><th>Reservation</th><th>User</th><th>Equipment</th><th>Amount</th><th>Method</th><th>Paid At</th><th>Notes</th><th>Receipt</th></tr></thead><tbody>
<?php if($rows->num_rows): while($r=$rows->fetch_assoc()): ?><tr><td class="fw-semibold"><?= labnexaFineEscape($r['PaymentReference']??'') ?></td><td>#<?= (int)$r['ReservationId'] ?></td><td><?= labnexaFineEscape(trim(($r['FirstName']??'').' '.($r['LastName']??'')) ?: ($r['UserName']??'')) ?></td><td><?= labnexaFineEscape($r['EquipmentName']??'—') ?></td><td><?= formatLabNexaLkr($r['Amount']) ?></td><td><?= labnexaFineEscape($r['PaymentMethod']) ?></td><td><?= labnexaFineEscape($r['PaidAt']) ?></td><td><?= labnexaFineEscape($r['Notes']??'') ?></td><td><a target="_blank" class="btn btn-sm btn-outline-primary" href="print_receipt.php?id=<?= (int)$r['PaymentId'] ?>"><i class="fas fa-print"></i> Print</a></td></tr><?php endwhile; else: ?><tr><td colspan="9" class="text-center text-muted py-4">No payment records found.</td></tr><?php endif; ?>
</tbody></table></div></div></div>
<?php $content=ob_get_clean(); include __DIR__.'/../layouts.php'; ?>
