<?php
require_once __DIR__.'/ui_components.php';
/**
 * v0.9.4 compatibility service for the protected v0.9.3 core.php.
 * This adapter intentionally DOES NOT replace protected files or weaken the
 * Admin ZIP updater's allowed-path checks. A later maintenance release can
 * consolidate these helpers into core.php using a trusted offline process.
 */

/** Wood theme override: protected core.php has a fixed three-choice list. */
if (!function_exists('hrm_effective_preference')) {
 function hrm_effective_preference():string {
  $u=user();if(!$u)return 'system';
  try{$s=db()->prepare('SELECT theme FROM mg_user_preferences WHERE user_id=?');$s->execute([(int)$u['id']]);$v=(string)($s->fetchColumn()?:'system');return in_array($v,['system','light','dark','wood','sky','pink','classic','sunset','anmirai'],true)?$v:'system';}
  catch(Throwable $e){return 'system';}
 }
}
if (!function_exists('hrm_effective_theme')) {
 function hrm_effective_theme():string {
  $value=hrm_effective_preference();
  if($value!=='system')return $value;
  $default=site_setting('theme_default','light');
  return in_array($default,['system','light','dark','wood','sky','pink','classic','sunset','anmirai'],true)?$default:'light';
 }
}

if (!function_exists('hrm_normalize_role')) {
    function hrm_normalize_role(string $role):string {
        return match($role) {'staff'=>'mod','member'=>'user', default=>$role};
    }
}
if (!function_exists('hrm_roles_ready')) {
    function hrm_roles_ready():bool {
        try {
            $row=db()->query("SHOW COLUMNS FROM mg_users LIKE 'role'")->fetch();
            $type=strtolower((string)($row['Type']??''));
            if(!str_contains($type,"'admin'") || !str_contains($type,"'mod'") || !str_contains($type,"'user'")
                || str_contains($type,"'staff'") || str_contains($type,"'member'"))return false;
            if(str_contains($type,"'super_mod'"))return true;
            if(!str_starts_with($type,'enum('))return false;
            // Safe additive role migration: current values remain unchanged and the existing default is preserved.
            db()->exec("ALTER TABLE mg_users MODIFY COLUMN role ENUM('admin','super_mod','mod','user') NOT NULL DEFAULT 'user'");
            $updated=db()->query("SHOW COLUMNS FROM mg_users LIKE 'role'")->fetch();
            return str_contains(strtolower((string)($updated['Type']??'')),"'super_mod'");
        } catch(Throwable $ex) {return false;}
    }
}
if (!function_exists('hrm_ensure_theme_schema')) {
    function hrm_ensure_theme_schema():void {
        db()->exec("CREATE TABLE IF NOT EXISTS mg_user_preferences (
            user_id INT UNSIGNED NOT NULL PRIMARY KEY,
            theme VARCHAR(12) NOT NULL DEFAULT 'system',
            display_mode VARCHAR(12) NOT NULL DEFAULT 'system',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $column=db()->query("SHOW COLUMNS FROM mg_user_preferences LIKE 'display_mode'")->fetch();
        if(!$column)db()->exec("ALTER TABLE mg_user_preferences ADD COLUMN display_mode VARCHAR(12) NOT NULL DEFAULT 'system' AFTER theme");
    }
}
if (!function_exists('hrm_theme_preference')) {
    function hrm_theme_preference():string {
        $u=user();
        if(!$u || !in_array(hrm_normalize_role((string)($u['role']??'')),['admin','super_mod','mod'],true))return 'system';
        try {
            $stmt=db()->prepare('SELECT theme FROM mg_user_preferences WHERE user_id=?');
            $stmt->execute([(int)$u['id']]);
            $theme=(string)($stmt->fetchColumn()?:'system');
            return in_array($theme,['system','light','dark','wood','sky','pink','classic','sunset','anmirai'],true)?$theme:'system';
        }catch(Throwable $ex){return 'system';}
    }
}
if (!function_exists('hrm_display_mode_preference')) {
    function hrm_display_mode_preference():string {
        $u=user();
        if(!$u || !in_array(hrm_normalize_role((string)($u['role']??'')),['admin','super_mod','mod'],true))return 'system';
        try {
            hrm_ensure_theme_schema();
            $stmt=db()->prepare('SELECT display_mode FROM mg_user_preferences WHERE user_id=?');
            $stmt->execute([(int)$u['id']]);
            $mode=(string)($stmt->fetchColumn()?:'system');
            return in_array($mode,['system','mobile','tablet','desktop'],true)?$mode:'system';
        }catch(Throwable $ex){return 'system';}
    }
}
if (!function_exists('hrm_theme')) {
    function hrm_theme():string {
        $default=site_setting('theme_default','light');
        if(!in_array($default,['system','light','dark','wood','sky','pink','classic','sunset','anmirai'],true))$default='light';
        $personal=hrm_theme_preference();
        return $personal==='system'?$default:$personal;
    }
}
if (!function_exists('hrm_theme_css')) {
    function hrm_theme_css():string {
        $css='<link rel="stylesheet" href="'.e(url('assets/theme-v094.css')).'"><link rel="stylesheet" href="'.e(url('assets/theme-classic.css?v=1192')).'">'; if(hrm_effective_theme()==='anmirai')$css.='<link rel="stylesheet" href="'.e(url('assets/admin-theme-anmirai.css?v=3')).'">'; return $css;
    }
}
/** Use on public modules whose existing core.php site_head cannot be rewritten by the built-in updater. */
if (!function_exists('v094_site_head')) {
    function v094_site_head(string $title):void {
        ob_start();
        site_head($title);
        $baseHead=(string)ob_get_clean();
        $ja=lang()==='ja';
        $seoTitle=trim(site_setting($ja?'seo_title_ja':'seo_title_vi',''));
        if($seoTitle==='')$seoTitle=site_name();
        $documentTitle=$title!==''&&$title!==$seoTitle?$title.' | '.$seoTitle:$seoTitle;
        $seoDescription=trim(site_setting($ja?'seo_description_ja':'seo_description_vi',''));
        $seoKeywords=trim(site_setting($ja?'seo_keywords_ja':'seo_keywords_vi',''));
        $seoDescription=$seoDescription!==''?$seoDescription:($ja?'日本で働くベトナム人材を支援するESCOの情報サイトです。':'ESCO hỗ trợ nghiệp đoàn và người lao động Việt Nam tại Nhật Bản.');
        $baseHead=preg_replace('~<title>.*?</title>~is','<title>'.e($documentTitle).'</title>',$baseHead,1)??$baseHead;
        $meta='<meta name="description" content="'.e($seoDescription).'">';
        if($seoKeywords!=='')$meta.='<meta name="keywords" content="'.e($seoKeywords).'">';
        $meta.='<meta property="og:site_name" content="'.e(site_name()).'"><meta property="og:title" content="'.e($title).'"><meta property="og:description" content="'.e($seoDescription).'"><meta property="og:type" content="website"><meta name="twitter:card" content="summary">';
        $componentsCss='<link rel="stylesheet" href="'.e(url('assets/public-components.css?v=1170')).'">';
        $headEnd=strpos($baseHead,'</head>');
        if($headEnd!==false)$baseHead=substr_replace($baseHead,$meta.$componentsCss,$headEnd,0);else $baseHead=$meta.$componentsCss.$baseHead;
        echo $baseHead;
        $theme=json_encode(hrm_effective_theme(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS);
        echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.7.1/dist/css/tabler.min.css">'.hrm_theme_css().'<link rel="stylesheet" href="'.e(url('assets/quiz-v094.css')).'">';
        echo '<script>document.documentElement.setAttribute("data-theme",'.$theme.');</script>';
        echo '<link rel="stylesheet" href="'.e(url('assets/site-options.css?v=0975')).'"><link rel="stylesheet" href="'.e(url('assets/public-display-mode.css?v=1250')).'"><link rel="stylesheet" href="'.e(url('assets/theme-sunset.css?v=279')).'"><link rel="stylesheet" href="'.e(url('assets/esco-ui.css?v=1')).'"><script src="'.e(url('assets/site-options.js?v=0975')).'"></script><script src="'.e(url('assets/public-display-mode.js?v=1250')).'" defer></script>'; 
    }
}

/** v0.9.22 public brand: avoid modifying the protected core.php router. */
if (!function_exists('v0922_site_nav')) {
    function v0922_site_nav():void {
        ob_start();
        try {
            site_nav();
            $header=(string)ob_get_clean();
        } catch(Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
        // Remove only a decorative marker immediately inside the brand link.
        $clean=preg_replace('~(<a class="brand"[^>]*>)\s*[●・]\s*~u', '$1', $header, 1);
        $html=$clean===null?$header:$clean;
        $brandLogo='<img class="anmirai-site-logo" src="'.e(url('assets/anmirai-icon.png')).'" alt="">';
        $html=preg_replace('~(<a class="brand"[^>]*>)~','$1'.$brandLogo,$html,1)??$html;
        // Add a real accessible overflow popover without replacing protected core.php.
        $html=str_replace('<nav class="portal-menu">', '<nav class="portal-menu" id="esco-portal-main" aria-label="'.e(lang()==='ja'?'メインメニュー':'Menu chính').'">', $html);
        $menu='<div class="esco-overflow" id="esco-overflow">'
             .'<button type="button" class="esco-overflow-toggle" id="esco-overflow-toggle" aria-controls="esco-overflow-panel" aria-expanded="false" aria-label="'.e(lang()==='ja'?'その他のメニュー':'Mở menu còn lại').'" title="'.e(lang()==='ja'?'その他のメニュー':'Menu khác').'" hidden><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M5 7h14M5 12h14M5 17h14"/></svg></button>'
             .'<div class="esco-overflow-panel" id="esco-overflow-panel" hidden><div class="esco-overflow-items" id="esco-overflow-items"></div></div></div>';
        $html=str_replace('href="'.e(url('login.php')).'"','href="'.e(url('modules/user_login.php')).'"',$html);
        $html=str_replace('href="'.e(url('logout.php')).'"','href="'.e(url('modules/user_logout.php')).'"',$html);
        $html=str_replace('</nav><div class="links">', '</nav>'.$menu.'<div class="links">', $html);
        $account=user();
        $accountRole=$account?hrm_normalize_role((string)($account['role']??'')):'';
        if($account && in_array($accountRole,['user','admin','super_mod','mod'],true)){
            require_once __DIR__.'/notification_ui.php';
            $name=trim((string)($account['display_name']??''));if($name==='')$name=(string)($account['username']??'');
            $linked=!empty($account['employee_id']);
            $avatar=url($linked?'modules/member_avatar.php':'assets/member-avatar-default.svg');
            $vi=lang()!=='ja';
            $isStaff=in_array($accountRole,['admin','super_mod','mod'],true);
            $profileUrl=$isStaff?url('admin/my_account.php'):module_url('public','member');
            $passwordUrl=$isStaff?url('admin/my_account.php#password'):url('modules/change_password.php');
            $logoutUrl=$isStaff?url('admin/logout.php'):url('modules/user_logout.php');
            $accountHtml='<div class="links esco-member-account">'.esco_notification_widget_html($isStaff?'admin':'member').'<details class="esco-member-account-menu">'
                .'<summary class="esco-member-account-trigger"><img class="esco-member-avatar" src="'.e($avatar).'" alt=""><span class="esco-member-account-name">'.e($name).'</span><span class="esco-member-account-caret" aria-hidden="true">▾</span></summary>'
                .'<div class="esco-member-account-panel"><div class="esco-member-account-heading">'.e($name).'</div>'
                .'<div class="esco-member-language"><div class="esco-member-language-options" role="group" aria-label="'.e($vi?'Chọn ngôn ngữ':'言語を選択').'">';
            foreach(available_langs() as $code=>$metadata){
                $flagFile=__DIR__.'/../assets/flags/'.$code.'.svg';
                $flag=is_file($flagFile)?'<img src="'.e(url('assets/flags/'.$code.'.svg')).'" alt="">':e((string)$metadata['flag']);
                $accountHtml.='<a href="'.e(current_lang_link($code)).'" title="'.e((string)$metadata['label']).'" aria-label="'.e((string)$metadata['label']).'" '.($code===lang()?'aria-current="true"':'').'>'.$flag.'</a>';
            }
            $accountHtml.='</div></div>';
            if($isStaff)$accountHtml.='<a class="esco-member-account-link esco-member-admin-link" href="'.e(module_url('admin','dashboard')).'"><span aria-hidden="true">▦</span>'.e($vi?'Quản trị hệ thống':'管理画面').'</a>';
            $accountHtml.='<a class="esco-member-account-link" href="'.e($profileUrl).'"><span aria-hidden="true">♙</span>'.e($vi?'Thông tin của tôi':'マイページ').'</a>'
                .'<a class="esco-member-account-link" href="'.e($passwordUrl).'"><span aria-hidden="true">⌑</span>'.e($vi?'Đổi mật khẩu':'パスワード変更').'</a>'
                .'<a class="esco-member-account-link esco-member-account-logout" href="'.e($logoutUrl).'"><span aria-hidden="true">↪</span>'.e(t('logout')).'</a></div></details></div>';
            $updated=preg_replace('~<div class="links">.*?</header>~s',$accountHtml.'</header>',$html,1);
            if($updated!==null)$html=$updated;
        }
        echo '<link rel="stylesheet" href="'.e(url('assets/extra.css')).'?v=0331"><link rel="stylesheet" href="'.e(url('assets/tabler-esco.css')).'?v=0929"><link rel="stylesheet" href="'.e(url('assets/member-account-menu.css?v=1')).'"><link rel="stylesheet" href="'.e(url('assets/notifications.css?v=280')).'">'.$html.'<script>document.body.classList.add("esco-tabler-public");document.addEventListener("click",function(e){document.querySelectorAll(".esco-member-account-menu[open]").forEach(function(d){if(!d.contains(e.target))d.open=false})});document.addEventListener("keydown",function(e){if(e.key==="Escape")document.querySelectorAll(".esco-member-account-menu[open]").forEach(function(d){d.open=false})});</script><script src="'.e(url('assets/portal-overflow.js')).'?v=0923" defer></script><script src="'.e(url('assets/notifications.js?v=277')).'" defer></script>';
    }
}
