<?php
/** @esco-module - Restricted system backup; admin role only. */
require __DIR__.'/_init.php';
must_superadmin();
require_once __DIR__.'/../lib/system_backup.php';

$label=static fn(string $key):string => language_translate('system_backup',$key,$key);
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try {
        if(($_POST['action']??'')!=='download' || ($_POST['acknowledge']??'')!=='yes'){
            throw new RuntimeException($label('confirm_required'));
        }
        if(empty($_SERVER['HTTPS']) || strtolower((string)$_SERVER['HTTPS'])==='off'){
            if(strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO']??''))!=='https'){
                throw new RuntimeException($label('https_only'));
            }
        }
        $state=hrm_backup_preflight($pdo);
        hrm_backup_download($state,$pdo);
    }catch(Throwable $ex){
        error_log('HRM manual backup failed: '.$ex->getMessage());
        $error=$ex->getMessage();
    }
}
require __DIR__.'/_layout.php';
admin_begin('system_backup_label','system_backup');
?>
<div class="admin-content hrm-backup-page"><section class="admin-card">
    <h1>🗃️ <?=e($label('title'))?></h1>
    <p><?=e($label('description'))?></p>
    <?php if($error):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;?>
    <div class="unified-message" style="padding:14px;line-height:1.7">
        <strong><?=e($label('includes_title'))?></strong>
        <p><?=e($label('includes'))?></p>
        <p><?=e($label('excludes'))?></p>
    </div>
    <p class="msg-err" style="margin-top:16px"><?=e($label('warning'))?></p>
    <form method="post" class="admin-form" style="margin-top:18px">
        <?=csrf_field()?><input type="hidden" name="action" value="download">
        <label style="display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="acknowledge" value="yes" required style="min-width:18px;width:18px;margin-top:3px">
        <span><?=e($label('acknowledge'))?></span></label>
        <button type="submit" class="button-main">⬇ <?=e($label('download'))?></button>
    </form>
    <p class="muted" style="margin-top:16px"><?=e($label('limitations'))?></p>
    <p><a href="<?=e(module_url('admin','system_update'))?>">← <?=e(t('system_update'))?></a></p>
</section></div>
<?php admin_end(); ?>
