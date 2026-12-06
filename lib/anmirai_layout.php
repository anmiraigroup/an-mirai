<?php
declare(strict_types=1);

function anmirai_study_apps():array {
    return [
        'courses'=>['Khóa học','◎','Các lộ trình theo cấp độ JLPT và mục tiêu của bạn.'],
        'jlpt'=>['Luyện thi JLPT','♜','Luyện đề và xem lại câu trả lời theo từng kỹ năng.'],
        'exercises'=>['Bài tập','☑','Bài luyện ngắn giúp ghi nhớ kiến thức vừa học.'],
        'vocabulary'=>['Từ vựng','あ','Học từ mới theo cấp độ và chủ đề.'],
        'grammar'=>['Ngữ pháp','文','Nắm cấu trúc câu qua ví dụ thực tế.'],
        'listening'=>['Nghe hiểu','♫','Luyện nghe hội thoại và nội dung theo cấp độ.'],
        'reading'=>['Đọc hiểu','読','Đọc đoạn văn ngắn và luyện nắm ý chính.'],
        'library'=>['Thư viện','▱','Tài liệu và nội dung học tiếng Nhật.'],
        'notebook'=>['Sổ tay','▤','Ghi lại từ, mẫu câu và điều cần nhớ.'],
        'bookmarks'=>['Đánh dấu','☆','Mở nhanh các bài học bạn đã lưu.'],
    ];
}

function anmirai_app_url(string $app):string {
    $allowed=array_keys(anmirai_study_apps());
    if(!in_array($app,$allowed,true))$app='courses';
    return url('modules/study.php?'.http_build_query(['app'=>$app],'','&',PHP_QUERY_RFC3986));
}

function anmirai_icon(string $name):string {
    $paths=[
        'home'=>'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        'course'=>'<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21z"/><path d="M4 5.5v13M8 7h8M8 11h8"/>',
        'jlpt'=>'<path d="M12 3v18M5 7h14M7 7l-4 7h8L7 7Zm10 0-4 7h8l-4-7ZM7 20h10"/>',
        'exercise'=>'<rect x="4" y="3" width="16" height="18" rx="3"/><path d="m8 11 2.5 2.5L16 8M8 17h8"/>',
        'vocab'=>'<path d="M5 5.5A2.5 2.5 0 0 1 7.5 3H20v16H7.5A2.5 2.5 0 0 0 5 21z"/><path d="M5 5.5v13M9 8h7M9 12h7"/>',
        'grammar'=>'<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/>',
        'listen'=>'<path d="M4 13v-2a8 8 0 0 1 16 0v2"/><path d="M4 12H3a2 2 0 0 0-2 2v3a2 2 0 0 0 2 2h2v-7Zm16 0h1a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-2v-7Zm0 7a5 5 0 0 1-5 3h-2"/>',
        'read'=>'<path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v17H6.5A2.5 2.5 0 0 0 4 21z"/><path d="M4 4.5v13M8 7h8M8 11h8M8 15h6"/>',
        'library'=>'<path d="M4 5a2 2 0 0 1 2-2h14v17H6a2 2 0 0 1-2-2z"/><path d="M4 7h16M8 3v4"/>',
        'notebook'=>'<rect x="5" y="3" width="15" height="18" rx="2"/><path d="M9 8h7M9 12h7M9 16h5M3 7h2m-2 5h2m-2 5h2"/>',
        'bookmark'=>'<path d="M6 4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18l-6-4-6 4z"/>',
        'bell'=>'<path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
        'search'=>'<circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.2 4.2"/>',
        'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h2m4 0h2m-8 4h2"/>',
        'arrow'=>'<path d="M5 12h14m-6-6 6 6-6 6"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??$paths['course']).'</svg>';
}

function anmirai_page_start(string $title,string $active):void {
    require_once __DIR__.'/notification_ui.php';
    $apps=anmirai_study_apps();$who=user();$role=$who?(string)($who['role']??''):'';$isStaff=in_array($role,['admin','super_mod','mod','staff'],true);$vi=lang()!=='ja';
    $brandHome=module_url('public','home');$displayName=trim((string)($who['display_name']??''));if($displayName==='')$displayName=(string)($who['username']??'');
    $avatar=$who&&!empty($who['employee_id'])?url('modules/member_avatar.php'):url('assets/member-avatar-default.svg');
    $logout=$isStaff?url('admin/logout.php'):url('modules/user_logout.php');
    $account=$isStaff?url('admin/my_account.php'):module_url('public','member');
    $password=$isStaff?url('admin/my_account.php#password'):url('modules/change_password.php');
    echo '<!doctype html><html lang="'.e(lang()).'" data-date-format="'.e(cms_display_date_format()).'" data-datetime-format="'.e(cms_display_datetime_format()).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#fffaf3"><meta name="description" content="AnMirai — học tiếng Nhật theo lộ trình của riêng bạn."><title>'.e($title).' · '.e(site_name()).'</title>'.site_icon_links().'<link rel="stylesheet" href="'.e(url('assets/portal.css')).'"><link rel="stylesheet" href="'.e(url('assets/anmirai.css?v=2')).'"><link rel="stylesheet" href="'.e(url('assets/anmirai-dashboard.css?v=2')).'"><link rel="stylesheet" href="'.e(url('assets/member-account-menu.css?v=1')).'"><link rel="stylesheet" href="'.e(url('assets/notifications.css?v=280')).'"></head><body class="am-learning-app">';
    echo '<div class="am-app-shell"><aside class="am-sidebar" id="amSidebar"><a class="am-brand" href="'.e($brandHome).'"><span class="am-brand-mark" aria-hidden="true"><img src="'.e(url('assets/anmirai-icon.png')).'" alt=""></span><span><strong>AnMirai</strong><small>ア ン ミ ラ イ</small></span></a>';
    echo '<nav class="am-side-nav" aria-label="'.e($vi?'Điều hướng học tập':'学習メニュー').'">';
    echo '<a class="am-nav-link '.($active==='home'?'is-active':'').'" href="'.e($brandHome).'">'.anmirai_icon('home').'<span>'.e($vi?'Trang chủ':'ホーム').'</span></a>';
    $activeNav=$active==='kana'?'exercises':$active;
    foreach(array_slice($apps,0,8,true) as $key=>$item){$icon=match($key){'courses'=>'course','jlpt'=>'jlpt','exercises'=>'exercise','vocabulary'=>'vocab','grammar'=>'grammar','listening'=>'listen','reading'=>'read','library'=>'library',default=>'course'};$label=$vi?$item[0]:match($key){'courses'=>'コース','jlpt'=>'JLPT対策','exercises'=>'練習問題','vocabulary'=>'語彙','grammar'=>'文法','listening'=>'聴解','reading'=>'読解','library'=>'ライブラリ',default=>$item[0]};echo '<a class="am-nav-link '.($activeNav===$key?'is-active':'').'" href="'.e(anmirai_app_url($key)).'">'.anmirai_icon($icon).'<span>'.e($label).'</span></a>';}
    echo '<div class="am-nav-divider"><span>'.e($vi?'Tiện ích':'ツール').'</span></div>';
    foreach(['notebook','bookmarks'] as $key){$item=$apps[$key];$label=$vi?$item[0]:($key==='notebook'?'ノート':'ブックマーク');echo '<a class="am-nav-link '.($active===$key?'is-active':'').'" href="'.e(anmirai_app_url($key)).'">'.anmirai_icon($key==='notebook'?'notebook':'bookmark').'<span>'.e($label).'</span></a>';}
    echo '</nav><div class="am-sidebar-footer"><span class="am-footer-dot"></span><span>'.e($vi?'Học một chút mỗi ngày':'毎日少しずつ学習').'</span></div></aside><div class="am-main-column">';
    echo '<header class="am-topbar"><button class="am-mobile-menu" type="button" id="amMobileMenu" aria-label="'.e($vi?'Mở menu':'メニューを開く').'" aria-expanded="false">☰</button><a class="am-mobile-brand" href="'.e($brandHome).'" aria-label="AnMirai"><span class="am-brand-mark" aria-hidden="true"><img src="'.e(url('assets/anmirai-icon.png')).'" alt=""></span></a><form class="am-search" role="search" onsubmit="return false">'.anmirai_icon('search').'<input id="amSearch" type="search" placeholder="'.e($vi?'Tìm bài học, từ vựng, ngữ pháp…':'レッスン、語彙、文法を検索…').'" autocomplete="off"><kbd>⌘ K</kbd></form><div class="am-top-actions">';
    if($who){echo '<div class="am-notification-wrap">'.esco_notification_widget_html($isStaff?'admin':'member').'</div><details class="esco-member-account-menu am-account-menu"><summary class="esco-member-account-trigger"><img class="esco-member-avatar" src="'.e($avatar).'" alt=""><span class="esco-member-account-name">'.e($displayName).'</span><span class="esco-member-account-caret" aria-hidden="true">⌄</span></summary><div class="esco-member-account-panel"><div class="esco-member-account-heading">'.e($displayName).'</div><div class="esco-member-language-options" role="group" aria-label="'.e($vi?'Chọn ngôn ngữ':'言語を選択').'">';foreach(available_langs() as $code=>$info){$flagFile=__DIR__.'/../assets/flags/'.$code.'.svg';$flag=is_file($flagFile)?'<img src="'.e(url('assets/flags/'.$code.'.svg')).'" alt="">':e((string)$info['flag']);echo '<a href="'.e(current_lang_link($code)).'" aria-label="'.e($info['label']).'" title="'.e($info['label']).'" '.($code===lang()?'aria-current="true"':'').'>'.$flag.'</a>';}$staffLink=$isStaff?'<a class="esco-member-account-link" href="'.e(module_url('admin','dashboard')).'"><span>▦</span>'.e($vi?'Quản trị hệ thống':'管理画面').'</a>':'';echo '</div>'.$staffLink.'<a class="esco-member-account-link" href="'.e($account).'"><span>♙</span>'.e($vi?'Tài khoản của tôi':'マイアカウント').'</a><a class="esco-member-account-link" href="'.e($password).'"><span>⌑</span>'.e($vi?'Đổi mật khẩu':'パスワード変更').'</a><a class="esco-member-account-link esco-member-account-logout" href="'.e($logout).'"><span>↪</span>'.e(t('logout')).'</a></div></details>';
    }else{echo '<button type="button" class="am-guest-bell" aria-label="'.e($vi?'Đăng nhập để xem thông báo':'ログインして通知を確認').'" title="'.e($vi?'Đăng nhập để xem thông báo':'ログインして通知を確認').'">'.anmirai_icon('bell').'</button><a class="am-login-link" href="'.e(url('modules/user_login.php')).'">'.e($vi?'Đăng nhập':'ログイン').'</a>';}
    echo '</div></header><div class="am-content-wrap">';
}

function anmirai_page_end():void {
    $vi=lang()!=='ja';
    echo '</div><footer class="am-site-footer"><a class="am-footer-brand" href="'.e(module_url('public','home')).'">AnMirai</a><span>日本語を、毎日の一歩から。 · '.e($vi?'Tiếng Nhật, bắt đầu từ một bước mỗi ngày.':'日本語を毎日の一歩から。').'</span><small>© '.date('Y').' AnMirai</small></footer></div></div><div class="am-sidebar-shade" id="amSidebarShade" hidden></div>';
    echo '<script src="'.e(url('assets/am-dashboard.js?v=1')).'" defer></script><script src="'.e(url('assets/date-display.js?v=1')).'" defer></script>';
    if(user())echo '<script src="'.e(url('assets/notifications.js?v=280')).'" defer></script><script>document.addEventListener("click",function(e){document.querySelectorAll(".am-account-menu[open]").forEach(function(d){if(!d.contains(e.target))d.open=false})});document.addEventListener("keydown",function(e){if(e.key==="Escape")document.querySelectorAll(".am-account-menu[open]").forEach(function(d){d.open=false})});</script>';
    echo '</body></html>';
}
