<?php
/** @esco-module - Site settings; only Admin. */
require __DIR__.'/_init.php';must_superadmin();
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try {
        $name=trim((string)($_POST['site_name']??''));
        if($name==='' || char_len($name)>90 || preg_match('/[<>\x00-\x1f]/u',$name))
            throw new RuntimeException(t('invalid_data'));
        hrm_set_setting('site_name',$name);
        go_module('admin','general_settings',['ok'=>1]);
    } catch(Throwable $ex){error_log('settings save: '.$ex->getMessage());$error=t('save_failed');}
}
require __DIR__.'/_layout.php';admin_begin('general_settings','general_settings'); ?>
<div class="admin-content"><section class="admin-card">
<h1><?=e(t('general_settings'))?></h1><p class="muted"><?=e(t('site_name_hint'))?></p>
<?php if($error):?><p class="msg-err"><?=e($error)?></p><?php endif; ?>
<?php result_message('saved'); ?>
<form class="admin-form" method="post"><?=csrf_field()?>
<label><?=e(t('site_name_label'))?><input name="site_name" type="text" maxlength="90" required value="<?=e(site_name())?>"></label>
<button class="button-main" type="submit"><?=e(t('save'))?></button></form></section></div>
<?php admin_end(); ?>
