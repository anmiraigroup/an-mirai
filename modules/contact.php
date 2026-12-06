<?php
/** User request form and personal conversation status. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();

require_once __DIR__.'/../lib/v094_compat.php';
menu_require_role('public');$u=must_login();$error='';
function contact_label(string $vi,string $ja):string{return lang()==='ja'?$ja:$vi;}
function contact_status(string $s):string{return match($s){'new'=>contact_label('Mới gửi','新規受付'),'in_progress'=>contact_label('Đang xử lý','対応中'),'closed'=>contact_label('Đã hoàn thành','完了'),default=>$s};}
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$subject=trim((string)($_POST['subject']??''));$message=trim((string)($_POST['message']??''));
 if(char_len($subject)<1||char_len($subject)>180||char_len($message)<3||char_len($message)>5000)$error=t('invalid_data');
 else{try{$s=db()->prepare('INSERT INTO mg_contact_tickets(user_id,subject,message) VALUES(?,?,?)');$s->execute([(int)$u['id'],$subject,$message]);go_module('public','contact',['ok'=>1]);}catch(Throwable $ex){error_log('contact send: '.$ex->getMessage());$error=t('save_failed');}}
}
$page=max(1,min(1000,(int)($_GET['page']??1)));
$s=db()->prepare('SELECT COUNT(*) FROM mg_contact_tickets WHERE user_id=?');$s->execute([(int)$u['id']]);$total=(int)$s->fetchColumn();
$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
$s=db()->prepare('SELECT id,subject,message,status,admin_reply,created_at,updated_at FROM mg_contact_tickets WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT 20 OFFSET '.(($page-1)*20));$s->execute([(int)$u['id']]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
v094_site_head(t('nav_contact'));v0922_site_nav();?>
<link rel="stylesheet" href="<?=e(url('assets/contact-esco.css'))?>?v=0951">
<main class="wrap ct-page ct-public">
 <?php esco_ui_page_header(t('nav_contact'),contact_label('Gửi yêu cầu cho ESCO và theo dõi phản hồi tại đây.','ESCOへの連絡依頼と回答状況を確認できます。')); ?>
 <div class="ct-alert ct-notice"><?=e(t('emergency_note'))?></div>
 <?php if($error):?><div class="ct-alert ct-error" role="alert"><?=e($error)?></div><?php endif;?><?php if(isset($_GET['ok'])):?><div class="ct-alert ct-success"><?=e(t('request_sent'))?></div><?php endif;?>
 <section class="ct-card"><h2><?=e(contact_label('Gửi yêu cầu mới','新しい連絡依頼'))?></h2><form method="post" class="ct-form"><?=csrf_field()?><label><?=e(t('title'))?><input name="subject" required maxlength="180" value="<?=e($subject??'')?>" placeholder="<?=e(contact_label('Ví dụ: Hỏi về lịch khám bệnh','例：受診予定について'))?>"></label><label><?=e(t('message'))?><textarea name="message" rows="5" minlength="3" maxlength="5000" required placeholder="<?=e(contact_label('Nhập nội dung cần ESCO hỗ trợ...','ESCOに相談したい内容をご記入ください…'))?>"><?=e($message??'')?></textarea></label><div class="ct-actions"><?php esco_ui_button(t('send_request'),'primary','submit'); ?></div></form></section>
 <section class="ct-card"><div class="ct-head ct-head-inner"><h2><?=e(contact_label('Yêu cầu đã gửi','送信済みの依頼'))?></h2><small><?=e(contact_label('Tổng số','合計'))?>: <?=$total?></small></div>
 <div class="ct-request-list">
 <?php foreach($rows as $r):?><article class="ct-request"><div class="ct-request-top"><div><strong><?=e($r['subject'])?></strong><small>#<?=(int)$r['id']?> · <?=e($r['created_at'])?></small></div><span class="ct-badge ct-<?=e($r['status']==='new'?'new':($r['status']==='closed'?'done':'progress'))?>"><?=e(contact_status($r['status']))?></span></div><p class="ct-message"><?=nl2br(e($r['message']))?></p>
 <?php if(trim((string)($r['admin_reply']??''))!==''):?><div class="ct-reply"><strong><?=e(contact_label('Phản hồi từ ESCO','ESCOからの返信'))?></strong><p><?=nl2br(e($r['admin_reply']))?></p></div><?php else:?><p class="ct-muted"><?=e(contact_label('ESCO chưa phản hồi.','ESCOからの返信待ちです。'))?></p><?php endif;?></article><?php endforeach;?>
 <?php if(!$rows):?><p class="ct-muted"><?=e(contact_label('Chưa có yêu cầu nào.','送信済みの依頼はありません。'))?></p><?php endif;?></div>
 <div class="ct-pager"><small><?=$page?> / <?=$pages?></small><div><?php if($page>1):?><a class="ct-btn ct-small" href="<?=e(module_url('public','contact',['page'=>$page-1]))?>">←</a><?php endif;?><?php if($page<$pages):?><a class="ct-btn ct-small" href="<?=e(module_url('public','contact',['page'=>$page+1]))?>">→</a><?php endif;?></div></div>
 </section>
</main><?php site_end(); ?>
