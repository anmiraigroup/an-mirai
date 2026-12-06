<?php
/** Member overview. The original quiz_set_attempts timestamp is created_at, not submitted_at. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();

require_once __DIR__.'/../lib/v094_compat.php';
menu_require_role('public');
$u=must_login();
require_once __DIR__.'/../lib/login_history.php';
require_once __DIR__.'/../lib/member_accounts.php';
hrm_login_history_record_once($u); $person=null;$attempts=[];$memberNotice='';
try {
    if(!empty($u['employee_id'])) {
        $s=db()->prepare('SELECT e.employee_code,e.full_name,e.visa_type,e.visa_expiry,c.name AS company_name FROM mg_employees e LEFT JOIN mg_companies c ON c.id=e.company_id WHERE e.id=?');
        $s->execute([(int)$u['employee_id']]);$person=$s->fetch();
    }
} catch(Throwable $ex) {
    error_log('HRM member details: '.$ex->getMessage());
    $memberNotice=t('member_data_unavailable');
}
v094_site_head(t('nav_member'));v0922_site_nav();
?>
<link rel="stylesheet" href="<?=e(url('assets/member-portal.css?v=0980'))?>">
<main class="wrap member-home"><header class="esco-public-page-header member-welcome"><div><h1><?=e(t('nav_member'))?></h1><p><?=e(t('hello'))?>, <strong><?=e($u['display_name']??$u['username'])?></strong></p></div></header>
<?php if($memberNotice):?><p class="alert"><?=e($memberNotice)?></p><?php endif;?>
<div class="cards"><div class="tile"><h2><?=e(t('my_details'))?></h2><?php if($person):?><p><b><?=e($person['full_name'])?></b> · <?=e($person['employee_code'])?></p><p><?=e($person['company_name']??'—')?></p><p><?=e($person['visa_type']??'—')?> · <?=e($person['visa_expiry']??'—')?></p><?php else:?><p class="muted"><?=e(t('employee_unlinked'))?></p><?php endif;?></div>
<a class="tile" href="<?=e(url('modules/change_password.php'))?>"><h2><?=e(lang()==='ja'?'パスワード変更':'Đổi mật khẩu')?></h2><p><?=e(lang()==='ja'?'ログインパスワードを更新':'Cập nhật mật khẩu tài khoản')?> →</p></a>
<?php if(isset(menu_items('public',true,true)['quiz'])):?><a class="tile" href="<?=e(module_url('public','quiz'))?>"><h2><?=e(t('nav_quiz'))?></h2><p><?=e(t('exam_desc'))?></p></a><?php endif;?>
<?php if(isset(menu_items('public',true,true)['contact'])):?><a class="tile" href="<?=e(module_url('public','contact'))?>"><h2><?=e(t('nav_contact'))?></h2><p><?=e(t('contact_desc'))?></p></a><?php endif;?></div>
</main>
<?php site_end(); ?>
