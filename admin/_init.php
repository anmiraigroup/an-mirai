<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/v094_compat.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
// Super Mod is allowed into the Admin area; module-specific restrictions below
// still decide which individual pages are available to each role.
$admin=must_login();
if(!in_array((string)($admin['role']??''),['admin','super_mod','mod','staff'],true)){http_response_code(403);exit(e(t('access_denied')));}
require_once __DIR__.'/../lib/login_history.php';
hrm_login_history_record_once($admin);
menu_require_role('admin');
$pdo=db();
