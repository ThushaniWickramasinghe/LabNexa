<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/fine_functions.php';
$db=dbConn();$pageTitle='Fine Settings';$activePage='fine-management';
if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));
$success='';$error='';
$exists=$db->query("SELECT SettingId,DailyFineRate FROM fine_settings WHERE SettingId=1 LIMIT 1");
if(!$exists || !$exists->num_rows){$db->query("INSERT INTO fine_settings (SettingId,DailyFineRate) VALUES (1,0.00)");}
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!hash_equals($_SESSION['csrf_token'],(string)($_POST['csrf_token']??''))){$error='Invalid request token.';}
    else{
        $rate=filter_var($_POST['daily_fine_rate']??null,FILTER_VALIDATE_FLOAT);
        $adminId=(int)($_SESSION['USERID']??0);
        if($rate===false||$rate<0){$error='Enter a valid non-negative daily fine rate.';}
        else{
            $old=getLabNexaDailyFineRate($db);
            try{
                $db->begin_transaction();
                $up=$db->prepare("UPDATE fine_settings SET DailyFineRate=? WHERE SettingId=1");
                $up->bind_param('d',$rate);if(!$up->execute())throw new Exception('Unable to update fine rate.');$up->close();
                if($old!=$rate){
                    $hist=$db->prepare("INSERT INTO fine_rate_history (OldRate,NewRate,ChangedBy,ChangedAt) VALUES (?,?,?,NOW())");
                    if($hist){$hist->bind_param('ddi',$old,$rate,$adminId);$hist->execute();$hist->close();}
                }
                $db->commit();$success='Daily fine rate updated successfully.';
            }catch(Throwable $e){$db->rollback();$error=$e->getMessage();}
        }
    }
}
$current=getLabNexaDailyFineRate($db);
$history=$db->query("SELECT h.*,u.UserName FROM fine_rate_history h LEFT JOIN users u ON u.UserId=h.ChangedBy ORDER BY h.ChangedAt DESC LIMIT 100");
ob_start();?>
<div class="container-fluid py-3"><div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><div><h3>Fine Settings</h3><p class="text-muted mb-0">Set the daily overdue fine rate for new fine calculations.</p></div><a href="manage.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Fine Management</a></div>
<?php if($success):?><div class="alert alert-success"><?=labnexaFineEscape($success)?></div><?php endif;?><?php if($error):?><div class="alert alert-danger"><?=labnexaFineEscape($error)?></div><?php endif;?>
<div class="card border-0 shadow-sm mb-4"><div class="card-body"><h5>Current Daily Fine Rate</h5><form method="post" class="row g-3 align-items-end"><input type="hidden" name="csrf_token" value="<?=labnexaFineEscape($_SESSION['csrf_token'])?>"><div class="col-md-5"><label class="form-label">Daily Fine Rate (LKR)</label><input type="number" min="0" step="0.01" name="daily_fine_rate" class="form-control" value="<?=number_format($current,2,'.','')?>" required></div><div class="col-md-3"><button class="btn btn-primary"><i class="fas fa-save me-1"></i> Save Rate</button></div></form><div class="alert alert-info mt-3 mb-0">The updated rate applies to new fine calculations. Existing fine records retain their saved daily rate.</div></div></div>
<div class="card border-0 shadow-sm"><div class="card-header bg-white"><h5 class="mb-0">Rate Change History</h5></div><div class="table-responsive"><table class="table table-hover mb-0"><thead class="table-light"><tr><th>Previous Rate</th><th>New Rate</th><th>Changed By</th><th>Date</th></tr></thead><tbody><?php if($history&&$history->num_rows):while($h=$history->fetch_assoc()):?><tr><td><?=formatLabNexaLkr($h['OldRate'])?></td><td><?=formatLabNexaLkr($h['NewRate'])?></td><td><?=labnexaFineEscape($h['UserName']??'Administrator')?></td><td><?=labnexaFineEscape($h['ChangedAt'])?></td></tr><?php endwhile;else:?><tr><td colspan="4" class="text-center text-muted py-3">No rate changes recorded.</td></tr><?php endif;?></tbody></table></div></div></div>
<?php $content=ob_get_clean();include __DIR__.'/../layouts.php';?>
