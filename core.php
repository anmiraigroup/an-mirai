<?php
declare(strict_types=1);
// Shared foundation: one session, one CSRF policy, one URL builder, one translator.
$externalConfig = getenv('ESCO_CMS_CONFIG');
if (is_string($externalConfig) && trim($externalConfig) !== '') {
    $configFile = trim($externalConfig);
} else {
    $parentConfig = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
    $configFile = is_file($parentConfig) ? $parentConfig : __DIR__ . '/config.php';
}
if (!is_file($configFile)) { http_response_code(503); exit('config.php is missing.'); }
$config = require $configFile;
if (!is_array($config)) { http_response_code(503); exit('Invalid config.php'); }
date_default_timezone_set($config['app_timezone'] ?? 'Asia/Tokyo');
if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    session_set_cookie_params(['lifetime'=>0, 'path'=>'/', 'secure'=>$https, 'httponly'=>true, 'samesite'=>'Lax']);
    if (!session_start()) { http_response_code(503); exit('Unable to initialize PHP session.'); }
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: private, no-store, max-age=0');
require_once __DIR__ . '/lib/security_hardening.php';
hrm_security_harden_directories();
if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
function char_len(string $s):int { if(function_exists('mb_strlen'))return mb_strlen($s);if(function_exists('iconv_strlen'))return (int)iconv_strlen($s,'UTF-8');return strlen($s); }
function e(mixed $x):string { return htmlspecialchars((string)$x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function app_base():string {
    $script = str_replace('\\','/',(string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = dirname($script);
    if (preg_match('~/(admin|modules)$~', $dir)) $dir = dirname($dir);
    return rtrim($dir === '.' ? '/' : $dir, '/') . '/';
}
function url(string $path = ''):string { return app_base() . ltrim($path, '/'); }
function go(string $path):never { header('Location: '.url($path), true, 303); exit; }
function user():?array { return is_array($_SESSION['user']??null) ? $_SESSION['user'] : null; }
function can_manage_data():bool { return in_array(user()['role']??'', ['admin','super_mod','mod','staff'], true); }
function must_login():array {
    $u=user(); if(!$u) go('login.php');
    // Re-check active status and role on protected requests, so permission changes take effect.
    try {
        $s=db()->prepare('SELECT id,username,display_name,role,employee_id,is_active FROM mg_users WHERE id=? LIMIT 1');
        $s->execute([(int)$u['id']]);$fresh=$s->fetch();
        if(!$fresh || !(int)$fresh['is_active']){unset($_SESSION['user']);go('login.php');}
        unset($fresh['is_active']);$_SESSION['user']=$fresh;return $fresh;
    }catch(Throwable $ex){error_log('HRM session validation: '.$ex->getMessage());http_response_code(503);exit(e(t('server_error')));}
}
function must_admin():array { $u=must_login(); if(!can_manage_data()) { http_response_code(403); exit(e(t('access_denied'))); } return $u; }
function must_superadmin():array { $u=must_login(); if($u['role']!=='admin'){http_response_code(403);exit(e(t('access_denied')));}return $u; }
function db():PDO {
    global $config; static $pdo;
    if (!$pdo) $pdo = new PDO('mysql:host='.$config['db_host'].';dbname='.$config['db_name'].';charset=utf8mb4',
        $config['db_user'], $config['db_pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    return $pdo;
}

/** Shared brand config. Existing installations work before the settings table is installed. */
function site_setting(string $name, string $fallback=''):string {
    static $cache=[];
    if(array_key_exists($name,$cache)) return $cache[$name];
    try {
        $stmt=db()->prepare('SELECT setting_value FROM mg_app_settings WHERE setting_key=? LIMIT 1');
        $stmt->execute([$name]);$value=$stmt->fetchColumn();
        if($value!==false) return $cache[$name]=(string)$value;
    } catch(Throwable $ex) { /* Initial installation does not yet have the table. */ }
    return $cache[$name]=$fallback;
}
$configuredTimezone=site_setting('app_timezone',(string)($config['app_timezone']??'Asia/Tokyo'));
try { $configuredZone=new DateTimeZone($configuredTimezone); date_default_timezone_set($configuredTimezone); db()->exec('SET time_zone = '.db()->quote((new DateTimeImmutable('now',$configuredZone))->format('P'))); }
catch (Throwable $ex) { date_default_timezone_set('Asia/Tokyo'); }
require_once __DIR__.'/lib/date_display.php';
function hrm_ensure_settings():void {
    db()->exec('CREATE TABLE IF NOT EXISTS mg_app_settings (
        setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
        setting_value TEXT NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}
function hrm_set_setting(string $key,string $value):void {
    hrm_ensure_settings();
    db()->prepare('INSERT INTO mg_app_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute([$key,$value]);
}
function site_name():string { return site_setting('site_name','AnMirai'); }
function hrm_version():string { return site_setting('app_version','0.9.3'); }
function cms_footer_text(string $area):string {
    $area=$area==='admin'?'admin':'public';$ja=lang()==='ja';
    $default=$area==='admin'
        ?($ja?'{year} AnMirai · 試験版':'{year} AnMirai · Bản thử nghiệm')
        :($ja?'© {year} {site_name} · 試験版：架空のデータのみ使用してください。':'© {year} {site_name} · Bản thử nghiệm — chỉ sử dụng dữ liệu giả');
    $key='footer_'.$area.'_'.($ja?'ja':'vi');
    $value=site_setting($key,$default);
    return strtr($value,['{year}'=>date('Y'),'{site_name}'=>site_name()]);
}

require_once __DIR__.'/lib/language_service.php';
function available_langs():array {
    $languages=[];foreach(language_all_languages(false) as $code=>$row)$languages[$code]=['flag'=>$row['flag'],'label'=>$row['native_name']??$row['name']];return $languages;
}
function lang():string {return language_current_code();}
function t(string $key,array $vars=[]):string {
    if(str_contains($key,'.')){[$module,$message]=explode('.',$key,2);if(language_module_valid($module))return language_translate($module,$message,$key,null,$vars);}
    return language_translate('core',$key,$key,null,$vars);
}
function csrf_field():string { return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">'; }
function verify_csrf():void {
    $got=$_POST['csrf']??null;
    if(!is_string($got)||!hash_equals($_SESSION['csrf']??'', $got)) {
        http_response_code(419);
        echo '<!doctype html><meta charset="utf-8"><title>'.e(t('session_expired')).'</title><main style="font:16px system-ui;max-width:600px;margin:70px auto"><h1>'.e(t('session_expired')).'</h1><p>'.e(t('session_reload')).'</p><a href="'.e(url('login.php')).'">'.e(t('login')).'</a></main>';exit;
    }
}
function current_lang_link(string $code):string {
    $current=menu_current_area_slug();
    $query=$_GET;unset($query['csrf']);$query['lang']=$code;
    if($current) return module_url($current[0],$current[1],$query);
    $file=basename((string)($_SERVER['SCRIPT_NAME']??'index.php'));
    return url(in_array($file,['login.php','index.php'],true)?$file:'index.php').'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
}
function flags():void {
    echo '<div class="language-flags" aria-label="'.e(t('choose_language')).'">';
    foreach(available_langs() as $code=>$metadata){
        $svg = __DIR__.'/assets/flags/'.$code.'.svg';
        $flag = is_file($svg)
            ? '<img src="'.e(url('assets/flags/'.$code.'.svg')).'" alt="" width="28" height="19">'
            : e($metadata['flag']);
        echo '<a class="flag-link '.($code===lang()?'selected':'').'" href="'.e(current_lang_link($code)).'" title="'.e($metadata['label']).'" aria-label="'.e(t('switch_language',['name'=>$metadata['label']])).'" '.($code===lang()?'aria-current="true"':'').'>'.$flag.'</a>';
    }
    echo '</div>';
}
function site_icon_links():string {return '<link rel="icon" type="image/png" sizes="16x16" href="'.e(url('assets/favicon-16.png')).'"><link rel="icon" type="image/png" sizes="32x32" href="'.e(url('assets/favicon-32.png')).'"><link rel="apple-touch-icon" sizes="180x180" href="'.e(url('assets/apple-touch-icon.png')).'"><link rel="manifest" href="'.e(url('assets/site_manifest.php')).'"><meta name="theme-color" content="#084484"><meta name="application-name" content="AnMirai">';}
function site_head(string $title):void {echo '<!doctype html><html lang="'.e(lang()).'" data-date-format="'.e(cms_display_date_format()).'" data-datetime-format="'.e(cms_display_datetime_format()).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.site_icon_links().'<title>'.e($title).' | '.e(site_name()).'</title><link rel="stylesheet" href="'.e(url('assets/portal.css')).'"><link rel="stylesheet" href="'.e(url('assets/extra.css')).'"></head><body>';}
function site_nav():void {
    echo '<header class="header"><a class="brand" href="'.e(module_url('public','home')).'">● '.e(site_name()).'</a><nav class="portal-menu">';
    menu_render('public');
    echo '</nav><div class="links">';flags();
    if(user()) {
        if(can_manage_data()) echo '<a href="'.e(module_url('admin','dashboard')).'">'.e(t('admin_area')).'</a>';
        echo '<a class="btn small" href="'.e(url('logout.php')).'">'.e(t('logout')).'</a>';
    } else echo '<a class="btn small" href="'.e(url('login.php')).'">'.e(t('login')).'</a>';
    echo '</div></header>';
}
function site_end():void {echo '<footer class="sitefoot">'.e(cms_footer_text('public')).'</footer><script src="'.e(url('assets/date-display.js?v=1')).'" defer></script></body></html>';}
function result_message(string $key):void {if(isset($_GET['ok'])) echo '<p class="unified-message ok">'.e(t($key)).'</p>'; if(isset($_GET['error']))echo '<p class="unified-message error">'.e(t('save_failed')).'</p>';}

require_once __DIR__.'/menu.php';

