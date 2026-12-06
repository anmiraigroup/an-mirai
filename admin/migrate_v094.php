<?php
/** One-time, administrator-confirmed migration of legacy roles and theme preferences. */
require __DIR__.'/_init.php';must_superadmin();
$error='';$success=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        if((string)($_POST['confirm']??'')!=='yes')throw new RuntimeException(t('invalid_data'));
        if(!hrm_roles_ready()){
            // First expand the ENUM so existing rows are still representable.
            $pdo->exec("ALTER TABLE mg_users MODIFY COLUMN role ENUM('admin','staff','member','mod','user') NOT NULL DEFAULT 'member'");
            $pdo->exec("UPDATE mg_users SET role='mod' WHERE role='staff'");
            $pdo->exec("UPDATE mg_users SET role='user' WHERE role='member'");
            $unknown=$pdo->query("SELECT COUNT(*) FROM mg_users WHERE role NOT IN ('admin','mod','user')")->fetchColumn();
            if((int)$unknown!==0)throw new RuntimeException('Unknown roles exist; cannot reduce ENUM.');
            // Preserve data and finally restrict to the three agreed roles.
            $pdo->exec("ALTER TABLE mg_users MODIFY COLUMN role ENUM('admin','mod','user') NOT NULL DEFAULT 'user'");
        }
        hrm_ensure_theme_schema();
        hrm_ensure_settings();
        if(site_setting('theme_default','')==='')hrm_set_setting('theme_default','light');
        hrm_set_setting('app_version','0.9.4');
        // Existing root-order preference must not override the new sub-menu order.
        try{$pdo->exec("UPDATE mg_menu_visibility SET sort_order=NULL WHERE area='admin' AND slug='users'");}catch(Throwable $e){}
        $success=hrm_roles_ready();
        if(!$success)throw new RuntimeException('Role conversion incomplete.');
    }catch(Throwable $ex){error_log('ESCO 0.9.4 migration: '.$ex->getMessage());$error=$ex->getMessage();}
}
require __DIR__.'/_layout.php';admin_begin('users','users'); ?>
<div class="admin-content"><section class="admin-card">
<h1><?=e(t('run_role_upgrade'))?></h1>
<p><?=e(t('account_role_upgrade'))?></p>
<p><strong>Staff → Mod · Member → User · Admin → Admin</strong></p>
<p><?=hrm_roles_ready()?e(t('saved')):e(t('account_role_upgrade'))?></p>
<?php if($success):?><p class="msg-ok"><?=e(t('saved'))?> — v0.9.4</p><?php endif;?>
<?php if($error):?><p class="msg-err" role="alert"><?=e($error)?></p><?php endif;?>
<?php if(!hrm_roles_ready()):?><form method="post"><?=csrf_field()?><label><input type="checkbox" name="confirm" value="yes" required> <?=e(t('update_confirm'))?></label><p><button class="button-main"><?=e(t('run_role_upgrade'))?></button></p></form><?php endif;?>
<p><a class="button-plain" href="<?=e(module_url('admin','users'))?>">← <?=e(t('users'))?></a></p>
</section></div>
<?php admin_end(); ?>
