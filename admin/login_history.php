<?php
/** @esco-module — Admin-only login audit dashboard. */
require __DIR__.'/_init.php';
must_superadmin();
require_once __DIR__.'/../lib/login_history.php';
$lh=static fn(string $key):string=>hrm_login_history_label($key);
$pdo=db();
$schemaReady=false;$rows=[];$daily=[];$topUsers=[];
try{$schemaReady=(bool)$pdo->query("SHOW TABLES LIKE 'mg_login_history'")->fetchColumn();}catch(Throwable $ex){error_log('Login history schema: '.$ex->getMessage());}
$q=trim((string)($_GET['q']??''));
if(function_exists('mb_substr'))$q=mb_substr($q,0,100,'UTF-8');else $q=substr($q,0,100);
$validDate=static function($text):string{
  if(!is_string($text)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$text))return '';
  $d=DateTimeImmutable::createFromFormat('!Y-m-d',$text);
  return $d && $d->format('Y-m-d')===$text?$text:'';
};
$from=$validDate($_GET['from']??null);$to=$validDate($_GET['to']??null);
$page=min(max(1,(int)($_GET['page']??1)),10000);$perPage=30;$total=0;$totalFiltered=0;$today=0;$distinctUsers=0;$lastSeven=0;$pages=1;
$overall=[];$filters=[];$args=[];
if($q!==''){$filters[]='(h.username_at_login LIKE ? OR u.display_name LIKE ?)';$args[]='%'.$q.'%';$args[]='%'.$q.'%';}
if($from!==''){$filters[]='h.logged_at >= ?';$args[]=$from.' 00:00:00';}
if($to!==''){$filters[]='h.logged_at < ?';$args[]=(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d').' 00:00:00';}
$base=' FROM mg_login_history h LEFT JOIN mg_users u ON u.id=h.user_id ';
$where=$filters?' WHERE '.implode(' AND ',$filters):'';
$run=static function(string $sql,array $values=[])use($pdo){$s=$pdo->prepare($sql);$s->execute($values);return $s;};
if($schemaReady){
  try {
    $total=(int)$pdo->query('SELECT COUNT(*) FROM mg_login_history')->fetchColumn();
    $today=(int)$run('SELECT COUNT(*) FROM mg_login_history WHERE logged_at>=?', [date('Y-m-d').' 00:00:00'])->fetchColumn();
    $distinctUsers=(int)$pdo->query('SELECT COUNT(DISTINCT user_id) FROM mg_login_history')->fetchColumn();
    $sevenStart=(new DateTimeImmutable('today'))->modify('-6 days')->format('Y-m-d');
    $lastSeven=(int)$run('SELECT COUNT(*) FROM mg_login_history WHERE logged_at>=?',[$sevenStart.' 00:00:00'])->fetchColumn();
    $totalFiltered=(int)$run('SELECT COUNT(*)'.$base.$where,$args)->fetchColumn();
    $pages=max(1,(int)ceil($totalFiltered/$perPage));$page=min($page,$pages);
    $offset=($page-1)*$perPage;
    $rows=$run('SELECT h.id,h.user_id,h.username_at_login,h.role_at_login,h.ip_address,h.user_agent,h.logged_at,COALESCE(u.display_name,h.username_at_login) AS display_name '.$base.$where.' ORDER BY h.logged_at DESC,h.id DESC LIMIT '.$perPage.' OFFSET '.$offset,$args)->fetchAll();
    $topUsers=$run('SELECT h.user_id,MAX(h.username_at_login) AS username,MAX(COALESCE(u.display_name,h.username_at_login)) AS display_name,COUNT(*) AS attempts,MAX(h.logged_at) AS last_login '.$base.$where.' GROUP BY h.user_id ORDER BY attempts DESC LIMIT 8',$args)->fetchAll();
    $data=$run('SELECT DATE(logged_at) AS day, COUNT(*) AS n FROM mg_login_history WHERE logged_at>=? GROUP BY DATE(logged_at)',[$sevenStart.' 00:00:00'])->fetchAll();
    $counts=[];foreach($data as $r)$counts[$r['day']]=(int)$r['n'];
    for($i=6;$i>=0;$i--){$day=(new DateTimeImmutable('today'))->modify('-'.$i.' days')->format('Y-m-d');$daily[]=['day'=>$day,'n'=>$counts[$day]??0];}
  } catch(Throwable $ex){error_log('Login history report: '.$ex->getMessage());$schemaReady=false;}
}
$maxDay=max(1,...array_map(static fn($d)=>(int)$d['n'],$daily));
$baseQuery=array_filter(['q'=>$q,'from'=>$from,'to'=>$to],static fn($x)=>$x!=='');
require __DIR__.'/_layout.php';admin_begin('login_history','login_history');
?>
<link rel="stylesheet" href="<?=e(url('assets/login-history.css').'?v=0914')?>">
<div class="admin-content login-history-panel">
<section class="admin-card lh-section">
<div class="lh-title"><div><h1><?=e($lh('login_history'))?></h1><p class="muted"><?=e($lh('login_summary'))?></p></div></div>
<?php if(!$schemaReady):?><p class="unified-message error" role="alert"><?=e($lh('login_no_database'))?></p>
<?php else:?>
<div class="lh-kpis">
<div class="lh-kpi"><span><?=e($lh('login_count'))?></span><b><?=number_format($total)?></b></div>
<div class="lh-kpi"><span><?=e($lh('users_count'))?></span><b><?=number_format($distinctUsers)?></b></div>
<div class="lh-kpi"><span><?=e($lh('login_today'))?></span><b><?=number_format($today)?></b></div>
<div class="lh-kpi"><span><?=e($lh('login_recent'))?></span><b><?=number_format($lastSeven)?></b></div>
</div>
<div class="lh-panels"><div class="lh-subpanel"><h2><?=e($lh('login_activity'))?></h2><div class="lh-chart">
<?php foreach($daily as $day):$height=max(2,(int)round(100*$day['n']/$maxDay));?><div class="lh-day"><span class="lh-count"><?=$day['n']?></span><div class="lh-barbox"><div class="lh-bar" style="height:<?=$height?>%"></div></div><span class="lh-daylabel"><?=e(substr($day['day'],5))?></span></div><?php endforeach;?>
</div></div><div class="lh-subpanel"><h2><?=e($lh('login_top_users'))?></h2><div class="lh-top">
<?php foreach($topUsers as $top):?><div class="lh-toprow"><div><strong><?=e($top['display_name'])?></strong><small><?=e($top['username'])?></small></div><b><?=number_format((int)$top['attempts'])?> <?=e($lh('login_times'))?></b></div><?php endforeach;?>
<?php if(!$topUsers):?><p class="muted"><?=e($lh('login_empty'))?></p><?php endif;?>
</div></div></div>
</section>
<section class="admin-card lh-section"><div class="lh-title"><div><h2><?=e($lh('login_records'))?></h2><p class="muted"><?=e($lh('login_total_filtered'))?>: <?=number_format($totalFiltered)?></p></div></div>
<form class="lh-filter" action="<?=e(module_url('admin','login_history'))?>" method="get">
<label><?=e($lh('login_search'))?><input name="q" type="search" maxlength="100" value="<?=e($q)?>"></label>
<label><?=e($lh('login_from'))?><input name="from" type="date" value="<?=e($from)?>"></label>
<label><?=e($lh('login_to'))?><input name="to" type="date" value="<?=e($to)?>"></label>
<button class="button-main" type="submit"><?=e($lh('login_filter'))?></button><a class="button-plain lh-clear" href="<?=e(module_url('admin','login_history'))?>"><?=e($lh('login_clear'))?></a>
</form><div class="table-scroll"><table class="hrm-table lh-table"><thead><tr><th><?=e($lh('login_date'))?></th><th><?=e($lh('login_account'))?></th><th><?=e($lh('login_name'))?></th><th><?=e($lh('login_role'))?></th><th><?=e($lh('login_ip'))?></th><th><?=e($lh('login_device'))?></th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td class="lh-nowrap"><?=e($r['logged_at'])?></td><td><?=e($r['username_at_login'])?></td><td><?=e($r['display_name'])?></td><td><?=e(strtoupper((string)$r['role_at_login']))?></td><td><?=e($r['ip_address']??'—')?></td><td class="lh-agent" title="<?=e($r['user_agent'])?>"><?=e($r['user_agent']?:'—')?></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="6"><?=e($lh('login_empty'))?></td></tr><?php endif;?></tbody></table></div>
<div class="lh-pagination"><span><?=e($lh('login_page'))?> <?=$page?> / <?=$pages?></span><div>
<?php if($page>1):?><a class="button-plain" href="<?=e(module_url('admin','login_history',$baseQuery+['page'=>$page-1]))?>">←</a><?php endif;?>
<?php if($page<$pages):?><a class="button-plain" href="<?=e(module_url('admin','login_history',$baseQuery+['page'=>$page+1]))?>">→</a><?php endif;?>
</div></div>
<p class="muted lh-note"><?=e($lh('login_privacy'))?> <?=e($lh('login_help'))?></p>
</section>
<?php endif;?></div>
<?php admin_end(); ?>
