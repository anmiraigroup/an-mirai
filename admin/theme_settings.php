<?php
/** @esco-module — Default appearance; Admin only. */
require __DIR__.'/_init.php';must_superadmin();
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try {
        $theme=(string)($_POST['theme_default']??'');
        if(!array_key_exists($theme,cms_theme_options())||$theme==='system')throw new RuntimeException(t('invalid_data'));
        hrm_set_setting('theme_default',$theme);
        go_module('admin','theme_settings',['ok'=>1]);
    }catch(Throwable $ex){error_log('ESCO theme default settings: '.$ex->getMessage());$error=t('save_failed');}
}
$current=site_setting('theme_default','light');
require __DIR__.'/_layout.php';admin_begin('theme_default_label','theme_settings'); ?>
<div class="admin-content"><section class="admin-card">
<h1><?=e(t('theme_default_label'))?></h1>
<p class="muted"><?=e(t('theme_default_hint'))?></p>
<?php if($error):?><p class="msg-err"><?=e($error)?></p><?php endif;result_message('saved'); ?>
<form class="admin-form" method="post"><?=csrf_field()?>
<label><?=e(t('theme_default_label'))?><select name="theme_default"><?php foreach(cms_theme_options() as $value=>$labels):if($value==='system')continue;?><option value="<?=e($value)?>" <?=$current===$value?'selected':''?>><?=e($labels[lang()==='ja'?1:0])?></option><?php endforeach;?></select></label><button class="button-main" type="submit"><?=e(t('save'))?></button></form>
<p class="muted"><?=e(t('my_theme'))?>: <?=e(t('theme_follow_system'))?></p>
</section></div>
<?php admin_end(); ?>
