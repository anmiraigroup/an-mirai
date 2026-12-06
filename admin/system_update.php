<?php
/** @esco-module - Controlled ZIP updates; Admin only. */
require __DIR__.'/_init.php';must_superadmin();
require_once __DIR__.'/../lib/update_packages.php';
$error='';$message='';$package=null;$pending='';
$zipSupport=class_exists('PharData');
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try {
        $action=(string)($_POST['action']??'');
        if($action==='upload'){
            if(!$zipSupport)throw new RuntimeException(t('update_zip_missing'));
            $file=$_FILES['package']??null;
            if(!is_array($file) || (int)($file['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']))throw new RuntimeException('ZIP upload failed (server upload limit / connection).');
            $original=(string)$file['name'];
            if(!preg_match('/\.zip$/i',$original) || (int)$file['size']>5*1024*1024)throw new RuntimeException('Only ZIP files up to 5 MB are accepted.');
            $pending=update_pending_file();
            if(!move_uploaded_file($file['tmp_name'],$pending))throw new RuntimeException('Storage upload failed.');
            try{$package=update_inspect($pending);}catch(Throwable $ex){@unlink($pending);throw $ex;}
            $message=t('update_ready');
        }elseif($action==='github'){
            if(!$zipSupport)throw new RuntimeException(t('update_zip_missing'));
            $pending=update_pending_file();if(is_file($pending))@unlink($pending);
            $package=update_fetch_github_package($pending,(string)($_POST['github_token']??''));
            $message=t('update_ready');
        }elseif($action==='install'){
            if(!isset($_POST['confirm'])||$_POST['confirm']!=='1')throw new RuntimeException(t('update_confirm'));
            $pending=update_pending_file();$package=update_inspect($pending);
            $result=update_deploy($pending,$package);
            if(!empty($_POST['delete_temp'])) @unlink($pending);
            $package=null;
            $message=t('update_success').' '. $result['version'].' ('. $result['count'].' files, backup: '. $result['backup'].')';
        }elseif($action==='cleanup'){
            $pending=update_pending_file();
            if(is_file($pending))@unlink($pending);
            $package=null;
            $message=t('update_cleanup_done');
        }else throw new RuntimeException(t('invalid_data'));
    }catch(Throwable $ex){error_log('ESCO update: '.$ex->getMessage());$error=$ex->getMessage();}
}
if($zipSupport){
    try{$pending=update_pending_file();if(is_file($pending) && !$package)$package=update_inspect($pending);}catch(Throwable $ex){$package=null;}
}
require __DIR__.'/_layout.php';admin_begin('system_update','system_update'); ?>
<div class="admin-content"><section class="admin-card"><h1><?=e(t('system_update'))?></h1>
<p><?=e(t('update_intro'))?></p><p><strong><?=e(t('update_version'))?>: <?=e(hrm_version())?></strong></p>
<?php if($message):?><p class="unified-message ok"><?=e($message)?></p><?php endif;?>
<?php if($error):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;?>
<?php if(!$zipSupport):?><p class="msg-err"><?=e(t('update_zip_missing'))?></p>
<?php else: ?>
<form class="admin-form" method="post" enctype="multipart/form-data"><?=csrf_field()?>
<input type="hidden" name="action" value="upload"><label><?=e(t('update_zip'))?><input type="file" name="package" accept=".zip,application/zip" required></label>
<button type="submit" class="button-main"><?=e(t('upload_package'))?></button></form>
<hr><h2>Lấy bản cập nhật từ GitHub</h2>
<p>Kiểm tra GitHub Release mới nhất của AnMirai và tải gói ZIP qua bước kiểm tra SHA-256 hiện có.</p>
<form class="admin-form" method="post"><?=csrf_field()?>
<input type="hidden" name="action" value="github"><label>GitHub token <span class="muted">(để trống nếu repo công khai; chỉ cần khi repo riêng tư)</span><input type="password" name="github_token" autocomplete="new-password" maxlength="500"></label>
<p class="muted">Repo: anmiraigroup/an-mirai · Release cần đính kèm tệp AnMirai-Update-x.y.z.zip. Token chỉ dùng cho lần kiểm tra này, không được lưu.</p>
<button type="submit" class="button-main">Kiểm tra và tải bản mới</button></form>
<?php if($package):?><hr><h2><?=e(t('update_ready'))?></h2>
<p><strong><?=e($package['manifest']['version'])?></strong> — <?=count($package['files'])?> files</p>
<div class="table-scroll"><table class="hrm-table"><thead><tr><th>File</th><th>SHA-256</th></tr></thead><tbody>
<?php foreach($package['files'] as $path=>$hash):?><tr><td><code><?=e($path)?></code></td><td><code><?=e(substr($hash,0,16))?>…</code></td></tr><?php endforeach;?></tbody></table></div>
<p class="msg-err"><?=e(t('update_unauthenticated'))?></p>
<?php if(!empty($package['manifest']['migrations'])):?><p class="msg-err">MySQL: <?=count($package['manifest']['migrations'])?> migration(s). <?=e(t('update_confirm'))?></p><?php endif;?>
<form method="post" class="admin-form"><?=csrf_field()?><input type="hidden" name="action" value="install">
<label><input type="checkbox" name="confirm" value="1" required> <?=e(t('update_confirm'))?></label>
<label><input type="checkbox" name="delete_temp" value="1" checked> <?=e(t('update_delete_temp'))?></label>
<button type="submit" class="button-main"><?=e(t('install_package'))?></button></form>
<form method="post" style="margin-top:12px"><?=csrf_field()?><input type="hidden" name="action" value="cleanup"><button type="submit" class="button-plain"><?=e(t('update_cleanup'))?></button></form>
<?php endif;endif;?><p class="muted"><?=e(t('update_support'))?></p>
</section></div><?php admin_end(); ?>
