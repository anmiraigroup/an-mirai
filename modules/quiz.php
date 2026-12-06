<?php
/** Member quiz: shuffled 20 questions; results reveal explanations on both correct and wrong answers. */
require_once __DIR__.'/../core.php';
require_once __DIR__.'/../lib/remember_login.php';remember_login_restore();
require_once __DIR__.'/../lib/site_runtime.php';cms_maintenance_guard();

require_once __DIR__.'/../lib/v094_compat.php';
menu_require_role('public');
require_once __DIR__.'/../lib/quiz_tools.php';
require_once __DIR__.'/../lib/exam_categories.php';
require_once __DIR__.'/../lib/attempt_review.php';
$u=must_login();$pdo=db();
$slug=trim((string)($_GET['set']??$_POST['set_slug']??''));$set=null;$error='';$result=null;$questions=[];$token='';
$hasUpgrade=quiz_upgrade_ready($pdo);
$durationReady=quiz_ensure_attempt_duration($pdo);
$timeLimitSeconds=3600;
$categoryReady=exam_categories_ready($pdo);
if($slug!==''){
 $sql='SELECT s.id,s.slug,s.title_vi,s.title_ja,s.pass_score FROM mg_quiz_sets s';
 if($categoryReady)$sql.=' LEFT JOIN mg_exam_categories c ON c.id=s.category_id';
 $sql.=' WHERE s.slug=? AND s.is_active=1';
 if($categoryReady)$sql.=' AND (s.category_id IS NULL OR c.is_active=1)';
 $stmt=$pdo->prepare($sql.' LIMIT 1');
 $stmt->execute([$slug]);$set=$stmt->fetch();
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $run=$_SESSION['quiz_run']??null;$quizToken=(string)($_POST['quiz_token']??'');
 if(is_array($run))$token=(string)($run['token']??'');
 if(!$set || !is_array($run) || !is_string($run['token']??null) || !hash_equals($run['token'],$quizToken) || ($run['set_id']??0)!==(int)$set['id'] || count($run['ids']??[])!==20)$error=t('exam_session_expired');
 else{
  $ids=array_map('intval',$run['ids']);
  $select='id,question_ja,correct_answer,explanation_ja'.($hasUpgrade?',image_path,explanation_html':',NULL AS image_path,NULL AS explanation_html');
  $placeholders=implode(',',array_fill(0,count($ids),'?'));
  $stmt=$pdo->prepare('SELECT '.$select.' FROM mg_quiz_set_questions WHERE is_active=1 AND set_id=? AND id IN ('.$placeholders.')');
  $stmt->execute(array_merge([(int)$set['id']],$ids));$questionMap=[];
  foreach($stmt as $item)$questionMap[(int)$item['id']]=$item;
  if(count($questionMap)!==20 || count(array_unique($ids))!==20)$error=t('exam_changed');
  else{
   $elapsedSeconds=max(0,time()-(int)($run['started_at']??time()));
   $timedOut=$elapsedSeconds >= $timeLimitSeconds;
   $items=[];$correct=0;
   foreach($ids as $id){
    $answer=(string)($_POST['q_'.$id]??'');
    if(!in_array($answer,['A','B'],true) && !$timedOut){$error=t('answer_all');break;}
    if(!in_array($answer,['A','B'],true))$answer='';
    $item=$questionMap[$id];$ok=$answer!=='' && $answer===$item['correct_answer'];if($ok)$correct++;
    $items[]=['id'=>$id,'question'=>$item['question_ja'],'chosen'=>$answer,'correct'=>$item['correct_answer'],'ok'=>$ok,
      'explanation'=>$item['explanation_ja'],'explanation_html'=>$item['explanation_html']??null,'image_path'=>quiz_safe_image($item['image_path'])];
   }
   if($error===''){
    $passed=$correct>=(int)$set['pass_score'];
    $durationSeconds=min($timeLimitSeconds,$elapsedSeconds);
    $insertSql='INSERT INTO mg_quiz_set_attempts(set_id,user_id,correct_count,total,passed,answers_json'.($durationReady?',duration_seconds':'').') VALUES(?,?,?,?,?,?'.($durationReady?',?':'').')';
    $stmt=$pdo->prepare($insertSql);
    // Save textual answer snapshots, not reusable HTML markup. The result uses current DB text.
    $snapshots=array_map(static fn($item)=>['id'=>$item['id'],'question'=>$item['question'],'chosen'=>$item['chosen'],'correct'=>$item['correct'],'ok'=>$item['ok']],$items);
    $params=[(int)$set['id'],(int)$u['id'],$correct,20,(int)$passed,json_encode($snapshots,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];if($durationReady)$params[]=$durationSeconds;
    $stmt->execute($params);
    unset($_SESSION['quiz_run']);$result=['score'=>$correct,'passed'=>$passed,'items'=>$items,'duration'=>$durationSeconds,'timed_out'=>$timedOut];
   }
  }
 }
}
if($set && $_SERVER['REQUEST_METHOD']==='GET'){
 $select='id,question_ja'.($hasUpgrade?',image_path':',NULL AS image_path');
 $stmt=$pdo->prepare('SELECT '.$select.' FROM mg_quiz_set_questions WHERE set_id=? AND is_active=1 ORDER BY id');$stmt->execute([(int)$set['id']]);$questions=$stmt->fetchAll();
 if(count($questions)!==20)$error=t('exam_incomplete');
 else{$run=$_SESSION['quiz_run']??null;$validRun=is_array($run)&&($run['set_id']??0)===(int)$set['id']&&count($run['ids']??[])===20&&count(array_intersect(array_map('intval',$run['ids']),array_map('intval',array_column($questions,'id'))))===20;if($validRun){$byId=[];foreach($questions as $question)$byId[(int)$question['id']]=$question;$questions=array_map(static fn($id)=>$byId[(int)$id],$run['ids']);$token=(string)$run['token'];}else{shuffle($questions);$token=bin2hex(random_bytes(24));$_SESSION['quiz_run']=['token'=>$token,'set_id'=>(int)$set['id'],'ids'=>array_map('intval',array_column($questions,'id')),'started_at'=>time()];}}
}
if(!$set && $_SERVER['REQUEST_METHOD']==='GET'){
 $reviewId=max(0,(int)($_GET['attempt']??0));
 $review=$reviewId?hrm_attempt_review($pdo,$reviewId,(int)$u['id']):null;
 $histStmt=$pdo->prepare('SELECT a.id,a.created_at,a.correct_count,a.total,a.passed,'.($durationReady?'a.duration_seconds':'0 AS duration_seconds').',s.title_vi,s.title_ja FROM mg_quiz_set_attempts a LEFT JOIN mg_quiz_sets s ON s.id=a.set_id WHERE a.user_id=? ORDER BY a.id DESC LIMIT 100');
 $histStmt->execute([(int)$u['id']]);$attemptHistory=$histStmt->fetchAll();

 $ready=exam_categories_ready($pdo);
 $catId=max(0,(int)($_GET['category']??0));
 $cats=$ready?$pdo->query('SELECT c.id,c.slug,c.name_vi,c.name_ja,COUNT(s.id) exams_count FROM mg_exam_categories c LEFT JOIN mg_quiz_sets s ON s.category_id=c.id AND s.is_active=1 WHERE c.is_active=1 GROUP BY c.id,c.slug,c.name_vi,c.name_ja ORDER BY c.sort_order,c.id')->fetchAll():[];
 $validCategory=$catId>0 && in_array($catId,array_map('intval',array_column($cats,'id')),true);
 $stmt=$pdo->prepare('SELECT id,slug,title_vi,title_ja,pass_score FROM mg_quiz_sets WHERE is_active=1'.($ready && $validCategory?' AND category_id=?':'').' ORDER BY id');
 $stmt->execute(($ready && $validCategory)?[$catId]:[]);$sets=$stmt->fetchAll();
 v094_site_head(t('nav_quiz'));v0922_site_nav(); ?>
 <main class="wrap"><header class="esco-public-page-header quiz-page-heading"><div><h1><?=e(t('question_sets'))?></h1><?php if($ready && !$validCategory):?><p><?=e(t('choose_industry'))?></p><?php endif;?></div></header>
<?php if($reviewId):?><section class="panel"><h2><?=e(hrm_review_label('Chi tiết lượt thi','受験結果詳細'))?></h2><a class="btn" href="<?=e(module_url('public','quiz'))?>"><?=e(t('back'))?></a><?php if($review):hrm_attempt_review_render($review);else:?><p class="alert"><?=e(hrm_review_label('Không tìm thấy lượt thi hoặc không có quyền xem','履歴が見つからないか閲覧権限がありません'))?></p><?php endif;?></section><?php hrm_attempt_review_css();endif;?>

 <?php if($ready && !$validCategory):?>
 <div class="esco-category-tiles">
 <?php foreach($cats as $cat):?><a class="panel esco-category-tile" href="<?=e(module_url('public','quiz',['category'=>(int)$cat['id']]))?>"><h2><?=e(exam_category_label($cat))?></h2><p><?=e(t('exam_count'))?>: <?=e((string)$cat['exams_count'])?></p><span>→</span></a><?php endforeach; ?></div>
 <?php if(!$cats):?><p><?=e(t('empty_data'))?></p><?php endif;?>
 <?php else:?>
 <?php if($ready):?><p><a class="btn" href="<?=e(module_url('public','quiz'))?>">← <?=e(t('all_categories'))?></a></p><?php endif;?>
 <?php if(!$sets):?><p><?=e(t('empty_data'))?></p><?php endif;?>
 <div class="esco-exam-tiles"><?php foreach($sets as $row):?><section class="panel esco-exam-tile"><h2><?=e($row[lang()==='ja'?'title_ja':'title_vi'])?></h2><p><?=e(t('passing_line',['score'=>$row['pass_score']]))?></p><a class="btn" href="<?=e(module_url('public','quiz',['set'=>$row['slug']]))?>"><?=e(t('start_exam'))?></a></section><?php endforeach;?></div>
 <?php endif;?>
<section class="panel esco-quiz-history"><h2><?=e(t('test_history'))?></h2>
<form method="post" action="<?=e(url('modules/attempt_print.php'))?>" target="_blank" class="hrm-print-selection">
<?=csrf_field()?>
<div class="hrm-selection-actions"><label><input type="checkbox" class="hrm-check-all"> <?=e(hrm_review_label('Chọn tất cả','すべて選択'))?></label><button class="btn" type="submit"><?=e(hrm_review_label('In / Xuất PDF các lượt đã chọn','選択した履歴を印刷・PDF保存'))?></button></div>
<div class="hrm-table-scroll"><table class="hrm-attempt-table"><thead><tr><th></th><th><?=e(hrm_review_label('Ngày thi','受験日時'))?></th><th><?=e(t('question_sets'))?></th><th><?=e(t('score'))?></th><th><?=e(hrm_review_label('Thời gian làm','受験時間'))?></th><th><?=e(t('status'))?></th><th><?=e(t('actions'))?></th></tr></thead><tbody>
<?php foreach($attemptHistory as $a):$seconds=max(0,(int)$a['duration_seconds']);$durationLabel=$seconds>=3600?sprintf('%d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60):sprintf('%d:%02d',intdiv($seconds,60),$seconds%60);?><tr><td><input type="checkbox" name="attempt_ids[]" value="<?=(int)$a['id']?>" aria-label="<?=e(hrm_review_label('Chọn lượt thi','受験を選択'))?> #<?=(int)$a['id']?>"></td><td><?=e($a['created_at'])?></td><td><?=e($a[lang()==='ja'?'title_ja':'title_vi']??'—')?></td><td><?=e($a['correct_count'])?> / <?=e($a['total'])?></td><td><?=$seconds>0?e($durationLabel):'—'?></td><td><?=e(t($a['passed']?'exam_pass':'exam_fail'))?></td><td><a class="btn" href="<?=e(module_url('public','quiz',['attempt'=>(int)$a['id']]))?>"><?=e(hrm_review_label('Xem bài làm','解答詳細'))?></a></td></tr><?php endforeach;?>
</tbody></table></div><?php if(!$attemptHistory):?><p class="muted"><?=e(t('no_test_history'))?></p><?php endif;?></form></section>
<?php hrm_attempt_selection_assets(); ?></main>
 <style>.esco-category-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}.esco-category-tile{display:block;text-decoration:none;color:inherit;transition:box-shadow .15s}.esco-category-tile:hover{box-shadow:0 6px 24px #1a488322}.esco-category-tile h2{margin:0 0 9px}</style>
 <style>
/* ESCO quiz index: compact, responsive cards and history, scoped to this module. */
.esco-category-tiles,.esco-exam-tiles{gap:10px;margin:10px 0 20px}
.esco-category-tiles .panel,.esco-exam-tiles .panel{padding:14px 16px;border-radius:10px;min-width:0}
.esco-category-tiles h2,.esco-exam-tiles h2{font-size:1rem;line-height:1.4;margin:0 0 6px;overflow-wrap:anywhere}
.esco-category-tiles p,.esco-exam-tiles p{margin:4px 0 10px;font-size:.875rem}
.esco-exam-tiles .btn{min-height:34px;padding:6px 12px;font-size:.85rem}
.esco-quiz-history{margin-top:22px;padding:16px 18px;border-radius:10px;min-width:0}
.esco-quiz-history>h2{font-size:1.15rem;margin:0 0 12px}
.esco-quiz-history .hrm-selection-actions{display:flex;justify-content:space-between;gap:8px 12px;margin:0 0 10px;align-items:center}
.esco-quiz-history .hrm-selection-actions label{font-size:.875rem;margin:0}
.esco-quiz-history .hrm-selection-actions .btn{padding:7px 12px;min-height:34px;font-size:.85rem;line-height:1.3}
.esco-quiz-history .hrm-table-scroll{width:100%;border:1px solid var(--tblr-border-color,#dce2e9);border-radius:8px}
.esco-quiz-history .hrm-attempt-table{min-width:580px;font-size:.86rem;line-height:1.4}
.esco-quiz-history .hrm-attempt-table th,.esco-quiz-history .hrm-attempt-table td{padding:8px 9px;vertical-align:middle}
.esco-quiz-history .hrm-attempt-table th{font-size:.8rem;font-weight:650;background:var(--tblr-bg-surface-secondary,rgba(127,127,127,.06));white-space:nowrap}
.esco-quiz-history .hrm-attempt-table th:first-child,.esco-quiz-history .hrm-attempt-table td:first-child{width:38px;text-align:center}
.esco-quiz-history .hrm-attempt-table input[type=checkbox]{width:16px;height:16px;vertical-align:middle;margin:0}
.esco-quiz-history .hrm-attempt-table td:nth-child(2),.esco-quiz-history .hrm-attempt-table td:nth-child(4),.esco-quiz-history .hrm-attempt-table td:nth-child(5){white-space:nowrap}
.esco-quiz-history .hrm-attempt-table td:nth-child(3){overflow-wrap:anywhere;min-width:160px}
.esco-quiz-history .hrm-attempt-table td:last-child{text-align:right;white-space:nowrap}
.esco-quiz-history .hrm-attempt-table td .btn{padding:5px 9px;font-size:.8rem;min-height:30px;white-space:nowrap}
.esco-quiz-history .hrm-attempt-table tbody tr:last-child td{border-bottom:0}
.esco-quiz-history .muted{margin:10px 0 0}
@media(max-width:640px){.esco-quiz-history{padding:12px}.esco-quiz-history .hrm-selection-actions{align-items:stretch}.esco-quiz-history .hrm-selection-actions .btn{max-width:100%;white-space:normal}.esco-quiz-history .hrm-attempt-table{font-size:.82rem}.esco-category-tiles,.esco-exam-tiles{gap:8px}}
</style>
 <?php site_end();exit;
}
v094_site_head($set?($set[lang()==='ja'?'title_ja':'title_vi']):t('nav_quiz'));v0922_site_nav();
?>
<main class="wrap narrow"><h1><?=e($set?($set[lang()==='ja'?'title_ja':'title_vi']):t('nav_quiz'))?></h1>
<?php if($error!==''):?><p class="alert"><?=e($error)?></p><p><a class="btn" href="<?=e(module_url('public','quiz'))?>"><?=e(t('back'))?></a></p><?php endif;?>
<?php if($result):?>
<section class="panel"><h2><?=e(t($result['passed']?'exam_pass':'exam_fail'))?></h2><h1><?=e($result['score'])?> / 20</h1><p><?=e(t('passing_line',['score'=>$set['pass_score']]))?></p><p><?=e(hrm_review_label('Thời gian làm: ','受験時間：'))?><?=e(sprintf('%d:%02d',intdiv((int)$result['duration'],60),(int)$result['duration']%60))?></p><?php if($result['timed_out']):?><p class="alert"><?=e(hrm_review_label('Hết giờ. Bài thi đã được nộp tự động.','制限時間に達したため、自動提出されました。'))?></p><?php endif;?><p><?=e(t('quiz_result_hint'))?></p></section>
<?php foreach($result['items'] as $i=>$item):?><section class="panel quiz-result-card <?=$item['ok']?'is-correct':'is-wrong'?>">
<h3><?=($i+1)?>. <?=e($item['question'])?></h3>
<?php $image=quiz_safe_image($item['image_path']);if($image):?><img class="quiz-answer-image" alt="<?=e(t('quiz_question_image'))?>" loading="lazy" src="<?=e(url($image))?>"><?php endif;?>
<p><span class="quiz-result-mark <?=$item['ok']?'correct':'wrong'?>">
<?php if($item['ok']):?><svg aria-hidden="true" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"/><path d="m7 12 3.2 3.1L17 8.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
<?php else:?><svg aria-hidden="true" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"/><path d="m8 8 8 8m0-8-8 8" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg><?php endif;?>
<?=e(t($item['ok']?'exam_correct':'exam_wrong'))?></span></p>
<p><?=e(t('your_answer'))?>: <strong><?=e($item['chosen']===''?hrm_review_label('Chưa trả lời','未回答'):t($item['chosen']==='A'?'answer_true':'answer_false'))?></strong> · <?=e(t('expected_answer'))?>: <strong><?=e(t($item['correct']==='A'?'answer_true':'answer_false'))?></strong></p>
<details><summary><?=e(t('explanation'))?></summary><div class="quiz-explanation-output"><?=quiz_render_explanation(['explanation_ja'=>$item['explanation'],'explanation_html'=>$item['explanation_html']])?></div></details>
</section><?php endforeach; ?><p><a class="btn" href="<?=e(module_url('public','quiz',['set'=>$set['slug']]))?>"><?=e(t('retry'))?></a></p>
<?php elseif($error==='' && $set && !empty($token)):$quizRun=$_SESSION['quiz_run']??[];$remaining=max(0,$timeLimitSeconds-(time()-(int)($quizRun['started_at']??time())));?>
<p><?=e(t('passing_line',['score'=>$set['pass_score']]))?></p>
<form id="escoQuizForm" method="post" action="<?=e(module_url('public','quiz'))?>" data-remaining="<?=$remaining?>"><?=csrf_field()?><input type="hidden" name="set_slug" value="<?=e($set['slug'])?>"><input type="hidden" name="quiz_token" value="<?=e($token)?>">
<section class="panel esco-quiz-clock"><div><strong><?=e(hrm_review_label('Thời gian còn lại','残り時間'))?></strong><span id="quizCountdown" role="timer" aria-live="off">--:--</span></div></section>
<div class="esco-quiz-progress"><span id="quizProgressLabel"></span><progress id="quizProgress" value="1" max="20"></progress></div>
<?php foreach($questions as $i=>$row):?><section class="panel esco-quiz-step" data-step="<?=$i?>" <?=$i===0?'':'hidden'?>><h3><?=($i+1)?>. <?=e($row['question_ja'])?></h3>
<?php $image=quiz_safe_image($row['image_path']);if($image):?><img class="quiz-answer-image" alt="<?=e(t('quiz_question_image'))?>" loading="lazy" src="<?=e(url($image))?>"><?php endif;?>
<div class="quiz-choice-row quiz-choice-compact">
  <label class="quiz-choice"><input type="radio" name="q_<?=e((string)$row['id'])?>" value="A"><span><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m7.6 12 3 3.1 5.8-6.1"/></svg><?=e(t('answer_true'))?></span></label>
  <label class="quiz-choice"><input type="radio" name="q_<?=e((string)$row['id'])?>" value="B"><span><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/></svg><?=e(t('answer_false'))?></span></label>
</div>
</section><?php endforeach;?>
<section class="esco-quiz-question-nav panel" aria-label="<?=e(hrm_review_label('Danh sách 20 câu hỏi','20問の一覧'))?>"><strong><?=e(hrm_review_label('Danh sách câu hỏi','問題一覧'))?></strong><div class="esco-quiz-status-legend"><span class="is-answered">✓ <?=e(hrm_review_label('Đã làm','回答済み'))?></span><span class="is-skipped">↩ <?=e(hrm_review_label('Bỏ qua','スキップ'))?></span><span class="is-pending">○ <?=e(hrm_review_label('Chưa làm','未回答'))?></span></div><nav id="quizQuestionNav" class="esco-quiz-question-grid" aria-label="<?=e(hrm_review_label('Chọn câu hỏi để mở lại','問題を選んで再度開く'))?>"></nav></section>
<div class="esco-quiz-step-actions"><button type="button" class="btn" id="quizPrevious" disabled><?=e(hrm_review_label('Câu trước','前の問題'))?></button><button type="button" class="btn" id="quizSkip"><?=e(hrm_review_label('Bỏ qua câu này','この問題をスキップ'))?></button><button type="button" class="btn" id="quizNext" disabled><?=e(hrm_review_label('Câu kế tiếp','次の問題'))?></button><button class="btn" id="quizSubmit" type="submit" hidden><?=e(t('submit_exam'))?></button></div></form>
<script>(()=>{
const form=document.getElementById('escoQuizForm'),steps=[...form.querySelectorAll('.esco-quiz-step')],prev=document.getElementById('quizPrevious'),skip=document.getElementById('quizSkip'),next=document.getElementById('quizNext'),submit=document.getElementById('quizSubmit'),progress=document.getElementById('quizProgress'),label=document.getElementById('quizProgressLabel'),questionNav=document.getElementById('quizQuestionNav'),remaining=form.dataset.remaining|0,token=form.querySelector('[name=quiz_token]').value,storageKey='escoQuiz:'+token;
const store={get(k,fallback){try{return sessionStorage.getItem(k)??fallback}catch(_){return fallback}},set(k,v){try{sessionStorage.setItem(k,v)}catch(_){}},remove(k){try{sessionStorage.removeItem(k)}catch(_){}}};
let saved={};try{saved=JSON.parse(store.get(storageKey,'{}'))}catch(_){};for(const [name,value] of Object.entries(saved)){const input=form.querySelector('input[name="'+name+'"][value="'+value+'"]');if(input)input.checked=true;}
let skipped=new Set();try{skipped=new Set(JSON.parse(store.get(storageKey+':skipped','[]')).map(Number).filter(index=>Number.isInteger(index)&&index>=0&&index<steps.length))}catch(_){}
let current=Math.max(0,Math.min(steps.length-1,Number(store.get(storageKey+':step','0')))),seconds=remaining,submitted=false;
const selected=step=>step.querySelector('input[type=radio]:checked'),unanswered=()=>steps.map((step,index)=>selected(step)?-1:index).filter(index=>index>=0);
const saveProgress=()=>{const answers={};form.querySelectorAll('input[type=radio]:checked').forEach(input=>answers[input.name]=input.value);store.set(storageKey,JSON.stringify(answers));store.set(storageKey+':step',String(current));store.set(storageKey+':skipped',JSON.stringify([...skipped]));};
const questionLabel=<?=json_encode(hrm_review_label('Câu {n}','問題 {n}'),JSON_UNESCAPED_UNICODE)?>,statusLabels={answered:<?=json_encode(hrm_review_label('Đã làm','回答済み'),JSON_UNESCAPED_UNICODE)?>,skipped:<?=json_encode(hrm_review_label('Bỏ qua','スキップ'),JSON_UNESCAPED_UNICODE)?>,pending:<?=json_encode(hrm_review_label('Chưa làm','未回答'),JSON_UNESCAPED_UNICODE)?>};
const update=()=>{
 steps.forEach((step,index)=>{step.hidden=index!==current;step.dataset.quizAnswered=selected(step)?'1':'0';if(selected(step))skipped.delete(index)});
 progress.value=current+1;label.textContent=<?=json_encode(hrm_review_label('Câu {n} / {total}','問題 {n} / {total}'),JSON_UNESCAPED_UNICODE)?>.replace('{n}',current+1).replace('{total}',steps.length);
 prev.disabled=current===0;next.hidden=current===steps.length-1;next.disabled=!selected(steps[current]);skip.hidden=!!selected(steps[current]);
 const missing=unanswered();submit.hidden=!(current===steps.length-1&&missing.length===0);
 questionNav.replaceChildren();
 steps.forEach((step,index)=>{const state=selected(step)?'answered':(skipped.has(index)?'skipped':'pending'),button=document.createElement('button'),number=document.createElement('span'),icon=document.createElement('span');button.type='button';button.className='esco-quiz-question-number is-'+state;button.dataset.questionIndex=String(index);button.setAttribute('aria-current',index===current?'step':'false');button.setAttribute('aria-label',questionLabel.replace('{n}',String(index+1))+' — '+statusLabels[state]);button.title=questionLabel.replace('{n}',String(index+1))+' — '+statusLabels[state];number.className='question-number';number.textContent=String(index+1);icon.className='question-status-icon';icon.setAttribute('aria-hidden','true');icon.textContent=state==='answered'?'✓':(state==='skipped'?'↩':'○');button.append(number,icon);questionNav.append(button)});
 store.set(storageKey+':step',String(current));store.set(storageKey+':skipped',JSON.stringify([...skipped]));
};
const scrollToQuestion=()=>window.scrollTo({top:form.getBoundingClientRect().top+window.scrollY-20,behavior:'smooth'});
const nextUnanswered=from=>{const missing=unanswered();return missing.find(index=>index>from)??missing[0]??null};
next.addEventListener('click',()=>{if(!selected(steps[current]))return;const target=nextUnanswered(current);current=target===null?steps.length-1:target;update();scrollToQuestion();});
prev.addEventListener('click',()=>{if(current>0){current--;update();scrollToQuestion();}});
skip.addEventListener('click',()=>{if(selected(steps[current]))return;skipped.add(current);const pending=unanswered().filter(index=>index!==current),target=pending.find(index=>index>current)??pending[0];if(target!==undefined)current=target;saveProgress();update();scrollToQuestion();});
questionNav.addEventListener('click',event=>{const button=event.target.closest('[data-question-index]');if(!button)return;current=Number(button.dataset.questionIndex);update();scrollToQuestion();});
form.addEventListener('change',event=>{const step=event.target.closest('.esco-quiz-step');let changedIndex=current;if(step){changedIndex=Number(step.dataset.step);const wasAnswered=step.dataset.quizAnswered==='1';if(selected(step))skipped.delete(changedIndex);const missing=unanswered();if(changedIndex===steps.length-1&&missing.length)current=missing[0];else if(!missing.length&&!wasAnswered)current=steps.length-1;}saveProgress();update();if(current!==changedIndex)scrollToQuestion();});
form.addEventListener('submit',event=>{if(seconds>0&&unanswered().length){event.preventDefault();current=unanswered()[0];update();alert(<?=json_encode(hrm_review_label('Còn câu chưa làm. Hãy chọn câu trong danh sách bỏ qua để làm tiếp.','未回答の問題があります。スキップした問題を選択して回答してください。'),JSON_UNESCAPED_UNICODE)?>);scrollToQuestion();return;}store.remove(storageKey);store.remove(storageKey+':step');store.remove(storageKey+':skipped');});
const fmt=n=>String(n).padStart(2,'0'),count=document.getElementById('quizCountdown'),tick=()=>{if(submitted)return;count.textContent=fmt(Math.floor(seconds/60))+':'+fmt(seconds%60);if(seconds<=0){submitted=true;const hidden=document.createElement('input');hidden.type='hidden';hidden.name='timeout';hidden.value='1';form.append(hidden);form.submit();return;}seconds--;};
update();tick();setInterval(tick,1000);
})();</script>
<?php endif;?></main>
<style>.esco-quiz-clock{display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:12px 16px}.esco-quiz-clock>div{display:flex;align-items:center;gap:10px}.esco-quiz-clock span{font-size:1.2rem;font-weight:750;font-variant-numeric:tabular-nums}.esco-quiz-clock #quizCountdown{color:#b54708}.esco-quiz-progress{display:flex;align-items:center;gap:12px;margin:12px 0}.esco-quiz-progress progress{flex:1;max-width:360px;height:12px;accent-color:#1874b8}.esco-quiz-step{min-height:170px}#escoQuizForm [hidden]{display:none!important}.esco-quiz-step-actions{display:flex;gap:8px;justify-content:space-between;margin:14px 0}.quiz-result-mark{display:inline-flex;align-items:center;gap:8px;padding:7px 10px;border-radius:8px;font-weight:700}.quiz-result-mark.correct{color:#117644;background:#e8f7ee}.quiz-result-mark.wrong{color:#b52d37;background:#ffeded}.quiz-result-mark svg{width:20px;height:20px}.quiz-result-card.is-correct{border-left:4px solid #1b9b60}.quiz-result-card.is-wrong{border-left:4px solid #d6414d}.quiz-answer-image{display:block;object-fit:contain;max-width:100%;max-height:360px;margin:14px 0;border-radius:8px}.quiz-explanation-output{background:#f4f7fc;padding:14px;border-radius:9px;margin-top:9px;line-height:1.7;overflow-wrap:anywhere}.quiz-explanation-output p{margin:0 0 9px}.quiz-explanation-output span{text-transform:inherit}.quiz-choice-row{display:grid;grid-template-columns:repeat(2,minmax(0,156px));gap:10px;width:min(100%,322px);margin-top:12px}
.quiz-choice{display:block;position:relative;cursor:pointer;margin:0;font-size:14px}
.quiz-choice input[type="radio"]{position:absolute;width:1px;height:1px;margin:0;opacity:0;pointer-events:none}
.quiz-choice span{display:flex;align-items:center;justify-content:center;min-height:42px;padding:8px 10px;border:1.5px solid #cbd6e5;border-radius:9px;background:#f8faff;color:#23425f;font-weight:700;line-height:1.35;text-align:center;white-space:nowrap;transition:background .14s,border-color .14s,box-shadow .14s}
.quiz-choice:hover span{border-color:#6793c3;background:#f0f6ff}
.quiz-choice input[type="radio"]:checked + span{border-color:#1766b0;background:#e7f1ff;color:#12549b;box-shadow:inset 0 0 0 1px #1766b0}
.quiz-choice input[type="radio"]:focus-visible + span{outline:3px solid #7eafd9;outline-offset:2px}
.esco-quiz-step-actions #quizNext:disabled{opacity:.48;cursor:not-allowed;filter:grayscale(.25)}.esco-quiz-skipped{margin:12px 0;padding:12px 14px;border:1px dashed #d28b32;border-radius:10px;background:#fff8e9;color:#63451b}.esco-quiz-skipped p{margin:4px 0 9px;font-size:.9rem}.esco-quiz-skipped>div{display:flex;flex-wrap:wrap;gap:7px}.esco-quiz-skipped-link{min-width:72px;padding:7px 10px;border:1px solid #d28b32;border-radius:8px;background:#fff;color:#754c12;font:inherit;font-weight:700;cursor:pointer}.esco-quiz-skipped-link:hover,.esco-quiz-skipped-link:focus-visible{border-color:#ad6810;background:#ffedc9;outline:2px solid #e5b45e;outline-offset:1px}.esco-quiz-skipped[hidden]{display:none!important}
.esco-quiz-step-actions #quizNext:disabled{opacity:.48;cursor:not-allowed;filter:grayscale(.25)}.esco-quiz-question-nav{margin:12px 0;padding:12px 14px}.esco-quiz-status-legend{display:flex;flex-wrap:wrap;gap:12px;margin:8px 0;color:#5d6775;font-size:.88rem}.esco-quiz-status-legend .is-answered{color:#147347}.esco-quiz-status-legend .is-skipped{color:#9b5d08}.esco-quiz-status-legend .is-pending{color:#637083}.esco-quiz-question-grid{display:grid;grid-template-columns:repeat(10,minmax(38px,1fr));gap:7px}.esco-quiz-question-number{display:flex;align-items:center;justify-content:center;gap:4px;min-height:40px;padding:4px 5px;border:1px solid #cbd5df;border-radius:7px;background:#fff;color:#36485b;font:inherit;font-weight:700;cursor:pointer}.esco-quiz-question-number .question-status-icon{font-size:.85em}.esco-quiz-question-number.is-answered{border-color:#a9d4bd;background:#eef9f2;color:#17643e}.esco-quiz-question-number.is-skipped{border-color:#e9c17e;background:#fff6e5;color:#86540a}.esco-quiz-question-number.is-pending{background:#f6f8fa;color:#68778a}.esco-quiz-question-number[aria-current=step]{outline:3px solid #3983c5;outline-offset:1px;z-index:1}.esco-quiz-question-number:hover{filter:brightness(.97);border-color:#357db8}.esco-quiz-question-number:focus-visible{outline:3px solid #3983c5;outline-offset:2px}
@media(max-width:600px){.esco-quiz-question-grid{grid-template-columns:repeat(5,minmax(38px,1fr))}.esco-quiz-step-actions{flex-wrap:wrap}.esco-quiz-step-actions .btn{flex:1 1 42%}}@media(max-width:380px){.quiz-choice-row{grid-template-columns:repeat(2,minmax(0,1fr));width:100%;max-width:322px;gap:8px}.quiz-choice span{padding:8px 6px}}
</style>
<?php site_end(); ?>
