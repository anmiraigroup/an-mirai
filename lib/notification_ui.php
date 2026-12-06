<?php
declare(strict_types=1);

function esco_notification_widget_html(string $audience):string {
    $audience=$audience==='admin'?'admin':'member';
    $vi=lang()!=='ja';
    $label=$vi?'Thông báo':'通知';
    $csrf=(string)($_SESSION['csrf']??'');
    return '<div class="esco-notification" data-notification-widget data-audience="'.e($audience).'" data-endpoint="'.e(url('modules/notifications.php')).'" data-csrf="'.e($csrf).'">'
        .'<button type="button" class="esco-notification-trigger" aria-label="'.e($label).'" title="'.e($label).'" aria-expanded="false" aria-controls="escoNotificationPanel">'
        .'<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg><span class="esco-notification-count" hidden></span></button>'
        .'<section class="esco-notification-panel" id="escoNotificationPanel" hidden><header><strong>'.e($label).'</strong><span class="esco-notification-panel-count"></span></header><div class="esco-notification-list" aria-live="polite"><p class="esco-notification-empty">'.e($vi?'Đang tải thông báo…':'通知を読み込み中…').'</p></div></section></div>';
}
