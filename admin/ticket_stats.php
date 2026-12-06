<?php
/** Contact requests statistics – visible to Admin / Mod. */
require __DIR__.'/_init.php';
function cts_t(string $vi,string $ja):string{return lang()==='ja'?$ja:$vi;}
function cts_validate(string $date):string{
 if($date===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))return '';
 return checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))?$date:'';
}
$from=cts_validate((string)($_GET['from']??''));$to=cts_validate((string)($_GET['to']??''));
$where=' WHERE 1=1';$args=[];
if($from!==''){$where.=' AND t.created_at>=?';$args[]=$from.' 00:00:00';}
if($to!==''){$where.=' AND t.created_at<?';$args[]=(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d').' 00:00:00';}
function cts_query(PDO $db,string $sql,array $args):array{$stmt=$db->prepare($sql);$stmt->execute($args);return $stmt->fetchAll(PDO::FETCH_ASSOC);}
$base=' FROM mg_contact_tickets t LEFT JOIN mg_users u ON u.id=t.user_id LEFT JOIN mg_employees e ON e.id=u.employee_id LEFT JOIN mg_companies c ON c.id=e.company_id';
$stats=cts_query($pdo,"SELECT t.status,COUNT(*) AS n".$base.$where." GROUP BY t.status",$args);
$count=['new'=>0,'in_progress'=>0,'closed'=>0];foreach($stats as $r)$count[$r['status']]=(int)$r['n'];$total=array_sum($count);
$months=cts_query($pdo,"SELECT DATE_FORMAT(t.created_at,'%Y-%m') AS month,COUNT(*) AS n".$base.$where.' GROUP BY DATE_FORMAT(t.created_at,\'%Y-%m\') ORDER BY month DESC LIMIT 12',$args);
$companies=cts_query($pdo,"SELECT COALESCE(c.name,?) company_name,COUNT(*) total,SUM(t.status='new') new_count,SUM(t.status='in_progress') progress_count,SUM(t.status='closed') done_count".$base.$where.' GROUP BY c.id,c.name ORDER BY total DESC LIMIT 60',array_merge([cts_t('Chưa liên kết công ty','会社未連携')],$args));
$maxMonth=1;foreach($months as $m)$maxMonth=max($maxMonth,(int)$m['n']);
require __DIR__.'/_layout.php';admin_begin('tickets','ticket_stats');?>
<link rel="stylesheet" href="<?=e(url('assets/contact-esco.css'))?>?v=0952"><div class="admin-content ct-page">
<header class="ct-head"><div><h1><?=e(cts_t('Thống kê yêu cầu liên lạc','連絡依頼統計'))?></h1><p><?=e(cts_t('Tổng hợp tình trạng xử lý theo thời gian và doanh nghiệp.','期間・会社別に依頼の対応状況を集計します。'))?></p></div><a class="ct-btn" href="<?=e(module_url('admin','tickets'))?>">← <?=e(cts_t('Danh sách yêu cầu','依頼一覧'))?></a></header>
<section class="ct-card"><form method="get" class="ct-filters"><label><?=e(cts_t('Từ ngày','開始日'))?><input type="date" name="from" value="<?=e($from)?>"></label><label><?=e(cts_t('Đến ngày','終了日'))?><input type="date" name="to" value="<?=e($to)?>"></label><button class="ct-btn ct-primary" type="submit"><?=e(cts_t('Áp dụng','適用'))?></button><a href="<?=e(module_url('admin','ticket_stats'))?>" class="ct-btn"><?=e(cts_t('Xóa lọc','解除'))?></a></form></section>
<div class="ct-metrics ct-metrics-large"><div class="ct-metric"><small><?=e(cts_t('Tổng yêu cầu','総依頼数'))?></small><strong><?=$total?></strong></div><div class="ct-metric"><small><?=e(cts_t('Đơn mới','新規'))?></small><strong><?=$count['new']?></strong></div><div class="ct-metric"><small><?=e(cts_t('Đang xử lý','対応中'))?></small><strong><?=$count['in_progress']?></strong></div><div class="ct-metric"><small><?=e(cts_t('Hoàn thành','完了'))?></small><strong><?=$count['closed']?></strong></div></div>
<div class="ct-dashboard-grid"><section class="ct-card"><h2><?=e(cts_t('Tỷ lệ hoàn thành','完了率'))?></h2><div class="ct-rate"><?=number_format($total>0?100*$count['closed']/$total:0,1)?>%</div><div class="ct-bar"><span style="width:<?=min(100,$total>0?100*$count['closed']/$total:0)?>%"></span></div><p class="ct-muted"><?=e(cts_t('Đã hoàn thành / tổng yêu cầu đã gửi trong kỳ','期間内の完了件数／依頼総数'))?></p></section>
<section class="ct-card"><h2><?=e(cts_t('Số yêu cầu theo tháng','月別依頼件数'))?></h2><div class="ct-bars"><?php foreach(array_reverse($months) as $m):?><div class="ct-bar-line"><span><?=e($m['month'])?></span><div class="ct-bar"><span style="width:<?=min(100,(int)$m['n']*100/$maxMonth)?>%"></span></div><strong><?=(int)$m['n']?></strong></div><?php endforeach;?><?php if(!$months):?><p class="ct-muted"><?=e(cts_t('Chưa có dữ liệu.','データがありません。'))?></p><?php endif;?></div></section></div>
<section class="ct-card"><h2><?=e(cts_t('Theo công ty','会社別集計'))?></h2><div class="ct-table-wrap"><table class="ct-table"><thead><tr><th><?=e(cts_t('Công ty','会社'))?></th><th><?=e(cts_t('Tổng','合計'))?></th><th><?=e(cts_t('Mới gửi','新規'))?></th><th><?=e(cts_t('Đang xử lý','対応中'))?></th><th><?=e(cts_t('Hoàn thành','完了'))?></th></tr></thead><tbody><?php foreach($companies as $c):?><tr><td><?=e($c['company_name'])?></td><td><?=(int)$c['total']?></td><td><?=(int)$c['new_count']?></td><td><?=(int)$c['progress_count']?></td><td><?=(int)$c['done_count']?></td></tr><?php endforeach;?><?php if(!$companies):?><tr><td colspan="5"><?=e(cts_t('Không có dữ liệu.','データがありません。'))?></td></tr><?php endif;?></tbody></table></div></section>
</div><?php admin_end(); ?>
