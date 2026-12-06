<?php
/** v0.9 exam analytics: read-only Admin/Mod dashboard, sample-aware, no JS charts dependency. */
require __DIR__.'/_init.php';
require_once __DIR__.'/../lib/quiz_tools.php';$durationReady=quiz_ensure_attempt_duration($pdo);
require_once __DIR__.'/../lib/attempt_review.php';
$reviewId=max(0,(int)($_GET['attempt']??0));
$review=$reviewId?hrm_attempt_review($pdo,$reviewId):null;
require_once __DIR__.'/../lib/exam_categories.php';
$ready=exam_categories_ready($pdo);
$categories=exam_categories($pdo);
$sets=$pdo->query('SELECT id,slug,title_vi,title_ja FROM mg_quiz_sets ORDER BY id')->fetchAll();
$category=max(0,(int)($_GET['category']??0));$set=max(0,(int)($_GET['set']??0));$selectedUser=max(0,(int)($_GET['user']??0));
$from=(string)($_GET['from']??'');$to=(string)($_GET['to']??'');
if($from!=='' && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$from))$from='';
if($to!=='' && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$to))$to='';
$w=[];$args=[];
if($category>0 && $ready){$w[]='s.category_id=?';$args[]=$category;}
if($set>0){$w[]='a.set_id=?';$args[]=$set;}
if($selectedUser>0){$w[]='a.user_id=?';$args[]=$selectedUser;}
if($from!==''){$w[]='a.created_at >= ?';$args[]=$from.' 00:00:00';}
if($to!==''){$w[]='a.created_at < DATE_ADD(?, INTERVAL 1 DAY)';$args[]=$to;}
$where=$w?' WHERE '.implode(' AND ',$w):'';
$joined=' FROM mg_quiz_set_attempts a JOIN mg_quiz_sets s ON s.id=a.set_id JOIN mg_users u ON u.id=a.user_id';
function stats_query(PDO $pdo,string $query,array $args):array { $s=$pdo->prepare($query);$s->execute($args);return $s->fetchAll(); }
$summary=stats_query($pdo,'SELECT COUNT(*) total, COUNT(DISTINCT a.user_id) users_count, SUM(a.passed=1) passes, AVG(a.correct_count/a.total*100) score_percent'.$joined.$where,$args)[0]??[];
$total=(int)($summary['total']??0);$pass=(int)($summary['passes']??0);$rate=$total?round(100*$pass/$total,1):0;
$score=round((float)($summary['score_percent']??0),1);
$daily=stats_query($pdo,'SELECT DATE(a.created_at) day,COUNT(*) total, SUM(a.passed=1) passed'.$joined.$where.' GROUP BY DATE(a.created_at) ORDER BY day DESC LIMIT 30',$args);
$daily=array_reverse($daily);
$byExam=stats_query($pdo,'SELECT s.id,s.title_vi,s.title_ja,COUNT(*) total,SUM(a.passed=1) passed,ROUND(AVG(a.correct_count/a.total*100),1) avg_percent'.$joined.$where.' GROUP BY s.id,s.title_vi,s.title_ja ORDER BY total DESC LIMIT 20',$args);
$users=stats_query($pdo,'SELECT u.id,u.username,u.display_name,COUNT(*) attempts,SUM(a.passed=1) passes,MAX(a.correct_count) best,ROUND(AVG(a.correct_count/a.total*100),1) avg_percent,MAX(a.created_at) latest'.$joined.$where.' GROUP BY u.id,u.username,u.display_name ORDER BY attempts DESC,u.id LIMIT 100',$args);
$recent=stats_query($pdo,'SELECT a.id,a.created_at,a.correct_count,a.total,a.passed,'.($durationReady?'a.duration_seconds':'0 AS duration_seconds').',s.title_vi,s.title_ja,u.username,u.display_name'.$joined.$where.' ORDER BY a.created_at DESC,a.id DESC LIMIT 40',$args);
// Worst answered questions: sample up to 500 attempts, not answers across the entire lifetime.
$badCounts=[];
try {
 $snapshots=stats_query($pdo,'SELECT a.answers_json'.$joined.$where.' ORDER BY a.created_at DESC LIMIT 500',$args);
 foreach($snapshots as $row){$items=json_decode($row['answers_json']??'',true);if(!is_array($items))continue;
  foreach($items as $answer){if(!empty($answer['ok']) || empty($answer['id']))continue;$qid=(int)$answer['id'];$badCounts[$qid]=($badCounts[$qid]??0)+1;}
 }
 arsort($badCounts);$badCounts=array_slice($badCounts,0,8,true);
}catch(Throwable $ex){error_log('HRM analytics incorrect answers: '.$ex->getMessage());}
$hardQuestions=[];
if($badCounts){$ids=array_keys($badCounts);$marks=implode(',',array_fill(0,count($ids),'?'));
 foreach(stats_query($pdo,'SELECT id,question_ja FROM mg_quiz_set_questions WHERE id IN ('.$marks.')',$ids) as $r)$hardQuestions[(int)$r['id']]=$r['question_ja'];
}
$baseQuery=['category'=>$category,'set'=>$set,'user'=>$selectedUser,'from'=>$from,'to'=>$to];
require __DIR__.'/_layout.php';admin_begin('quiz_statistics','statistics');
?>
<style>
.esco-stats-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:18px 0}
.esco-stat{border:1px solid #e1e7ed;border-radius:12px;padding:17px;background:#f9fbff}.esco-stat h3{font-size:13px;color:#637083;font-weight:500;margin:0 0 9px}.esco-stat strong{display:block;font-size:28px;color:#183d73}
.esco-chart-grid{display:grid;grid-template-columns:1.15fr 1fr;gap:18px}.esco-bars{display:flex;flex-direction:column;gap:14px;padding:10px 0}
.esco-bar-label{display:flex;justify-content:space-between;gap:10px;font-size:13px;margin-bottom:5px}.esco-bar-track{height:13px;background:#e9eef5;border-radius:8px;overflow:hidden}.esco-bar-fill{height:100%;background:#2563a6;border-radius:8px}
.esco-line-chart{width:100%;height:auto;min-height:160px}.esco-small{font-size:12px;color:#697586}.esco-filter-wrap{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.esco-filter-wrap select,.esco-filter-wrap input{min-width:130px;max-width:220px}
@media(max-width:1000px){.esco-chart-grid{grid-template-columns:1fr}.esco-stats-cards{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
<div class="admin-content">
<?php if($reviewId):?><section class="admin-card"><div class="admin-actions"><h2><?=e(hrm_review_label('Chi tiết lượt thi','受験結果詳細'))?> #<?=$reviewId?></h2><a class="button-plain" href="<?=e(module_url('admin','statistics'))?>"><?=e(t('back'))?></a></div><?php if($review):hrm_attempt_review_render($review);else:?><p><?=e(hrm_review_label('Không tìm thấy lượt thi','受験履歴が見つかりません'))?></p><?php endif;?></section><?php hrm_attempt_review_css(); endif;?>
<section class="admin-card"><div class="admin-actions"><div><h1><?=e(t('quiz_statistics'))?></h1><p class="muted"><?=e(t('stats_intro'))?></p></div><a href="<?=e(module_url('admin','exams'))?>" class="button-plain"><?=e(t('question_sets'))?></a></div>
<?php if(!$ready):?><p class="msg-err"><?=e(t('v09_update_first'))?></p><?php endif;?>
<form method="get" action="<?=e(module_url('admin','statistics'))?>" class="esco-filter-wrap">
<label><?=e(t('exam_categories'))?><select name="category"><option value="0"><?=e(t('all_categories'))?></option><?php foreach($categories as $c):?><option value="<?=$c['id']?>" <?=$category===(int)$c['id']?'selected':''?>><?=e(exam_category_label($c))?></option><?php endforeach;?></select></label>
<label><?=e(t('question_sets'))?><select name="set"><option value="0"><?=e(t('quiz_all_exams'))?></option><?php foreach($sets as $s):?><option value="<?=$s['id']?>" <?=$set===(int)$s['id']?'selected':''?>><?=e($s[lang()==='ja'?'title_ja':'title_vi'])?></option><?php endforeach;?></select></label>
<label><?=e(t('from_date'))?><input type="date" name="from" value="<?=e($from)?>"></label><label><?=e(t('to_date'))?><input type="date" name="to" value="<?=e($to)?>"></label>
<?php if($selectedUser):?><input type="hidden" name="user" value="<?=$selectedUser?>"><?php endif;?><button type="submit" class="button-main"><?=e(t('filter'))?></button><a href="<?=e(module_url('admin','statistics'))?>" class="button-plain"><?=e(t('reset_filter'))?></a></form>
<div class="esco-stats-cards"><div class="esco-stat"><h3><?=e(t('total_attempts'))?></h3><strong><?=$total?></strong></div><div class="esco-stat"><h3><?=e(t('unique_test_takers'))?></h3><strong><?=e((string)($summary['users_count']??0))?></strong></div><div class="esco-stat"><h3><?=e(t('pass_rate'))?></h3><strong><?=$rate?>%</strong></div><div class="esco-stat"><h3><?=e(t('avg_score_percent'))?></h3><strong><?=$score?>%</strong></div></div>
</section>
<div class="esco-chart-grid"><section class="admin-card"><h2><?=e(t('daily_attempts'))?></h2>
<?php if($daily):$mx=max(1,max(array_map(fn($r)=>(int)$r['total'],$daily)));$n=count($daily);$pts=[];foreach($daily as $i=>$r){$x=20+($n===1?230:$i*460/($n-1));$y=164-(int)$r['total']/$mx*138;$pts[]=round($x,1).','.round($y,1);} ?>
<svg class="esco-line-chart" viewBox="0 0 500 188" role="img" aria-label="<?=e(t('daily_attempts'))?>"><path d="M20 26V164H485" fill="none" stroke="#bfcada"/><polyline points="<?=e(implode(' ',$pts))?>" fill="none" stroke="#1674b7" stroke-width="3" stroke-linejoin="round"/><?php foreach($pts as $i=>$xy):?><circle cx="<?=e(explode(',',$xy)[0])?>" cy="<?=e(explode(',',$xy)[1])?>" r="3.5" fill="#1674b7"><title><?=e($daily[$i]['day'])?>: <?=e((string)$daily[$i]['total'])?></title></circle><?php endforeach;?><text x="20" y="181" font-size="11" fill="#536273"><?=e($daily[0]['day'])?></text><text x="400" y="181" font-size="11" fill="#536273"><?=e(end($daily)['day'])?></text></svg>
<?php else:?><p class="muted"><?=e(t('no_test_history'))?></p><?php endif;?></section>
<section class="admin-card"><h2><?=e(t('attempts_by_exam'))?></h2><div class="esco-bars"><?php foreach($byExam as $r):?><div><div class="esco-bar-label"><span><?=e($r[lang()==='ja'?'title_ja':'title_vi'])?></span><strong><?=e((string)$r['total'])?></strong></div><div class="esco-bar-track"><div class="esco-bar-fill" style="width:<?=round((int)$r['total']/max(1,$total)*100,1)?>%"></div></div><div class="esco-small"><?=e(t('pass_rate'))?>: <?=round((int)$r['passed']/max(1,(int)$r['total'])*100,1)?>%</div></div><?php endforeach;?></div><?php if(!$byExam):?><p class="muted"><?=e(t('no_test_history'))?></p><?php endif;?></section></div>
<section class="admin-card" style="margin-top:18px"><h2><?=e(t('stats_by_user'))?></h2><div class="table-scroll"><table class="hrm-table"><thead><tr><th><?=e(t('username'))?></th><th><?=e(t('total_attempts'))?></th><th><?=e(t('passed_count'))?></th><th><?=e(t('highest_score'))?></th><th><?=e(t('avg_score_percent'))?></th><th><?=e(t('latest_attempt'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody><?php foreach($users as $r):?><tr><td><?=e($r['display_name']?:$r['username'])?><div class="esco-small"><?=e($r['username'])?></div></td><td><?=$r['attempts']?></td><td><?=$r['passes']?></td><td><?=$r['best']?></td><td><?=$r['avg_percent']?>%</td><td><?=e($r['latest'])?></td><td><a class="button-plain" href="<?=e(module_url('admin','statistics',array_filter(array_replace($baseQuery,['user'=>(int)$r['id']]),static fn($v)=>$v!==0 && $v!=='')))?>"><?=e(t('details'))?></a></td></tr><?php endforeach;?></tbody></table></div></section>
<section class="admin-card" style="margin-top:18px"><h2><?=e(t('recent_attempts'))?></h2><form method="post" target="_blank" action="<?=e(url('admin/attempt_print.php'))?>" class="hrm-print-selection"><?=csrf_field()?><div class="hrm-selection-actions"><label><input type="checkbox" class="hrm-check-all"> <?=e(hrm_review_label('Chọn tất cả','すべて選択'))?></label><button type="submit" class="button-main"><?=e(hrm_review_label('In / Xuất PDF lượt đã chọn','選択した履歴を印刷・PDF保存'))?></button></div><div class="table-scroll"><table class="hrm-table"><thead><tr><th></th><th><?=e(t('latest_attempt'))?></th><th><?=e(t('username'))?></th><th><?=e(t('question_sets'))?></th><th><?=e(t('score'))?></th><th><?=e(hrm_review_label('Thời gian làm','受験時間'))?></th><th><?=e(t('status'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody><?php foreach($recent as $r):$seconds=max(0,(int)$r['duration_seconds']);?><tr><td><input type="checkbox" name="attempt_ids[]" value="<?=(int)$r['id']?>" aria-label="<?=e(hrm_review_label('Chọn lượt thi','受験を選択'))?> #<?=(int)$r['id']?>"></td><td><?=e($r['created_at'])?></td><td><?=e($r['display_name']?:$r['username'])?></td><td><?=e($r[lang()==='ja'?'title_ja':'title_vi'])?></td><td><?=$r['correct_count']?> / <?=$r['total']?></td><td><?=$seconds?sprintf('%d:%02d',intdiv($seconds,60),$seconds%60):'—'?></td><td><?=e(t($r['passed']?'exam_pass':'exam_fail'))?></td><td><a class="button-plain" href="<?=e(module_url('admin','statistics',['attempt'=>(int)$r['id']]))?>"><?=e(hrm_review_label('Xem bài làm','解答詳細'))?></a></td></tr><?php endforeach;?></tbody></table></div></form><?php hrm_attempt_selection_assets(); ?></section>
<section class="admin-card" style="margin-top:18px"><h2><?=e(t('frequently_wrong_questions'))?></h2><p class="muted"><?=e(t('stats_wrong_sample'))?></p><div class="table-scroll"><table class="hrm-table"><thead><tr><th><?=e(t('question_ja'))?></th><th><?=e(t('incorrect_count'))?></th></tr></thead><tbody><?php foreach($badCounts as $qid=>$count):?><tr><td><?=e($hardQuestions[$qid]??('#'.$qid))?></td><td><?=$count?></td></tr><?php endforeach;?></tbody></table></div></section>
</div>
<?php admin_end(); ?>
