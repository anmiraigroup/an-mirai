<?php
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();

require_once __DIR__.'/../lib/v094_compat.php';
menu_require_role('public');
$me=must_login();
require_once __DIR__.'/../lib/attempt_print.php';
hrm_attempt_print_page(db(),(int)$me['id']);
