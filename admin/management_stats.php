<?php
/** v0.9.30: language-isolated statistics with monthly/all-time filtering and pie charts. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/management_records.php';
$period=(string)($_GET['period']??'all');
if(!in_array($period,['all','month'],true))$period='all';
$month=(string)($_GET['month']??'');
if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$month))$month=(new DateTimeImmutable('now',new DateTimeZone('Asia/Tokyo')))->format('Y-m');
$begin=DateTimeImmutable::createFromFormat('!Y-m',$month);
if(!$begin || $begin->format('Y-m')!==$month){$month=(new DateTimeImmutable('now',new DateTimeZone('Asia/Tokyo')))->format('Y-m');$begin=DateTimeImmutable::createFromFormat('!Y-m',$month);}
$where='';$params=[];
if($period==='month'){
 $where=' WHERE r.consultation_date >= ? AND r.consultation_date < ?';
 $params=[$begin->format('Y-m-d'),$begin->modify('+1 month')->format('Y-m-d')];
}
function mr_stats_fetch(PDO $pdo,string $sql,array $params):array {
 $q=$pdo->prepare($sql);$q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC);
}
$overall=mr_stats_fetch($pdo,"SELECT COUNT(*) total, COALESCE(SUM(r.status='done'),0) done, COALESCE(SUM(r.status='progress'),0) progress, COALESCE(SUM(r.urgency='high'),0) high FROM mg_management_records r".$where,$params)[0]??[];
$byCompany=mr_stats_fetch($pdo,"SELECT COALESCE(c.name,'') title,COUNT(*) total,COALESCE(SUM(r.status='done'),0) done,COALESCE(SUM(r.urgency='high'),0) high FROM mg_management_records r LEFT JOIN mg_companies c ON c.id=r.company_id".$where." GROUP BY r.company_id,c.name ORDER BY total DESC,title LIMIT 100",$params);
$byPerson=mr_stats_fetch($pdo,"SELECT COALESCE(p.name,'') title,COUNT(*) total,COALESCE(SUM(r.status='done'),0) done,COALESCE(SUM(r.urgency='high'),0) high FROM mg_management_records r LEFT JOIN mg_company_contacts p ON p.id=r.person_in_charge_id".$where." GROUP BY r.person_in_charge_id,p.name ORDER BY total DESC,title LIMIT 100",$params);
$maxCompany=max(1,...array_map(fn($r)=>(int)$r['total'],$byCompany));$maxPerson=max(1,...array_map(fn($r)=>(int)$r['total'],$byPerson));
$opts=mr_opts();$pies=[];
foreach(['category'=>['column'=>'consult_category','title'=>'chart_category'],'status'=>['column'=>'status','title'=>'chart_status'],'urgency'=>['column'=>'urgency','title'=>'chart_urgency']] as $kind=>$cfg){
 // Column names are fixed source code values, never taken from GET.
 $found=mr_stats_fetch($pdo,'SELECT r.'.$cfg['column'].' code,COUNT(*) n FROM mg_management_records r'.$where.' GROUP BY r.'.$cfg['column'],$params);
 $counts=[];foreach($found as $r)$counts[(string)$r['code']]=(int)$r['n'];
 $entries=[];$palette=['#206bc4','#1a956f','#ef9b32','#875bc3'];$i=0;
 foreach($opts[$kind] as $code=>$label){$entries[]=['label'=>$label,'count'=>$counts[$code]??0,'color'=>$palette[$i++]];}
 $pies[]=['title'=>mr_t($cfg['title']),'entries'=>$entries];
}
function mr_pie_view(array $entries):void {
 $sum=array_sum(array_column($entries,'count'));
 if(!$sum){echo '<p class="muted">'.e(mr_t('no_pie')).'</p>';return;}
 $parts=[];$start=0.0;
 foreach($entries as $item){if(!$item['count'])continue;$end=$start+(100.0*$item['count']/$sum);$parts[]=$item['color'].' '.number_format($start,4,'.','').'% '.number_format($end,4,'.','').'%';$start=$end;}
 $bg='conic-gradient('.implode(',',$parts).')';
 echo '<div class="mr-pie-layout"><div class="mr-pie-disc" role="img" aria-label="'.e(mr_t('share')).'" style="background:'.e($bg).'"></div><div class="mr-pie-legend">';
 foreach($entries as $item){$pct=100*(int)$item['count']/$sum;
  echo '<div class="mr-pie-legend-item"><span class="mr-pie-swatch" style="background:'.e($item['color']).'"></span><span>'.e($item['label']).'</span><strong>'.number_format($pct,1).'% <small>('.(int)$item['count'].')</small></strong></div>';
 }
 echo '</div></div>';
}
require __DIR__.'/_layout.php';admin_begin('management_stats','management_stats');
?>
<link rel="stylesheet" href="<?=e(url('assets/management-records.css'))?>?v=0930">
<div class="admin-content mr-page"><section class="admin-card">
 <div class="mr-head"><div><h1><?=e(mr_t('statistics'))?></h1><p class="muted"><?=e(mr_t('stats_intro'))?></p></div>
 <form class="mr-stat-filter" method="get" action="<?=e(module_url('admin','management_stats'))?>">
  <label><span class="sr-only"><?=e(mr_t('filter_month'))?></span><select name="period" id="mr-period"><option value="month" <?=$period==='month'?'selected':''?>><?=e(mr_t('filter_month'))?></option><option value="all" <?=$period==='all'?'selected':''?>><?=e(mr_t('filter_all'))?></option></select></label>
  <label><span class="sr-only"><?=e(mr_t('select_month'))?></span><input type="month" name="month" id="mr-month" value="<?=e($month)?>" aria-label="<?=e(mr_t('select_month'))?>" <?=$period==='all'?'disabled':''?>></label>
  <button class="button-main" type="submit"><?=e(mr_t('apply'))?></button>
 </form></div>
 <div class="mr-stats"><div class="mr-stat"><small><?=e(mr_t('total_records'))?></small><strong><?=number_format((int)($overall['total']??0))?></strong></div><div class="mr-stat"><small><?=e(mr_t('completed'))?></small><strong><?=number_format((int)($overall['done']??0))?></strong></div><div class="mr-stat"><small><?=e(mr_t('in_progress'))?></small><strong><?=number_format((int)($overall['progress']??0))?></strong></div><div class="mr-stat"><small><?=e(mr_t('high_urgency'))?></small><strong><?=number_format((int)($overall['high']??0))?></strong></div></div>
 </section>
 <div class="mr-pie-grid"><?php foreach($pies as $pie):?><section class="admin-card"><h2><?=e($pie['title'])?></h2><?php mr_pie_view($pie['entries']);?></section><?php endforeach;?></div>
 <?php foreach([['title'=>mr_t('by_company'),'column'=>mr_t('company'),'rows'=>$byCompany,'max'=>$maxCompany],['title'=>mr_t('by_person'),'column'=>mr_t('person'),'rows'=>$byPerson,'max'=>$maxPerson]] as $block):?>
 <section class="admin-card"><h2><?=e($block['title'])?></h2><div class="table-scroll"><table class="hrm-table"><thead><tr><th><?=e($block['column'])?></th><th><?=e(mr_t('total'))?></th><th><?=e(mr_t('completed'))?></th><th><?=e(mr_t('high_urgency'))?></th><th><?=e(mr_t('chart'))?></th></tr></thead><tbody>
 <?php foreach($block['rows'] as $r):?><tr><td><?=e($r['title']?:mr_t('no_link'))?></td><td><strong><?=(int)$r['total']?></strong></td><td><?=(int)$r['done']?></td><td><?=(int)$r['high']?></td><td style="min-width:160px"><div class="mr-bars"><div class="bar" style="width:<?=max(2,(int)round(100*(int)$r['total']/$block['max']))?>%"></div></div></td></tr><?php endforeach;?>
 <?php if(!$block['rows']):?><tr><td colspan="5"><?=e(mr_t('empty'))?></td></tr><?php endif;?></tbody></table></div></section><?php endforeach;?></div>
<script>(()=>{'use strict';const period=document.getElementById('mr-period'),month=document.getElementById('mr-month');if(!period||!month)return;const sync=()=>{month.disabled=period.value!=='month';};period.addEventListener('change',sync);sync();})();</script>
<?php admin_end();
