<?php
declare(strict_types=1);
/** Backward-compatible admin names; new code should use the shared esco_ui_* helpers. */
require_once __DIR__.'/ui_components.php';

function esco_admin_component_classes(string ...$classes):string { return esco_ui_classes(...$classes); }
function esco_admin_page_header(string $title,string $description='',string $actionsHtml=''):void { esco_ui_page_header($title,$description,$actionsHtml); }
function esco_admin_card_open(string $title='',string $description='',string $class=''):void { esco_ui_card_open($title,$description,$class); }
function esco_admin_card_close():void { esco_ui_card_close(); }
function esco_admin_toolbar_open(string $class=''):void { esco_ui_toolbar_open($class); }
function esco_admin_toolbar_close():void { esco_ui_toolbar_close(); }
function esco_admin_alert(string $message,string $variant='info'):void { esco_ui_alert($message,$variant); }
function esco_admin_badge(string $label,string $variant='neutral'):void { esco_ui_badge($label,$variant); }
function esco_admin_empty_state(string $title,string $description=''):void { esco_ui_empty_state($title,$description); }
function esco_admin_stat(string $label,string|int $value,string $href='',string $description=''):void { esco_ui_stat($label,$value,$href,$description); }
