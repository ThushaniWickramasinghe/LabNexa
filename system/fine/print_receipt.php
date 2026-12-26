<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/fine_functions.php';
$db=dbConn();
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if(!$id){http_response_code(400);exit('Invalid payment reference.');}
$stmt=$db->prepare("SELECT fp.*,u.UserName,u.FirstName,u.LastName,eq.EquipmentName
FROM fine_payments fp LEFT JOIN users u ON u.UserId=fp.UserId
LEFT JOIN reservations r ON r.ReservationId=fp.ReservationId
LEFT JOIN equipment eq ON eq.EquipmentId=r.EquipmentId WHERE fp.PaymentId=?");
$stmt->bind_param('i',$id);$stmt->execute();$p=$stmt->get_result()->fetch_assoc();$stmt->close();
if(!$p){http_response_code(404);exit('Payment record not found.');}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fine Payment Receipt</title><style>
*{box-sizing:border-box}body{font-family:Arial,sans-serif;background:#f3f6fa;color:#172b4d;margin:0;padding:30px}.receipt{max-width:720px;margin:auto;background:#fff;padding:38px;border:1px solid #dce3ec;border-radius:12px}.top{display:flex;justify-content:space-between;gap:20px;border-bottom:2px solid #173d68;padding-bottom:20px}.brand{font-size:25px;font-weight:700;color:#173d68}.muted{color:#68788c}.ref{font-size:18px;font-weight:bold;color:#176b45}.line{display:flex;justify-content:space-between;gap:20px;padding:12px 0;border-bottom:1px solid #edf0f4}.total{font-size:23px;font-weight:bold}.foot{text-align:center;margin-top:28px;color:#68788c;font-size:13px}.actions{text-align:center;margin:20px}@media print{body{background:white;padding:0}.receipt{border:0;border-radius:0}.actions{display:none}}</style></head><body>
<div class="receipt"><div class="top"><div><div class="brand">LabNexa</div><div class="muted">Laboratory Equipment Reservation System</div><h2>Fine Payment Receipt</h2></div><div style="text-align:right"><div class="muted">Receipt Reference</div><div class="ref"><?= labnexaFineEscape($p['PaymentReference']??'') ?></div><div class="muted">Payment ID: <?= (int)$p['PaymentId'] ?></div></div></div>
<div class="line"><span class="muted">Received from</span><strong><?= labnexaFineEscape(trim(($p['FirstName']??'').' '.($p['LastName']??'')) ?: ($p['UserName']??'User')) ?></strong></div>
<div class="line"><span class="muted">Reservation ID</span><strong>#<?= (int)$p['ReservationId'] ?></strong></div>
<div class="line"><span class="muted">Equipment</span><strong><?= labnexaFineEscape($p['EquipmentName']??'—') ?></strong></div>
<div class="line"><span class="muted">Payment method</span><strong><?= labnexaFineEscape($p['PaymentMethod']) ?></strong></div>
<div class="line"><span class="muted">Payment date</span><strong><?= labnexaFineEscape($p['PaidAt']) ?></strong></div>
<div class="line"><span class="muted">Received by (User ID)</span><strong><?= labnexaFineEscape($p['ReceivedBy']??'—') ?></strong></div>
<div class="line"><span class="muted">Notes</span><strong><?= labnexaFineEscape($p['Notes']??'—') ?></strong></div>
<div class="line total"><span>Amount received</span><span><?= formatLabNexaLkr($p['Amount']) ?></span></div>
<div class="foot">This receipt confirms that the above cash payment was recorded in LabNexa.<br>Thank you.</div></div>
<div class="actions"><button onclick="window.print()">Print Receipt</button> <button onclick="window.close()">Close</button></div></body></html>
